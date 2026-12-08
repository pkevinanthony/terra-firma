<?php
defined( 'ABSPATH' ) || exit;

class TF_El_Woo_Thank_You extends TF_El_Widget {

	const ID = 'woo-thank-you';

	protected $styles = array( 'tf-el-wc' );

	public function get_icon() {
		return 'eicon-check-circle';
	}

	public function get_keywords() {
		return array( 'woocommerce', 'thank you', 'order', 'received', 'confirmation' );
	}

	protected function register_controls() {
		$this->section( 'c_ty', __( 'Thank-you message', 'terra-firma' ) );
		$this->text( 'heading', __( 'Heading (%s is the first name)', 'terra-firma' ), __( 'Thank you, %s!', 'terra-firma' ) );
		$this->textarea( 'text', __( 'Message', 'terra-firma' ), __( 'Your order is in. We’ve sent the details to your email.', 'terra-firma' ) );
		$this->toggle( 'summary', __( 'Order number, date, total and payment method', 'terra-firma' ) );
		$this->toggle( 'items', __( 'What was ordered', 'terra-firma' ) );
		$this->toggle( 'address', __( 'Shipping address', 'terra-firma' ), '' );
		$this->link( 'button_link', __( 'Button link', 'terra-firma' ), array( 'default' => array( 'url' => '' ) ) );
		$this->text( 'button', __( 'Button text', 'terra-firma' ), __( 'Keep shopping', 'terra-firma' ) );
		$this->text( 'none', __( 'Text when no order is found', 'terra-firma' ), __( 'We couldn’t find that order. Check your email for the confirmation.', 'terra-firma' ) );
		$this->end();
		$this->section( 's_ty', __( 'Box', 'terra-firma' ), 'style' );
		$this->box( 'box', '{{WRAPPER}} .tf-wcty' );
		$this->color( 'accent', __( 'Accent color', 'terra-firma' ), '{{WRAPPER}} .tf-wcty', '--tf-wcty-accent' );
		$this->typo( 'h_typo', '{{WRAPPER}} .tf-wcty-title', __( 'Heading typography', 'terra-firma' ) );
		$this->end();
		$this->section( 's_btn', __( 'Button', 'terra-firma' ), 'style' );
		$this->button_style( 'btn', '{{WRAPPER}} .tf-wcty-btn' );
		$this->end();
	}

	/** The order on WooCommerce's “order received” page, if the visitor's key matches it. */
	private static function order() {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		global $wp;
		$id  = isset( $wp->query_vars['order-received'] ) ? absint( $wp->query_vars['order-received'] ) : 0;
		$key = isset( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $id || '' === $key ) {
			return null;
		}
		$o = wc_get_order( $id );
		return $o && hash_equals( $o->get_order_key(), $key ) ? $o : null;
	}

	protected function render() {
		$s    = $this->s();
		$edit = \Elementor\Plugin::$instance->editor->is_edit_mode();
		$o    = self::order();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! $o && ! $edit ) {
			echo '<div class="tf-wcty tf-wcty-none"><p>' . esc_html( $s['none'] ) . '</p></div>';
			return;
		}
		$first = $o ? $o->get_billing_first_name() : __( 'Alex', 'terra-firma' );
		echo '<div class="tf-wcty"><svg class="tf-wcty-icon" viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="22" fill="none" stroke="currentColor" stroke-width="3"/><path d="M14 25l7 7 13-15" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		echo '<h2 class="tf-wcty-title">' . esc_html( trim( str_replace( '%s', $first, (string) $s['heading'] ), ' ,' ) ) . '</h2>';
		if ( '' !== (string) $s['text'] ) {
			echo '<p class="tf-wcty-text">' . esc_html( $s['text'] ) . '</p>';
		}
		if ( self::on( $s, 'summary' ) ) {
			$rows = $o ? array(
				__( 'Order', 'terra-firma' )   => '#' . $o->get_order_number(),
				__( 'Date', 'terra-firma' )    => wc_format_datetime( $o->get_date_created() ),
				__( 'Total', 'terra-firma' )   => wp_strip_all_tags( $o->get_formatted_order_total() ),
				__( 'Payment', 'terra-firma' ) => $o->get_payment_method_title(),
			) : array( __( 'Order', 'terra-firma' ) => '#1042', __( 'Date', 'terra-firma' ) => wp_date( get_option( 'date_format' ) ), __( 'Total', 'terra-firma' ) => '$64.00', __( 'Payment', 'terra-firma' ) => __( 'Card', 'terra-firma' ) );
			echo '<dl class="tf-wcty-sum">';
			foreach ( $rows as $k => $v ) {
				if ( '' !== (string) $v ) {
					echo '<div><dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( $v ) . '</dd></div>';
				}
			}
			echo '</dl>';
		}
		if ( self::on( $s, 'items' ) ) {
			echo '<ul class="tf-wcty-items">';
			if ( $o ) {
				foreach ( $o->get_items() as $item ) {
					echo '<li><span>' . esc_html( $item->get_name() ) . ' × ' . (int) $item->get_quantity() . '</span><span>' . wp_kses_post( $o->get_formatted_line_subtotal( $item ) ) . '</span></li>';
				}
			} else {
				echo '<li><span>' . esc_html__( 'Sample product', 'terra-firma' ) . ' × 2</span><span>$64.00</span></li>';
			}
			echo '</ul>';
		}
		if ( self::on( $s, 'address' ) && $o && $o->get_formatted_shipping_address() ) {
			echo '<address class="tf-wcty-addr">' . wp_kses_post( $o->get_formatted_shipping_address() ) . '</address>';
		}
		$link = ! empty( $s['button_link']['url'] ) ? $s['button_link'] : array( 'url' => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) );
		$a    = $this->a_open( 'btn', $link, 'tf-wcty-btn' );
		if ( $a && '' !== (string) $s['button'] ) {
			echo $a . esc_html( $s['button'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}
}
