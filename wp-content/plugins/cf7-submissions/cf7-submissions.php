<?php
/**
 * Plugin Name: CF7 Submissions
 * Description: Stores Contact Form 7 submissions in a dedicated, dynamic JSON-backed table.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Grande Charte
 * License: GPL-2.0-or-later
 * Text Domain: cf7-submissions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CF7S_VERSION', '1.0.0' );
define( 'CF7S_FILE', __FILE__ );
define( 'CF7S_DIR', plugin_dir_path( __FILE__ ) );
define( 'CF7S_URL', plugin_dir_url( __FILE__ ) );

require_once CF7S_DIR . 'includes/class-cf7s-database.php';
require_once CF7S_DIR . 'includes/class-cf7s-repository.php';
require_once CF7S_DIR . 'includes/class-cf7s-capture.php';
require_once CF7S_DIR . 'includes/class-cf7s-admin.php';
require_once CF7S_DIR . 'includes/class-cf7s-export.php';

register_activation_hook( __FILE__, array( 'CF7S_Database', 'install' ) );

add_action( 'plugins_loaded', static function () {
	CF7S_Database::maybe_upgrade();
	if ( ! class_exists( 'WPCF7_Submission' ) ) {
		add_action( 'admin_notices', static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html__( 'CF7 Submissions requires Contact Form 7 to be active.', 'cf7-submissions' ) );
			}
		} );
		return;
	}

	CF7S_Capture::init();
	CF7S_Admin::init();
	CF7S_Export::init();
} );
