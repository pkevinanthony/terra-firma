<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as CM;

class TF_El_Form_Styler extends TF_El_Widget {

	const ID = 'form-styler';

	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	public function get_keywords() {
		return array( 'form', 'contact form 7', 'wpforms', 'gravity forms', 'ninja forms', 'fluent forms', 'weforms', 'style' );
	}

	/** Form plugins on this site: key => [label, forms (id => title)]. */
	public static function sources() {
		$out = array();
		$cpt = function ( $type ) {
			$f = array();
			foreach ( get_posts( array( 'post_type' => $type, 'posts_per_page' => 200, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true ) ) as $p ) {
				$f[ (string) $p->ID ] = $p->post_title ? $p->post_title : '#' . $p->ID;
			}
			return $f;
		};
		if ( class_exists( 'GFAPI' ) ) {
			$f = array();
			foreach ( (array) GFAPI::get_forms() as $g ) {
				$f[ (string) $g['id'] ] = $g['title'];
			}
			$out['gravity'] = array( 'Gravity Forms', $f );
		}
		if ( function_exists( 'wpforms' ) || post_type_exists( 'wpforms' ) ) {
			$out['wpforms'] = array( 'WPForms', $cpt( 'wpforms' ) );
		}
		if ( defined( 'WPCF7_VERSION' ) ) {
			$out['cf7'] = array( 'Contact Form 7', $cpt( 'wpcf7_contact_form' ) );
		}
		if ( function_exists( 'Ninja_Forms' ) ) {
			$f = array();
			foreach ( (array) Ninja_Forms()->form()->get_forms() as $n ) {
				$f[ (string) $n->get_id() ] = $n->get_setting( 'title' );
			}
			$out['ninja'] = array( 'Ninja Forms', $f );
		}
		if ( defined( 'FLUENTFORM' ) || function_exists( 'wpFluentForm' ) ) {
			global $wpdb;
			$f     = array();
			$table = $wpdb->prefix . 'fluentform_forms';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				foreach ( (array) $wpdb->get_results( "SELECT id, title FROM {$table} ORDER BY title LIMIT 200" ) as $r ) { // phpcs:ignore WordPress.DB
					$f[ (string) $r->id ] = $r->title;
				}
			}
			$out['fluent'] = array( 'Fluent Forms', $f );
		}
		if ( post_type_exists( 'wpuf_contact_form' ) ) {
			$out['weforms'] = array( 'weForms', $cpt( 'wpuf_contact_form' ) );
		}
		return $out;
	}

	protected function register_controls() {
		$src  = self::sources();
		$opts = array();
		foreach ( $src as $k => $v ) {
			$opts[ $k ] = $v[0];
		}
		$this->section( 'c_form', __( 'Form', 'terra-firma' ) );
		if ( ! $opts ) {
			$this->add_control( 'none', array( 'type' => CM::RAW_HTML, 'raw' => esc_html__( 'Install Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Fluent Forms or weForms, then come back to choose a form.', 'terra-firma' ) ) );
		} else {
			$this->select( 'plugin', __( 'Form plugin', 'terra-firma' ), $opts, (string) array_key_first( $opts ) );
			foreach ( $src as $k => $v ) {
				$forms = array( '' => __( '— Choose a form —', 'terra-firma' ) ) + $v[1];
				$this->select( 'form_' . $k, __( 'Form', 'terra-firma' ), $forms, '', array( 'condition' => array( 'plugin' => $k ) ) );
			}
			$this->toggle( 'show_title', __( 'Show the form’s title and description', 'terra-firma' ), '' );
		}
		$this->toggle( 'full_button', __( 'Full-width button', 'terra-firma' ), '' );
		$this->end();

		$this->section( 's_fields', __( 'Fields', 'terra-firma' ), 'style' );
		$this->color( 'label', __( 'Label color', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-label' );
		$this->typo( 'label_typo', '{{WRAPPER}} .tf-fs label, {{WRAPPER}} .tf-fs legend, {{WRAPPER}} .tf-fs .gfield_label, {{WRAPPER}} .tf-fs .wpforms-field-label', __( 'Label typography', 'terra-firma' ) );
		$this->color( 'in_bg', __( 'Field background', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-in-bg' );
		$this->color( 'in_fg', __( 'Field text', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-in-fg' );
		$this->color( 'in_border', __( 'Field border', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-in-border' );
		$this->color( 'focus', __( 'Focus color', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-focus' );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-r', 8, array( 'px' => array( 'min' => 0, 'max' => 30 ) ) );
		$this->slider( 'height', __( 'Field height', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-h', 46, array( 'px' => array( 'min' => 30, 'max' => 80 ) ) );
		$this->slider( 'gap', __( 'Space between fields', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-gap', 18, array( 'px' => array( 'min' => 0, 'max' => 60 ) ) );
		$this->typo( 'in_typo', '{{WRAPPER}} .tf-fs input:not([type=submit]):not([type=checkbox]):not([type=radio]), {{WRAPPER}} .tf-fs textarea, {{WRAPPER}} .tf-fs select', __( 'Field typography', 'terra-firma' ) );
		$this->end();
		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->color( 'btn_bg', __( 'Background', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-btn-bg' );
		$this->color( 'btn_fg', __( 'Text color', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-btn-fg' );
		$this->color( 'btn_hover', __( 'Hover background', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-btn-hover' );
		$this->typo( 'btn_typo', '{{WRAPPER}} .tf-fs [type=submit], {{WRAPPER}} .tf-fs button.gform_button, {{WRAPPER}} .tf-fs .wpforms-submit, {{WRAPPER}} .tf-fs .ff-btn-submit', __( 'Typography', 'terra-firma' ) );
		$this->end();
		$this->section( 's_msg', __( 'Messages', 'terra-firma' ), 'style' );
		$this->color( 'error', __( 'Error color', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-error' );
		$this->color( 'success', __( 'Success color', 'terra-firma' ), '{{WRAPPER}} .tf-fs', '--tf-fs-success' );
		$this->end();
	}

	protected function render() {
		$s   = $this->s();
		$p   = (string) ( $s['plugin'] ?? '' );
		$id  = (int) ( $s[ 'form_' . $p ] ?? 0 );
		$t   = self::on( $s, 'show_title' ) ? 'true' : 'false';
		$map = array(
			'gravity' => '[gravityform id="%d" title="' . $t . '" description="' . $t . '" ajax="true"]',
			'wpforms' => '[wpforms id="%d" title="' . $t . '" description="' . $t . '"]',
			'cf7'     => '[contact-form-7 id="%d"]',
			'ninja'   => '[ninja_form id=%d]',
			'fluent'  => '[fluentform id="%d"]',
			'weforms' => '[weforms id="%d"]',
		);
		if ( ! $id || ! isset( $map[ $p ] ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tf-el-empty">' . esc_html__( 'Choose a form.', 'terra-firma' ) . '</p>';
			}
			return;
		}
		$html = do_shortcode( sprintf( $map[ $p ], $id ) );
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			// The editor preview doesn't load the form plugin's scripts, so its inline set-up code would only throw errors there.
			$html = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
		}
		echo '<div class="tf-fs tf-fs-' . esc_attr( $p ) . ( self::on( $s, 'full_button' ) ? ' tf-fs-full' : '' ) . '">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Each form plugin escapes its own markup.
	}
}
