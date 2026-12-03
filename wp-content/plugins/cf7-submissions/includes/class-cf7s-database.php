<?php
/** Database schema and upgrades. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CF7S_Database {
	const SCHEMA_VERSION = '1.1.0';

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'cf7_submissions';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table_name();
		$collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			form_title varchar(255) NOT NULL DEFAULT '',
			submitted_at datetime NOT NULL,
			status varchar(32) NOT NULL DEFAULT 'pending',
			fields longtext NOT NULL,
			files longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id),
			KEY submitted_at (submitted_at)
		) {$collate};";
		dbDelta( $sql );
		update_option( 'cf7s_schema_version', self::SCHEMA_VERSION, false );
	}

	/** Upgrade or repair the table if the plugin files were replaced while active. */
	public static function maybe_upgrade() {
		global $wpdb;
		$table = self::table_name();
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $exists !== $table || version_compare( (string) get_option( 'cf7s_schema_version', '0' ), self::SCHEMA_VERSION, '<' ) ) {
			self::install();
		}
	}
}
