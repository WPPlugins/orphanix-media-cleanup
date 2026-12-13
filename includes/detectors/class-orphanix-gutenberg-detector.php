<?php
/**
 * Verify candidate references against parsed block attributes without rendering blocks.
 */
class ORPHANIX_Gutenberg_Detector implements ORPHANIX_Usage_Detector {
    public function detect( $attachment_id, $file_url ) {
        global $wpdb;

        $id = absint( $attachment_id );
        $used_by = [];
        if ( $id ) {
            // Restrict the database search to candidates. An id can also refer to a term, post or menu.
            $single = '"(id|mediaId|backgroundImageId)"[[:space:]]*:[[:space:]]*"?' . $id . '"?[[:space:]]*[,}]';
            $gallery = '"ids"[[:space:]]*:[[:space:]]*\[([[:space:]]*"?[0-9]+"?[[:space:]]*,)*[[:space:]]*"?' . $id . '"?[[:space:]]*(,|\])';
            $pattern = '<!--[[:space:]]+wp:[^>]*(' . $single . '|' . $gallery . ')';
            $last_id = 0;
            do {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current block content in bounded batches.
                $posts = $wpdb->get_results( $wpdb->prepare(
                    "SELECT ID, post_content FROM {$wpdb->posts}
                     WHERE ID > %d AND post_status IN ('publish','private','draft','future','pending')
                     AND post_content REGEXP %s ORDER BY ID LIMIT 50",
                    $last_id,
                    $pattern
                ) );
                foreach ( $posts as $post ) {
                    $last_id = (int) $post->ID;
                    if ( isset( self::media_ids( $post->post_content )[ $id ] ) ) {
                        $used_by[] = $last_id;
                    }
                }
            } while ( count( $posts ) === 50 );
        }

        return [
            'used' => ! empty( $used_by ),
            'used_by' => $used_by,
            'source' => 'gutenberg',
        ];
    }

    /** Collect the same attachment IDs in post content, nested blocks and sidebar widgets. */
    public static function media_ids( $content ) {
        $ids = [];
        $blocks = parse_blocks( $content );
        while ( $blocks ) {
            $block = array_pop( $blocks );
            $name = $block['blockName'] ?? '';
            $attrs = $block['attrs'] ?? [];
            $values = [
                $attrs['mediaId'] ?? null,
                $attrs['backgroundImageId'] ?? null,
                $attrs['style']['background']['backgroundImage']['id'] ?? null,
            ];
            $attachment_link = in_array( $name, [ 'core/navigation-link', 'core/navigation-submenu' ], true )
                && 'attachment' === ( $attrs['type'] ?? '' );
            if ( $attachment_link || in_array( $name, [ 'core/image', 'core/cover', 'core/audio', 'core/video', 'core/file', 'core/playlist-track' ], true ) ) {
                $values[] = $attrs['id'] ?? null;
            }
            if ( 'core/gallery' === $name ) {
                $values = array_merge( $values, (array) ( $attrs['ids'] ?? [] ) );
                foreach ( (array) ( $attrs['images'] ?? [] ) as $image ) {
                    $values[] = $image['id'] ?? null;
                }
            }
            foreach ( $values as $value ) {
                if ( ( is_int( $value ) || is_string( $value ) ) && preg_match( '/^[1-9][0-9]*$/D', (string) $value ) ) {
                    $ids[ (int) $value ] = true;
                }
            }
            foreach ( $block['innerBlocks'] ?? [] as $inner ) {
                $blocks[] = $inner;
            }
        }
        return $ids;
    }

    public function get_name() {
        return 'Gutenberg Blocks Detector';
    }

    public function is_available() {
        return function_exists( 'parse_blocks' );
    }
}
