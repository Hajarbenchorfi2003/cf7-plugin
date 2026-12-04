<?php
/** Administration list, details and deletion. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class CF7S_Admin {
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_cf7s_delete', array( __CLASS__, 'delete' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	public static function register_settings() {
		register_setting( 'cf7s_settings', 'cf7s_delete_data_on_uninstall', array( 'type' => 'boolean', 'sanitize_callback' => static function ( $value ) { return (bool) $value; }, 'default' => false ) );
	}

	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to manage settings.', 'cf7-submissions' ), '', array( 'response' => 403 ) ); }
		?>
		<div class="wrap cf7s-wrap"><h1><?php esc_html_e( 'CF7 Submissions Settings', 'cf7-submissions' ); ?></h1>
		<form action="options.php" method="post"><?php settings_fields( 'cf7s_settings' ); ?>
		<p><label><input type="checkbox" name="cf7s_delete_data_on_uninstall" value="1" <?php checked( get_option( 'cf7s_delete_data_on_uninstall', false ) ); ?> /> <?php esc_html_e( 'Delete all stored submissions when this plugin is uninstalled.', 'cf7-submissions' ); ?></label></p>
		<?php submit_button(); ?></form></div><?php
	}

	public static function menu() {
		add_menu_page( __( 'CF7 Submissions', 'cf7-submissions' ), __( 'CF7 Submissions', 'cf7-submissions' ), 'manage_options', 'cf7-submissions', array( __CLASS__, 'render' ), 'dashicons-feedback', 26 );
		add_submenu_page( 'cf7-submissions', __( 'Settings', 'cf7-submissions' ), __( 'Settings', 'cf7-submissions' ), 'manage_options', 'cf7-submissions-settings', array( __CLASS__, 'render_settings' ) );
	}
	public static function assets( $hook ) { if ( 'toplevel_page_cf7-submissions' !== $hook ) { return; } wp_enqueue_style( 'cf7s-admin', CF7S_URL . 'assets/css/admin.css', array(), CF7S_VERSION ); wp_enqueue_script( 'cf7s-admin', CF7S_URL . 'assets/js/admin.js', array(), CF7S_VERSION, true ); }
	public static function request_args() {
		return array(
			// Filters are URL parameters; ignore POST data and cookies so the admin
			// list and the admin-post CSV endpoint always read the same inputs.
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'form_id' => isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0,
			'status' => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'from' => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
			'to' => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
			'page' => isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1,
			'per_page' => 20,
		);
	}

	public static function delete() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to delete submissions.', 'cf7-submissions' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'cf7s_delete' );
		CF7S_Repository::delete( isset( $_POST['submission_ids'] ) ? wp_unslash( $_POST['submission_ids'] ) : array() );
		wp_safe_redirect( admin_url( 'admin.php?page=cf7-submissions&deleted=1' ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to view submissions.', 'cf7-submissions' ), '', array( 'response' => 403 ) ); }
		$args = self::request_args();
		$detail = isset( $_GET['view'] ) ? CF7S_Repository::get( absint( $_GET['view'] ) ) : null;
		if ( $detail ) { self::render_detail( $detail ); return; }
		$result = CF7S_Repository::query( $args );
		$pages = max( 1, (int) ceil( $result['total'] / $args['per_page'] ) );
		$all_columns = self::columns_for_form( $args['form_id'], 'source' );
		$columns = self::limit_table_columns( $all_columns, 15 );
		$field_column_count = count( array_filter( $all_columns, static function ( $column ) { return 'field' === $column['source']; } ) );
		$export_url = wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'cf7s_export' ), self::filter_query_args( $args ) ), admin_url( 'admin-post.php' ) ), 'cf7s_export' );
		?>
		<div class="wrap cf7s-wrap"><h1><?php esc_html_e( 'CF7 Submissions', 'cf7-submissions' ); ?></h1>
		<form method="get" class="cf7s-filters"><input type="hidden" name="page" value="cf7-submissions" />
		<label><?php esc_html_e( 'Search', 'cf7-submissions' ); ?> <input type="search" name="s" value="<?php echo esc_attr( $args['search'] ); ?>" /></label>
		<label><?php esc_html_e( 'Form', 'cf7-submissions' ); ?> <select name="form_id"><option value="0"><?php esc_html_e( 'All forms', 'cf7-submissions' ); ?></option><?php foreach ( CF7S_Repository::forms() as $form ) : ?><option value="<?php echo esc_attr( $form->form_id ); ?>" <?php selected( $args['form_id'], $form->form_id ); ?>><?php echo esc_html( $form->form_title . ' (#' . $form->form_id . ')' ); ?></option><?php endforeach; ?></select></label>
		<label><?php esc_html_e( 'Status', 'cf7-submissions' ); ?> <select name="status"><option value=""><?php esc_html_e( 'All statuses', 'cf7-submissions' ); ?></option><?php foreach ( self::status_options() as $status => $label ) : ?><option value="<?php echo esc_attr( $status ); ?>" <?php selected( $args['status'], $status ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
		<label><?php esc_html_e( 'From', 'cf7-submissions' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $args['from'] ); ?>" /></label>
		<label><?php esc_html_e( 'To', 'cf7-submissions' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $args['to'] ); ?>" /></label>
		<button class="button"><?php esc_html_e( 'Filter', 'cf7-submissions' ); ?></button> <a class="button" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Export filtered CSV', 'cf7-submissions' ); ?></a>
		</form>
		<?php if ( $field_column_count > 12 ) : ?><p class="description cf7s-columns-note"><?php esc_html_e( 'Some field columns may be hidden to keep the table readable. All fields remain available in View details.', 'cf7-submissions' ); ?></p><?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="cf7s_delete" /><?php wp_nonce_field( 'cf7s_delete' ); ?>
		<div class="cf7s-table-scroll"><table class="widefat fixed striped cf7s-table"><thead><tr><td class="check-column cf7s-select-column"><input type="checkbox" class="cf7s-select-all" /></td><?php foreach ( $columns as $column ) : $field_class = 'field' === $column['source'] ? 'cf7s-field-column' : 'cf7s-fixed-column'; ?><th class="<?php echo esc_attr( $field_class ); ?>"<?php if ( 'field' === $column['source'] ) : ?> data-field-index="<?php echo esc_attr( $column['field_index'] ); ?>" title="<?php echo esc_attr( $column['label'] ); ?>"<?php endif; ?>><?php if ( 'field' === $column['source'] ) : ?><span><?php echo esc_html( $column['label'] ); ?></span><?php else : ?><?php echo esc_html( $column['label'] ); ?><?php endif; ?></th><?php endforeach; ?><th class="cf7s-actions-column"><?php esc_html_e( 'Actions', 'cf7-submissions' ); ?></th></tr></thead><tbody>
		<?php if ( ! $result['rows'] ) : ?><tr><td colspan="<?php echo esc_attr( count( $columns ) + 2 ); ?>"><?php esc_html_e( 'No submissions found.', 'cf7-submissions' ); ?></td></tr><?php endif; ?>
		<?php foreach ( $result['rows'] as $row ) : $fields = CF7S_Repository::decode( $row->fields ); ?>
		<tr><th class="check-column cf7s-select-column"><input type="checkbox" name="submission_ids[]" value="<?php echo esc_attr( $row->id ); ?>" /></th><?php foreach ( $columns as $column ) : $field_class = 'field' === $column['source'] ? 'cf7s-field-column' : 'cf7s-fixed-column'; ?><td class="<?php echo esc_attr( $field_class ); ?>"<?php if ( 'field' === $column['source'] ) : ?> data-field-index="<?php echo esc_attr( $column['field_index'] ); ?>"<?php endif; ?>><?php echo esc_html( self::column_value( $column, $row, $fields ) ); ?></td><?php endforeach; ?><td class="cf7s-actions-column"><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'cf7-submissions', 'view' => $row->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'View details', 'cf7-submissions' ); ?></a></td></tr>
		<?php endforeach; ?></tbody></table></div><p><button type="submit" class="button button-secondary" data-confirm="<?php echo esc_attr__( 'Delete selected submissions?', 'cf7-submissions' ); ?>"><?php esc_html_e( 'Delete selected', 'cf7-submissions' ); ?></button></p></form>
		<?php if ( $pages > 1 ) : ?><div class="tablenav"><div class="tablenav-pages"><?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( array_merge( array( 'page' => 'cf7-submissions', 'paged' => '%#%' ), self::filter_query_args( $args ) ), admin_url( 'admin.php' ) ), 'format' => '', 'current' => max( 1, $args['page'] ), 'total' => $pages ) ) ); ?></div></div><?php endif; ?>
		</div><?php
	}

	private static function render_detail( $row ) {
		$fields = CF7S_Repository::decode( $row->fields ); $files = CF7S_Repository::decode( $row->files );
		$field_labels = array();
		foreach ( self::columns_for_form( $row->form_id, false ) as $column ) {
			if ( 'field' === $column['source'] ) { $field_labels[ $column['key'] ] = $column['label']; }
		}
		?>
		<div class="wrap cf7s-wrap"><h1><?php esc_html_e( 'Submission details', 'cf7-submissions' ); ?></h1><p><strong><?php esc_html_e( 'Form:', 'cf7-submissions' ); ?></strong> <?php echo esc_html( $row->form_title . ' (#' . $row->form_id . ')' ); ?> &nbsp; <strong><?php esc_html_e( 'Date (UTC):', 'cf7-submissions' ); ?></strong> <?php echo esc_html( $row->submitted_at ); ?> &nbsp; <strong><?php esc_html_e( 'Status:', 'cf7-submissions' ); ?></strong> <code><?php echo esc_html( self::status_label( $row->status ) ); ?></code></p>
		<h2><?php esc_html_e( 'UTM information', 'cf7-submissions' ); ?></h2><table class="widefat striped cf7s-details"><thead><tr><th><?php esc_html_e( 'Field', 'cf7-submissions' ); ?></th><th><?php esc_html_e( 'Value', 'cf7-submissions' ); ?></th></tr></thead><tbody>
		<?php foreach ( self::utm_labels() as $key => $label ) : ?><tr><th><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( isset( $row->{ $key } ) && '' !== $row->{ $key } ? $row->{ $key } : 'direct' ); ?></td></tr><?php endforeach; ?>
		</tbody></table><h2><?php esc_html_e( 'Submitted fields', 'cf7-submissions' ); ?></h2><table class="widefat striped cf7s-details"><thead><tr><th><?php esc_html_e( 'Field', 'cf7-submissions' ); ?></th><th><?php esc_html_e( 'Value', 'cf7-submissions' ); ?></th></tr></thead><tbody>
		<?php foreach ( $fields as $key => $value ) : if ( CF7S_Repository::is_utm_field( $key ) ) { continue; } ?><tr><th><?php echo esc_html( isset( $field_labels[ $key ] ) ? $field_labels[ $key ] : self::field_label( $key, array() ) ); ?></th><td><?php echo nl2br( esc_html( self::display_value( $value ) ) ); ?></td></tr><?php endforeach; ?>
		</tbody></table><?php if ( $files ) : ?><h2><?php esc_html_e( 'Uploaded file names', 'cf7-submissions' ); ?></h2><pre><?php echo esc_html( wp_json_encode( $files, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></pre><?php endif; ?><p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=cf7-submissions' ) ); ?>"><?php esc_html_e( 'Back to submissions', 'cf7-submissions' ); ?></a></p></div><?php
	}

	private static function field_values( array $fields ) {
		$values = array();
		foreach ( $fields as $value ) {
			foreach ( self::flatten_values( $value ) as $item ) {
				$item = trim( $item );
				if ( '' !== $item ) { $values[] = $item; }
			}
		}
		return $values;
	}

	/** Shared table/export column definition for general and selected-form views. */
	public static function columns_for_form( $form_id, $include_utm = true ) {
		$columns = array(
			array( 'key' => 'id', 'label' => __( 'ID', 'cf7-submissions' ), 'source' => 'meta' ),
			array( 'key' => 'submitted_at', 'label' => __( 'Date (UTC)', 'cf7-submissions' ), 'source' => 'meta' ),
		);
		if ( ! absint( $form_id ) ) {
			$columns[] = array( 'key' => 'form_title', 'label' => __( 'Formulaire', 'cf7-submissions' ), 'source' => 'meta' );
		}
		$columns[] = array( 'key' => 'status', 'label' => __( 'Status', 'cf7-submissions' ), 'source' => 'status' );
		if ( 'source' === $include_utm ) {
			$columns[] = array( 'key' => 'utm_source', 'label' => __( 'UTM Source', 'cf7-submissions' ), 'source' => 'utm' );
		} elseif ( $include_utm ) {
			foreach ( self::utm_labels() as $key => $label ) {
				$columns[] = array( 'key' => $key, 'label' => $label, 'source' => 'utm' );
			}
		}
		if ( absint( $form_id ) ) {
			$field_metadata = CF7S_Repository::field_metadata_for_form( $form_id );
			$field_names = array();
			$base_labels = array();
			foreach ( $field_metadata as $field_name => $metadata ) {
				if ( ! CF7S_Repository::is_utm_field( $field_name ) ) {
					$field_names[] = $field_name;
					$base_labels[ $field_name ] = self::field_label( $field_name, $metadata );
				}
			}
			$label_counts = array_count_values( array_map( 'strtolower', array_values( $base_labels ) ) );
			$label_positions = array();
			$field_index = 0;
			foreach ( $field_names as $field_name ) {
				$label = $base_labels[ $field_name ];
				$normalized_label = strtolower( $label );
				if ( $label_counts[ $normalized_label ] > 1 ) {
					$label_positions[ $normalized_label ] = isset( $label_positions[ $normalized_label ] ) ? $label_positions[ $normalized_label ] + 1 : 1;
					$label .= ' ' . $label_positions[ $normalized_label ];
				}
				$columns[] = array( 'key' => $field_name, 'label' => $label, 'source' => 'field', 'field_index' => $field_index++ );
			}
		} else {
			$columns[] = array( 'key' => 'submission_data', 'label' => __( 'Submission Data', 'cf7-submissions' ), 'source' => 'summary' );
		}
		return $columns;
	}

	private static function limit_table_columns( array $columns, $max_fields ) {
		$visible_fields = 0;
		$limited = array();
		foreach ( $columns as $column ) {
			if ( 'field' === $column['source'] && $visible_fields >= absint( $max_fields ) ) { continue; }
			if ( 'field' === $column['source'] ) { $visible_fields++; }
			$limited[] = $column;
		}
		return $limited;
	}

	private static function field_label( $field_name, array $metadata ) {
		foreach ( array( 'label', 'placeholder', 'aria_label', 'description' ) as $source ) {
			if ( ! empty( $metadata[ $source ] ) ) {
				$label = self::normalize_label( $metadata[ $source ] );
				if ( '' !== $label ) { return $label; }
			}
		}
		$label = self::normalize_label( $field_name, true );
		return '' !== $label ? $label : self::type_label( isset( $metadata['type'] ) ? $metadata['type'] : '' );
	}

	private static function normalize_label( $value, $technical_name = false ) {
		$value = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
		$value = preg_replace( '/\b(?:optional|required)\b/i', ' ', $value );
		$value = preg_replace( '/^\s*your\b\s*/i', '', $value );
		if ( $technical_name ) { $value = preg_replace( '/(?:[-_\s]*\d+)\s*$/u', '', trim( $value ) ); }
		$value = preg_replace( '/[()\[\]{}]+/', ' ', $value );
		$value = preg_replace( '/[_\-.]+/', ' ', $value );
		$value = trim( preg_replace( '/\s+/', ' ', $value ), " \t\n\r\0\x0B:*" );
		if ( '' === $value ) { return ''; }

		$lower = strtolower( $value );
		$phrases = array(
			'first name' => __( 'Prénom', 'cf7-submissions' ),
			'last name' => __( 'Nom', 'cf7-submissions' ),
			'full name' => __( 'Nom complet', 'cf7-submissions' ),
			'e mail' => __( 'E-mail', 'cf7-submissions' ),
			'email' => __( 'E-mail', 'cf7-submissions' ),
			'e-mail' => __( 'E-mail', 'cf7-submissions' ),
			'mail' => __( 'E-mail', 'cf7-submissions' ),
			'name' => __( 'Nom', 'cf7-submissions' ),
			'phone' => __( 'Téléphone', 'cf7-submissions' ),
			'tel' => __( 'Téléphone', 'cf7-submissions' ),
			'telephone' => __( 'Téléphone', 'cf7-submissions' ),
			'subject' => __( 'Sujet', 'cf7-submissions' ),
			'message' => __( 'Message', 'cf7-submissions' ),
			'select' => __( 'Sélection', 'cf7-submissions' ),
			'selection' => __( 'Sélection', 'cf7-submissions' ),
			'radio' => __( 'Choix', 'cf7-submissions' ),
			'choice' => __( 'Choix', 'cf7-submissions' ),
			'checkbox' => __( 'Cases à cocher', 'cf7-submissions' ),
			'text' => __( 'Texte', 'cf7-submissions' ),
			'textarea' => __( 'Texte', 'cf7-submissions' ),
			'file' => __( 'Fichier', 'cf7-submissions' ),
			'upload' => __( 'Fichier', 'cf7-submissions' ),
		);
		if ( isset( $phrases[ $lower ] ) ) { return $phrases[ $lower ]; }
		return function_exists( 'mb_convert_case' ) ? mb_convert_case( $value, MB_CASE_TITLE, 'UTF-8' ) : ucwords( strtolower( $value ) );
	}

	private static function type_label( $type ) {
		$labels = array(
			'email' => __( 'E-mail', 'cf7-submissions' ),
			'tel' => __( 'Téléphone', 'cf7-submissions' ),
			'phone' => __( 'Téléphone', 'cf7-submissions' ),
			'select' => __( 'Sélection', 'cf7-submissions' ),
			'radio' => __( 'Choix', 'cf7-submissions' ),
			'checkbox' => __( 'Cases à cocher', 'cf7-submissions' ),
			'textarea' => __( 'Texte', 'cf7-submissions' ),
			'text' => __( 'Texte', 'cf7-submissions' ),
			'file' => __( 'Fichier', 'cf7-submissions' ),
			'date' => __( 'Date', 'cf7-submissions' ),
			'url' => __( 'Lien', 'cf7-submissions' ),
			'number' => __( 'Nombre', 'cf7-submissions' ),
			'hidden' => __( 'Champ caché', 'cf7-submissions' ),
		);
		return isset( $labels[ strtolower( (string) $type ) ] ) ? $labels[ strtolower( (string) $type ) ] : __( 'Champ', 'cf7-submissions' );
	}

	private static function utm_labels() {
		return array(
			'utm_source' => __( 'UTM Source', 'cf7-submissions' ),
			'utm_medium' => __( 'UTM Medium', 'cf7-submissions' ),
			'utm_campaign' => __( 'UTM Campaign', 'cf7-submissions' ),
			'utm_term' => __( 'UTM Term', 'cf7-submissions' ),
			'utm_content' => __( 'UTM Content', 'cf7-submissions' ),
		);
	}

	public static function column_value( $column, $row, array $fields ) {
		if ( 'meta' === $column['source'] ) {
			if ( 'form_title' === $column['key'] ) { return $row->form_title; }
			return isset( $row->{ $column['key'] } ) ? $row->{ $column['key'] } : '';
		}
		if ( 'status' === $column['source'] ) { return self::status_label( $row->status ); }
		if ( 'utm' === $column['source'] ) { return isset( $row->{ $column['key'] } ) && '' !== $row->{ $column['key'] } ? $row->{ $column['key'] } : 'direct'; }
		if ( 'summary' === $column['source'] ) { return self::submission_data( $fields ); }
		return isset( $fields[ $column['key'] ] ) ? self::display_value( $fields[ $column['key'] ] ) : '';
	}

	private static function submission_data( array $fields ) {
		$parts = array();
		foreach ( $fields as $name => $value ) {
			if ( CF7S_Repository::is_utm_field( $name ) ) { continue; }
			$parts[] = $name . ': ' . self::display_value( $value );
		}
		return implode( ' ; ', $parts );
	}

	private static function status_label( $status ) {
		$labels = array(
			'mail_sent' => __( 'Succès', 'cf7-submissions' ),
			'mail_failed' => __( 'Échec', 'cf7-submissions' ),
			'pending' => __( 'En attente', 'cf7-submissions' ),
			'aborted' => __( 'Interrompu', 'cf7-submissions' ),
			'spam' => __( 'Indésirable', 'cf7-submissions' ),
			'validation_failed' => __( 'Validation échouée', 'cf7-submissions' ),
			'acceptance_missing' => __( 'Consentement manquant', 'cf7-submissions' ),
			'error' => __( 'Erreur', 'cf7-submissions' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : sprintf( __( 'Autre (%s)', 'cf7-submissions' ), sanitize_key( $status ) );
	}

	private static function status_options() {
		return array( 'mail_sent' => __( 'Succès', 'cf7-submissions' ), 'mail_failed' => __( 'Échec', 'cf7-submissions' ), 'pending' => __( 'En attente', 'cf7-submissions' ), 'aborted' => __( 'Interrompu', 'cf7-submissions' ), 'spam' => __( 'Indésirable', 'cf7-submissions' ), 'validation_failed' => __( 'Validation échouée', 'cf7-submissions' ), 'acceptance_missing' => __( 'Consentement manquant', 'cf7-submissions' ), 'error' => __( 'Erreur', 'cf7-submissions' ) );
	}

	private static function flatten_values( $value ) {
		if ( is_array( $value ) ) {
			$values = array();
			foreach ( $value as $item ) { $values = array_merge( $values, self::flatten_values( $item ) ); }
			return $values;
		}
		if ( is_scalar( $value ) ) { return array( (string) $value ); }
		return array();
	}

	private static function display_value( $value ) { if ( is_array( $value ) ) { return implode( ', ', array_map( array( __CLASS__, 'display_value' ), $value ) ); } return is_scalar( $value ) ? (string) $value : ''; }
	private static function filter_query_args( $args ) { $out = array(); if ( $args['search'] !== '' ) { $out['s'] = $args['search']; } if ( $args['form_id'] ) { $out['form_id'] = $args['form_id']; } if ( $args['status'] !== '' ) { $out['status'] = $args['status']; } if ( $args['from'] !== '' ) { $out['date_from'] = $args['from']; } if ( $args['to'] !== '' ) { $out['date_to'] = $args['to']; } return $out; }
}
