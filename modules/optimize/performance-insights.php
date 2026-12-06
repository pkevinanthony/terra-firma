<?php
defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/perf/class-tf-psi.php';
require_once TF_DIR . 'includes/seo/class-tf-ai-client.php';
require_once TF_DIR . 'includes/seo/class-tf-seo.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-analyzer.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-proposals.php';

/**
 * Performance Insights: Google PageSpeed tests with Core Web Vitals,
 * one-click fixes mapped to Terra Firma settings, “Explain with AI”, and
 * MCP abilities so an AI agent can check speed, clear the cache and propose
 * settings changes that wait for approval.
 */
class TF_Mod_Performance_Insights extends TF_Module {

	public $id       = 'performance_insights';
	public $category = 'optimize';

	const NS   = 'terra-firma';
	const CRON = 'tf_psi_scheduled';

	public function title() {
		return __( 'Performance Insights & AI', 'terra-firma' );
	}

	public function description() {
		return __( 'Test pages with Google PageSpeed, see Core Web Vitals over time, and fix what it finds with one click. “Explain with AI” turns the report into plain advice, and AI agents can check speed, clear the cache and propose settings changes for your approval.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'pages', 'type' => 'textarea', 'rows' => 3, 'label' => __( 'Pages to watch (one URL per line)', 'terra-firma' ), 'default' => '', 'description' => __( 'Blank watches the home page.', 'terra-firma' ) ),
			array(
				'key'     => 'schedule',
				'type'    => 'select',
				'label'   => __( 'Test watched pages automatically', 'terra-firma' ),
				'options' => array( 'off' => __( 'Off', 'terra-firma' ), 'weekly' => __( 'Weekly', 'terra-firma' ), 'daily' => __( 'Daily', 'terra-firma' ) ),
				'default' => 'weekly',
			),
			array( 'key' => 'psi_key', 'type' => 'password', 'label' => __( 'Google PageSpeed API key (recommended)', 'terra-firma' ), 'default' => '', 'description' => __( 'Google’s shared keyless limit is often used up, which makes tests fail with a 429 error. A free key from Google Cloud (enable the PageSpeed Insights API) gives you your own daily limit. Can also be set as TF_PSI_KEY in wp-config.php.', 'terra-firma' ) ),
			array( 'key' => 'agent_access', 'type' => 'checkbox', 'label' => __( 'Let AI agents connect through MCP (WordPress Abilities API)', 'terra-firma' ), 'default' => true ),
		);
	}

	public function card_extra() {
		if ( TF_Settings::is_enabled( $this->id ) ) {
			echo '<p><a class="tf-btn tf-btn-sm" href="' . esc_url( admin_url( 'admin.php?page=terra-firma-performance' ) ) . '">' . esc_html__( 'Open Performance', 'terra-firma' ) . '</a></p>';
		}
	}

	public function init() {
		add_action( 'wp_ajax_tf_perf_test', array( $this, 'ajax_test' ) );
		add_action( 'wp_ajax_tf_perf_explain', array( $this, 'ajax_explain' ) );
		add_action( self::CRON, array( $this, 'scheduled' ) );
		add_action( 'admin_init', array( $this, 'sync_schedule' ) );
		if ( $this->get( 'agent_access', true ) && function_exists( 'wp_register_ability' ) ) {
			add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
			add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		}
	}

	public static function watched() {
		$lines = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) TF_Settings::get_value( 'performance_insights', 'pages', '' ) ) ) );
		$urls  = array();
		foreach ( $lines as $l ) {
			$u = 0 === strpos( $l, '/' ) ? home_url( $l ) : esc_url_raw( $l );
			if ( $u ) {
				$urls[] = $u;
			}
		}
		return $urls ? array_values( array_unique( $urls ) ) : array( home_url( '/' ) );
	}

	public function sync_schedule() {
		$want = (string) $this->get( 'schedule', 'weekly' );
		$have = wp_next_scheduled( self::CRON ) ? wp_get_schedule( self::CRON ) : 'off';
		if ( $want === $have ) {
			return;
		}
		wp_clear_scheduled_hook( self::CRON );
		if ( 'off' !== $want ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, $want, self::CRON );
		}
	}

	public function scheduled() {
		foreach ( array_slice( self::watched(), 0, 5 ) as $url ) {
			TF_PSI::run( $url, 'mobile' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	public function ajax_test() {
		check_ajax_referer( 'tf_perf', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'terra-firma' ) ), 403 );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore
		}
		$url      = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : home_url( '/' );
		$strategy = isset( $_POST['strategy'] ) ? sanitize_key( wp_unslash( $_POST['strategy'] ) ) : 'mobile';
		$r        = TF_PSI::run( $url, $strategy );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ), 502 );
		}
		wp_send_json_success( array( 'id' => $r['id'], 'score' => $r['score'] ) );
	}

	/** Build the context an AI needs to explain a result. */
	public static function explain_prompt( $result ) {
		$lines = array();
		foreach ( $result['lab'] as $k => $v ) {
			$lines[] = strtoupper( $k ) . ': ' . TF_PSI::fmt( $k, $v ) . ' (' . ( TF_PSI::band( $k, $v ) ? TF_PSI::band( $k, $v ) : 'n/a' ) . ')';
		}
		$field = array();
		foreach ( $result['field'] as $k => $f ) {
			$field[] = strtoupper( $k ) . ': ' . TF_PSI::fmt( $k, $f['value'] ) . ' (' . $f['category'] . ')';
		}
		$issues = array();
		foreach ( array_slice( $result['issues'], 0, 12 ) as $i ) {
			$issues[] = '- [' . $i['id'] . '] ' . $i['title'] . ( $i['display'] ? ' — ' . $i['display'] : '' );
		}
		$settings = array();
		foreach ( array( 'page_cache', 'cache_preload', 'file_optimization', 'media_optimization', 'cdn_cloudflare' ) as $mid ) {
			$m = TF_Settings::module( $mid );
			unset( $m['cf_token'], $m['exclude_urls'], $m['exclude_cookies'], $m['exclude_agents'], $m['ignore_qs'], $m['allow_qs'], $m['defer_exclude'], $m['delay_exclude'], $m['cdn_exclude'], $m['preconnect'], $m['extra'] );
			$settings[] = $mid . ': ' . wp_json_encode( $m ? $m : array( 'enabled' => false ) );
		}
		$host = TF_Cache::host_cache();
		$env  = 'Server: ' . TF_Cache::server() . '; cache mode: ' . TF_Cache::mode() . ( $host ? '; host cache: ' . $host : '' ) . ( TF_Cache::other_cache_plugin() ? '; other cache plugin active: ' . TF_Cache::other_cache_plugin() : '' );

		return "Page: {$result['url']} ({$result['strategy']})\nPerformance score: {$result['score']}/100\n\nLab metrics:\n" . implode( "\n", $lines )
			. "\n\nReal-visitor data (28 days):\n" . ( $field ? implode( "\n", $field ) : 'not enough traffic' )
			. "\n\nFailing Lighthouse audits:\n" . ( $issues ? implode( "\n", $issues ) : 'none' )
			. "\n\nEnvironment: {$env}\n\nCurrent Terra Firma performance settings:\n" . implode( "\n", $settings );
	}

	public function ajax_explain() {
		check_ajax_referer( 'tf_perf', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'terra-firma' ) ), 403 );
		}
		$id     = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$result = TF_PSI::get( $id );
		if ( ! $result ) {
			wp_send_json_error( array( 'message' => __( 'That test result is gone. Run a new test.', 'terra-firma' ) ), 404 );
		}
		$system = 'You are a WordPress performance engineer. Explain PageSpeed results to a busy site owner in plain words and give the few changes that matter most. Terra Firma is the site\'s performance plugin; when a Terra Firma setting fixes something, name it exactly (module → setting). Point out risks (for example, delaying JavaScript can break sliders or forms; test after). Reply with JSON only.';
		$prompt = self::explain_prompt( $result ) . "\n\nReturn {\"summary\": \"two sentences on how the page performs and the main cause\", \"steps\": [{\"title\": \"...\", \"detail\": \"...\", \"impact\": \"high|medium|low\"}]} with 3 to 6 steps in priority order. Include steps outside Terra Firma (image sizes, hosting, heavy plugins or theme) when they matter.";
		$reply  = TF_AI_Client::complete( $system, $prompt, 1200 );
		if ( is_wp_error( $reply ) ) {
			wp_send_json_error( array( 'message' => $reply->get_error_message() ), 502 );
		}
		$data = TF_AI_Client::json( $reply );
		if ( ! $data ) {
			wp_send_json_error( array( 'message' => __( 'The AI reply could not be read. Try again.', 'terra-firma' ) ), 502 );
		}
		$steps = array();
		foreach ( array_slice( (array) ( $data['steps'] ?? array() ), 0, 8 ) as $s ) {
			$steps[] = array(
				'title'  => sanitize_text_field( $s['title'] ?? '' ),
				'detail' => sanitize_text_field( $s['detail'] ?? '' ),
				'impact' => in_array( $s['impact'] ?? '', array( 'high', 'medium', 'low' ), true ) ? $s['impact'] : 'medium',
			);
		}
		wp_send_json_success( array( 'summary' => sanitize_text_field( $data['summary'] ?? '' ), 'steps' => $steps ) );
	}

	/* ------------------------------------------------------------------ */
	/* Abilities (MCP)                                                     */
	/* ------------------------------------------------------------------ */

	public function register_category() {
		wp_register_ability_category(
			'terra-firma-performance',
			array(
				'label'       => __( 'Terra Firma Performance', 'terra-firma' ),
				'description' => __( 'Check site speed and the page cache, clear the cache, and propose performance settings that a site admin approves.', 'terra-firma' ),
			)
		);
	}

	private function meta( $readonly, $destructive = false ) {
		return array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true ),
			'annotations'  => array(
				'readonly'    => $readonly,
				'destructive' => $destructive,
				'idempotent'  => $readonly,
			),
		);
	}

	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	public function register_abilities() {
		$ns    = self::NS;
		$empty = array( 'type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false );

		wp_register_ability(
			"$ns/perf-status",
			array(
				'label'               => __( 'Performance status', 'terra-firma' ),
				'description'         => __( 'Page cache status (mode, hit rate, cached pages, size, last clear), preload progress, the server environment and any conflicting cache, current performance settings, the latest PageSpeed results for watched pages, and recommended settings fixes. Call this first.', 'terra-firma' ),
				'category'            => 'terra-firma-performance',
				'input_schema'        => $empty,
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_status' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => $this->meta( true ),
			)
		);

		wp_register_ability(
			"$ns/perf-test-page",
			array(
				'label'               => __( 'Test a page with PageSpeed Insights', 'terra-firma' ),
				'description'         => __( 'Runs Google PageSpeed Insights (Lighthouse) on one page of this site and returns the score, Core Web Vitals (lab and real-visitor), failing audits and which Terra Firma settings would fix them. Takes 10–40 seconds.', 'terra-firma' ),
				'category'            => 'terra-firma-performance',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'url'      => array( 'type' => 'string', 'description' => 'Full URL or a path like /about. Defaults to the home page.' ),
						'strategy' => array( 'type' => 'string', 'enum' => array( 'mobile', 'desktop' ), 'default' => 'mobile' ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_test' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => $this->meta( true ),
			)
		);

		wp_register_ability(
			"$ns/perf-clear-cache",
			array(
				'label'               => __( 'Clear the page cache', 'terra-firma' ),
				'description'         => __( 'Clears the whole page cache (and Cloudflare, if connected) or just the given URLs, then preloading re-warms them. Safe: pages are rebuilt on the next visit.', 'terra-firma' ),
				'category'            => 'terra-firma-performance',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'urls' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Omit to clear everything.' ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_clear' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => array_merge( $this->meta( false ), array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ) ) ),
			)
		);

		$props = array();
		foreach ( TF_SEO_Proposals::settings_allowed() as $mid ) {
			$props[ $mid ] = array( 'type' => 'object', 'description' => 'Field => value. Use "enabled" to switch the module on or off. See perf-status for field names.' );
		}
		wp_register_ability(
			"$ns/perf-propose-settings",
			array(
				'label'               => __( 'Propose performance settings', 'terra-firma' ),
				'description'         => __( 'Suggests changes to Terra Firma performance modules (page_cache, cache_preload, file_optimization, media_optimization, cdn_cloudflare, database_cleanup). Changes wait in an approval queue on the Performance page; nothing changes until an admin approves. Always include a reason. Secrets such as API tokens can’t be set this way.', 'terra-firma' ),
				'category'            => 'terra-firma-performance',
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'changes', 'reason' ),
					'additionalProperties' => false,
					'properties'           => array(
						'changes' => array( 'type' => 'object', 'additionalProperties' => false, 'properties' => $props ),
						'reason'  => array( 'type' => 'string', 'description' => 'One or two sentences the reviewer will read.' ),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( $this, 'ab_propose' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => $this->meta( false ),
			)
		);
	}

	/** Field list for agents, without secrets. */
	private static function settings_snapshot() {
		$out = array();
		foreach ( TF_SEO_Proposals::settings_allowed() as $mid ) {
			$module = TF_Plugin::instance()->module( $mid );
			if ( ! $module ) {
				continue;
			}
			$fields = array();
			foreach ( $module->fields() as $f ) {
				if ( in_array( $f['key'], TF_SEO_Proposals::SECRET_FIELDS, true ) ) {
					continue;
				}
				$fields[ $f['key'] ] = array(
					'label' => wp_strip_all_tags( $f['label'] ),
					'type'  => $f['type'],
					'value' => TF_Settings::get_value( $mid, $f['key'], $f['default'] ?? null ),
				) + ( isset( $f['options'] ) ? array( 'options' => array_keys( $f['options'] ) ) : array() );
			}
			$out[ $mid ] = array(
				'title'   => $module->title(),
				'enabled' => TF_Settings::is_enabled( $mid ),
				'fields'  => $fields,
			);
		}
		return $out;
	}

	private static function export_result( $r ) {
		$r['tested_at']       = gmdate( 'c', (int) $r['time'] );
		$r['recommendations'] = TF_PSI::recommendations( $r );
		unset( $r['time'] );
		return $r;
	}

	public function ab_status() {
		$stats  = TF_Cache::stats();
		$latest = array();
		foreach ( TF_PSI::latest() as $r ) {
			$latest[] = self::export_result( $r );
		}
		return array(
			'cache'        => array(
				'mode'           => TF_Cache::mode(),
				'mode_explained' => array(
					'dropin' => 'Fastest: served by advanced-cache.php before WordPress loads.',
					'plugin' => 'Served by the plugin early in WordPress; slower than the drop-in.',
					'paused' => 'Turned on but paused (maintenance mode or password protection is on).',
					'off'    => 'Page cache is off.',
				)[ TF_Cache::mode() ] ?? '',
				'hit_rate_pct'   => $stats['hit_rate'],
				'cached_pages'   => $stats['pages'],
				'size_bytes'     => $stats['bytes'],
				'last_clear'     => $stats['last_purge'],
				'preload'        => class_exists( 'TF_Mod_Cache_Preload' ) ? TF_Mod_Cache_Preload::progress() : null,
			),
			'environment'  => array(
				'server'             => TF_Cache::server(),
				'host_cache'         => TF_Cache::host_cache(),
				'other_cache_plugin' => TF_Cache::other_cache_plugin(),
				'foreign_dropin'     => TF_Cache::dropin_foreign(),
				'object_cache'       => class_exists( 'TF_Object_Cache' ) ? TF_Object_Cache::summary() : null,
				'opcache'            => function_exists( 'opcache_get_status' ) && is_array( @opcache_get_status( false ) ), // phpcs:ignore
				'php'                => PHP_VERSION,
			),
			'settings'     => self::settings_snapshot(),
			'watched'      => self::watched(),
			'tests'        => $latest,
			'pending_approvals' => TF_SEO_Proposals::count_pending_types( array( 'settings' ) ),
		);
	}

	public function ab_test( $input = array() ) {
		$url = (string) ( $input['url'] ?? '' );
		$url = '' === $url ? home_url( '/' ) : ( 0 === strpos( $url, '/' ) ? home_url( $url ) : $url );
		$r   = TF_PSI::run( $url, (string) ( $input['strategy'] ?? 'mobile' ) );
		return is_wp_error( $r ) ? $r : self::export_result( $r );
	}

	public function ab_clear( $input = array() ) {
		if ( ! TF_Settings::is_enabled( 'page_cache' ) ) {
			return new WP_Error( 'tf_cache_off', __( 'The page cache is off, so there is nothing to clear.', 'terra-firma' ) );
		}
		$urls = array_filter( array_map( 'esc_url_raw', (array) ( $input['urls'] ?? array() ) ) );
		if ( $urls ) {
			foreach ( $urls as $u ) {
				TF_Cache::purge_url( $u );
			}
			do_action( 'terra_firma_cache_purged_urls', $urls );
			return array( 'cleared' => array_values( $urls ) );
		}
		TF_Cache::purge_all( 'AI agent' );
		return array( 'cleared' => 'all', 'preload' => 'restarted' );
	}

	public function ab_propose( $input = array() ) {
		$p = TF_SEO_Proposals::propose_settings( (array) ( $input['changes'] ?? array() ), (string) ( $input['reason'] ?? '' ) );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		return array(
			'proposal_id' => $p['id'],
			'status'      => $p['status'],
			'changes'     => $p['changes'],
			'before'      => $p['before'],
			'review_url'  => admin_url( 'admin.php?page=terra-firma-performance&tab=approvals' ),
		);
	}
}

return new TF_Mod_Performance_Insights();
