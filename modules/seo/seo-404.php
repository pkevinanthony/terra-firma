<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/seo/class-tf-seo-404.php';

class TF_Mod_SEO_404 extends TF_Module {

	public $id       = 'seo_404_monitor';
	public $category = 'seo';

	public function title() {
		return __( '404 Monitor', 'terra-firma' );
	}

	public function description() {
		return __( 'Logs every missing page visitors and search engines hit — with hit counts and where they came from — so you can fix broken links or redirect them in one click.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'ignore_probes', 'type' => 'checkbox', 'label' => __( 'Ignore hacking probes (requests for .php, .env, .git, backups and similar)', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'ignore_assets', 'type' => 'checkbox', 'label' => __( 'Ignore missing images, scripts, styles and fonts', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'ignore_bots', 'type' => 'checkbox', 'label' => __( 'Don’t log hits from bots and crawlers', 'terra-firma' ), 'default' => false, 'description' => __( 'Search engine crawlers finding dead links is often exactly what you want to know about, so this is off by default.', 'terra-firma' ) ),
			array( 'key' => 'keep_query', 'type' => 'checkbox', 'label' => __( 'Keep query strings as separate entries', 'terra-firma' ), 'default' => false ),
			array( 'key' => 'ignore', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Never log addresses containing (one per line)', 'terra-firma' ), 'default' => '', 'placeholder' => "/old-campaign/\napple-touch-icon" ),
			array( 'key' => 'keep_days', 'type' => 'number', 'label' => __( 'Forget entries not seen for (days, 0 = keep)', 'terra-firma' ), 'default' => 90, 'min' => 0, 'max' => 3650 ),
		);
	}

	public function card_extra() {
		if ( ! TF_Settings::is_enabled( $this->id ) ) {
			return;
		}
		TF_SEO_404::maybe_install();
		$s = TF_SEO_404::stats();
		/* translators: 1: missing addresses 2: total hits 3: seen this week */
		echo '<p class="tf-muted">' . esc_html( sprintf( __( '%1$s missing addresses logged, %2$s hits in total, %3$s seen in the last 7 days.', 'terra-firma' ), number_format_i18n( $s['urls'] ), number_format_i18n( $s['hits'] ), number_format_i18n( $s['recent'] ) ) ) . '</p>';
		if ( TF_Settings::is_enabled( 'seo_core' ) ) {
			echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-seo&view=404' ) ) . '">' . esc_html__( 'Open the 404 log', 'terra-firma' ) . '</a></p>';
		} else {
			echo '<p class="tf-muted">' . esc_html__( 'Switch on the SEO module to browse the log and redirect entries.', 'terra-firma' ) . '</p>';
		}
	}

	public function init() {
		add_action( 'admin_init', array( 'TF_SEO_404', 'maybe_install' ) );
		add_action( 'template_redirect', array( $this, 'capture' ), 50 );
		add_action( 'tf_404_prune', array( $this, 'prune' ) );
		if ( ! wp_next_scheduled( 'tf_404_prune' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tf_404_prune' );
		}
	}

	public function prune() {
		TF_SEO_404::maybe_install();
		TF_SEO_404::prune( (int) $this->get( 'keep_days', 90 ) );
	}

	private function is_bot( $ua ) {
		return '' === $ua || (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|bingpreview|curl|wget|python|go-http|httpclient|headless|semrush|ahrefs|mj12|dataforseo|petal/i', $ua );
	}

	public function capture() {
		if ( ! is_404() || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' === $uri || strlen( $uri ) > 2000 ) {
			return;
		}
		$path = rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$q    = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		$url  = $this->get( 'keep_query', false ) && '' !== $q ? $path . '?' . $q : $path;
		$url  = sanitize_text_field( $url );
		$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ref  = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';

		if ( $this->get( 'ignore_probes', true ) && preg_match( '#(\.(php\d?|env|git|sql|bak|old|zip|tar|gz|ini|log|asp|aspx|jsp|cgi|ya?ml)(/|$)|/(\.well-known/(?!security)|wp-includes/|cgi-bin/|\.git/|vendor/|node_modules/|wp-content/(?!uploads/)))#i', $path ) ) {
			return;
		}
		if ( $this->get( 'ignore_assets', false ) && preg_match( '/\.(css|js|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|eot|mp4|webm|mp3)$/i', $path ) ) {
			return;
		}
		if ( $this->get( 'ignore_bots', false ) && $this->is_bot( $ua ) ) {
			return;
		}
		foreach ( array_filter( array_map( 'trim', explode( "\n", (string) $this->get( 'ignore', '' ) ) ) ) as $needle ) {
			if ( false !== stripos( $url, $needle ) ) {
				return;
			}
		}
		TF_SEO_404::maybe_install();
		TF_SEO_404::log( $url, $ref, $ua );
	}
}

return new TF_Mod_SEO_404();
