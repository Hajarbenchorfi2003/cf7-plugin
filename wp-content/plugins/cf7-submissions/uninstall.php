<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }

// Submissions are personal data: retain them unless an administrator explicitly opts into deletion.
if ( get_option( 'cf7s_delete_data_on_uninstall', false ) ) {
	global $wpdb;
	$table = $wpdb->prefix . 'cf7_submissions';
	$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // Table name is derived from the trusted WordPress prefix.
	delete_option( 'cf7s_schema_version' );
	delete_option( 'cf7s_delete_data_on_uninstall' );
}
