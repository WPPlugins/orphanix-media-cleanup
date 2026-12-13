<?php
class ORPHANIX_DB {
    protected $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    public function table($name) {
        return $this->wpdb->prefix . 'orphanix_' . $name;
    }

    /** Keep the original classification while a scan or result is in the admin trash. */
    protected function change_trash_status( $table, $row, $action ) {
        if ( 'trash' === $action && 'trashed' !== $row['status'] && 'running' !== $row['status'] ) {
            $data = array( 'status' => 'trashed', 'previous_status' => $row['status'] );
        } elseif ( 'restore' === $action && 'trashed' === $row['status'] ) {
            // Prior releases did not preserve a trashed result's classification.
            $fallback = isset( $row['completed_at'] ) ? 'completed' : 'unknown';
            $status   = ! empty( $row['previous_status'] ) ? $row['previous_status'] : $fallback;
            $data     = array( 'status' => $status, 'previous_status' => null );
        } else {
            return new WP_Error( 'invalid_status', __( 'This action is unavailable for the current status.', 'orphanix-media-cleanup' ) );
        }

        $where = array( 'id' => $row['id'], 'status' => $row['status'] );
        if ( ! $this->wpdb->update( $this->table( $table ), $data, $where ) ) {
            return new WP_Error( 'status_failed', __( 'Unable to change the trash status. Refresh the page and try again.', 'orphanix-media-cleanup' ) );
        }
        return true;
    }
}

