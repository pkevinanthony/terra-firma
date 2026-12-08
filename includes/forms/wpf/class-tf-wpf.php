<?php
/**
 * Shared helpers for the WPForms modules: saved-entry storage, form-builder settings sections,
 * field values and conditions (the same expression language as the Gravity Forms modules,
 * with {field id} meaning a WPForms field).
 */

defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/forms/class-tf-gf-expr.php';

class TF_WPF {

	const DB_VERSION = '1';
	const DB_OPT     = 'tf_wpf_db';

	/** Rows saved in this request: form id => row id (so limits don't add a second, answer-less row). */
	public static $saved = array();

	/** Builder sections: slug => array( title, callback ). */
	private static $sections = array();
	private static $booted   = false;

	public static function active() {
		return function_exists( 'wpforms' );
	}

	public static function is_pro() {
		return self::active() && method_exists( wpforms(), 'is_pro' ) && wpforms()->is_pro();
	}

	/** Who may see and manage saved entries. */
	public static function cap() {
		return function_exists( 'wpforms_get_capability_manage_options' ) ? wpforms_get_capability_manage_options() : 'manage_options';
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tf_wpf_entries';
	}

	public static function install() {
		if ( self::DB_VERSION === get_option( self::DB_OPT ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		$c = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			created datetime NOT NULL,
			updated datetime NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ip varchar(64) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			source varchar(255) NOT NULL DEFAULT '',
			fields longtext NULL,
			PRIMARY KEY  (id),
			KEY form_status (form_id,status,created),
			KEY form_email (form_id,email),
			KEY form_user (form_id,user_id),
			KEY form_ip (form_id,ip)
			) {$c};"
		);
		update_option( self::DB_OPT, self::DB_VERSION, false );
	}

	public static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return function_exists( 'wpforms_get_ip' ) ? (string) wpforms_get_ip() : $ip;
	}

	/** First email address in the submitted fields, lower-cased. */
	public static function email_of( $fields ) {
		foreach ( (array) $fields as $f ) {
			if ( isset( $f['type'] ) && 'email' === $f['type'] && ! empty( $f['value'] ) ) {
				return strtolower( trim( (string) $f['value'] ) );
			}
		}
		return '';
	}

	/** The parts of WPForms' processed fields worth keeping. */
	public static function slim( $fields ) {
		$out = array();
		foreach ( (array) $fields as $id => $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$out[ (string) $id ] = array(
				'name'  => isset( $f['name'] ) ? (string) $f['name'] : '',
				'type'  => isset( $f['type'] ) ? (string) $f['type'] : '',
				'value' => isset( $f['value'] ) ? (string) $f['value'] : '',
			);
			if ( ! empty( $f['tf_file'] ) ) {
				$out[ (string) $id ]['file'] = (string) $f['tf_file'];
			}
		}
		return $out;
	}

	/**
	 * Save a submission. $keep_answers false stores a counting row only (for limits) with no answers.
	 *
	 * @return int Row id.
	 */
	public static function save( $form_id, $fields, $keep_answers = true ) {
		self::install();
		global $wpdb;
		$src = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'form_id' => (int) $form_id,
				'created' => current_time( 'mysql', true ),
				'status'  => $keep_answers ? 'active' : 'count',
				'user_id' => get_current_user_id(),
				'ip'      => substr( self::ip(), 0, 64 ),
				'email'   => substr( self::email_of( $fields ), 0, 190 ),
				'source'  => $keep_answers ? substr( $src, 0, 255 ) : '',
				'fields'  => $keep_answers ? wp_json_encode( self::slim( $fields ) ) : null,
			)
		);
		self::$saved[ (int) $form_id ] = (int) $wpdb->insert_id;
		return (int) $wpdb->insert_id;
	}

	/** Wrap a Terra Firma email in the Branded Emails design when that's on for WPForms, else a plain readable page. */
	/** Marker for where the answers go in a Terra Firma email body. */
	const ALL_FIELDS = '%%TF_ALL_FIELDS%%';

	public static function email_page( $inner, $subject, $to, $form_data = array(), $fields = array() ) {
		$plugin = class_exists( 'TF_Plugin' ) ? TF_Plugin::instance() : null;
		$brand  = $plugin ? $plugin->module( 'memberpress_emails' ) : null;
		$choice = sanitize_key( (string) ( $form_data['settings']['tf_email_design'] ?? '' ) );
		if ( 'wpforms' !== $choice && $brand && TF_Settings::is_enabled( 'memberpress_emails' ) && TF_Settings::get_value( 'memberpress_emails', 'wpf_on', false ) && method_exists( $brand, 'render' ) ) {
			$style = method_exists( $brand, 'styles' ) && isset( $brand::styles()[ $choice ] ) ? $choice : null;
			// Same card as WPForms' own notification: rows only, which Branded Emails groups and styles.
			$inner = str_replace( array( '<p>' . self::ALL_FIELDS . '</p>', self::ALL_FIELDS ), self::fields_rows( $fields ), $inner );
			if ( is_callable( array( get_class( $brand ), 'wpf_inner' ) ) ) {
				return $brand->render( call_user_func( array( get_class( $brand ), 'wpf_inner' ), $inner, $subject ), false, $style );
			}
			return $brand->render( '<h1>' . esc_html( $subject ) . '</h1>' . $inner, false, $style );
		}
		$inner = str_replace( array( '<p>' . self::ALL_FIELDS . '</p>', self::ALL_FIELDS ), self::fields_html( $fields ), $inner );
		return '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="margin:0;padding:24px;background:#f4f4f4;font-family:Helvetica,Arial,sans-serif;font-size:15px;line-height:1.55;color:#222"><div style="max-width:600px;margin:0 auto;background:#fff;padding:28px;border-radius:8px">' . $inner . '</div></body></html>';
	}

	public static function get( $id ) {
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( $row ) {
			$row['fields'] = json_decode( (string) $row['fields'], true );
			$row['fields'] = is_array( $row['fields'] ) ? $row['fields'] : array();
		}
		return $row;
	}

	public static function table_exists() {
		global $wpdb;
		return self::DB_VERSION === get_option( self::DB_OPT ) || self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) ); // phpcs:ignore WordPress.DB
	}

	/* ------------------------------------------------------------------ */
	/* Uploaded files                                                      */
	/* ------------------------------------------------------------------ */

	/** The private folder uploads go in (web access refused, random names). */
	public static function upload_dir() {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . 'tf-wpf-uploads';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	/** Absolute path of a stored file, or '' if the stored name isn't one of ours. */
	public static function file_path( $stored ) {
		$stored = (string) $stored;
		if ( ! preg_match( '#^[a-f0-9]{32}/[A-Za-z0-9._\-]+$#', $stored ) ) {
			return '';
		}
		$p = self::upload_dir() . '/' . $stored;
		return file_exists( $p ) ? $p : '';
	}

	public static function delete_files( $fields ) {
		foreach ( (array) $fields as $f ) {
			if ( is_array( $f ) && ! empty( $f['file'] ) ) {
				$p = self::file_path( $f['file'] );
				if ( $p ) {
					wp_delete_file( $p );
					wp_delete_file( dirname( $p ) . '/index.php' );
					@rmdir( dirname( $p ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				}
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* PDF of an entry                                                     */
	/* ------------------------------------------------------------------ */

	/** A one-entry PDF: site, form, date, then each answer. Returns the bytes. */
	public static function entry_pdf( $fields, $form_title, $created_gmt = '', $entry_id = 0 ) {
		require_once TF_DIR . 'includes/store/pdf/class-tf-pdf.php';
		$pdf = new TF_PDF( 'letter' === strtolower( (string) get_option( 'tf_wpf_pdf_paper', '' ) ) ? 'letter' : ( in_array( get_locale(), array( 'en_US', 'en_CA', 'es_MX' ), true ) ? 'letter' : 'A4' ) );
		$pdf->add_page();
		$m    = 50;
		$w    = $pdf->width() - 2 * $m;
		$bot  = $pdf->height() - 60;
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$y    = 64;
		$pdf->text( $m, $y, $site, 11, true, '#555555' );
		$y   += 28;
		$y    = $pdf->paragraph( $m, $y, (string) $form_title, $w, 18, true, '#111111' );
		$when = $created_gmt ? get_date_from_gmt( $created_gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		/* translators: 1: entry number 2: date */
		$meta = $entry_id ? sprintf( __( 'Entry #%1$d · %2$s', 'terra-firma' ), $entry_id, $when ) : $when;
		$y    = $pdf->paragraph( $m, $y + 2, $meta, $w, 10, false, '#666666' );
		$y   += 8;
		$pdf->line( $m, $y, $m + $w, $y, 0.6, '#dddddd' );
		$y += 22;
		foreach ( (array) $fields as $k => $f ) {
			if ( '_' === substr( (string) $k, 0, 1 ) || ! is_array( $f ) || ! isset( $f['name'] ) || in_array( $f['type'] ?? '', array( 'tf-html', 'html', 'divider', 'pagebreak', 'content' ), true ) ) {
				continue;
			}
			$v     = trim( (string) ( $f['value'] ?? '' ) );
			$v     = '' === $v ? '—' : wp_strip_all_tags( $v );
			$lines = count( $pdf->wrap( $v, $w, 11 ) );
			if ( $y + 18 + $lines * 15 > $bot ) {
				$pdf->add_page();
				$y = 64;
			}
			$pdf->text( $m, $y, strtoupper( (string) ( $f['name'] ?? '' ) ), 8, true, '#777777' );
			$y = $pdf->paragraph( $m, $y + 15, $v, $w, 11, false, '#111111' );
			$y += 12;
		}
		$n = $pdf->page_count();
		for ( $i = 0; $i < $n; $i++ ) {
			$pdf->set_page( $i );
			/* translators: 1: page 2: pages */
			$pdf->text( $m + $w, $pdf->height() - 32, sprintf( __( 'Page %1$d of %2$d', 'terra-firma' ), $i + 1, $n ), 8, false, '#999999', 'right' );
		}
		/* translators: %s: form */
		return $pdf->output( sprintf( __( '%s entry', 'terra-firma' ), $form_title ) );
	}

	/* ------------------------------------------------------------------ */
	/* Forms and fields                                                    */
	/* ------------------------------------------------------------------ */

	/** All forms, id => title. */
	public static function forms() {
		$out = array();
		if ( ! self::active() ) {
			return $out;
		}
		$posts = get_posts(
			array(
				'post_type'      => 'wpforms',
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $p ) {
			$out[ (int) $p->ID ] = $p->post_title ? $p->post_title : '#' . $p->ID;
		}
		return $out;
	}

	public static function form_data( $form_id ) {
		$post = get_post( (int) $form_id );
		if ( ! $post || 'wpforms' !== $post->post_type ) {
			return array();
		}
		$data = function_exists( 'wpforms_decode' ) ? wpforms_decode( $post->post_content ) : json_decode( $post->post_content, true );
		return is_array( $data ) ? $data : array();
	}

	/** Fields that hold answers, id => label. */
	public static function field_labels( $form_data ) {
		$skip = array( 'divider', 'pagebreak', 'html', 'content', 'layout', 'captcha', 'entry-preview', 'internal-information', 'repeater' );
		$out  = array();
		foreach ( isset( $form_data['fields'] ) ? (array) $form_data['fields'] : array() as $f ) {
			if ( empty( $f['type'] ) || in_array( $f['type'], $skip, true ) ) {
				continue;
			}
			$out[ (string) $f['id'] ] = '' !== trim( (string) ( $f['label'] ?? '' ) ) ? wp_strip_all_tags( $f['label'] ) : ucfirst( $f['type'] ) . ' #' . $f['id'];
		}
		return $out;
	}

	public static function setting( $form_data, $key, $default = '' ) {
		return isset( $form_data['settings'][ $key ] ) && '' !== $form_data['settings'][ $key ] ? $form_data['settings'][ $key ] : $default;
	}

	/* ------------------------------------------------------------------ */
	/* Conditions: {field id} expressions                                  */
	/* ------------------------------------------------------------------ */

	/** Resolver over WPForms' processed fields (or a saved entry's). */
	public static function resolver( $fields ) {
		return function ( $id ) use ( $fields ) {
			$id = (string) $id;
			if ( false !== strpos( $id, '.' ) ) {
				list( $id, $sub ) = explode( '.', $id, 2 );
				return isset( $fields[ $id ][ $sub ] ) ? (string) $fields[ $id ][ $sub ] : '';
			}
			if ( ! isset( $fields[ $id ] ) ) {
				return '';
			}
			$f = $fields[ $id ];
			if ( isset( $f['value_raw'] ) && is_array( $f['value_raw'] ) ) {
				return array_map( 'strval', $f['value_raw'] );
			}
			if ( in_array( $f['type'] ?? '', array( 'checkbox', 'payment-checkbox' ), true ) && false !== strpos( (string) $f['value'], "\n" ) ) {
				return array_map( 'trim', explode( "\n", (string) $f['value'] ) );
			}
			return (string) ( $f['value'] ?? '' );
		};
	}

	/** True when the condition is blank or holds for these fields. Invalid conditions count as false. */
	public static function passes( $condition, $fields ) {
		$condition = trim( (string) $condition );
		if ( '' === $condition ) {
			return true;
		}
		return TF_GF_Expr::truthy( TF_GF_Expr::evaluate( $condition, self::resolver( $fields ) ) );
	}

	/** The answers as an email-friendly table (for {all_fields} in Terra Firma emails). */
	public static function fields_html( $fields ) {
		return '<table width="100%" cellpadding="6" cellspacing="0" role="presentation">' . self::fields_rows( $fields ) . '</table>';
	}

	/** The answers as table rows only (label row, then value row), the way WPForms' own {all_fields} comes. */
	public static function fields_rows( $fields ) {
		$rows = '';
		foreach ( (array) $fields as $f ) {
			$v = isset( $f['value'] ) ? (string) $f['value'] : '';
			if ( '' === trim( $v ) || in_array( $f['type'] ?? '', array( 'divider', 'pagebreak', 'html', 'content' ), true ) ) {
				continue;
			}
			$rows .= '<tr><td class="field-name"><strong>' . esc_html( (string) ( $f['name'] ?? '' ) ) . '</strong></td></tr><tr class="field-' . esc_attr( (string) ( $f['type'] ?? '' ) ) . '"><td class="field-value">' . nl2br( esc_html( $v ) ) . '</td></tr>';
		}
		return $rows;
	}

	public static function fields_text( $fields ) {
		$out = '';
		foreach ( (array) $fields as $f ) {
			$v = isset( $f['value'] ) ? (string) $f['value'] : '';
			if ( '' !== trim( $v ) ) {
				$out .= ( $f['name'] ?? '' ) . ":\n" . $v . "\n\n";
			}
		}
		return $out;
	}

	/** Smart tags ({field_id="3"}, {admin_email}…) plus {all_fields}. */
	public static function tags( $text, $form_data, $fields, $html = true ) {
		$text = str_replace( '{all_fields}', $html ? self::fields_html( $fields ) : self::fields_text( $fields ), (string) $text );
		if ( function_exists( 'wpforms_process_smart_tags' ) ) {
			$text = wpforms_process_smart_tags( $text, $form_data, $fields, '', 'notification' );
		}
		return $text;
	}

	/* ------------------------------------------------------------------ */
	/* Form-builder sections                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Add a section to the form builder's Settings panel.
	 *
	 * @param string   $slug     Section slug.
	 * @param string   $title    Title in the sidebar and the section.
	 * @param callable $render   Function( array $form_data ) printing fields with self::field().
	 */
	public static function section( $slug, $title, $render ) {
		self::$sections[ $slug ] = array( $title, $render );
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_filter( 'wpforms_builder_settings_sections', array( __CLASS__, 'sections' ), 30 );
		add_action( 'wpforms_form_settings_panel_content', array( __CLASS__, 'panels' ), 30 );
	}

	public static function sections( $sections ) {
		foreach ( self::$sections as $slug => $s ) {
			$sections[ $slug ] = $s[0];
		}
		return $sections;
	}

	public static function panels( $panel ) {
		if ( ! function_exists( 'wpforms_panel_field' ) ) {
			return;
		}
		$data = is_object( $panel ) && isset( $panel->form_data ) ? (array) $panel->form_data : array();
		foreach ( self::$sections as $slug => $s ) {
			echo '<div class="wpforms-panel-content-section wpforms-panel-content-section-' . esc_attr( $slug ) . '">';
			echo '<div class="wpforms-panel-content-section-title">' . esc_html( $s[0] ) . '</div>';
			call_user_func( $s[1], $data );
			echo '</div>';
		}
	}

	/** One builder setting, stored in form_data['settings'][ $key ]. */
	public static function field( $type, $key, $form_data, $label, $args = array() ) {
		if ( function_exists( 'wpforms_panel_field' ) ) {
			wpforms_panel_field( $type, 'settings', $key, $form_data, $label, $args );
		}
	}

	/** A heading and help line inside a builder section. */
	public static function note( $text, $heading = '' ) {
		if ( $heading ) {
			echo '<h3 style="margin:22px 0 6px;font-size:15px">' . esc_html( $heading ) . '</h3>';
		}
		echo '<p class="wpforms-panel-field-after" style="margin:0 0 14px;color:#6b6b6b;font-size:13px;line-height:1.5">' . wp_kses( $text, array( 'code' => array(), 'strong' => array() ) ) . '</p>';
	}

	/** The fields of a form as a help line: "{1} Name · {2} Email …". */
	public static function field_help( $form_data ) {
		$bits = array();
		foreach ( self::field_labels( $form_data ) as $id => $l ) {
			$bits[] = '<code>{' . $id . '}</code> ' . esc_html( $l );
		}
		return $bits ? implode( ' &nbsp;·&nbsp; ', $bits ) : esc_html__( 'Add fields first; their ids appear here.', 'terra-firma' );
	}

	/** Stop a submission with a message above the form. */
	public static function block( $form_id, $message ) {
		$p = function_exists( 'wpforms' ) && method_exists( wpforms(), 'obj' ) ? wpforms()->obj( 'process' ) : null;
		if ( $p && property_exists( $p, 'errors' ) ) {
			$p->errors[ (int) $form_id ]['header'] = wp_kses_post( $message );
		}
	}
}
