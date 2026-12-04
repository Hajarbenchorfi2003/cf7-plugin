<?php
/** Prepared database operations. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CF7S_Repository {
	public static function insert( $form_id, $form_title, array $fields, array $files, $status = 'pending' ) {
		global $wpdb;
		$fields = self::normalize( $fields );
		$utm = self::extract_utm( $fields );
		foreach ( array_keys( $fields ) as $key ) {
			if ( self::is_utm_field( $key ) ) { unset( $fields[ $key ] ); }
		}
		$fields = array_merge( $fields, $utm );
		$payload = wp_json_encode( $fields );
		$file_payload = wp_json_encode( self::normalize( $files ) );
		if ( false === $payload || false === $file_payload ) { return false; }
		$result = $wpdb->insert(
			CF7S_Database::table_name(),
			array(
				'form_id' => absint( $form_id ),
				'form_title' => sanitize_text_field( $form_title ),
				'submitted_at' => current_time( 'mysql', true ),
				'status' => sanitize_key( $status ),
				'utm_source' => $utm['utm_source'],
				'utm_medium' => $utm['utm_medium'],
				'utm_campaign' => $utm['utm_campaign'],
				'utm_term' => $utm['utm_term'],
				'utm_content' => $utm['utm_content'],
				'fields' => $payload,
				'files' => $file_payload,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return false === $result ? false : (int) $wpdb->insert_id;
	}

	public static function update_status( $id, $status ) {
		global $wpdb;
		return $wpdb->update(
			CF7S_Database::table_name(),
			array( 'status' => sanitize_key( $status ) ),
			array( 'id' => absint( $id ) ),
			array( '%s' ),
			array( '%d' )
		);
	}

	private static function normalize( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ sanitize_text_field( (string) $key ) ] = self::normalize( $item );
			}
			return $out;
		}
		if ( is_scalar( $value ) || null === $value ) {
			return is_string( $value ) ? sanitize_textarea_field( $value ) : $value;
		}
		return '';
	}

	public static function is_utm_field( $key ) {
		return in_array( strtolower( preg_replace( '/[^a-z0-9]/i', '', (string) $key ) ), array( 'utmsource', 'utmmedium', 'utmcampaign', 'utmterm', 'utmcontent' ), true );
	}

	private static function extract_utm( array $fields ) {
		$values = array_fill_keys( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ), 'direct' );
		foreach ( $fields as $key => $value ) {
			$normalized_key = strtolower( preg_replace( '/[^a-z0-9]/i', '', (string) $key ) );
			foreach ( array_keys( $values ) as $utm_key ) {
				if ( $normalized_key !== str_replace( '_', '', $utm_key ) ) { continue; }
				if ( is_array( $value ) ) { $value = implode( ', ', array_filter( array_map( 'strval', $value ), 'strlen' ) ); }
				$value = is_scalar( $value ) ? trim( sanitize_textarea_field( (string) $value ) ) : '';
				if ( '' !== $value ) { $values[ $utm_key ] = $value; }
			}
		}
		return $values;
	}

	public static function query( array $args = array(), $paginate = true ) {
		global $wpdb;
		$args = wp_parse_args( $args, array( 'search' => '', 'form_id' => 0, 'status' => '', 'from' => '', 'to' => '', 'page' => 1, 'per_page' => 20 ) );
		$table = CF7S_Database::table_name();
		$where = array( '1=1' );
		$params = array();
		if ( $args['search'] !== '' ) {
			$needle = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
			$where[] = '(form_title LIKE %s OR fields LIKE %s OR files LIKE %s)';
			array_push( $params, $needle, $needle, $needle );
		}
		if ( absint( $args['form_id'] ) ) { $where[] = 'form_id = %d'; $params[] = absint( $args['form_id'] ); }
		if ( '' !== $args['status'] ) { $where[] = 'status = %s'; $params[] = sanitize_key( $args['status'] ); }
		foreach ( array( 'from' => '>=' , 'to' => '<=' ) as $key => $operator ) {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args[ $key ] ) ) { $where[] = "submitted_at {$operator} %s"; $params[] = 'from' === $key ? $args[ $key ] . ' 00:00:00' : $args[ $key ] . ' 23:59:59'; }
		}
		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$sql_where}";
		$total = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, $params ) : $count_sql );
		$sql = "SELECT * FROM {$table} WHERE {$sql_where} ORDER BY submitted_at DESC, id DESC";
		if ( $paginate ) {
			$per_page = min( 100, max( 1, absint( $args['per_page'] ) ) );
			$offset = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;
			$sql .= $wpdb->prepare( ' LIMIT %d OFFSET %d', $per_page, $offset );
		}
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql );
		return array( 'rows' => $rows, 'total' => $total );
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CF7S_Database::table_name() . ' WHERE id = %d', absint( $id ) ) );
	}

	public static function delete( $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
		if ( ! $ids ) { return 0; }
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . CF7S_Database::table_name() . " WHERE id IN ({$placeholders})", $ids ) );
	}

	public static function forms() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT form_id, MAX(form_title) AS form_title FROM ' . CF7S_Database::table_name() . ' GROUP BY form_id ORDER BY form_title ASC' );
	}

	/** Field keys in current form order, followed by keys retained in older submissions. */
	public static function field_names_for_form( $form_id ) {
		global $wpdb;
		$form_id = absint( $form_id );
		$names = array();
		if ( class_exists( 'WPCF7_ContactForm' ) ) {
			$form = WPCF7_ContactForm::get_instance( $form_id );
			if ( $form ) {
				foreach ( $form->scan_form_tags() as $tag ) {
					if ( ! empty( $tag->name ) && ! in_array( $tag->name, $names, true ) ) { $names[] = $tag->name; }
				}
			}
		}
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT fields FROM ' . CF7S_Database::table_name() . ' WHERE form_id = %d ORDER BY id ASC', $form_id ) );
		foreach ( $rows as $json ) {
			foreach ( array_keys( self::decode( $json ) ) as $name ) {
				if ( ! in_array( $name, $names, true ) ) { $names[] = $name; }
			}
		}
		return $names;
	}

	/** Returns labels associated with CF7 field tags in the form template. */
	public static function field_labels_for_form( $form_id ) {
		$labels = array();
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) { return $labels; }
		$form = WPCF7_ContactForm::get_instance( absint( $form_id ) );
		if ( ! $form ) { return $labels; }

		$tags_by_id = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			if ( empty( $tag->name ) ) { continue; }
			$id = $tag->get_option( 'id', 'id', true );
			if ( $id ) { $tags_by_id[ $id ] = $tag->name; }
		}

		$template = (string) $form->prop( 'form' );
		if ( preg_match_all( '/<label\b([^>]*)>(.*?)<\/label\s*>/is', $template, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$attributes = $match[1];
				$contents = $match[2];
				$label = self::clean_form_label( $contents );
				if ( '' === $label ) { continue; }

				if ( preg_match_all( '/\[\s*[a-z][a-z0-9_-]*\*?\s+([^\s\]]+)/i', $contents, $tag_matches ) ) {
					foreach ( $tag_matches[1] as $field_name ) {
						$field_name = str_replace( '.', '_', $field_name );
						if ( ! isset( $labels[ $field_name ] ) ) { $labels[ $field_name ] = $label; }
					}
				}

				if ( preg_match( '/\bfor\s*=\s*(["\'])(.*?)\1/i', $attributes, $for_match ) && isset( $tags_by_id[ $for_match[2] ] ) ) {
					$field_name = $tags_by_id[ $for_match[2] ];
					if ( ! isset( $labels[ $field_name ] ) ) { $labels[ $field_name ] = $label; }
				}
			}
		}

		return $labels;
	}

	/** Metadata used only for rendering readable table and CSV headers. */
	public static function field_metadata_for_form( $form_id ) {
		$metadata = array();
		if ( class_exists( 'WPCF7_ContactForm' ) ) {
			$form = WPCF7_ContactForm::get_instance( absint( $form_id ) );
			if ( $form ) {
				$labels = self::field_labels_for_form( $form_id );
				foreach ( $form->scan_form_tags() as $tag ) {
					if ( empty( $tag->name ) ) { continue; }
					$metadata[ $tag->name ] = array(
						'type' => (string) $tag->basetype,
						'label' => isset( $labels[ $tag->name ] ) ? $labels[ $tag->name ] : '',
						'placeholder' => self::first_option_value( $tag, 'placeholder' ),
						'aria_label' => self::first_option_value( $tag, 'aria-label' ),
						'description' => self::first_option_value( $tag, 'title' ),
					);
				}
			}
		}

		foreach ( self::field_names_for_form( $form_id ) as $name ) {
			if ( isset( $metadata[ $name ] ) ) { continue; }
			$type = '';
			if ( preg_match( '/^(text|textarea|email|tel|phone|select|radio|checkbox|file|date|url|number|acceptance|quiz|hidden)(?:[-_.]\d+)?$/i', (string) $name, $matches ) ) {
				$type = strtolower( $matches[1] );
			}
			$metadata[ $name ] = array( 'type' => $type, 'label' => '', 'placeholder' => '', 'aria_label' => '', 'description' => '' );
		}
		return $metadata;
	}

	private static function first_option_value( $tag, $option_name ) {
		$value = $tag->get_option( $option_name, '', true );
		return is_string( $value ) ? trim( $value ) : '';
	}

	private static function clean_form_label( $label ) {
		$label = preg_replace( '/\[[^\]]*\]/', ' ', (string) $label );
		$label = preg_replace( '/%\d+\$s/', ' ', $label );
		$label = html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' );
		$label = preg_replace( '/[\s\x{00a0}]+/u', ' ', $label );
		return trim( $label );
	}

	public static function decode( $json ) {
		$data = json_decode( (string) $json, true );
		return is_array( $data ) ? $data : array();
	}
}
