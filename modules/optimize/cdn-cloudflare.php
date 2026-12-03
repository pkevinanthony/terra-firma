<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_CDN_Cloudflare extends TF_Module {

	public $id       = 'cdn_cloudflare';
	public $category = 'optimize';

	public function title() {
		return __( 'CDN & Cloudflare', 'terra-firma' );
	}

	public function description() {
		return __( 'Serve images, CSS, JavaScript and fonts from your CDN, and clear Cloudflare’s cache automatically whenever Terra Firma clears its own. The Cloudflare token can also live in wp-config.php as <code>TF_CLOUDFLARE_TOKEN</code>.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'cdn_url', 'type' => 'url', 'label' => __( 'CDN address', 'terra-firma' ), 'default' => '', 'placeholder' => 'https://cdn.example.com', 'description' => __( 'Leave blank if you use Cloudflare’s proxy (orange cloud) — it already sits in front of your whole site.', 'terra-firma' ) ),
			array(
				'key'     => 'cdn_types',
				'type'    => 'multicheck',
				'label'   => __( 'Send through the CDN', 'terra-firma' ),
				'options' => array( 'images' => __( 'Images', 'terra-firma' ), 'css' => 'CSS', 'js' => 'JavaScript', 'fonts' => __( 'Fonts', 'terra-firma' ), 'media' => __( 'Video & audio', 'terra-firma' ) ),
				'default' => array( 'images', 'css', 'js', 'fonts' ),
			),
			array( 'key' => 'cdn_exclude', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Never rewrite URLs containing', 'terra-firma' ), 'default' => '' ),
			array( 'key' => 'cf_zone', 'type' => 'text', 'label' => __( 'Cloudflare Zone ID', 'terra-firma' ), 'default' => '', 'description' => __( 'Cloudflare dashboard → your domain → Overview → API section.', 'terra-firma' ) ),
			array( 'key' => 'cf_token', 'type' => 'password', 'label' => __( 'Cloudflare API token (Zone → Cache Purge permission)', 'terra-firma' ), 'default' => '' ),
		);
	}

	private function token() {
		return defined( 'TF_CLOUDFLARE_TOKEN' ) ? (string) TF_CLOUDFLARE_TOKEN : (string) $this->get( 'cf_token', '' );
	}

	public function card_extra() {
		if ( TF_Settings::is_enabled( $this->id ) && $this->token() && $this->get( 'cf_zone', '' ) ) {
			echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_cf_test' ), 'tf_cf_test' ) ) . '">' . esc_html__( 'Test Cloudflare connection', 'terra-firma' ) . '</a></p>';
		}
	}

	public function init() {
		if ( '' !== (string) $this->get( 'cdn_url', '' ) ) {
			add_filter( 'terra_firma_optimize_html', array( $this, 'rewrite' ), 90 );
		}
		add_action( 'terra_firma_cache_purged_all', array( $this, 'cf_purge_all' ) );
		add_action( 'terra_firma_cache_purged_urls', array( $this, 'cf_purge_urls' ) );
		add_action( 'admin_post_tf_cf_test', array( $this, 'cf_test' ) );
		add_action( 'terra_firma_settings_notices', array( $this, 'notice' ) );
	}

	/* CDN rewriting. */

	public function rewrite( $html ) {
		$cdn   = untrailingslashit( (string) $this->get( 'cdn_url', '' ) );
		$types = (array) $this->get( 'cdn_types', array() );
		$ext   = array();
		$map   = array(
			'images' => 'jpe?g|png|gif|webp|avif|svg|ico',
			'css'    => 'css',
			'js'     => 'js|mjs',
			'fonts'  => 'woff2?|ttf|otf|eot',
			'media'  => 'mp4|webm|mp3|ogg|m4a',
		);
		foreach ( $types as $t ) {
			if ( isset( $map[ $t ] ) ) {
				$ext[] = $map[ $t ];
			}
		}
		if ( ! $cdn || ! $ext ) {
			return $html;
		}
		$exclude = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) $this->get( 'cdn_exclude', '' ) ) ) );
		$host    = preg_quote( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '#' );
		$re      = '#(?:https?:)?//' . $host . '(/(?:[^"\'\s)]*/)?(?:wp-content|wp-includes)/[^"\'\s)?]+\.(?:' . implode( '|', $ext ) . '))(\?[^"\'\s)]*)?#i';
		return preg_replace_callback(
			$re,
			function ( $m ) use ( $cdn, $exclude ) {
				foreach ( $exclude as $x ) {
					if ( false !== stripos( $m[0], $x ) ) {
						return $m[0];
					}
				}
				return $cdn . $m[1] . ( $m[2] ?? '' );
			},
			$html
		);
	}

	/* Cloudflare. */

	private function cf( $body ) {
		$zone  = preg_replace( '/[^a-f0-9]/i', '', (string) $this->get( 'cf_zone', '' ) );
		$token = $this->token();
		if ( ! $zone || ! $token ) {
			return new WP_Error( 'tf_cf', __( 'Add your Cloudflare Zone ID and API token.', 'terra-firma' ) );
		}
		$res = wp_remote_post(
			'https://api.cloudflare.com/client/v4/zones/' . $zone . '/purge_cache',
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( empty( $data['success'] ) ) {
			$msg = $data['errors'][0]['message'] ?? __( 'Unknown Cloudflare error.', 'terra-firma' );
			return new WP_Error( 'tf_cf', $msg );
		}
		return true;
	}

	public function cf_purge_all() {
		if ( $this->get( 'cf_zone', '' ) && $this->token() ) {
			$this->cf( array( 'purge_everything' => true ) );
		}
	}

	public function cf_purge_urls( $urls ) {
		if ( ! $this->get( 'cf_zone', '' ) || ! $this->token() ) {
			return;
		}
		foreach ( array_chunk( array_values( array_unique( (array) $urls ) ), 30 ) as $chunk ) {
			$this->cf( array( 'files' => $chunk ) );
		}
	}

	public function cf_test() {
		check_admin_referer( 'tf_cf_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'terra-firma' ) );
		}
		$res = $this->cf( array( 'files' => array( home_url( '/' ) ) ) );
		set_transient( 'tf_cf_test_' . get_current_user_id(), true === $res ? 'ok' : $res->get_error_message(), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=terra-firma-modules#module-cdn_cloudflare' ) );
		exit;
	}

	public function notice() {
		$k = 'tf_cf_test_' . get_current_user_id();
		$r = get_transient( $k );
		if ( false === $r ) {
			return;
		}
		delete_transient( $k );
		if ( 'ok' === $r ) {
			echo '<div class="notice notice-success is-dismissible tf-keep"><p>' . esc_html__( 'Cloudflare connection works — the home page was purged from Cloudflare’s cache.', 'terra-firma' ) . '</p></div>';
		} else {
			/* translators: %s: error */
			echo '<div class="notice notice-error is-dismissible tf-keep"><p>' . esc_html( sprintf( __( 'Cloudflare said: %s', 'terra-firma' ), $r ) ) . '</p></div>';
		}
	}
}

return new TF_Mod_CDN_Cloudflare();
