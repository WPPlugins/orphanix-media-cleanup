<?php
/**
 * Theme File Detector (Deep Scan Only)
 * 
 * Scans active theme files for media references
 * Performance: Slow (filesystem scan)
 */

class ORPHANIX_Theme_File_Detector implements ORPHANIX_Usage_Detector {
    
    private $files;

    public function detect( $attachment_id, $file_url ) {
        $filename = wp_basename( (string) wp_parse_url( $file_url, PHP_URL_PATH ) );
        $found = false;
        if ( ! isset( $this->files ) ) {
            // Include the active child theme, parent, and block templates.
            $this->files = wp_get_theme()->get_files( [ 'php', 'css', 'js', 'html', 'json' ], -1, true );
        }
        foreach ( $this->files as $file ) {
            if ( '' === $filename || ! is_readable( $file ) || is_link( $file ) ) {
                continue;
            }
            if ( false !== strpos( (string) file_get_contents( $file ), $filename ) ) {
                $found = true;
                break;
            }
        }

        return [
            'used' => $found,
            'used_by' => [],
            'source' => 'theme_file'
        ];
    }

    public function get_name() {
        return 'Theme File Detector';
    }

    public function is_available() {
        return true;
    }
}
