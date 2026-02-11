<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ORPHANIX_Capabilities {
    public static function can_manage() {
        return current_user_can('manage_options');
    }

    public static function enforce_manage() {
        if ( ! self::can_manage() ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'orphanix-media-cleanup' ) );
        }
    }
}
