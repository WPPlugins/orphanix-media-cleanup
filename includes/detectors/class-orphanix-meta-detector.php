<?php
/**
 * Custom Fields (Meta) Detector
 * 
 * Detects media in wp_postmeta (serialization-safe)
 * Performance: Medium (wildcard search)
 */

class ORPHANIX_Meta_Detector implements ORPHANIX_Usage_Detector {
    
    public function detect( $attachment_id, $file_url ) {
        global $wpdb;

        $files = ORPHANIX_Content_Detector::filename_pattern( $file_url, $attachment_id );
        $id = absint( $attachment_id );

        // File records and dimensions are not external usage. Match plain,
        // serialized and quoted IDs as well as references by filename.
        // Elementor object IDs need the typed checks in the Elementor detector.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $used_by = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT post_id FROM {$wpdb->postmeta}
             WHERE post_id <> %d
             AND meta_key NOT IN ('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes',
                                  '_edit_last', '_edit_lock', '_thumbnail_id', '_menu_item_object_id')
             AND ( ( %s <> '' AND meta_value REGEXP %s )
                 OR ( %d > 0 AND meta_key NOT IN ('_elementor_data','_elementor_page_settings','_elementor_global_classes','_elementor_global_class_data')
                      AND ( meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s ) ) )
             LIMIT 100",
            $id,
            $files,
            $files,
            $id,
            $id,
            '%i:' . $id . ';%',
            '%"' . $id . '"%'
        ) );

        return [
            'used' => ! empty( $used_by ),
            'used_by' => $used_by,
            'source' => 'custom_field'
        ];
    }

    public function get_name() {
        return 'Custom Fields Detector';
    }

    public function is_available() {
        return true;
    }
}
