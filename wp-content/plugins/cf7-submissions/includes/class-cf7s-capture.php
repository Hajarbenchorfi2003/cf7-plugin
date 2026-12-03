<?php
/** Captures validated CF7 submissions before mail delivery. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CF7S_Capture {
	private static $last_submission_id = 0;
	public static function init() {
		add_action( 'wpcf7_before_send_mail', array( __CLASS__, 'capture' ), 5, 3 );
		add_action( 'wpcf7_submit', array( __CLASS__, 'set_final_status' ), 99, 2 );
	}

	public static function capture( $contact_form, &$abort, $submission ) {
		if ( ! $submission instanceof WPCF7_Submission || $submission->get_meta( 'do_not_store' ) ) { return; }
		$files = method_exists( $submission, 'uploaded_files' ) ? $submission->uploaded_files() : array();
		$names = array();
		foreach ( (array) $files as $field => $paths ) {
			$names[ sanitize_text_field( (string) $field ) ] = array_map( 'basename', array_map( 'strval', (array) $paths ) );
		}
		$fields = (array) $submission->get_posted_data();
		// Include any declared user field missing from CF7's normalized data (for example
		// a name beginning with an underscore), but never copy CF7's internal POST keys.
		foreach ( $contact_form->scan_form_tags() as $tag ) {
			if ( empty( $tag->name ) || 0 === strpos( $tag->name, '_wpcf7_' ) ) { continue; }
			if ( array_key_exists( $tag->name, $fields ) ) { continue; }
			$raw = isset( $_POST[ $tag->name ] ) ? wp_unslash( $_POST[ $tag->name ] ) : '';
			$fields[ $tag->name ] = $raw;
		}
		foreach ( $names as $field => $file_names ) { $fields[ $field ] = $file_names; }
		self::$last_submission_id = CF7S_Repository::insert( $contact_form->id(), $contact_form->title(), $fields, $names, 'pending' );
	}

	public static function set_final_status( $contact_form, $result ) {
		if ( self::$last_submission_id && isset( $result['status'] ) ) {
			CF7S_Repository::update_status( self::$last_submission_id, $result['status'] );
			self::$last_submission_id = 0;
		}
	}
}
