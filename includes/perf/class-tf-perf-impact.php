<?php
/**
 * Performance impact tracking: every performance change (AI proposal that
 * an admin approved, or a one-click fix) is recorded with a “before”
 * PageSpeed snapshot, re-measured a few minutes after the cache has been
 * rebuilt, and kept with its before/after numbers. Also builds the list of
 * suggestions shown to people and AI agents.
 */

defined( 'ABSPATH' ) || exit;

class TF_Perf_Impact {

	const OPTION = 'tf_perf_changes';
	const CRON   = 'tf_perf_measure';
	const DELAY  = 240; // Seconds: time for the cache to clear and preload to re-warm.

	private static $booted = false;

	public static function init() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'terra_firma_proposal_approved', array( __CLASS__, 'on_approved' ) );
		add_action( 'terra_firma_proposal_reverted', array( __CLASS__, 'on_reverted' ) );
		add_action( self::CRON, array( __CLASS__, 'measure' ) );
		add_action( 'terra_firma_proposal_extra', array( __CLASS__, 'proposal_extra' ) );
	}

	/** Extra lines on approval cards: expected effect, baseline, SEO score preview. */
	public static function proposal_extra( $p ) {
		if ( 'post' === $p['type'] && isset( $p['score'] ) ) {
			$now = (int) get_post_meta( (int) $p['post_id'], '_tf_seo_score', true );
			echo '<p class="tf-small tf-scoreline"><strong>' . esc_html__( 'SEO score:', 'terra-firma' ) . '</strong> ' . (int) $p['score']['before'] . ' → <span class="' . ( $p['score']['after'] > $p['score']['before'] ? 'tf-perf-good' : ( $p['score']['after'] < $p['score']['before'] ? 'tf-perf-poor' : '' ) ) . '">' . (int) $p['score']['after'] . '</span>' . ( 'approved' === $p['status'] && $now ? ' · ' . esc_html( sprintf( /* translators: %d: score */ __( 'now %d', 'terra-firma' ), $now ) ) : '' ) . '</p>';
			if ( ! empty( $p['score']['fixed'] ) ) {
				echo '<p class="tf-small tf-muted" style="margin:2px 0 0">✓ ' . esc_html( implode( ' · ✓ ', array_slice( $p['score']['fixed'], 0, 4 ) ) ) . '</p>';
			}
			if ( ! empty( $p['score']['broken'] ) ) {
				echo '<p class="tf-small tf-perf-poor" style="margin:2px 0 0">✗ ' . esc_html( implode( ' · ✗ ', array_slice( $p['score']['broken'], 0, 3 ) ) ) . '</p>';
			}
		}
		if ( 'settings' === $p['type'] ) {
			if ( ! empty( $p['expected'] ) ) {
				echo '<p class="tf-small" style="margin:6px 0 0"><strong>' . esc_html__( 'Expected:', 'terra-firma' ) . '</strong> ' . esc_html( $p['expected'] ) . '</p>';
			}
			if ( ! empty( $p['baseline'] ) ) {
				$b = reset( $p['baseline'] );
				/* translators: 1: score 2: LCP 3: time */
				echo '<p class="tf-small tf-muted" style="margin:2px 0 0">' . esc_html( sprintf( __( 'Measured before: score %1$s, LCP %2$s (%3$s ago). It is re-tested about 4 minutes after approval.', 'terra-firma' ), $b['score'] ?? '—', TF_PSI::fmt( 'lcp', $b['lcp'] ), human_time_diff( (int) $b['time'] ) ) ) . '</p>';
			}
			if ( 'approved' === $p['status'] ) {
				foreach ( self::all() as $c ) {
					if ( $c['proposal'] === $p['id'] ) {
						echo '<p class="tf-small" style="margin:4px 0 0">' . self::impact_line( $c ) . '</p>'; // phpcs:ignore -- escaped inside.
					}
				}
			}
		}
	}

	/** “Score 62 → 81 (+19) · LCP 3.9 s → 2.1 s” or the waiting state. */
	public static function impact_line( $c ) {
		if ( 'waiting' === $c['status'] ) {
			/* translators: %s: time */
			return esc_html( sprintf( __( 'Measuring the result in %s…', 'terra-firma' ), human_time_diff( time(), max( time() + 1, (int) $c['measure'] ) ) ) );
		}
		if ( 'reverted' === $c['status'] ) {
			return esc_html__( 'Reverted.', 'terra-firma' );
		}
		$d = self::deltas( $c );
		if ( ! $d ) {
			return 'failed' === $c['status'] ? esc_html__( 'Couldn’t measure the result.', 'terra-firma' ) : esc_html__( 'Measured (no earlier test to compare with).', 'terra-firma' );
		}
		$parts = array();
		foreach ( array( 'score' => __( 'Score', 'terra-firma' ), 'lcp' => 'LCP', 'tbt' => 'TBT', 'cls' => 'CLS' ) as $k => $l ) {
			if ( ! isset( $d[ $k ] ) ) {
				continue;
			}
			$v       = $d[ $k ];
			$fmt     = 'score' === $k ? function ( $x ) { return (string) (int) $x; } : function ( $x ) use ( $k ) { return TF_PSI::fmt( $k, $x ); };
			$cls     = array( 'better' => 'tf-perf-good', 'worse' => 'tf-perf-poor', 'same' => 'tf-muted' )[ $v['verdict'] ];
			$parts[] = esc_html( $l ) . ' ' . esc_html( $fmt( $v['before'] ) ) . ' → <strong class="' . esc_attr( $cls ) . '">' . esc_html( $fmt( $v['after'] ) ) . '</strong>';
		}
		return implode( ' · ', $parts );
	}

	public static function all() {
		$l = get_option( self::OPTION, array() );
		return is_array( $l ) ? $l : array();
	}

	private static function save( $list ) {
		update_option( self::OPTION, array_slice( array_values( $list ), 0, 60 ), false );
	}

	public static function get( $id ) {
		foreach ( self::all() as $c ) {
			if ( $c['id'] === $id ) {
				return $c;
			}
		}
		return null;
	}

	private static function update( $id, $changes ) {
		$all = self::all();
		foreach ( $all as $i => $c ) {
			if ( $c['id'] === $id ) {
				$all[ $i ] = array_merge( $c, $changes );
				self::save( $all );
				return $all[ $i ];
			}
		}
		return null;
	}

	/** Small, comparable copy of a PageSpeed result. */
	public static function snap( $r ) {
		if ( ! $r ) {
			return null;
		}
		return array(
			'test'  => $r['id'],
			'time'  => (int) $r['time'],
			'score' => isset( $r['score'] ) ? (int) $r['score'] : null,
			'lcp'   => $r['lab']['lcp'] ?? null,
			'cls'   => $r['lab']['cls'] ?? null,
			'tbt'   => $r['lab']['tbt'] ?? null,
			'fcp'   => $r['lab']['fcp'] ?? null,
			'ttfb'  => $r['lab']['ttfb'] ?? null,
		);
	}

	/** Pages to measure: watched pages, at most three. */
	public static function urls() {
		return array_slice( class_exists( 'TF_Mod_Performance_Insights' ) ? TF_Mod_Performance_Insights::watched() : array( home_url( '/' ) ), 0, 3 );
	}

	/** Latest phone result per page, if fresher than $max_age. */
	public static function baseline( $max_age = WEEK_IN_SECONDS ) {
		$latest = TF_PSI::latest();
		$out    = array();
		foreach ( self::urls() as $u ) {
			$r = $latest[ $u . '|mobile' ] ?? null;
			if ( $r && time() - (int) $r['time'] <= $max_age ) {
				$out[ $u ] = self::snap( $r );
			}
		}
		return $out;
	}

	/** Make sure there is a fresh “before” measurement (runs a test if needed; ~30 s). */
	public static function ensure_baseline( $max_age = DAY_IN_SECONDS ) {
		$b = self::baseline( $max_age );
		if ( ! $b ) {
			$u = self::urls()[0];
			$r = TF_PSI::run( $u, 'mobile' );
			if ( ! is_wp_error( $r ) ) {
				$b[ $u ] = self::snap( $r );
			}
		}
		return $b;
	}

	/**
	 * Record a change and schedule the “after” measurement.
	 *
	 * @param array  $changes  module => array( field => value ).
	 * @param string $source   agent | fix | manual.
	 * @param string $label    Short description.
	 */
	public static function record( $changes, $source, $label, $proposal_id = '', $baseline = null, $expected = '' ) {
		$entry = array(
			'id'       => 'c' . strtolower( wp_generate_password( 10, false ) ),
			'time'     => time(),
			'source'   => $source,
			'label'    => (string) $label,
			'expected' => (string) $expected,
			'proposal' => (string) $proposal_id,
			'changes'  => $changes,
			'before'   => null !== $baseline ? $baseline : self::baseline(),
			'after'    => array(),
			'status'   => 'waiting',
			'measure'  => time() + self::DELAY,
			'user'     => get_current_user_id(),
		);
		$all = self::all();
		array_unshift( $all, $entry );
		self::save( $all );
		wp_schedule_single_event( $entry['measure'], self::CRON, array( $entry['id'] ) );
		return $entry;
	}

	/** Re-test the pages of a change and store the result (~30 s per page). */
	public static function measure( $id ) {
		$c = self::get( $id );
		if ( ! $c || in_array( $c['status'], array( 'reverted' ), true ) ) {
			return $c;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore
		}
		$urls  = $c['before'] ? array_keys( $c['before'] ) : array( self::urls()[0] );
		$after = array();
		$err   = '';
		foreach ( $urls as $u ) {
			$r = TF_PSI::run( $u, 'mobile' );
			if ( is_wp_error( $r ) ) {
				$err = $r->get_error_message();
				continue;
			}
			$after[ $u ] = self::snap( $r );
		}
		return self::update( $id, array( 'after' => $after, 'status' => $after ? 'measured' : 'failed', 'error' => $err, 'measured' => time() ) );
	}

	/**
	 * Before → after per page and on average.
	 *
	 * @return array score, lcp, cls, tbt, ttfb: array( before, after, change, better )
	 */
	public static function deltas( $c ) {
		$out = array();
		foreach ( array( 'score', 'lcp', 'cls', 'tbt', 'ttfb' ) as $k ) {
			$b = array();
			$a = array();
			foreach ( (array) $c['after'] as $u => $snap ) {
				if ( isset( $c['before'][ $u ][ $k ], $snap[ $k ] ) ) {
					$b[] = (float) $c['before'][ $u ][ $k ];
					$a[] = (float) $snap[ $k ];
				}
			}
			if ( ! $b ) {
				continue;
			}
			$bv        = array_sum( $b ) / count( $b );
			$av        = array_sum( $a ) / count( $a );
			$diff      = $av - $bv;
			$higher_ok = 'score' === $k;
			$noise     = array( 'score' => 3, 'lcp' => 150, 'cls' => 0.02, 'tbt' => 40, 'ttfb' => 80 )[ $k ];
			$out[ $k ] = array(
				'before' => round( $bv, 'cls' === $k ? 3 : 0 ),
				'after'  => round( $av, 'cls' === $k ? 3 : 0 ),
				'change' => round( $diff, 'cls' === $k ? 3 : 0 ),
				'pct'    => $bv ? round( $diff / $bv * 100 ) : null,
				'verdict' => abs( $diff ) < $noise ? 'same' : ( ( $diff > 0 ) === $higher_ok ? 'better' : 'worse' ),
			);
		}
		return $out;
	}

	/** Everything an agent or the page needs about a change. */
	public static function export( $c ) {
		return array(
			'id'          => $c['id'],
			'when'        => gmdate( 'c', (int) $c['time'] ),
			'source'      => $c['source'],
			'label'       => $c['label'],
			'expected'    => $c['expected'],
			'changes'     => $c['changes'],
			'status'      => $c['status'],
			'measure_at'  => 'waiting' === $c['status'] ? gmdate( 'c', (int) $c['measure'] ) : null,
			'has_baseline' => ! empty( $c['before'] ),
			'impact'      => self::deltas( $c ),
			'pages'       => array_keys( (array) ( $c['before'] ? $c['before'] : $c['after'] ) ),
			'note'        => __( 'Lab tests vary by a few points between runs; “same” means the change was within normal variation.', 'terra-firma' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Hooks from the approval queue                                       */
	/* ------------------------------------------------------------------ */

	public static function on_approved( $p ) {
		if ( 'settings' !== ( $p['type'] ?? '' ) ) {
			return;
		}
		$nested = array();
		foreach ( (array) $p['changes'] as $key => $v ) {
			list( $mid, $field ) = array_pad( explode( '.', $key, 2 ), 2, '' );
			$nested[ $mid ][ $field ] = $v;
		}
		$label = $p['reason'] ? wp_trim_words( $p['reason'], 14 ) : __( 'AI-proposed settings change', 'terra-firma' );
		self::record( $nested, 'agent', $label, $p['id'], ! empty( $p['baseline'] ) ? $p['baseline'] : null, (string) ( $p['expected'] ?? '' ) );
	}

	public static function on_reverted( $p ) {
		foreach ( self::all() as $c ) {
			if ( $c['proposal'] && $c['proposal'] === ( $p['id'] ?? '' ) ) {
				self::update( $c['id'], array( 'status' => 'reverted' ) );
			}
		}
	}

	/* ------------------------------------------------------------------ */
	/* Suggestions                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * What to do next, most valuable first. Each: id, title, why, impact,
	 * changes (module => fields, ready to propose/apply) or null when it
	 * needs a person (hosting, images…), and risky.
	 */
	public static function suggestions() {
		$out = array();
		$add = function ( $id, $title, $why, $impact, $changes = null, $risky = false ) use ( &$out ) {
			$out[ $id ] = compact( 'id', 'title', 'why', 'impact', 'changes', 'risky' );
		};
		$on = function ( $m ) {
			return TF_Settings::is_enabled( $m );
		};
		if ( ! $on( 'page_cache' ) && ! ( class_exists( 'TF_Cache' ) && TF_Cache::other_cache_plugin() ) ) {
			$add( 'cache', __( 'Turn on the page cache', 'terra-firma' ), __( 'Pages are built by PHP on every visit. Serving ready-made HTML usually cuts server response time from hundreds of milliseconds to a few.', 'terra-firma' ), 'high', array( 'page_cache' => array( 'enabled' => true ), 'cache_preload' => array( 'enabled' => true ) ) );
		} elseif ( $on( 'page_cache' ) && ! $on( 'cache_preload' ) ) {
			$add( 'preload', __( 'Turn on cache preload', 'terra-firma' ), __( 'Without preload, the first visitor after each change waits for the page to be built.', 'terra-firma' ), 'medium', array( 'cache_preload' => array( 'enabled' => true ) ) );
		}
		if ( ! $on( 'media_optimization' ) ) {
			$add( 'media', __( 'Optimize images and fonts', 'terra-firma' ), __( 'Lazy-loads off-screen images, prioritises the main image, adds missing sizes (layout shift) and makes Google Fonts display immediately.', 'terra-firma' ), 'high', array( 'media_optimization' => array( 'enabled' => true ) ) );
		}
		if ( ! $on( 'file_optimization' ) ) {
			$add( 'files', __( 'Minify CSS and defer JavaScript', 'terra-firma' ), __( 'Stops scripts from blocking the first paint and shrinks CSS.', 'terra-firma' ), 'medium', array( 'file_optimization' => array( 'enabled' => true ) ) );
		}
		// From the latest PageSpeed results.
		foreach ( TF_PSI::latest() as $r ) {
			foreach ( TF_PSI::recommendations( $r ) as $rec ) {
				$add( 'psi-' . $rec['id'], $rec['title'], $rec['label'] . ( $rec['display'] ? ' (' . $rec['display'] . ')' : '' ), $rec['risky'] ? 'medium' : 'high', $rec['manual'] ? null : $rec['changes'], $rec['risky'] );
			}
			$fixes = TF_PSI::fixes();
			foreach ( $r['issues'] as $i ) {
				if ( ! isset( $fixes[ $i['id'] ] ) && $i['savings'] >= 300 ) {
					$add( 'psi-' . $i['id'], $i['title'], __( 'Not something a setting fixes — usually images, the theme or a heavy plugin.', 'terra-firma' ) . ( $i['display'] ? ' ' . $i['display'] : '' ), $i['savings'] >= 1000 ? 'high' : 'medium', null );
				}
			}
		}
		if ( class_exists( 'TF_Object_Cache' ) && ! TF_Object_Cache::active() ) {
			$oc = TF_Object_Cache::detect();
			if ( 'ready' === $oc['verdict'] ) {
				$add( 'object-cache', __( 'Turn on the Redis object cache', 'terra-firma' ), __( 'Redis is already installed on this server. Using it speeds up the dashboard, members and logged-in users, which page caching can’t help.', 'terra-firma' ), 'high', array( 'object_cache' => array( 'enabled' => true ) ) );
			} else {
				$add( 'object-cache', __( 'Add a persistent object cache (Redis)', 'terra-firma' ), TF_Object_Cache::verdict_text( $oc['verdict'], $oc ) . ' ' . __( 'The Object Cache module lists the exact setup steps for this server.', 'terra-firma' ), 'medium', null );
			}
		}
		if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
			/* translators: %s: version */
			$add( 'php', sprintf( __( 'Upgrade PHP (now %s)', 'terra-firma' ), PHP_VERSION ), __( 'Newer PHP versions run WordPress noticeably faster. Ask your host for 8.3.', 'terra-firma' ), 'medium', null );
		}
		if ( ! TF_PSI::history() ) {
			$add( 'test', __( 'Run a first speed test', 'terra-firma' ), __( 'Without a test there’s nothing to compare against.', 'terra-firma' ), 'high', null );
		}
		$rank = array( 'high' => 0, 'medium' => 1, 'low' => 2 );
		uasort( $out, function ( $a, $b ) use ( $rank ) { return ( $rank[ $a['impact'] ] <=> $rank[ $b['impact'] ] ) ?: ( (int) ( null === $a['changes'] ) <=> (int) ( null === $b['changes'] ) ); } );
		// One suggestion per actual change: a PageSpeed finding and a general tip often map to the same setting.
		$seen = array();
		foreach ( $out as $k => $s ) {
			if ( ! $s['changes'] ) {
				continue;
			}
			$sig = md5( wp_json_encode( $s['changes'] ) );
			if ( isset( $seen[ $sig ] ) ) {
				unset( $out[ $k ] );
				continue;
			}
			$seen[ $sig ] = true;
		}
		return array_values( $out );
	}
}
