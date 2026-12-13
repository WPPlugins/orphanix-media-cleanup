<?php
/**
 * Live Site Scan - Analyzes rendered front-end HTML to detect dynamic media usage
 */
class ORPHANIX_Live_Scan {
    protected $max_urls = 500;
    protected $max_html_size = 2097152; // 2MB

    /**
     * Initialize Live Scan progress and reset counters
     */
    public function init_live_scan($media_scan_id) {
        global $wpdb;

        $scan = ( new ORPHANIX_Scan_Repository() )->find( $media_scan_id );
        if ( ! $scan || 'media' !== $scan['scan_type'] || ! in_array( $scan['status'], [ 'complete', 'completed' ], true ) ) {
            return new WP_Error( 'invalid_scan', __( 'Select a completed media scan.', 'orphanix-media-cleanup' ) );
        }
        if ( ! class_exists( 'DOMDocument' ) ) {
            return new WP_Error( 'missing_dom', __( 'Live Site Scan requires the PHP DOM extension.', 'orphanix-media-cleanup' ) );
        }

        // Previous live flags are about to be reset. Keep deletion blocked even if the transient expires.
        update_option( 'orphanix_live_incomplete_' . $media_scan_id, 1, false );

        // Replace this report only. Details from other scans belong to their own reports.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove stale rows in the plugin's own table.
        $wpdb->query( $wpdb->prepare(
            "DELETE details FROM {$wpdb->prefix}orphanix_live_scan_details details
             INNER JOIN {$wpdb->prefix}orphanix_scan_items items ON items.id = details.scan_item_id
             WHERE items.scan_id = %d",
            $media_scan_id
        ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            "{$wpdb->prefix}orphanix_scan_items",
            [
                'live_used' => 0,
                'live_url_count' => 0,
            ],
            ['scan_id' => $media_scan_id],
            ['%d', '%d'],
            ['%d']
        );

        $urls = $this->get_public_urls();
        $total_urls = count($urls);

        set_transient('orphanix_live_scan_progress_' . $media_scan_id, [
            'status' => 'running',
            'processed' => 0,
            'total' => $total_urls,
            'percentage' => 0,
            'current_url' => '',
            'urls' => $urls,
            'index' => 0,
        ], 3600);

        update_option('orphanix_last_live_scan_at', current_time('mysql'));
        update_option('orphanix_last_live_scan_status', 'running');
        update_option('orphanix_last_live_scan_mode', 'Full Site');
    }

    /**
     * Process a batch of URLs for Live Scan
     */
    public function process_live_scan_batch($media_scan_id, $batch_size = 5) {
        global $wpdb;

        $progress = get_transient('orphanix_live_scan_progress_' . $media_scan_id);
        if (empty($progress) || empty($progress['urls'])) {
            return $progress;
        }

        $urls = $progress['urls'];
        $total_urls = intval($progress['total']);
        $index = intval($progress['index']);

        $failed = (int) ( $progress['failed'] ?? 0 );
        $end = min($index + $batch_size, $total_urls);

        for ($i = $index; $i < $end; $i++) {
            $url = $urls[$i];
            $page_media = $this->fetch_and_parse_url($url);
            if ( ! $this->page_loaded ) {
                ++$failed;
            }
            $seen = [];

            if (is_array($page_media)) {
                foreach ($page_media as $media_url) {
                    $resolved = $this->resolve_url_to_attachment($media_url);
                    if ($resolved && $resolved['type'] === 'attachment') {
                        $attachment_id = $resolved['id'];
                        // src, srcset and backgrounds may all identify the same image.
                        if ( isset( $seen[ $attachment_id ] ) ) {
                            continue;
                        }
                        $seen[ $attachment_id ] = true;

                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        $items = $wpdb->get_results($wpdb->prepare(
                            "SELECT id FROM {$wpdb->prefix}orphanix_scan_items 
                             WHERE scan_id = %d AND attachment_id = %d",
                            $media_scan_id,
                            $attachment_id
                        ));

                        foreach ($items as $item) {
                            $this->increment_live_usage($item->id, $url, $this->page_title);
                        }
                    }
                }
            }

            $index++;
        }

        $percentage = $total_urls > 0 ? round(($index) / $total_urls * 100) : 100;
        $current_url = ($index > 0 && isset($urls[$index - 1])) ? $urls[$index - 1] : '';

        $status = ($index >= $total_urls) ? 'completed' : 'running';

        $progress = [
            'status' => $status,
            'failed' => $failed,
            'processed' => $index,
            'total' => $total_urls,
            'percentage' => $percentage,
            'current_url' => $current_url,
            'urls' => $urls,
            'index' => $index,
        ];

        if ($status === 'completed') {
            unset($progress['urls']);
        }

        set_transient('orphanix_live_scan_progress_' . $media_scan_id, $progress, 3600);
        if ($status === 'completed') {
            update_option('orphanix_last_live_scan_at', current_time('mysql'));
            update_option('orphanix_last_live_scan_status', $failed ? 'partial' : 'completed');
            if ( ! $failed ) {
                delete_option( 'orphanix_live_incomplete_' . $media_scan_id );
            }
            wp_cache_delete( 'live_used_count', 'orphanix' );
            wp_cache_delete( 'live_total_urls', 'orphanix' );
            wp_cache_delete( 'scan_count_used_' . $media_scan_id, 'orphanix' );
            wp_cache_delete( 'scan_count_not_used_' . $media_scan_id, 'orphanix' );
        }
        return $progress;
    }

    /**
     * Increment live usage for a scan item
     */
    private function increment_live_usage($item_id, $page_url, $page_title) {
        global $wpdb;

        // Update count
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}orphanix_scan_items 
                 SET live_used = 1, live_url_count = live_url_count + 1 
                 WHERE id = %d",
                $item_id
            )
        );

        // Store URL details
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(
            "{$wpdb->prefix}orphanix_live_scan_details",
            [
                'scan_item_id' => $item_id,
                'page_url' => $page_url,
                'page_title' => wp_html_excerpt( $page_title, 255 ),
                'created_at' => current_time('mysql')
            ],
            ['%d', '%s', '%s', '%s']
        );
    }

    private $page_title = '';
    private $page_loaded = false;
    private $page_url = '';

    /**
     * Get all public URLs to scan
     */
    public function get_public_urls() {
        $urls = [];
        $batch_size = 200;

        // Homepage
        $urls[] = home_url('/');

        // Get all public post types
        $post_types = get_post_types(['public' => true], 'names');
        $reached_limit = false;

        foreach ($post_types as $pt) {
            $paged = 1;

            while ( true ) {
                $posts = get_posts([
                    'post_type'      => $pt,
                    'post_status'    => 'publish',
                    'posts_per_page' => $batch_size,
                    'paged'          => $paged,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                    'orderby'        => 'ID',
                    'order'          => 'ASC',
                ]);

                if ( empty( $posts ) ) {
                    break;
                }

                foreach ( $posts as $id ) {
                    $urls[] = get_permalink( $id );
                    if ( count( $urls ) >= $this->max_urls ) {
                        $reached_limit = true;
                        break;
                    }
                }

                if ( $reached_limit || count( $posts ) < $batch_size ) {
                    break;
                }

                $paged++;
            }

            if ( $reached_limit ) {
                break;
            }
        }

        // Optional: Add archive pages if setting enabled
        if (get_option('orphanix_live_scan_archives', false)) {
            $urls = array_merge($urls, $this->get_archive_urls());
        }

        $urls = array_values( array_unique( array_filter( $urls, 'is_string' ) ) );
        return array_slice($urls, 0, $this->max_urls);
    }

    /**
     * Get archive page URLs (categories, tags, etc.)
     */
    private function get_archive_urls() {
        $urls = [];

        // Category archives
        $categories = get_categories(['hide_empty' => false]);
        foreach ($categories as $cat) {
            $urls[] = get_category_link($cat->term_id);
        }

        // Tag archives
        $tags = get_tags(['hide_empty' => false]);
        foreach ($tags as $tag) {
            $urls[] = get_tag_link($tag->term_id);
        }

        return $urls;
    }

    /**
     * Fetch and parse a single URL
     */
    public function fetch_and_parse_url($url) {
        $this->page_loaded = false;
        $this->page_url = $url;
        $this->page_title = '';
        if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
            return [];
        }
        $response = wp_safe_remote_get( $url, [
            'timeout' => 5,
            'limit_response_size' => $this->max_html_size + 1,
            'user-agent' => 'Orphanix Media Cleanup Live Scan',
        ] );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return [];
        }

        $html = wp_remote_retrieve_body( $response );
        if ( '' === trim( $html ) || strlen( $html ) > $this->max_html_size || ! class_exists( 'DOMDocument' ) ) {
            return [];
        }

        return $this->extract_media_urls( $html );
    }

    /**
     * Extract media URLs from HTML
     */
    private function extract_media_urls($html) {
        $media_urls = [];

        $previous = libxml_use_internal_errors( true );

        try {
            $dom = new DOMDocument();
            if ( ! $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET ) ) {
                return [];
            }
            $xpath = new DOMXPath( $dom );
            $this->page_title = trim( $xpath->evaluate( 'string(//title)' ) );
            $this->page_loaded = true;

            // Extract image src attributes
            $img_nodes = $xpath->query('//img[@src] | //video[@src] | //audio[@src] | //picture/source[@src]');
            foreach ($img_nodes as $node) {
                $src = $node->getAttribute('src');
                if (!empty($src)) {
                    $media_urls[] = $this->normalize_url($src);
                }
            }

            // Extract srcset attributes
            $srcset_nodes = $xpath->query('//img[@srcset] | //picture/source[@srcset]');
            foreach ($srcset_nodes as $node) {
                $srcset = $node->getAttribute('srcset');
                if (!empty($srcset)) {
                    // Parse srcset format: "url1 1x, url2 2x"
                    $sources = explode(',', $srcset);
                    foreach ($sources as $source) {
                        $parts = explode(' ', trim($source));
                        if (!empty($parts[0])) {
                            $media_urls[] = $this->normalize_url($parts[0]);
                        }
                    }
                }
            }

            // Extract background images from style attributes
            $style_nodes = $xpath->query('//*[@style]');
            foreach ($style_nodes as $node) {
                $style = $node->getAttribute('style');
                if (preg_match('/background(?:-image)?\s*:\s*url\([\'"]?([^\'")]+)[\'"]?\)/i', $style, $matches)) {
                    $media_urls[] = $this->normalize_url($matches[1]);
                }
            }

            // Extract video sources
            $video_sources = $xpath->query('//video//source[@src]');
            foreach ($video_sources as $node) {
                $src = $node->getAttribute('src');
                if (!empty($src)) {
                    $media_urls[] = $this->normalize_url($src);
                }
            }

            // Extract audio sources
            $audio_sources = $xpath->query('//audio//source[@src]');
            foreach ($audio_sources as $node) {
                $src = $node->getAttribute('src');
                if (!empty($src)) {
                    $media_urls[] = $this->normalize_url($src);
                }
            }

        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors( $previous );
        }

        return array_unique( array_filter( $media_urls ) );
    }

    /**
     * Normalize URL to absolute path and remove query strings
     */
    private function normalize_url($url) {
        $url = preg_replace( '/[?#].*$/', '', trim( $url ) );
        if ( '' === $url || preg_match( '/^(?:data|blob):/i', $url ) ) {
            return '';
        }

        // Resolve root-relative paths against the origin even when WordPress is in /wp/.
        return WP_Http::make_absolute_url( $url, $this->page_url ?: home_url( '/' ) );
    }

    /**
     * Resolve URL to attachment ID or file path
     */
    public function resolve_url_to_attachment($url) {
        // First try to get attachment ID
        $attachment_id = attachment_url_to_postid($url);
        if ($attachment_id) {
            return ['type' => 'attachment', 'id' => $attachment_id];
        }

        // Only accept a resized file when the parent attachment lists that exact variant.
        $original = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $url );
        if ( $original !== $url ) {
            $parent = attachment_url_to_postid( $original );
            if ( $parent ) {
                $metadata = wp_get_attachment_metadata( $parent );
                foreach ( $metadata['sizes'] ?? [] as $size ) {
                    if ( isset( $size['file'] ) && $size['file'] === wp_basename( $url ) ) {
                        return [ 'type' => 'attachment', 'id' => $parent ];
                    }
                }
            }
        }

        // Check if it's in uploads directory
        $upload_dir = wp_get_upload_dir();
        if (strpos($url, $upload_dir['baseurl']) === 0) {
            $file_path = str_replace(
                $upload_dir['baseurl'],
                $upload_dir['basedir'],
                $url
            );

            if (file_exists($file_path)) {
                return ['type' => 'file', 'path' => $file_path];
            }
        }

        return null;
    }

    /**
     * Run live scan for a media scan ID
     */
    public function run_live_scan($media_scan_id) {
        global $wpdb;

        $start = $this->init_live_scan( $media_scan_id );
        if ( is_wp_error( $start ) ) {
            return $start;
        }
        do {
            $progress = $this->process_live_scan_batch( $media_scan_id );
        } while ( 'running' === ( $progress['status'] ?? '' ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh count after writing this scan.
        $found = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}orphanix_scan_items WHERE scan_id = %d AND live_used = 1",
            $media_scan_id
        ) );
        return [
            'total_urls' => (int) ( $progress['total'] ?? 0 ),
            'media_found' => (int) $found,
        ];
    }

    /**
     * Get live scan progress
     */
    public function get_live_scan_progress($scan_id) {
        return get_transient('orphanix_live_scan_progress_' . $scan_id);
    }
}
