<?php
class ORPHANIX_DB {
    protected $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    public function table($name) {
        return $this->wpdb->prefix . 'orphanix_' . $name;
    }
}

