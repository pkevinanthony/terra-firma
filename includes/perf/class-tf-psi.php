<?php
/**
 * PageSpeed Insights (Lighthouse) tests, result history, and the map from
 * Lighthouse findings to the Terra Firma setting that fixes each one.
 */

defined( 'ABSPATH' ) || exit;

class TF_PSI {

	const HISTORY = 'tf_psi_history';
	const KEEP    = 60;

	public static function key() {
		if ( defined( 'TF_PSI_KEY' ) && TF_PSI_KEY ) {
			return (string) TF_PSI_KEY;
		}
		return (string) TF_Settings::get_value( 'performance_insights', 'psi_key', '' );
	}

	/**
	 * Run one test. Takes 10–40 seconds.
	 *
	 * @return array|WP_Error Summarised result (also saved to history).
	 */
	public static function run( $url, $strategy = 'mobile' ) {
		$url = esc_url_raw( $url );
		$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== strtolower( $home ) ) {
			return new WP_Error( 'tf_psi_url', __( 'Only pages on this site can be tested.', 'terra-firma' ) );
		}
		$strategy = 'desktop' === $strategy ? 'desktop' : 'mobile';
		$args     = array(
			'url'      => $url,
			'strategy' => $strategy,
			'category' => 'performance',
		);
		if ( self::key() ) {
			$args['key'] = self::key();
		}
		$res = wp_remote_get(
			add_query_arg( array_map( 'rawurlencode', $args ), 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed' ),
			array( 'timeout' => 90 )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $data ) || empty( $data['lighthouseResult'] ) ) {
			$msg = is_array( $data ) && isset( $data['error']['message'] ) ? $data['error']['message'] : '';
			if ( 429 === $code ) {
				$msg = __( 'Google’s free test limit was reached. Add a PageSpeed API key in Performance Insights to raise it.', 'terra-firma' );
			}
			/* translators: 1: HTTP status 2: message */
			return new WP_Error( 'tf_psi_http', sprintf( __( 'PageSpeed Insights could not test the page (%1$d). %2$s', 'terra-firma' ), $code, $msg ) );
		}
		$result = self::summarise( $data, $url, $strategy );
		self::save( $result );
		return $result;
	}

	/** Reduce the ~1 MB Lighthouse report to what we show and store. */
	public static function summarise( $data, $url, $strategy ) {
		$lh     = $data['lighthouseResult'];
		$audits = (array) ( $lh['audits'] ?? array() );
		$num    = function ( $id ) use ( $audits ) {
			return isset( $audits[ $id ]['numericValue'] ) ? (float) $audits[ $id ]['numericValue'] : null;
		};
		$lab = array(
			'fcp' => $num( 'first-contentful-paint' ),
			'lcp' => $num( 'largest-contentful-paint' ),
			'tbt' => $num( 'total-blocking-time' ),
			'cls' => $num( 'cumulative-layout-shift' ),
			'si'  => $num( 'speed-index' ),
			'ttfb' => $num( 'server-response-time' ),
		);
		$field = array();
		$m     = (array) ( $data['loadingExperience']['metrics'] ?? array() );
		$fmap  = array(
			'LARGEST_CONTENTFUL_PAINT_MS'    => 'lcp',
			'INTERACTION_TO_NEXT_PAINT'      => 'inp',
			'CUMULATIVE_LAYOUT_SHIFT_SCORE'  => 'cls',
			'FIRST_CONTENTFUL_PAINT_MS'      => 'fcp',
			'EXPERIMENTAL_TIME_TO_FIRST_BYTE' => 'ttfb',
		);
		foreach ( $fmap as $k => $short ) {
			if ( isset( $m[ $k ]['percentile'] ) ) {
				$v               = (float) $m[ $k ]['percentile'];
				$field[ $short ] = array(
					'value'    => 'cls' === $short ? $v / 100 : $v,
					'category' => strtolower( (string) ( $m[ $k ]['category'] ?? '' ) ),
				);
			}
		}
		$issues = array();
		foreach ( $audits as $id => $a ) {
			$score = $a['score'] ?? null;
			$mode  = $a['scoreDisplayMode'] ?? '';
			if ( null === $score || in_array( $mode, array( 'notApplicable', 'informative', 'manual', 'error' ), true ) || $score >= 0.9 ) {
				continue;
			}
			if ( in_array( $id, array( 'first-contentful-paint', 'largest-contentful-paint', 'total-blocking-time', 'cumulative-layout-shift', 'speed-index', 'interactive', 'max-potential-fid' ), true ) ) {
				continue;
			}
			$issues[] = array(
				'id'      => $id,
				'title'   => wp_strip_all_tags( (string) ( $a['title'] ?? $id ) ),
				'display' => sanitize_text_field( (string) ( $a['displayValue'] ?? '' ) ),
				'score'   => (float) $score,
				'savings' => isset( $a['details']['overallSavingsMs'] ) ? (int) $a['details']['overallSavingsMs'] : ( isset( $a['metricSavings']['LCP'] ) ? (int) $a['metricSavings']['LCP'] : 0 ),
			);
		}
		usort( $issues, function ( $a, $b ) { return $b['savings'] <=> $a['savings'] ?: $a['score'] <=> $b['score']; } );

		return array(
			'id'       => 't' . substr( md5( $url . $strategy . microtime() ), 0, 10 ),
			'url'      => $url,
			'strategy' => $strategy,
			'time'     => time(),
			'score'    => isset( $lh['categories']['performance']['score'] ) ? (int) round( $lh['categories']['performance']['score'] * 100 ) : null,
			'lab'      => $lab,
			'field'    => $field,
			'issues'   => array_slice( $issues, 0, 20 ),
		);
	}

	public static function history() {
		$h = get_option( self::HISTORY, array() );
		return is_array( $h ) ? $h : array();
	}

	public static function save( $result ) {
		$h = self::history();
		array_unshift( $h, $result );
		update_option( self::HISTORY, array_slice( $h, 0, self::KEEP ), false );
	}

	public static function get( $id ) {
		foreach ( self::history() as $r ) {
			if ( $r['id'] === $id ) {
				return $r;
			}
		}
		return null;
	}

	/** Latest result for each URL + strategy. */
	public static function latest() {
		$out = array();
		foreach ( self::history() as $r ) {
			$k = $r['url'] . '|' . $r['strategy'];
			if ( ! isset( $out[ $k ] ) ) {
				$out[ $k ] = $r;
			}
		}
		return $out;
	}

	/** The result before $result for the same page, for trend arrows. */
	public static function previous( $result ) {
		$seen = false;
		foreach ( self::history() as $r ) {
			if ( $r['id'] === $result['id'] ) {
				$seen = true;
				continue;
			}
			if ( $seen && $r['url'] === $result['url'] && $r['strategy'] === $result['strategy'] ) {
				return $r;
			}
		}
		return null;
	}

	/**
	 * Lighthouse finding → Terra Firma settings that address it.
	 * Each entry: label, changes (module => field => value), note.
	 */
	public static function fixes() {
		return array(
			'server-response-time'      => array(
				'label'   => __( 'Turn on Page Cache so pages are served as ready-made HTML', 'terra-firma' ),
				'changes' => array( 'page_cache' => array( 'enabled' => true ), 'cache_preload' => array( 'enabled' => true ) ),
			),
			'uses-text-compression'     => array(
				'label'   => __( 'Page Cache stores gzip copies; on Nginx also add the server rules shown on this page', 'terra-firma' ),
				'changes' => array( 'page_cache' => array( 'enabled' => true, 'server_rules' => true ) ),
			),
			'render-blocking-resources' => array(
				'label'   => __( 'Defer JavaScript and minify CSS', 'terra-firma' ),
				'changes' => array( 'file_optimization' => array( 'enabled' => true, 'defer_js' => true, 'minify_css' => true ) ),
			),
			'render-blocking-insight'   => array(
				'label'   => __( 'Defer JavaScript and minify CSS', 'terra-firma' ),
				'changes' => array( 'file_optimization' => array( 'enabled' => true, 'defer_js' => true, 'minify_css' => true ) ),
			),
			'unminified-css'            => array(
				'label'   => __( 'Minify CSS files', 'terra-firma' ),
				'changes' => array( 'file_optimization' => array( 'enabled' => true, 'minify_css' => true ) ),
			),
			'unused-javascript'         => array(
				'label'   => __( 'Delay JavaScript until the visitor interacts', 'terra-firma' ),
				'changes' => array( 'file_optimization' => array( 'enabled' => true, 'delay_js' => true ) ),
				'risky'   => true,
			),
			'bootup-time'               => array(
				'label'   => __( 'Delay JavaScript until the visitor interacts', 'terra-firma' ),
				'changes' => array( 'file_optimization' => array( 'enabled' => true, 'delay_js' => true ) ),
				'risky'   => true,
			),
			'mainthread-work-breakdown' => array(
				'label'   => __( 'Delay JavaScript until the visitor interacts', 'terra-firma' ),
				'changes' => array( 'file_optimization' => array( 'enabled' => true, 'delay_js' => true ) ),
				'risky'   => true,
			),
			'offscreen-images'          => array(
				'label'   => __( 'Lazy-load images below the fold', 'terra-firma' ),
				'changes' => array( 'media_optimization' => array( 'enabled' => true, 'lazy_images' => true ) ),
			),
			'unsized-images'            => array(
				'label'   => __( 'Add missing image width and height', 'terra-firma' ),
				'changes' => array( 'media_optimization' => array( 'enabled' => true, 'dimensions' => true ) ),
			),
			'cls-culprits-insight'      => array(
				'label'   => __( 'Add missing image width and height', 'terra-firma' ),
				'changes' => array( 'media_optimization' => array( 'enabled' => true, 'dimensions' => true ) ),
			),
			'lcp-lazy-loaded'           => array(
				'label'   => __( 'Load the top images right away with high priority', 'terra-firma' ),
				'changes' => array( 'media_optimization' => array( 'enabled' => true, 'lcp' => true, 'eager' => 2 ) ),
			),
			'prioritize-lcp-image'      => array(
				'label'   => __( 'Give the main image top download priority', 'terra-firma' ),
				'changes' => array( 'media_optimization' => array( 'enabled' => true, 'lcp' => true ) ),
			),
			'lcp-discovery-insight'     => array(
				'label'   => __( 'Give the main image top download priority', 'terra-firma' ),
				'changes' => array( 'media_optimization' => array( 'enabled' => true, 'lcp' => true ) ),
			),
			'font-display'              => array(
				'label'   => __( 'Show text while Google Fonts load', 'terra-firma' ),
				'changes' => array( 'media_optimization' => array( 'enabled' => true, 'fonts' => 'swap' ) ),
			),
			'font-display-insight'      => array(
				'label'   => __( 'Show text while Google Fonts load', 'terra-firma' ),
				'changes' => array( 'media_optimization' => array( 'enabled' => true, 'fonts' => 'swap' ) ),
			),
			'third-party-facades'       => array(
				'label'   => __( 'Replace YouTube embeds with a preview until clicked', 'terra-firma' ),
				'changes' => array( 'media_optimization' => array( 'enabled' => true, 'youtube' => true, 'lazy_iframes' => true ) ),
			),
			'uses-long-cache-ttl'       => array(
				'label'   => __( 'Long browser caching for static files — add the server rules shown on this page', 'terra-firma' ),
				'changes' => array( 'page_cache' => array( 'enabled' => true, 'server_rules' => true ) ),
				'manual'  => true,
			),
			'cache-insight'             => array(
				'label'   => __( 'Long browser caching for static files — add the server rules shown on this page', 'terra-firma' ),
				'changes' => array( 'page_cache' => array( 'enabled' => true, 'server_rules' => true ) ),
				'manual'  => true,
			),
		);
	}

	/**
	 * Recommendations for a result: only fixes whose settings aren't already on.
	 *
	 * @return array[] id, title, label, changes, risky, manual
	 */
	public static function recommendations( $result ) {
		$fixes = self::fixes();
		$out   = array();
		$seen  = array();
		foreach ( (array) $result['issues'] as $issue ) {
			if ( ! isset( $fixes[ $issue['id'] ] ) ) {
				continue;
			}
			$fix     = $fixes[ $issue['id'] ];
			$pending = array();
			foreach ( $fix['changes'] as $mid => $vals ) {
				foreach ( $vals as $k => $v ) {
					$cur = 'enabled' === $k ? TF_Settings::is_enabled( $mid ) : TF_Settings::get_value( $mid, $k, null );
					if ( $cur != $v ) { // phpcs:ignore Universal.Operators.StrictComparisons
						$pending[ $mid ][ $k ] = $v;
					}
				}
			}
			// When only part of the fix is still off, describe just that part.
			$label = $fix['label'];
			if ( $pending !== $fix['changes'] ) {
				$parts = array();
				foreach ( $pending as $mid => $vals ) {
					$module = TF_Plugin::instance()->module( $mid );
					$title  = $module ? $module->title() : $mid;
					if ( array_key_exists( 'enabled', $vals ) && 1 === count( $vals ) ) {
						/* translators: %s: module name */
						$parts[] = sprintf( __( 'Turn on %s', 'terra-firma' ), $title );
						continue;
					}
					$names = array();
					foreach ( $module ? $module->fields() : array() as $f ) {
						if ( array_key_exists( $f['key'], $vals ) ) {
							$names[] = wp_strip_all_tags( $f['label'] );
						}
					}
					$parts[] = $title . ': ' . implode( '; ', $names );
				}
				$label = implode( ' · ', $parts );
			}
			$sig = md5( wp_json_encode( $pending ) );
			if ( ! $pending || isset( $seen[ $sig ] ) ) {
				continue;
			}
			$seen[ $sig ] = true;
			$out[]        = array(
				'id'      => $issue['id'],
				'title'   => $issue['title'],
				'display' => $issue['display'],
				'label'   => $label,
				'changes' => $pending,
				'risky'   => ! empty( $fix['risky'] ),
				'manual'  => ! empty( $fix['manual'] ),
			);
		}
		return $out;
	}

	/** Pass/needs-work/poor bands, as Google defines them. */
	public static function band( $metric, $value ) {
		if ( null === $value ) {
			return '';
		}
		$t = array(
			'lcp'  => array( 2500, 4000 ),
			'fcp'  => array( 1800, 3000 ),
			'tbt'  => array( 200, 600 ),
			'inp'  => array( 200, 500 ),
			'cls'  => array( 0.1, 0.25 ),
			'si'   => array( 3400, 5800 ),
			'ttfb' => array( 800, 1800 ),
		);
		if ( ! isset( $t[ $metric ] ) ) {
			return '';
		}
		return $value <= $t[ $metric ][0] ? 'good' : ( $value <= $t[ $metric ][1] ? 'ni' : 'poor' );
	}

	public static function fmt( $metric, $value ) {
		if ( null === $value ) {
			return '—';
		}
		if ( 'cls' === $metric ) {
			return number_format_i18n( $value, 2 );
		}
		return $value >= 1000 ? number_format_i18n( $value / 1000, 1 ) . ' s' : number_format_i18n( $value ) . ' ms';
	}
}
