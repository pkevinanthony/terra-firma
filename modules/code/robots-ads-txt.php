<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Robots_Ads_Txt extends TF_Module {

	public $id       = 'robots_ads_txt';
	public $category = 'code';

	public function title() {
		return __( 'Manage robots.txt, ads.txt and app-ads.txt', 'terra-firma' );
	}

	public function description() {
		return __( 'Edit these files from here. Only works when no real file with the same name exists in your site’s root folder.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array(
				'key'         => 'robots',
				'type'        => 'textarea',
				'rows'        => 6,
				'label'       => __( 'robots.txt (blank = WordPress default)', 'terra-firma' ),
				'placeholder' => "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php",
				'default'     => '',
			),
			array(
				'key'         => 'ads',
				'type'        => 'textarea',
				'rows'        => 4,
				'label'       => __( 'ads.txt', 'terra-firma' ),
				'placeholder' => 'google.com, pub-0000000000000000, DIRECT, f08c47fec0942fa0',
				'default'     => '',
			),
			array(
				'key'     => 'app_ads',
				'type'    => 'textarea',
				'rows'    => 4,
				'label'   => __( 'app-ads.txt', 'terra-firma' ),
				'default' => '',
			),
		);
	}

	public function card_extra() {
		foreach ( array( 'robots.txt', 'ads.txt', 'app-ads.txt' ) as $f ) {
			if ( file_exists( ABSPATH . $f ) ) {
				/* translators: %s: file name */
				echo '<p class="description tf-warn">' . esc_html( sprintf( __( 'A physical %s exists in the site root, so it overrides this setting.', 'terra-firma' ), $f ) ) . '</p>';
			}
		}
	}

	public function init() {
		add_filter( 'robots_txt', array( $this, 'robots' ), 99, 2 );
		add_action( 'init', array( $this, 'ads' ), 1 );
	}

	public function robots( $output, $public ) {
		$custom = trim( (string) $this->get( 'robots', '' ) );
		return '' !== $custom ? $custom . "\n" : $output;
	}

	public function ads() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		$map  = array(
			$home . '/ads.txt'     => 'ads',
			$home . '/app-ads.txt' => 'app_ads',
		);
		if ( ! isset( $map[ $path ] ) ) {
			return;
		}
		$content = trim( (string) $this->get( $map[ $path ], '' ) );
		if ( '' === $content ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo $content . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text response.
		exit;
	}
}

return new TF_Mod_Robots_Ads_Txt();
