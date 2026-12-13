<?php
/**
 * Scan Items Repository
 * 
 * Manages scan result items in the database
 * COMPLIANCE: Operational Rules 3 (Scan Result Statuses) & 9.1 (Delete Action)
 */
class ORPHANIX_Scan_Items_Repository extends ORPHANIX_DB {
    
    /**
     * Get all items for a scan
     */
    public function all_items($scan_id) {
        $table = $this->table('scan_items');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $this->wpdb->get_results( $this->wpdb->prepare( "SELECT * FROM {$table} WHERE scan_id = %d", $scan_id ), ARRAY_A );
    }

    /**
     * Filter items by status
     */
    public function filter_items($scan_id, $status) {
        $table = $this->table('scan_items');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $this->wpdb->get_results( $this->wpdb->prepare( "SELECT * FROM {$table} WHERE scan_id = %d AND status = %s", $scan_id, $status ), ARRAY_A );
    }

    /**
     * Get single scan item by ID
     */
    public function get_item($id) {
        $table = $this->table('scan_items');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $this->wpdb->get_row( $this->wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
    }

    /**
     * Delete scan result only (scan results table only)
     * 
     * @deprecated Use delete_item_with_attachment() instead
     */
    public function delete_item($id) {
        return $this->wpdb->delete($this->table('scan_items'), ['id' => $id]);
    }

    /** The UI trash contains scan results. Files stay in place until permanent deletion. */
    public function apply_action( $action, $item_id, $scan_id ) {
        $item = $this->get_item( $item_id );
        if ( ! $item || ! $scan_id || (int) $item['scan_id'] !== (int) $scan_id ) {
            return new WP_Error( 'invalid_item', __( 'This result does not belong to the selected scan.', 'orphanix-media-cleanup' ) );
        }
        if ( 'delete' === $action ) {
            return $this->delete_item_with_attachment( $item_id );
        }
        return $this->change_trash_status( 'scan_items', $item, $action );
    }

    /** Detect recorded usage and recheck current references before deleting an attachment. */
    private function has_usage( $item ) {
        $context = json_decode( (string) $item['usage_context'], true );
        if ( ! empty( $item['live_used'] ) || ! empty( $context['sources'] ) || ! empty( $context['post_ids'] )
            || ! empty( $context['usage']['sources'] ) || ! empty( $context['usage']['post_ids'] ) ) {
            return true;
        }
        $id = (int) $item['attachment_id'];
        if ( ! $id ) {
            return ! empty( $item['file_url'] ) && attachment_url_to_postid( $item['file_url'] );
        }

        // A more recent scan may have identified dynamic use absent from this report.
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $new_use = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}orphanix_scan_items WHERE attachment_id = %d AND scan_id > %d AND (live_used = 1 OR status = 'used' OR previous_status = 'used') LIMIT 1", $id, $item['scan_id'] ) );
        if ( $new_use || $this->wpdb->last_error ) {
            return true;
        }

        $url      = wp_get_attachment_url( $id );
        $registry = new ORPHANIX_Detector_Registry( 'regular', array( 'featured' => true, 'content' => true, 'meta' => true ) );
        foreach ( $registry->get_detectors() as $detector ) {
            $result = $detector->detect( $id, (string) $url );
            if ( ! empty( $result['used'] ) || $wpdb->last_error ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Delete an explicitly trashed result and its media. A stale or ambiguous
     * result must be reviewed in a new scan, never guessed from its filename.
     *
     * @return true|WP_Error
     */
    public function delete_item_with_attachment( $item_id ) {
        $item = $this->get_item( $item_id );
        if ( ! $item || 'trashed' !== $item['status'] || ! in_array( $item['previous_status'], array( 'not_used', 'orphan', 'broken', 'orphan_broken' ), true ) ) {
            return new WP_Error( 'protected_item', __( 'Only unused or missing media in the trash can be deleted. Run a new scan if needed.', 'orphanix-media-cleanup' ) );
        }

        if ( get_option( 'orphanix_live_incomplete_' . $item['scan_id'] ) ) {
            return new WP_Error( 'incomplete_live_scan', __( 'Finish or rerun the Live Site Scan before deleting media from this report.', 'orphanix-media-cleanup' ) );
        }
        $scan = ( new ORPHANIX_Scan_Repository() )->find( $item['scan_id'] );
        $id   = (int) $item['attachment_id'];
        $file = $item['file_path'];
        if ( ! $scan || ! in_array( $scan['status'], array( 'complete', 'completed' ), true )
            || ! $file || ( $id && ( ! current_user_can( 'delete_post', $id ) || wp_normalize_path( get_attached_file( $id ) ) !== wp_normalize_path( $file ) ) ) ) {
            return new WP_Error( 'stale_item', __( 'Unable to verify the original media. Please run a new scan.', 'orphanix-media-cleanup' ) );
        }

        $missing = ! file_exists( $file );
        if ( 'not_used' === $item['previous_status'] || 'orphan_broken' === $item['previous_status'] ) {
            $check = ORPHANIX_Path_Validator::validate_for_deletion( $file );
            if ( is_wp_error( $check ) ) {
                return $check;
            }
        } elseif ( ! $missing || is_link( $file ) || ! $id || is_wp_error( ORPHANIX_Path_Validator::validate_upload_path( dirname( $file ) ) ) ) {
            return new WP_Error( 'file_present', __( 'The file is not confirmed missing. Please review it before cleanup.', 'orphanix-media-cleanup' ) );
        }

        if ( $this->has_usage( $item ) ) {
            return new WP_Error( 'in_use', __( 'This media is in use and was not deleted.', 'orphanix-media-cleanup' ) );
        }

        if ( $id ) {
            if ( ! wp_delete_attachment( $id, true ) || get_post( $id ) ) {
                return new WP_Error( 'attachment_delete_failed', __( 'Failed to delete attachment from Media Library.', 'orphanix-media-cleanup' ) );
            }
        } else {
            // Only WordPress knows the registered sizes. Never remove similarly named files.
            wp_delete_file( $file );
        }
        if ( file_exists( $file ) ) {
            return new WP_Error( 'file_delete_failed', __( 'The file could not be removed. Check file permissions.', 'orphanix-media-cleanup' ) );
        }

        if ( false === $this->wpdb->delete( $this->table( 'live_scan_details' ), array( 'scan_item_id' => $item_id ) ) || ! $this->delete_item( $item_id ) ) {
            return new WP_Error( 'scan_result_delete_failed', __( 'Failed to remove scan result from database.', 'orphanix-media-cleanup' ) );
        }
        return true;
    }
}
