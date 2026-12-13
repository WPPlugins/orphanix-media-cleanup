<?php
/**
 * Widget Detector
 * 
 * Detects media in WordPress widgets
 * Performance: Fast (option table scan)
 */

class ORPHANIX_Widget_Detector implements ORPHANIX_Usage_Detector {
    
    private $block_ids = [];

    public function detect( $attachment_id, $file_url ) {
        if ( ! $attachment_id ) {
            return [
                'used' => false,
                'used_by' => [],
                'source' => 'widget'
            ];
        }

        // Check media widgets
        $widgets = [
            get_option( 'widget_media_image', [] ),
            get_option( 'widget_media_gallery', [] ),
            get_option( 'widget_media_video', [] ),
            get_option( 'widget_media_audio', [] ),
        ];

        foreach ( $widgets as $widget_data ) {
            if ( ! is_array( $widget_data ) ) continue;
            
            foreach ( $widget_data as $instance ) {
                if ( ( isset( $instance['attachment_id'] ) && intval( $instance['attachment_id'] ) === intval( $attachment_id ) )
                    || ( isset( $instance['ids'] ) && in_array( (int) $attachment_id, wp_parse_id_list( $instance['ids'] ), true ) ) ) {
                    return [
                        'used' => true,
                        'used_by' => [],
                        'source' => 'widget'
                    ];
                }
            }
        }

        // Block widgets keep their serialized block markup in the options table.
        $pattern = '';
        foreach ( (array) get_option( 'widget_block', [] ) as $widget ) {
            if ( empty( $widget['content'] ) || ! is_string( $widget['content'] ) ) {
                continue;
            }
            $markup = $widget['content'];
            $key = md5( $markup );
            if ( ! isset( $this->block_ids[ $key ] ) ) {
                $this->block_ids[ $key ] = ORPHANIX_Gutenberg_Detector::media_ids( $markup );
            }
            if ( '' === $pattern ) {
                $pattern = ORPHANIX_Content_Detector::reference_pattern( $attachment_id, $file_url );
            }
            if ( isset( $this->block_ids[ $key ][ $attachment_id ] ) || preg_match( '~' . $pattern . '~i', $markup ) ) {
                return [ 'used' => true, 'used_by' => [], 'source' => 'widget' ];
            }
        }

        return [
            'used' => false,
            'used_by' => [],
            'source' => 'widget'
        ];
    }

    public function get_name() {
        return 'Widget Detector';
    }

    public function is_available() {
        return true;
    }
}
