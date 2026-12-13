<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ORPHANIX_Wizard_Ajax {
    public function __construct() {
        add_action('wp_ajax_orphanix_initiate_scan', [$this, 'initiate_scan']);
        add_action('wp_ajax_orphanix_get_scan_progress', [$this, 'get_scan_progress']);
        add_action('wp_ajax_orphanix_cancel_scan', [$this, 'cancel_scan']);
        add_action('wp_ajax_orphanix_delete_scan', [$this, 'delete_scan']);
        add_action('wp_ajax_orphanix_process_scan', [$this, 'process_scan']);
        add_action('orphanix_process_scan_event', [$this, 'process_scan_event'], 10, 1);
    }

    public function initiate_scan() {
        check_ajax_referer('orphanix_scan_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized', 'orphanix-media-cleanup'));
        }

        $scan_type = isset( $_POST['scan_type'] ) ? sanitize_text_field( wp_unslash( $_POST['scan_type'] ) ) : 'regular';
        $mode = isset( $_POST['mode'] ) ? sanitize_text_field( wp_unslash( $_POST['mode'] ) ) : 'media';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $raw_settings = isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : '';
        $settings = is_string( $raw_settings ) ? json_decode( $raw_settings, true ) : [];

        // Validate scan_type is either 'regular' or 'deep'
        if (!in_array($scan_type, ['regular', 'deep'])) {
            $scan_type = 'regular';
        }

        // Validate mode is either 'media' or 'broken'
        if (!in_array($mode, ['media', 'broken'])) {
            $mode = 'media';
        }
        
        // Ensure settings is an array and sanitize
        if ( ! is_array( $settings ) ) {
            $settings = [];
        }
        $settings = array_map( function( $value ) {
            if ( is_array( $value ) ) {
                return array_map( 'sanitize_text_field', $value );
            }
            return sanitize_text_field( $value );
        }, $settings );

        $manager = new ORPHANIX_Scan_Manager();
        $scan_id = $manager->start_scan($scan_type, $mode, $settings);

        if (!$scan_id) {
            wp_send_json_error(__('Unable to create scan.', 'orphanix-media-cleanup'));
        }

        // The authenticated progress request and WP-Cron share the same worker.
        $this->schedule_scan($scan_id);
        wp_send_json_success(['scan_id' => $scan_id]);
    }

    public function process_scan() {
        check_ajax_referer('orphanix_scan_nonce', 'nonce');

        if (! current_user_can('manage_options') ) {
            wp_send_json_error(__('Unauthorized', 'orphanix-media-cleanup'));
        }

        $scan_id = isset( $_POST['scan_id'] ) ? absint( wp_unslash( $_POST['scan_id'] ) ) : 0;
        if (! $scan_id) {
            wp_send_json_error(__('Invalid scan ID', 'orphanix-media-cleanup'));
        }

        $processed = $this->process_scan_event($scan_id);
        wp_send_json_success(['processed' => $processed]);
    }

    private function schedule_scan($scan_id) {
        if (!wp_next_scheduled('orphanix_process_scan_event', [$scan_id])) {
            wp_schedule_single_event(time() + 5, 'orphanix_process_scan_event', [$scan_id]);
        }
    }

    private function clear_scan_event($scan_id) {
        wp_clear_scheduled_hook('orphanix_process_scan_event', [$scan_id]);
        delete_transient('orphanix_scan_' . $scan_id . '_settings');
    }

    public function process_scan_event($scan_id) {
        global $wpdb;
        $scan_id = absint($scan_id);
        if (!$scan_id) {
            return false;
        }

        // A transient read followed by a write can let two requests process the same batch.
        // A per-scan database lock is released automatically if the connection closes.
        $lock = 'orphanix_' . md5(DB_NAME . ':' . $wpdb->prefix . ':' . $scan_id);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock))) {
            return false;
        }

        try {
            $scan = (new ORPHANIX_Scan_Repository())->find($scan_id);
            if (!$scan || 'running' !== $scan['status']) {
                return false;
            }

            $settings = json_decode($scan['settings'], true);
            $settings = is_array($settings) ? $settings : [];
            if ('broken' === $scan['scan_type']) {
                $settings['scan_mode'] = $scan['scan_mode'];
                $runner = new ORPHANIX_Broken_Scan_Engine();
            } else {
                $runner = 'deep' === $scan['scan_mode'] ? new ORPHANIX_Deep_Scan() : new ORPHANIX_Regular_Scan();
            }
            $runner->run_async($scan_id, $settings);
            return true;
        } catch (Throwable $error) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update("{$wpdb->prefix}orphanix_scans", ['status' => 'failed'], ['id' => $scan_id, 'status' => 'running']);
            ORPHANIX_Logger::log('Scan failed', ['scan_id' => $scan_id, 'error' => $error->getMessage()]);
            return false;
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            if (ORPHANIX_Scan_Manager::is_running($scan_id)) {
                $this->schedule_scan($scan_id);
            } else {
                $this->clear_scan_event($scan_id);
            }
        }
    }

    public function get_scan_progress() {
        check_ajax_referer('orphanix_scan_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized', 'orphanix-media-cleanup'));
        }

        $scan_id = isset( $_POST['scan_id'] ) ? absint( wp_unslash( $_POST['scan_id'] ) ) : 0;
        if ( $scan_id <= 0 ) {
            wp_send_json_error( __( 'Invalid scan ID', 'orphanix-media-cleanup' ) );
        }
        
        $repo = new ORPHANIX_Scan_Repository();
        $scan = $repo->find($scan_id);
        if ($scan && 'running' === $scan['status']) {
            $this->process_scan_event($scan_id);
            $scan = $repo->find($scan_id);
        }
        if (!$scan) {
            wp_send_json_error(__('Scan not found', 'orphanix-media-cleanup'));
        }

        // Always use the persisted status. A worker may have been cancelled between polls.
        $progress = get_transient('orphanix_scan_' . $scan_id . '_progress');
        if (!is_array($progress) || $scan['status'] !== ($progress['status'] ?? '')) {
            $total = (int) $scan['total_files'];
            $processed = (int) $scan['processed_files'];
            $progress = [
                'scan_id' => $scan_id,
                'status' => $scan['status'],
                'total' => $total,
                'processed' => $processed,
                'percentage' => 'completed' === $scan['status'] ? 100 : ($total ? round($processed / $total * 100) : 0),
                'current_file' => '',
                'started_at' => strtotime($scan['started_at']),
                'used' => (int) $scan['used_files'],
                'orphan' => (int) $scan['orphan_files'],
                'in_library' => $total,
            ];
        }
        if ('broken' === $scan['scan_type']) {
            $progress['valid'] = $progress['used'];
            $progress['broken'] = $progress['orphan'];
        }

        // Calculate ETA
        $eta = '--';
        if (isset($progress['percentage']) && $progress['percentage'] > 0 && $progress['percentage'] < 100) {
            $elapsed = current_time('timestamp') - $progress['started_at'];
            if ($elapsed > 0) {
                $rate = $progress['percentage'] / $elapsed; // percentage per second
                $remaining_percentage = 100 - $progress['percentage'];
                $remaining_seconds = $remaining_percentage / $rate;
                $eta = gmdate('H:i:s', (int)$remaining_seconds);
            }
        }
        $progress['eta'] = $eta;

        wp_send_json_success($progress);
    }

    public function cancel_scan() {
        check_ajax_referer('orphanix_scan_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized', 'orphanix-media-cleanup'));
        }

        $scan_id = isset( $_POST['scan_id'] ) ? absint( wp_unslash( $_POST['scan_id'] ) ) : 0;
        if ( $scan_id <= 0 ) {
            wp_send_json_error( __( 'Invalid scan ID', 'orphanix-media-cleanup' ) );
        }
        
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $cancelled = $wpdb->update("{$wpdb->prefix}orphanix_scans", [
            'status' => 'cancelled',
        ], ['id' => $scan_id, 'status' => 'running']);

        if (!$cancelled) {
            wp_send_json_error(__('Scan is not running.', 'orphanix-media-cleanup'));
        }

        $this->clear_scan_event($scan_id);
        delete_transient('orphanix_scan_' . $scan_id . '_progress');
        wp_send_json_success(__('Scan cancelled', 'orphanix-media-cleanup'));
    }

    public function delete_scan() {
        check_ajax_referer('orphanix_scan_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized', 'orphanix-media-cleanup'));
        }

        $scan_id = isset( $_POST['scan_id'] ) ? absint( wp_unslash( $_POST['scan_id'] ) ) : 0;
        if ( $scan_id <= 0 ) {
            wp_send_json_error( __( 'Invalid scan ID', 'orphanix-media-cleanup' ) );
        }
        
        $result = (new ORPHANIX_Scan_Repository())->delete($scan_id);
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        if (!$result) {
            wp_send_json_error(__('Could not delete scan.', 'orphanix-media-cleanup'));
        }
        wp_send_json_success(__('Scan deleted', 'orphanix-media-cleanup'));
    }
}
