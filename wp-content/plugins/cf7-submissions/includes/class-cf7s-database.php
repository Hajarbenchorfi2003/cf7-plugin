<?php
/** Database schema and upgrades. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CF7S_Database {
	const SCHEMA_VERSION = '1.2.0';

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'cf7_submissions';
	}

	public static function install() {
		global $wpdb;
		$previous_version = (string) get_option( 'cf7s_schema_version', '0' );
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table_name();
		$collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			form_title varchar(255) NOT NULL DEFAULT '',
			submitted_at datetime NOT NULL,
			status varchar(32) NOT NULL DEFAULT 'pending',
			utm_source varchar(512) NOT NULL DEFAULT 'direct',
			utm_medium varchar(512) NOT NULL DEFAULT 'direct',
			utm_campaign varchar(512) NOT NULL DEFAULT 'direct',
			utm_term varchar(512) NOT NULL DEFAULT 'direct',
			utm_content varchar(512) NOT NULL DEFAULT 'direct',
			fields longtext NOT NULL,
			files longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id),
			KEY submitted_at (submitted_at)
		) {$collate};";
		dbDelta( $sql );
		if ( version_compare( $previous_version, self::SCHEMA_VERSION, '<' ) ) {
			self::backfill_utm_from_json();
		}
		update_option( 'cf7s_schema_version', self::SCHEMA_VERSION, false );
	}

	/** Preserve UTM values already stored in JSON before the dedicated columns existed. */
	private static function backfill_utm_from_json() {
		global $wpdb;
		$table = self::table_name();
		$last_id = 0;
		$map = array(
			'utm_source' => 'utmsource',
			'utm_medium' => 'utmmedium',
			'utm_campaign' => 'utmcampaign',
			'utm_term' => 'utmterm',
			'utm_content' => 'utmcontent',
		);
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, fields FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 200", $last_id ) );
			foreach ( $rows as $row ) {
				$last_id = (int) $row->id;
				$fields = json_decode( (string) $row->fields, true );
				if ( ! is_array( $fields ) ) { continue; }
				$updates = array();
				foreach ( $fields as $key => $value ) {
					$normalized = strtolower( preg_replace( '/[^a-z0-9]/i', '', (string) $key ) );
					foreach ( $map as $column => $normalized_utm ) {
						if ( $normalized !== $normalized_utm ) { continue; }
						if ( is_array( $value ) ) { $value = implode( ', ', array_filter( array_map( 'strval', $value ), 'strlen' ) ); }
						$value = is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
						if ( '' !== $value ) { $updates[ $column ] = $value; }
					}
				}
				if ( $updates ) { $wpdb->update( $table, $updates, array( 'id' => $last_id ) ); }
			}
		} while ( count( $rows ) === 200 );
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
