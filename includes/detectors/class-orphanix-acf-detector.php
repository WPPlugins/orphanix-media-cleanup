<?php
/**
 * Advanced Custom Fields Detector
 * 
 * Detects media in ACF fields
 * Performance: Medium (field-specific queries)
 */

class ORPHANIX_ACF_Detector implements ORPHANIX_Usage_Detector {
    
    public function detect( $attachment_id, $file_url ) {
        global $wpdb;

        if ( ! $this->is_available() || ! $attachment_id ) {
            return [
                'used' => false,
                'used_by' => [],
                'source' => 'acf'
            ];
        }

        // ACF stores the field key under "_{name}" and the media ID under "{name}".
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m
             INNER JOIN {$wpdb->postmeta} ref ON ref.post_id = m.post_id
             AND ref.meta_key = CONCAT( '_', m.meta_key )
             WHERE m.meta_value = %s AND ref.meta_value LIKE %s",
            $attachment_id,
            $wpdb->esc_like( 'field_' ) . '%'
        ) );

        return [
            'used' => ! empty( $results ),
            'used_by' => $results,
            'source' => 'acf'
        ];
    }

    public function get_name() {
        return 'ACF Detector';
    }

    public function is_available() {
        return function_exists( 'acf' ) || class_exists( 'ACF' );
    }
}
