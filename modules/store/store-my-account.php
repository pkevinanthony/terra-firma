<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/store/class-tf-store-module.php';

class TF_Mod_Store_My_Account extends TF_Store_Module {

	public $id = 'store_my_account';

	public function title() {
		return __( 'My Account Page', 'terra-firma' );
	}

	public function description() {
		return __( 'Shape the customer account area: rename, reorder or hide its tabs, add your own tabs with any content (or a link elsewhere), and replace the dashboard greeting with your own message.', 'terra-firma' );
	}

	private function core_tabs() {
		return array(
			'dashboard'       => __( 'Dashboard', 'terra-firma' ),
			'orders'          => __( 'Orders', 'terra-firma' ),
			'downloads'       => __( 'Downloads', 'terra-firma' ),
			'edit-address'    => __( 'Addresses', 'terra-firma' ),
			'payment-methods' => __( 'Payment methods', 'terra-firma' ),
			'edit-account'    => __( 'Account details', 'terra-firma' ),
			'customer-logout' => __( 'Log out', 'terra-firma' ),
		);
	}

	public function fields() {
		$f = array(
			array( 'key' => 's_tabs', 'type' => 'section', 'label' => __( 'Built-in tabs', 'terra-firma' ), 'description' => __( 'Blank keeps the name.', 'terra-firma' ) ),
			array(
				'key'     => 'hide',
				'type'    => 'multicheck',
				'label'   => __( 'Hide these tabs', 'terra-firma' ),
				'options' => array_diff_key( $this->core_tabs(), array( 'dashboard' => 1, 'customer-logout' => 1 ) ),
				'default' => array(),
			),
		);
		foreach ( $this->core_tabs() as $key => $label ) {
			/* translators: %s: tab name */
			$f[] = array( 'key' => 'name_' . str_replace( '-', '_', $key ), 'type' => 'text', 'label' => sprintf( __( 'Rename “%s”', 'terra-firma' ), $label ), 'default' => '' );
		}
		$f[] = array( 'key' => 's_custom', 'type' => 'section', 'label' => __( 'Your own tabs', 'terra-firma' ), 'description' => __( 'Give a tab content, or a link to send it somewhere else. Slugs become addresses like /my-account/support/.', 'terra-firma' ) );
		$f[] = array(
			'key'     => 'custom',
			'type'    => 'repeater',
			'label'   => __( 'Tabs', 'terra-firma' ),
			'default' => array(),
			'fields'  => array(
				array( 'key' => 'title', 'type' => 'text', 'label' => __( 'Title', 'terra-firma' ), 'placeholder' => __( 'Support', 'terra-firma' ) ),
				array( 'key' => 'slug', 'type' => 'slug', 'label' => __( 'Slug', 'terra-firma' ), 'placeholder' => 'support' ),
				array( 'key' => 'content', 'type' => 'html', 'label' => __( 'Content (HTML and shortcodes)', 'terra-firma' ) ),
				array( 'key' => 'link', 'type' => 'url', 'label' => __( 'Or link to', 'terra-firma' ) ),
				array( 'key' => 'after', 'type' => 'select', 'label' => __( 'Place after', 'terra-firma' ), 'options' => $this->core_tabs(), 'default' => 'edit-account' ),
			),
		);
		$f[] = array( 'key' => 's_dash', 'type' => 'section', 'label' => __( 'Dashboard', 'terra-firma' ) );
		$f[] = array( 'key' => 'dashboard_text', 'type' => 'html', 'rows' => 4, 'label' => __( 'Message on the dashboard ({name} = customer’s first name; shortcodes work)', 'terra-firma' ), 'default' => '' );
		$f[] = array( 'key' => 'dashboard_replace', 'type' => 'checkbox', 'label' => __( 'Replace WooCommerce’s “Hello… From your account dashboard…” text', 'terra-firma' ), 'default' => false );
		return $f;
	}

	protected function hooks() {
		add_action( 'init', array( $this, 'endpoints' ) );
		add_filter( 'woocommerce_get_query_vars', array( $this, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'menu' ), 50 );
		add_filter( 'woocommerce_get_endpoint_url', array( $this, 'endpoint_url' ), 20, 2 );
		foreach ( $this->custom_tabs() as $slug => $tab ) {
			add_action(
				'woocommerce_account_' . $slug . '_endpoint',
				function () use ( $tab ) {
					echo '<div class="tf-account-tab">' . do_shortcode( wpautop( wp_kses_post( $tab['content'] ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- kses'd, then shortcodes.
				}
			);
			add_filter(
				'woocommerce_endpoint_' . $slug . '_title',
				function () use ( $tab ) {
					return $tab['title'];
				}
			);
		}
		if ( '' !== trim( (string) $this->get( 'dashboard_text', '' ) ) || $this->get( 'dashboard_replace', false ) ) {
			add_action( 'woocommerce_account_dashboard', array( $this, 'dashboard' ), 5 );
		}
		add_action( 'template_redirect', array( $this, 'block_hidden' ) );
	}

	/** Valid custom tabs keyed by slug. */
	private function custom_tabs() {
		$out      = array();
		$reserved = array_merge( array_keys( $this->core_tabs() ), array( 'view-order', 'add-payment-method', 'lost-password', 'wishlist' ) );
		foreach ( (array) $this->get( 'custom', array() ) as $row ) {
			$title = trim( (string) ( $row['title'] ?? '' ) );
			$slug  = sanitize_title( (string) ( $row['slug'] ?? '' ) );
			$slug  = '' !== $slug ? $slug : sanitize_title( $title );
			if ( '' === $title || '' === $slug || in_array( $slug, $reserved, true ) || isset( $out[ $slug ] ) ) {
				continue;
			}
			$out[ $slug ] = array(
				'title'   => $title,
				'content' => (string) ( $row['content'] ?? '' ),
				'link'    => (string) ( $row['link'] ?? '' ),
				'after'   => (string) ( $row['after'] ?? 'edit-account' ),
			);
		}
		return $out;
	}

	public function endpoints() {
		foreach ( $this->custom_tabs() as $slug => $tab ) {
			if ( '' === $tab['link'] ) {
				add_rewrite_endpoint( $slug, EP_ROOT | EP_PAGES );
			}
		}
	}

	public function query_vars( $vars ) {
		foreach ( $this->custom_tabs() as $slug => $tab ) {
			if ( '' === $tab['link'] ) {
				$vars[ $slug ] = $slug;
			}
		}
		return $vars;
	}

	public function menu( $items ) {
		foreach ( (array) $this->get( 'hide', array() ) as $k ) {
			unset( $items[ $k ] );
		}
		foreach ( array_keys( $this->core_tabs() ) as $k ) {
			$name = (string) $this->get( 'name_' . str_replace( '-', '_', $k ), '' );
			if ( '' !== $name && isset( $items[ $k ] ) ) {
				$items[ $k ] = $name;
			}
		}
		foreach ( $this->custom_tabs() as $slug => $tab ) {
			$out    = array();
			$placed = false;
			foreach ( $items as $k => $v ) {
				$out[ $k ] = $v;
				if ( $k === $tab['after'] ) {
					$out[ $slug ] = $tab['title'];
					$placed       = true;
				}
			}
			if ( ! $placed ) {
				// Put it before "Log out" when its anchor is hidden.
				$logout = $out['customer-logout'] ?? null;
				unset( $out['customer-logout'] );
				$out[ $slug ] = $tab['title'];
				if ( null !== $logout ) {
					$out['customer-logout'] = $logout;
				}
			}
			$items = $out;
		}
		return $items;
	}

	public function endpoint_url( $url, $endpoint ) {
		$tabs = $this->custom_tabs();
		if ( isset( $tabs[ $endpoint ] ) && '' !== $tabs[ $endpoint ]['link'] ) {
			return $tabs[ $endpoint ]['link'];
		}
		return $url;
	}

	public function dashboard() {
		$text = trim( (string) $this->get( 'dashboard_text', '' ) );
		if ( '' !== $text ) {
			$user = wp_get_current_user();
			$name = $user->first_name ? $user->first_name : $user->display_name;
			$text = str_replace( '{name}', esc_html( $name ), wp_kses_post( $text ) );
			echo '<div class="tf-account-dashboard">' . do_shortcode( wpautop( $text ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- kses'd.
		}
		if ( $this->get( 'dashboard_replace', false ) ) {
			echo '<style>.woocommerce-MyAccount-content > p:not(.woocommerce-info){display:none}.woocommerce-MyAccount-content .tf-account-dashboard p{display:block}</style>';
		}
	}

	/** Hidden tabs shouldn't be reachable by typing their address either. */
	public function block_hidden() {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		foreach ( (array) $this->get( 'hide', array() ) as $k ) {
			if ( 'customer-logout' !== $k && is_wc_endpoint_url( $k ) ) {
				wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
				exit;
			}
		}
	}
}

return new TF_Mod_Store_My_Account();
