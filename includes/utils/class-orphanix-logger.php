<?php
class ORPHANIX_Logger {
    public static function log($message, $context = []) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $time = current_time('mysql');
            /**
             * Fires when the plugin wants to write a debug log entry.
             *
             * @param string $message Log message.
             * @param array  $context Context data.
             * @param string $time    MySQL formatted timestamp.
             */
            do_action( 'orphanix_log_entry', $message, $context, $time );
        }
    }
}
