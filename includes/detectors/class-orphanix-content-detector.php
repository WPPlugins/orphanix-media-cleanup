<?php
/**
 * Post Content Detector
 * 
 * Detects media referenced in post_content
 * Looks for attachment filenames, image sizes, CSS classes and shortcode IDs.
 */

class ORPHANIX_Content_Detector implements ORPHANIX_Usage_Detector {
    
    /** Use the same filename boundaries for PHP matches and database searches. */
    public static function filename_pattern( $file_url, $attachment_id = 0 ) {
        $id = absint( $attachment_id );
        $files = [ wp_basename( (string) wp_parse_url( $file_url, PHP_URL_PATH ) ) ];
        if ( $id ) {
            $metadata = wp_get_attachment_metadata( $id );
            if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
                $files = array_merge( $files, array_column( $metadata['sizes'], 'file' ) );
            }
            if ( ! empty( $metadata['original_image'] ) ) {
                $files[] = $metadata['original_image'];
            }
        }

        $names = [];
        foreach ( array_unique( array_filter( $files, 'is_string' ) ) as $filename ) {
            if ( '' !== $filename ) {
                $names[] = preg_quote( $filename, '~' );
            }
        }
        return $names ? '(^|[^[:alnum:]_.-])(' . implode( '|', $names ) . ')([^[:alnum:]_.-]|$)' : '';
    }

    /** Post content and block widgets can use URLs, CSS classes or classic shortcodes. */
    public static function reference_pattern( $attachment_id, $file_url ) {
        $id = absint( $attachment_id );
        $patterns = [];
        if ( $id ) {
            $patterns[] = 'wp-image-' . $id . '([^0-9]|$)';
            $patterns[] = '\[(gallery|playlist)[^\]]*[[:space:]](ids|include)[[:space:]]*=[[:space:]]*["\']?([[:space:]]*[0-9]+[[:space:]]*,)*[[:space:]]*' . $id . '([^0-9]|$)';
        }
        $patterns[] = self::filename_pattern( $file_url, $id );
        return implode( '|', array_filter( $patterns ) );
    }

    public function detect( $attachment_id, $file_url ) {
        global $wpdb;

        $pattern = self::reference_pattern( $attachment_id, $file_url );
        $used_by = [];
        if ( $pattern ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $used_by = $wpdb->get_col( $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}
                 WHERE post_status IN ('publish','private','draft','future','pending')
                 AND post_content REGEXP %s LIMIT 100",
                $pattern
            ) );
        }

        return [
            'used' => ! empty( $used_by ),
            'used_by' => $used_by,
            'source' => 'post_content'
        ];
    }

    public function get_name() {
        return 'Post Content Detector';
    }

    public function is_available() {
        return true;
    }
}
