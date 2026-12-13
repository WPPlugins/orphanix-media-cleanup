<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ORPHANIX_Admin_Menu {
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
	}

	public function register_menu() {
		add_menu_page(
			__( 'Orphanix', 'orphanix-media-cleanup' ),
			__( 'Orphanix', 'orphanix-media-cleanup' ),
			'manage_options',
			'orphanix-dashboard',
			array( $this, 'render_dashboard' ),
			'dashicons-trash'
		);

		add_submenu_page( 'orphanix-dashboard', 'Dashboard', 'Dashboard', 'manage_options', 'orphanix-dashboard', array( $this, 'render_dashboard' ) );
		add_submenu_page( 'orphanix-dashboard', 'Media Scan', 'Media Scan', 'manage_options', 'orphanix-scan', array( $this, 'render_scan' ) );
		add_submenu_page( 'orphanix-dashboard', 'Broken Media Scan', 'Broken Media Scan', 'manage_options', 'orphanix-broken', array( $this, 'render_broken' ) );
		add_submenu_page( 'orphanix-dashboard', 'Live Site Scan', 'Live Site Scan', 'manage_options', 'orphanix-live', array( $this, 'render_live_scan' ) );
		add_submenu_page( 'orphanix-dashboard', 'Analytics', 'Analytics', 'manage_options', 'orphanix-analytics', array( $this, 'render_analytics' ) );
		add_submenu_page( 'orphanix-dashboard', 'Settings', 'Settings', 'manage_options', 'orphanix-settings', array( $this, 'render_settings' ) );
	}

	/**
	 * The status filter shares the bulk form. Only an explicit Apply may change data.
	 */
	public static function apply_bulk_action( $scan_type, $scan_id = 0 ) {
		if ( ! isset( $_POST['orphanix_apply'] ) || isset( $_POST['filter_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		check_admin_referer( 'orphanix_bulk_action', 'orphanix_bulk_nonce' );
		$action = isset( $_POST['orphanix_bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['orphanix_bulk_action'] ) ) : '';
		if ( ! in_array( $action, array( 'trash', 'restore', 'delete' ), true ) ) {
			return false;
		}
		if ( 'delete' === $action && empty( $_POST['orphanix_confirm_delete'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Please confirm permanent deletion.', 'orphanix-media-cleanup' ) . '</p></div>';
			return false;
		}
		if ( $scan_id ) {
			$ids = isset( $_POST['item_ids'] ) && is_array( $_POST['item_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['item_ids'] ) ) : array();
			$repo = new ORPHANIX_Scan_Items_Repository();
		} else {
			$ids = isset( $_POST['scan_ids'] ) && is_array( $_POST['scan_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['scan_ids'] ) ) : array();
			$repo = new ORPHANIX_Scan_Repository();
		}

		$errors = array();
		foreach ( array_unique( $ids ) as $id ) {
			$result = $repo->apply_action( $action, $id, $scan_id ?: $scan_type );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
			}
		}
		if ( $errors ) {
			echo '<div class="notice notice-error" role="alert"><p>' . esc_html( implode( ' ', array_unique( $errors ) ) ) . '</p></div>';
			return false;
		}
		return ! empty( $ids );
	}

	public function render_dashboard() {
		( new ORPHANIX_Dashboard() )->render();
	}

	public function render_scan() {
		( new ORPHANIX_Media_Scan() )->render();
	}

	public function render_broken() {
		( new ORPHANIX_Broken_Scan() )->render();
	}

	public function render_analytics() {
		( new ORPHANIX_Analytics() )->render();
	}

	public function render_settings() {
		( new ORPHANIX_Settings() )->render();
	}

	public function render_live_scan() {
		( new ORPHANIX_Live_Scan_Page() )->render();
	}
}
