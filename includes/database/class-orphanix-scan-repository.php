<?php
class ORPHANIX_Scan_Repository extends ORPHANIX_DB {
    public function all_scans() {
        $table = $this->validated_scans_table();
        if ( '' === $table ) {
            return array();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $this->wpdb->get_results( "SELECT * FROM {$table} ORDER BY started_at DESC", ARRAY_A );
    }

    public function find($id) {
        $table = $this->validated_scans_table();
        if ( '' === $table ) {
            return null;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $this->wpdb->get_row( $this->wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
    }

    public function update_status($id, $status) {
        $table = $this->validated_scans_table();
        if ( '' === $table ) {
            return false;
        }
        return $this->wpdb->update($table, ['status' => $status], ['id' => $id]);
    }

    public function apply_action( $action, $id, $scan_type ) {
        $scan = $this->find( $id );
        if ( ! $scan || $scan_type !== $scan['scan_type'] ) {
            return new WP_Error( 'invalid_scan', __( 'Scan not found.', 'orphanix-media-cleanup' ) );
        }
        if ( 'delete' === $action && 'trashed' === $scan['status'] ) {
            return $this->delete( $id );
        }
        return $this->change_trash_status( 'scans', $scan, $action );
    }

    /** Delete the report and its dependent data. No attachments are touched. */
    public function delete( $id ) {
        $id   = absint( $id );
        $scan = $this->find( $id );
        if ( ! $scan || 'running' === $scan['status'] ) {
            return new WP_Error( 'invalid_scan', __( 'This scan is missing or still running.', 'orphanix-media-cleanup' ) );
        }

        global $wpdb;
        $items   = $this->table( 'scan_items' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $deleted = $wpdb->query( $wpdb->prepare( "DELETE d FROM {$wpdb->prefix}orphanix_live_scan_details d INNER JOIN {$wpdb->prefix}orphanix_scan_items i ON d.scan_item_id = i.id WHERE i.scan_id = %d", $id ) );
        if ( false === $deleted || false === $this->wpdb->delete( $items, array( 'scan_id' => $id ) ) ||
            ! $this->wpdb->delete( $this->table( 'scans' ), array( 'id' => $id ) ) ) {
            return new WP_Error( 'delete_failed', __( 'Unable to delete the scan report.', 'orphanix-media-cleanup' ) );
        }

        wp_clear_scheduled_hook( 'orphanix_process_scan_event', array( $id ) );
        foreach ( array( 'progress', 'settings', 'processing' ) as $key ) {
            delete_transient( 'orphanix_scan_' . $id . '_' . $key );
        }
        delete_transient( 'orphanix_live_scan_progress_' . $id );
        delete_option( 'orphanix_live_incomplete_' . $id );
        return true;
    }

    private function validated_scans_table() {
        $table = $this->table('scans');
        $allowed_tables = array(
            $this->wpdb->prefix . 'orphanix_scans',
        );

        if ( ! is_string( $table ) || '' === $table ) {
            return '';
        }
        if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
            return '';
        }
        if ( 0 !== strpos( $table, $this->wpdb->prefix ) ) {
            return '';
        }
        if ( ! in_array( $table, $allowed_tables, true ) ) {
            return '';
        }

        return $table;
    }
}
