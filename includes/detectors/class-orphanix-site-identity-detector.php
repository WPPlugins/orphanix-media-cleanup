<?php
/**
 * WordPress site identity images used outside post content.
 */
class ORPHANIX_Site_Identity_Detector implements ORPHANIX_Usage_Detector {
    public function detect( $attachment_id, $file_url ) {
        $id = absint( $attachment_id );
        $is_icon = $id && $id === (int) get_option( 'site_icon' );
        $is_logo = $id && $id === (int) get_theme_mod( 'custom_logo' );

        return [
            'used'    => $is_icon || $is_logo,
            'used_by' => [],
            'source'  => $is_icon ? 'site_icon' : 'custom_logo',
        ];
    }

    public function get_name() {
        return 'Site Identity Detector';
    }

    public function is_available() {
        return true;
    }
}
