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
		echo self::generate_csv( $args['form_id'], $result['rows'] );
		exit;
	}

	/** Build CSV with the exact data columns used by the admin table. */
	public static function generate_csv( $form_id, array $rows ) {
		$output = fopen( 'php://temp', 'w+' );
		// UTF-8 BOM helps Excel detect accents and non-ASCII characters correctly.
		fwrite( $output, "\xEF\xBB\xBF" );
		$columns = CF7S_Admin::columns_for_form( $form_id );
		fputcsv( $output, array_map( static function ( $column ) { return $column['label']; }, $columns ), ',', '"', '' );
		foreach ( $rows as $row ) {
			$fields = CF7S_Repository::decode( $row->fields );
			$line = array();
			foreach ( $columns as $column ) {
				$line[] = self::csv_value( CF7S_Admin::column_value( $column, $row, $fields ) );
			}
			fputcsv( $output, $line, ',', '"', '' );
		}
		rewind( $output );
		$csv = stream_get_contents( $output );
		fclose( $output );
		return $csv;
	}

	private static function csv_value( $value ) { $value = (string) $value; return preg_match( '/^[\s]*[=+\-@]/u', $value ) ? "'" . $value : $value; }
}
