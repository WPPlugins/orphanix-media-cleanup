<?php
class ORPHANIX_Broken_Scan_Engine {
    protected $manager;
    protected $scan_mode = 'regular'; // 'regular' or 'deep'
    protected $settings = [];

    public function __construct() {
        $this->manager = new ORPHANIX_Scan_Manager();
    }

    /**
     * Run broken media scan with specified settings
     * 
     * @param array $settings Scan configuration
     * @return int Scan ID
     */
    public function run($settings = []) {
        $settings['scan_mode'] = $settings['scan_mode'] ?? $settings['type'] ?? 'regular';
        $scan_id = $this->manager->start_scan($settings['scan_mode'], 'broken', $settings);
        do {
            $this->run_async($scan_id, $settings);
        } while ($this->manager->is_running($scan_id));
        return $scan_id;
    }

    /**
     * Process one batch under the existing wizard scan ID.
     */
    public function run_async($scan_id, $settings = []) {
        global $wpdb;
        $scan = (new ORPHANIX_Scan_Repository())->find($scan_id);
        if (!$scan || 'running' !== $scan['status']) {
            return;
        }

        $this->settings = wp_parse_args($settings, [
            'scan_featured' => true,
            'scan_content' => false,
            'scan_custom_fields' => false,
            'scan_image_sizes' => false,
            'scan_page_builders' => false,
            'scan_theme_files' => false,
            'http_validation' => false,
        ]);
        $this->scan_mode = $scan['scan_mode'];
        $processed = (int) $scan['processed_files'];
        $valid = (int) $scan['used_files'];
        $broken = (int) $scan['orphan_files'];

        // HTTP validation can take several seconds per file.
        $query = new WP_Query([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'posts_per_page' => $this->settings['http_validation'] ? 3 : 25,
            'orderby' => 'ID',
            'order' => 'ASC',
            'offset' => $processed,
            'ignore_sticky_posts' => true,
        ]);
        $total = (int) $query->found_posts;
        $detectors = $this->get_detectors();
        $current = '';
        foreach ($query->posts as $attachment) {
            if (!$this->manager->is_running($scan_id)) {
                return;
            }
            $status = $this->check_attachment($scan_id, $attachment, $detectors);
            if ('valid' === $status) {
                $valid++;
            } else {
                $broken++;
            }
            $processed++;
            $current = basename((string) get_attached_file($attachment->ID));
        }

        $complete = $processed >= $total;
        $library_count = $total;
        if ($complete) {
            if ('deep' === $this->scan_mode && $this->settings['scan_theme_files']) {
                $extra = $this->scan_filesystem_orphans($scan_id);
                $processed += $extra;
                $broken += $extra;
            }
            $total = $processed;
            if (!$this->manager->complete_scan($scan_id, ['processed' => $processed, 'used' => $valid, 'orphan' => $broken])) {
                return;
            }
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $updated = $wpdb->update("{$wpdb->prefix}orphanix_scans", [
                'total_files' => $total,
                'processed_files' => $processed,
                'used_files' => $valid,
                'orphan_files' => $broken,
            ], ['id' => $scan_id, 'status' => 'running']);
            if (!$updated) {
                return;
            }
        }

        set_transient('orphanix_scan_' . $scan_id . '_progress', [
            'scan_id' => $scan_id,
            'status' => $complete ? 'completed' : 'running',
            'total' => $total,
            'processed' => $processed,
            'percentage' => $complete ? 100 : min(99, round($processed * 100 / $total)),
            'current_file' => $complete ? '' : $current,
            'started_at' => strtotime($scan['started_at']),
            'valid' => $valid,
            'used' => $valid,
            'broken' => $broken,
            'orphan' => $broken,
            'in_library' => $library_count,
        ], HOUR_IN_SECONDS);
    }

    private function get_detectors() {
        $deep = 'deep' === $this->scan_mode;
        $settings = [
            'featured' => !empty($this->settings['scan_featured']),
            'content' => !empty($this->settings['scan_content']),
            'meta' => !empty($this->settings['scan_custom_fields']),
            'theme' => $deep && !empty($this->settings['scan_theme_files']),
            'deep_scan' => $deep,
        ];
        $builders = $deep && !empty($this->settings['scan_page_builders']);
        $registry = new ORPHANIX_Detector_Registry($this->scan_mode, $settings);
        return array_filter($registry->get_detectors(), static function($detector) use ($settings, $builders) {
            if (!$builders && ($detector instanceof ORPHANIX_Gutenberg_Detector || $detector instanceof ORPHANIX_Elementor_Detector)) {
                return false;
            }
            if (!$settings['meta'] && $detector instanceof ORPHANIX_ACF_Detector) {
                return false;
            }
            if (!$settings['content'] && ($detector instanceof ORPHANIX_WooCommerce_Detector || $detector instanceof ORPHANIX_Widget_Detector || $detector instanceof ORPHANIX_Menu_Detector)) {
                return false;
            }
            return true;
        });
    }

    /**
     * Check individual attachment for broken status
     */
    protected function check_attachment($scan_id, $attachment, $detectors) {
        $file_path = get_attached_file($attachment->ID);
        $metadata = wp_get_attachment_metadata($attachment->ID);
        $status = 'valid';
        $issues = [];
        $file_url = wp_get_attachment_url($attachment->ID);

        if (!$file_path || !is_file($file_path)) {
            $status = 'broken';
            $issues[] = 'Original file missing';
        } elseif (!is_readable($file_path)) {
            $status = 'broken';
            $issues[] = 'File not readable';
        }

        // Check generated image sizes (if enabled)
        if ($file_path && $this->settings['scan_image_sizes'] && !empty($metadata['sizes']) && is_array($metadata['sizes'])) {
            $missing_sizes = $this->check_image_sizes($file_path, $metadata);
            if (!empty($missing_sizes)) {
                if ($status === 'valid') {
                    $status = 'broken_partial';
                }
                $issues[] = 'Missing sizes: ' . implode(', ', $missing_sizes);
            }
        }

        if ($this->settings['http_validation'] && $file_url && 'valid' === $status) {
            $response = wp_safe_remote_head($file_url, [
                'timeout' => 5,
                'redirection' => 2,
            ]);
            $code = (int) wp_remote_retrieve_response_code($response);
            // A timeout, blocked HEAD or temporary server error does not prove a file is missing.
            if (in_array($code, [404, 410], true)) {
                $status = 'broken';
                $issues[] = 'HTTP ' . $code;
            } elseif ($code < 200 || $code >= 400) {
                $issues[] = 'HTTP validation inconclusive';
            }
        }

        $results = [];
        foreach ($detectors as $detector) {
            $result = $detector->detect($attachment->ID, $file_url);
            if (!empty($result['used'])) {
                $results[] = $result;
            }
        }
        $resolved = (new ORPHANIX_Result_Resolver())->resolve($results);
        $usage_context = [
            'issues' => $issues,
            'post_ids' => $resolved['used_by'],
            'sources' => $resolved['sources'],
            'count' => count($resolved['used_by']),
        ];

        $this->manager->add_item($scan_id, [
            'attachment_id' => $attachment->ID,
            'file_path' => $file_path,
            'file_url' => $file_url,
            'file_size' => $file_path && is_file($file_path) ? filesize($file_path) : 0,
            'alt_text' => get_post_meta($attachment->ID, '_wp_attachment_image_alt', true),
            'directory_type' => 'media',
            'usage_context' => $usage_context,
            'status' => $status,
        ]);
        return $status;
    }

    /**
     * Check if all generated image sizes exist
     */
    protected function check_image_sizes($original_file, $metadata) {
        $missing = [];
        
        if (empty($metadata['sizes'])) {
            return $missing;
        }

        $base_dir = dirname($original_file);

        foreach ($metadata['sizes'] as $size_name => $size_data) {
            if (empty($size_data['file']) || !is_string($size_data['file'])) {
                $missing[] = $size_name;
                continue;
            }
            $size_file = $base_dir . '/' . $size_data['file'];
            if (!is_file($size_file) || !is_readable($size_file)) {
                $missing[] = $size_name;
            }
        }

        return $missing;
    }

    /**
     * Scan filesystem for orphaned broken files
     */
    protected function scan_filesystem_orphans($scan_id) {
        $upload_dir = wp_upload_dir();
        $base_path = $upload_dir['basedir'];

        // Recursively scan uploads directory
        $files = $this->scan_directory($base_path);
        $added = 0;
        foreach ($files as $file) {
            if (is_readable($file)) {
                continue;
            }
            $url = str_replace($base_path, $upload_dir['baseurl'], $file);
            if (!attachment_url_to_postid($url) && $this->manager->is_running($scan_id)) {
                $this->manager->add_item($scan_id, [
                    'attachment_id' => null,
                    'file_path' => $file,
                    'file_url' => $url,
                    'file_size' => 0,
                    'directory_type' => 'filesystem',
                    'usage_context' => ['issues' => ['Orphan file - not readable']],
                    'status' => 'broken',
                ]);
                $added++;
            }
        }
        return $added;
    }

    /**
     * Recursively scan directory for files
     */
    protected function scan_directory($dir, &$results = []) {
        if (!is_dir($dir) || !is_readable($dir) || is_link($dir)) {
            return $results;
        }

        $files = scandir($dir);
        foreach ((array) $files as $file) {
            if (!$file || $file === '.' || $file === '..') {
                continue;
            }

            $path = $dir . '/' . $file;

            if (is_link($path)) {
                continue;
            }
            if (is_dir($path)) {
                $this->scan_directory($path, $results);
            } else {
                // Only check media file types
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $media_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'mp4', 'mp3', 'svg'];
                
                if (in_array($ext, $media_exts)) {
                    $results[] = $path;
                }
            }
        }

        return $results;
    }

}
