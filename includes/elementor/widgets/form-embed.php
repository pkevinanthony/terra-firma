<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Form_Embed extends TF_El_Widget {

	const ID = 'form-embed';

	protected $scripts = array( 'tf-el-fembed' );

	public function get_icon() {
		return 'eicon-form-vertical';
	}

	public function get_keywords() {
		return array( 'typeform', 'formstack', 'form', 'embed', 'survey', 'popup' );
	}

	protected function register_controls() {
		$this->section( 'c_embed', __( 'Form', 'terra-firma' ) );
		$this->select( 'service', __( 'Service', 'terra-firma' ), array( 'typeform' => 'Typeform', 'formstack' => 'Formstack', 'other' => __( 'Another form (any https address)', 'terra-firma' ) ), 'typeform' );
		$this->text( 'url', __( 'Form address', 'terra-firma' ), '', array( 'placeholder' => 'https://yourname.typeform.com/to/abc123', 'description' => __( 'The share link from Typeform, or the form’s address in Formstack.', 'terra-firma' ) ) );
		$this->text( 'title', __( 'Name for screen readers', 'terra-firma' ), __( 'Form', 'terra-firma' ) );
		$this->select( 'mode', __( 'Show it', 'terra-firma' ), array( 'inline' => __( 'On the page', 'terra-firma' ), 'popup' => __( 'In a popup, from a button', 'terra-firma' ) ), 'inline' );
		$this->text( 'button', __( 'Button text', 'terra-firma' ), __( 'Open the form', 'terra-firma' ), array( 'condition' => array( 'mode' => 'popup' ) ) );
		$this->toggle( 'lazy', __( 'Load it only when it scrolls into view or is opened', 'terra-firma' ) );
		$this->end();
		$this->section( 's_embed', __( 'Frame', 'terra-firma' ), 'style' );
		$this->slider( 'height', __( 'Height', 'terra-firma' ), '{{WRAPPER}} .tf-fe', '--tf-fe-h', 560, array( 'px' => array( 'min' => 240, 'max' => 1400 ), 'vh' => array( 'min' => 30, 'max' => 100 ) ), array( 'px', 'vh' ) );
		$this->slider( 'radius', __( 'Corner radius', 'terra-firma' ), '{{WRAPPER}} .tf-fe', '--tf-fe-r', 12, array( 'px' => array( 'min' => 0, 'max' => 40 ) ) );
		$this->end();
		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-fe-open' );
		$this->end();
	}

	/** The form address if it belongs to the chosen service, else ''. */
	public static function safe_url( $service, $url ) {
		$url  = trim( (string) $url );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || '' === $host ) {
			return '';
		}
		$ok = array( 'typeform' => '/(^|\.)typeform\.com$/', 'formstack' => '/(^|\.)formstack\.com$/' );
		if ( isset( $ok[ $service ] ) && ! preg_match( $ok[ $service ], $host ) ) {
			return '';
		}
		return esc_url_raw( $url );
	}

	protected function render() {
		$s   = $this->s();
		$url = self::safe_url( $s['service'], $s['url'] );
		if ( '' === $url ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="tf-el-empty">' . esc_html__( 'Paste the form’s https address. For Typeform or Formstack it must be on that service’s own site.', 'terra-firma' ) . '</p>';
			}
			return;
		}
		$lazy  = self::on( $s, 'lazy' );
		$frame = '<iframe ' . ( $lazy ? 'data-src' : 'src' ) . '="' . esc_url( $url ) . '" title="' . esc_attr( $s['title'] ) . '" loading="lazy" allow="camera; microphone; autoplay; encrypted-media; fullscreen; clipboard-write" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
		if ( 'popup' === $s['mode'] ) {
			$uid = 'tf-fe-' . $this->get_id();
			echo '<div class="tf-fe tf-fe-pop" data-tf-fembed><button type="button" class="tf-fe-open" aria-haspopup="dialog" aria-controls="' . esc_attr( $uid ) . '">' . esc_html( $s['button'] ) . '</button>';
			echo '<dialog class="tf-fe-dialog" id="' . esc_attr( $uid ) . '" aria-label="' . esc_attr( $s['title'] ) . '"><button type="button" class="tf-fe-close" aria-label="' . esc_attr__( 'Close', 'terra-firma' ) . '">×</button>' . str_replace( ' src=', ' data-src=', $frame ) . '</dialog></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		echo '<div class="tf-fe tf-fe-inline"' . ( $lazy ? ' data-tf-fembed' : '' ) . '>' . $frame . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
