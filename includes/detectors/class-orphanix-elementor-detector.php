<?php
/**
 * Media references in Elementor documents, page settings and global styles.
 */
class ORPHANIX_Elementor_Detector implements ORPHANIX_Usage_Detector {

    public function detect( $attachment_id, $file_url ) {
        global $wpdb;

        $id = absint( $attachment_id );
        $used_by = [];
        if ( $id && $this->is_available() ) {
            $files = ORPHANIX_Content_Detector::filename_pattern( $file_url, $id );
            // Narrow the candidates before decoding large documents. IDs may be
            // JSON numbers or strings, or stored inside a PHP settings array.
            $ids = '"(id|value)"[[:space:]]*:[[:space:]]*"?' . $id . '"?[[:space:]]*[,}]'
                . '|[;{](i:' . $id . ';|s:[0-9]+:"' . $id . '";)';
            $last = 0;
            do {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scan current builder data in bounded batches.
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT m.meta_id, m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m
                     INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
                     WHERE m.meta_id > %d AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash','auto-draft')
                     AND m.meta_key IN ('_elementor_data','_elementor_page_settings','_elementor_global_classes','_elementor_global_class_data')
                     AND (m.meta_value REGEXP %s OR (%s <> '' AND m.meta_value REGEXP %s))
                     ORDER BY m.meta_id LIMIT 25",
                    $last, $ids, $files, $files
                ) );

                foreach ( $rows as $row ) {
                    $last = (int) $row->meta_id;
                    // Let WordPress read serialized settings. Normal document data is JSON.
                    $data = is_serialized( $row->meta_value )
                        ? get_post_meta( $row->post_id, $row->meta_key, true )
                        : $row->meta_value;
                    if ( is_string( $data ) ) {
                        $data = json_decode( $data, true );
                    }
                    if ( is_array( $data ) && $this->references_media( $data, $id, $files ) ) {
                        $used_by[ $row->post_id ] = (int) $row->post_id;
                    }
                }
            } while ( count( $rows ) === 25 );
        }

        return [
            'used' => ! empty( $used_by ),
            'used_by' => array_values( $used_by ),
            'source' => 'elementor',
        ];
    }

    private function references_media( array $data, $id, $files ) {
        // V4 stores media IDs in typed properties. A generic numeric value can be a size or opacity.
        if ( in_array( $data['$$type'] ?? '', [ 'image-attachment-id', 'video-attachment-id' ], true )
            && in_array( $data['value'] ?? null, [ $id, (string) $id ], true ) ) {
            return true;
        }

        // A widget's own ID identifies a layout element, not its media control.
        if ( ! isset( $data['elType'] ) && ! isset( $data['widgetType'] ) && ! isset( $data['elements'] )
            && in_array( $data['id'] ?? null, [ $id, (string) $id ], true ) ) {
            return true;
        }

        foreach ( $data as $value ) {
            if ( is_string( $value ) && '' !== $files && preg_match( '~' . $files . '~i', $value ) ) {
                return true;
            }
            if ( is_array( $value ) && $this->references_media( $value, $id, $files ) ) {
                return true;
            }
        }
        return false;
    }

    public function get_name() {
        return 'Elementor Detector';
    }

    public function is_available() {
        return defined( 'ELEMENTOR_VERSION' );
    }
}
