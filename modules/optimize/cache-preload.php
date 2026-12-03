<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Cache_Preload extends TF_Module {

	public $id       = 'cache_preload';
	public $category = 'optimize';

	const QUEUE = 'tf_preload_queue';
	const STATE = 'tf_preload_state';
	const HOOK  = 'tf_preload_batch';

	public function title() {
		return __( 'Cache Preload', 'terra-firma' );
	}

	public function description() {
		return __( 'Visits your pages in the background so the cache is already warm when real visitors arrive, and re-caches pages right after you update them. Also lets browsers prefetch links when someone hovers over them.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'batch', 'type' => 'number', 'label' => __( 'Pages per batch (one batch per minute)', 'terra-firma' ), 'default' => 10, 'min' => 1, 'max' => 50, 'description' => __( 'Lower this on small shared hosting.', 'terra-firma' ) ),
			array( 'key' => 'max', 'type' => 'number', 'label' => __( 'Most pages to preload', 'terra-firma' ), 'default' => 1000, 'min' => 10, 'max' => 20000 ),
			array( 'key' => 'archives', 'type' => 'checkbox', 'label' => __( 'Include category and tag pages', 'terra-firma' ), 'default' => true ),
			array( 'key' => 'extra', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Extra URLs to preload (one per line)', 'terra-firma' ), 'default' => '' ),
			array(
				'key'     => 'speculative',
				'type'    => 'select',
				'label'   => __( 'Prefetch links before they’re clicked', 'terra-firma' ),
				'options' => array(
					'default'  => __( 'WordPress default', 'terra-firma' ),
					'moderate' => __( 'On hover (faster page changes)', 'terra-firma' ),
					'off'      => __( 'Off', 'terra-firma' ),
				),
				'default' => 'moderate',
			),
		);
	}

	public function init() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) );
		add_action( self::HOOK, array( $this, 'run_batch' ) );
		add_action( 'terra_firma_preload_start', array( $this, 'start' ) );
		add_action( 'terra_firma_cache_purged_all', array( $this, 'after_purge_all' ) );
		add_action( 'terra_firma_cache_purged_urls', array( $this, 'after_purge_urls' ) );
		add_filter( 'wp_speculation_rules_configuration', array( $this, 'speculation' ) );
		add_action( 'admin_init', array( $this, 'first_run' ) );
	}

	public function schedules( $s ) {
		$s['tf_minute'] = array( 'interval' => 60, 'display' => __( 'Every minute (Terra Firma preload)', 'terra-firma' ) );
		return $s;
	}

	public function speculation( $config ) {
		$mode = (string) $this->get( 'speculative', 'moderate' );
		if ( 'off' === $mode ) {
			return null;
		}
		if ( 'moderate' === $mode && is_array( $config ) ) {
			$config['eagerness'] = 'moderate';
		}
		return $config;
	}

	public function first_run() {
		if ( ! get_option( self::STATE ) && TF_Settings::is_enabled( 'page_cache' ) ) {
			$this->start();
		}
	}

	/** Every URL worth warming, most important first. */
	public function urls() {
		$max  = (int) $this->get( 'max', 1000 );
		$urls = array( home_url( '/' ) );
		if ( get_option( 'page_for_posts' ) ) {
			$urls[] = get_permalink( get_option( 'page_for_posts' ) );
		}
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$ids   = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'posts_per_page'   => $max,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'has_password'     => false,
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		foreach ( $ids as $id ) {
			if ( ! get_post_meta( $id, '_tf_no_cache', true ) && ! get_post_meta( $id, '_tf_seo_noindex', true ) ) {
				$urls[] = get_permalink( $id );
			}
		}
		if ( $this->get( 'archives', true ) ) {
			$terms = get_terms( array( 'taxonomy' => array( 'category', 'post_tag' ), 'hide_empty' => true, 'number' => 300, 'orderby' => 'count', 'order' => 'DESC' ) );
			foreach ( is_array( $terms ) ? $terms : array() as $t ) {
				$l = get_term_link( $t );
				if ( ! is_wp_error( $l ) ) {
					$urls[] = $l;
				}
			}
		}
		foreach ( preg_split( '/\r?\n/', (string) $this->get( 'extra', '' ) ) as $u ) {
			$u = trim( $u );
			if ( $u ) {
				$urls[] = 0 === strpos( $u, '/' ) ? home_url( $u ) : $u;
			}
		}
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$urls = array_filter(
			array_unique( $urls ),
			function ( $u ) use ( $home ) {
				return $u && wp_parse_url( $u, PHP_URL_HOST ) === $home;
			}
		);
		return array_slice( array_values( $urls ), 0, $max );
	}

	private function state( $changes = array() ) {
		$s = get_option( self::STATE, array() );
		$s = is_array( $s ) ? $s : array();
		if ( $changes ) {
			$s = array_merge( $s, $changes );
			update_option( self::STATE, $s, false );
		}
		return $s;
	}

	private function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 5, 'tf_minute', self::HOOK );
		}
	}

	public function start() {
		if ( ! TF_Settings::is_enabled( 'page_cache' ) ) {
			return;
		}
		$urls = $this->urls();
		update_option( self::QUEUE, $urls, false );
		$this->state( array( 'total' => count( $urls ), 'done' => 0, 'errors' => 0, 'started' => time(), 'finished' => 0 ) );
		$this->schedule();
	}

	public function after_purge_all( $reason ) {
		$this->start();
	}

	/** Re-warm updated pages first. */
	public function after_purge_urls( $urls ) {
		$queue = (array) get_option( self::QUEUE, array() );
		$queue = array_values( array_unique( array_merge( (array) $urls, $queue ) ) );
		update_option( self::QUEUE, $queue, false );
		$s = $this->state();
		$this->state( array( 'total' => (int) ( $s['total'] ?? 0 ) + count( (array) $urls ) ) );
		$this->schedule();
	}

	public function run_batch() {
		$queue = (array) get_option( self::QUEUE, array() );
		if ( ! $queue || ! TF_Settings::is_enabled( 'page_cache' ) || TF_Cache::blockers() ) {
			wp_clear_scheduled_hook( self::HOOK );
			if ( ! $queue ) {
				$this->state( array( 'finished' => time() ) );
			}
			return;
		}
		$batch  = array_splice( $queue, 0, max( 1, (int) $this->get( 'batch', 10 ) ) );
		update_option( self::QUEUE, $queue, false );
		$cfg    = tf_cache_config();
		$token  = (string) ( $cfg['token'] ?? '' );
		$mobile = ! empty( $cfg['mobile'] );
		$done   = 0;
		$errors = 0;
		$start  = microtime( true );
		foreach ( $batch as $url ) {
			$agents = array( 'Mozilla/5.0 (compatible; TerraFirmaPreload/1.0)' );
			if ( $mobile ) {
				$agents[] = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile TerraFirmaPreload/1.0';
			}
			foreach ( $agents as $ua ) {
				$res = wp_remote_get(
					$url,
					array(
						'timeout'     => 15,
						'redirection' => 0,
						'user-agent'  => $ua,
						'headers'     => array( 'X-TF-Preload' => $token, 'Accept-Encoding' => 'gzip' ),
						'cookies'     => array(),
						'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
					)
				);
				if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) >= 400 ) {
					$errors++;
				}
			}
			$done++;
			if ( microtime( true ) - $start > 45 ) {
				// Out of time: put the rest back.
				$rest = array_slice( $batch, $done );
				update_option( self::QUEUE, array_merge( $rest, (array) get_option( self::QUEUE, array() ) ), false );
				break;
			}
		}
		$s = $this->state();
		$this->state(
			array(
				'done'     => (int) ( $s['done'] ?? 0 ) + $done,
				'errors'   => (int) ( $s['errors'] ?? 0 ) + $errors,
				'finished' => get_option( self::QUEUE ) ? 0 : time(),
				'last_run' => time(),
			)
		);
	}

	public static function progress() {
		$s     = get_option( self::STATE, array() );
		$queue = (array) get_option( self::QUEUE, array() );
		return array(
			'total'    => (int) ( $s['total'] ?? 0 ),
			'done'     => (int) ( $s['done'] ?? 0 ),
			'errors'   => (int) ( $s['errors'] ?? 0 ),
			'waiting'  => count( $queue ),
			'started'  => (int) ( $s['started'] ?? 0 ),
			'finished' => (int) ( $s['finished'] ?? 0 ),
			'running'  => (bool) $queue,
		);
	}
}

return new TF_Mod_Cache_Preload();
