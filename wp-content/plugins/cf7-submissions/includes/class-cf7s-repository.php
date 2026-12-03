<?php
/** Prepared database operations. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CF7S_Repository {
	public static function insert( $form_id, $form_title, array $fields, array $files, $status = 'pending' ) {
		global $wpdb;
		$payload = wp_json_encode( self::normalize( $fields ) );
		$file_payload = wp_json_encode( self::normalize( $files ) );
		if ( false === $payload || false === $file_payload ) { return false; }
		$result = $wpdb->insert(
			CF7S_Database::table_name(),
			array(
				'form_id' => absint( $form_id ),
				'form_title' => sanitize_text_field( $form_title ),
				'submitted_at' => current_time( 'mysql', true ),
				'status' => sanitize_key( $status ),
				'fields' => $payload,
				'files' => $file_payload,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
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

	public static function query( array $args = array(), $paginate = true ) {
		global $wpdb;
		$args = wp_parse_args( $args, array( 'search' => '', 'form_id' => 0, 'from' => '', 'to' => '', 'page' => 1, 'per_page' => 20 ) );
		$table = CF7S_Database::table_name();
		$where = array( '1=1' );
		$params = array();
		if ( $args['search'] !== '' ) {
			$needle = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
			$where[] = '(form_title LIKE %s OR fields LIKE %s OR files LIKE %s)';
			array_push( $params, $needle, $needle, $needle );
		}
		if ( absint( $args['form_id'] ) ) { $where[] = 'form_id = %d'; $params[] = absint( $args['form_id'] ); }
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

	public static function decode( $json ) {
		$data = json_decode( (string) $json, true );
		return is_array( $data ) ? $data : array();
	}
}
