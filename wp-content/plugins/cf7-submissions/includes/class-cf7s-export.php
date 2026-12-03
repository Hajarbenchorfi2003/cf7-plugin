<?php
/** CSV export endpoint. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CF7S_Export {
	public static function init() { add_action( 'admin_post_cf7s_export', array( __CLASS__, 'handle' ) ); }

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to export submissions.', 'cf7-submissions' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'cf7s_export' );
		$args = CF7S_Admin::request_args();
		$result = CF7S_Repository::query( $args, false );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=cf7-submissions-' . gmdate( 'Y-m-d' ) . '.csv' );
		$output = fopen( 'php://output', 'w' );
		// UTF-8 BOM helps Excel detect accents and non-ASCII characters correctly.
		fwrite( $output, "\xEF\xBB\xBF" );
		fputcsv( $output, array( 'ID', 'Date (UTC)', 'Formulaire', 'Status', 'Submission Data' ), ',', '"', '' );
		foreach ( $result['rows'] as $row ) {
			$fields = CF7S_Repository::decode( $row->fields );
			$parts = array();
			foreach ( $fields as $key => $value ) {
				$parts[] = self::display_value( $key ) . ': ' . self::display_value( $value );
			}
			$submission_data = self::csv_value( implode( ' ; ', $parts ) );
			fputcsv( $output, array( (int) $row->id, $row->submitted_at, self::csv_value( $row->form_title ), self::csv_value( $row->status ), $submission_data ), ',', '"', '' );
		}
		fclose( $output );
		exit;
	}

	private static function display_value( $value ) {
		if ( is_array( $value ) ) {
			$items = array();
			foreach ( $value as $key => $item ) {
				$items[] = is_int( $key ) ? self::display_value( $item ) : self::display_value( $key ) . ': ' . self::display_value( $item );
			}
			return implode( ', ', $items );
		}
		if ( is_bool( $value ) ) { return $value ? '1' : '0'; }
		return is_scalar( $value ) || null === $value ? (string) $value : '';
	}

	private static function csv_value( $value ) { $value = (string) $value; return preg_match( '/^[\s]*[=+\-@]/u', $value ) ? "'" . $value : $value; }
}
