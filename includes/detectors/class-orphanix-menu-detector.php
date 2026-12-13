<?php
/**
 * Menu Detector
 * 
 * Detects media in navigation menus
 * Looks for attachment objects and links in navigation item metadata.
 */

class ORPHANIX_Menu_Detector implements ORPHANIX_Usage_Detector {
    
    public function detect( $attachment_id, $file_url ) {
        global $wpdb;

        if ( ! $attachment_id ) {
            return [
                'used' => false,
                'used_by' => [],
                'source' => 'menu'
            ];
        }

        // Check menu items
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m
             INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
             WHERE p.post_type = 'nav_menu_item' AND p.post_status <> 'trash'
             AND ( ( m.meta_key = '_menu_item_object_id' AND m.meta_value = %s AND EXISTS (
                 SELECT 1 FROM {$wpdb->postmeta} o WHERE o.post_id = m.post_id
                 AND o.meta_key = '_menu_item_object' AND o.meta_value = 'attachment'
             ) ) OR ( m.meta_key = '_menu_item_url' AND m.meta_value <> '' AND m.meta_value = %s ) )",
            $attachment_id,
            $file_url
        ));

        return [
            'used' => ! empty( $results ),
            'used_by' => $results,
            'source' => 'menu'
        ];
    }

    public function get_name() {
        return 'Menu Detector';
    }

    public function is_available() {
        return true;
    }
}
