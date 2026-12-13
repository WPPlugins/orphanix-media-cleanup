<?php
/**
 * Deep DB Detector
 *
 * Scans all database tables for media usage patterns (Deep Scan only)
 * Performance: Slow (full table scans)
 */
class ORPHANIX_Deep_DB_Detector implements ORPHANIX_Usage_Detector {

    private $search_columns;

    public function detect( $attachment_id, $file_url ) {
        global $wpdb;

        $filename = wp_basename( (string) wp_parse_url( $file_url, PHP_URL_PATH ) );
        $used_by = [];
        if ( '' === $filename ) {
            return [ 'used' => false, 'used_by' => [], 'source' => 'deep_db' ];
        }

        // Keep LIKE as the inexpensive prefilter. A suffix such as "other-logo.jpg"
        // must not override a negative builder result for "logo.jpg".
        $like = '%' . $wpdb->esc_like( $filename ) . '%';
        $pattern = ORPHANIX_Content_Detector::filename_pattern( $file_url );
        foreach ( $this->get_search_columns() as $table => $columns ) {
            $clauses = [];
            $args = [];
            foreach ( $columns as $column ) {
                $clauses[] = "(`{$column}` LIKE %s AND `{$column}` REGEXP %s)";
                $args[] = $like;
                $args[] = $pattern;
            }
            $where = '(' . implode( ' OR ', $clauses ) . ')';

            // The attachment record, its stored file details and transient
            // scan progress refer to the file even when no content uses it.
            if ( $table === $wpdb->posts ) {
                $where .= " AND ID <> %d AND post_type <> 'revision' AND post_status NOT IN ('trash','auto-draft')";
                $args[] = $attachment_id;
            } elseif ( $table === $wpdb->postmeta ) {
                $where .= " AND post_id <> %d AND meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes')";
                $args[] = $attachment_id;
            } elseif ( $table === $wpdb->options ) {
                $where .= ' AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s';
                $args[] = $wpdb->esc_like( '_transient_' ) . '%';
                $args[] = $wpdb->esc_like( '_site_transient_' ) . '%';
                $args[] = $wpdb->esc_like( 'orphanix_' ) . '%';
            }

            // Each validated column contributes a LIKE and REGEXP pair of placeholders.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            if ( $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM `{$table}` WHERE {$where} LIMIT 1", $args ) ) ) {
                $used_by[] = $table;
            }
        }

        return [
            'used' => ! empty( $used_by ),
            'used_by' => $used_by,
            'source' => 'deep_db'
        ];
    }

    // Resolve the schema once per detector, not once per attachment.
    private function get_search_columns() {
        global $wpdb;
        if ( isset( $this->search_columns ) ) {
            return $this->search_columns;
        }

        $this->search_columns = [];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $tables = $wpdb->get_col( 'SHOW TABLES' );
        foreach ( $tables as $name ) {
            $table = $this->validate_table_identifier( $name, $wpdb->prefix );
            if ( ! $table || 0 === strpos( $table, $wpdb->prefix . 'orphanix_' ) ) {
                continue;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $columns = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`" );
            foreach ( $columns as $column ) {
                $field = $this->validate_column_identifier( $column->Field );
                if ( $field && preg_match( '/char|text/i', $column->Type ) ) {
                    $this->search_columns[ $table ][] = $field;
                }
            }
        }
        return $this->search_columns;
    }

    public function get_name() {
        return 'Deep Database Detector';
    }

    public function is_available() {
        return true;
    }

    /**
     * Allow only prefixed table names with simple SQL identifier characters.
     */
    private function validate_table_identifier( $table_name, $prefix ) {
        $table_name = is_string( $table_name ) ? $table_name : '';
        if ( '' === $table_name ) {
            return '';
        }
        if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table_name ) ) {
            return '';
        }
        if ( 0 !== strpos( $table_name, $prefix ) ) {
            return '';
        }
        return $table_name;
    }

    /**
     * Allow only simple SQL identifier characters for column names.
     */
    private function validate_column_identifier( $column_name ) {
        $column_name = is_string( $column_name ) ? $column_name : '';
        if ( '' === $column_name ) {
            return '';
        }
        if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $column_name ) ) {
            return '';
        }
        return $column_name;
    }
}
