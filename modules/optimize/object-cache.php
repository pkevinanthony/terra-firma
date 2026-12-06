<?php
defined( 'ABSPATH' ) || exit;

class TF_Mod_Object_Cache extends TF_Module {

	public $id       = 'object_cache';
	public $category = 'optimize';

	public function title() {
		return __( 'Object Cache (Redis)', 'terra-firma' );
	}

	public function description() {
		return __( 'Keeps the results of database lookups in Redis, so logged-in users, members, shops and the admin load faster — the pages a page cache can’t help. Checks whether your server is set up for it, connects by itself when it is, and tells you exactly what to install when it isn’t. Emergency off: add <code>define( \'TF_DISABLE_OBJECT_CACHE\', true );</code> to wp-config.php.', 'terra-firma' );
	}

	public function fields() {
		return array(
			array( 'key' => 'status', 'type' => 'custom', 'label' => __( 'Server check', 'terra-firma' ), 'default' => '' ),
			array(
				'key'     => 'connection',
				'secret'  => true, // AI agents can't point the cache at another server.
				'type'    => 'select',
				'label'   => __( 'Finding Redis', 'terra-firma' ),
				'options' => array(
					'auto'   => __( 'Find it automatically (recommended)', 'terra-firma' ),
					'manual' => __( 'I’ll enter the details', 'terra-firma' ),
				),
				'default' => 'auto',
				'description' => __( 'Automatic checks wp-config.php (TF_REDIS_* or WP_REDIS_*), the REDIS_URL environment variable, the usual Unix sockets and port 6379 on this server.', 'terra-firma' ),
			),
			array( 'key' => 'host', 'secret' => true, 'type' => 'text', 'label' => __( 'Host', 'terra-firma' ), 'default' => '127.0.0.1', 'description' => __( 'Only used with “I’ll enter the details”. Use tls://host for an encrypted connection.', 'terra-firma' ) ),
			array( 'key' => 'port', 'secret' => true, 'type' => 'number', 'label' => __( 'Port', 'terra-firma' ), 'default' => 6379, 'min' => 1, 'max' => 65535 ),
			array( 'key' => 'socket', 'secret' => true, 'type' => 'text', 'label' => __( 'Unix socket (instead of host and port)', 'terra-firma' ), 'default' => '', 'placeholder' => '/var/run/redis/redis-server.sock' ),
			array( 'key' => 'password', 'secret' => true, 'type' => 'password', 'label' => __( 'Password', 'terra-firma' ), 'default' => '', 'description' => __( 'Leave blank if Redis has no password.', 'terra-firma' ) ),
			array( 'key' => 'database', 'secret' => true, 'type' => 'number', 'label' => __( 'Database number', 'terra-firma' ), 'default' => 0, 'min' => 0, 'max' => 255 ),
			array( 'key' => 'maxttl', 'type' => 'number', 'label' => __( 'Keep items at most (hours)', 'terra-firma' ), 'default' => 24, 'min' => 0, 'max' => 8760, 'description' => __( 'Items WordPress stores “forever” are refreshed after this long. 0 = no limit.', 'terra-firma' ) ),
			array( 'key' => 'ignored_groups', 'type' => 'textarea', 'rows' => 2, 'label' => __( 'Never store these cache groups in Redis (one per line)', 'terra-firma' ), 'default' => '', 'description' => __( 'Only needed if a plugin misbehaves with a persistent cache. Its data then lasts for one page load, as without Redis.', 'terra-firma' ) ),
		);
	}

	public function init() {
		if ( ! wp_next_scheduled( TF_Object_Cache::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', TF_Object_Cache::CRON );
		}
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/** One notice when the module is on but nothing is caching. */
	public function notice() {
		if ( ! current_user_can( 'manage_options' ) || TF_Object_Cache::ours() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'terra-firma' ) ) {
			return;
		}
		$err = (string) get_option( 'tf_oc_last_error', '' );
		if ( '' === TF_Object_Cache::owner() && $err ) {
			printf(
				'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'Object Cache is on but not running yet.', 'terra-firma' ),
				esc_html( $err ),
				esc_url( admin_url( 'admin.php?page=terra-firma-modules#module-object_cache' ) ),
				esc_html__( 'See what’s needed', 'terra-firma' )
			);
		}
	}

	public function sanitize_custom( $field, $value, $old_value ) {
		return '';
	}

	/** The server check: verdict, setup steps, Redis health and actions. */
	public function render_custom( $field, $name, $value ) {
		if ( 'status' !== $field['key'] ) {
			return;
		}
		$rep   = TF_Object_Cache::detect();
		$v     = $rep['verdict'];
		$color = array(
			'running'  => '#0a7a3d',
			'ready'    => '#0a7a3d',
			'foreign'  => '#2271b1',
			'disabled' => '#8A5A00',
		)[ $v ] ?? '#b32d2e';
		$sum   = TF_Object_Cache::summary();
		$act   = function ( $do, $label, $primary = false ) {
			return sprintf(
				'<a class="button%1$s" href="%2$s">%3$s</a> ',
				$primary ? ' button-primary' : '',
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tf_oc&do=' . $do ), 'tf_oc' ) ),
				esc_html( $label )
			);
		};
		echo '<div class="tf-oc" style="border:1px solid #dcdcde;border-radius:8px;padding:12px 14px;background:#fff">';
		printf( '<p style="margin:0 0 8px"><span style="display:inline-block;width:10px;height:10px;border-radius:50%%;background:%1$s;margin-right:6px"></span><strong>%2$s</strong></p>', esc_attr( $color ), esc_html( TF_Object_Cache::verdict_text( $v, $rep ) ) );

		if ( 'running' === $v && isset( $sum['connected'] ) && ! $sum['connected'] ) {
			echo '<p style="color:#b32d2e;margin:0 0 8px">' . esc_html__( 'Redis isn’t answering right now, so this page load used the normal cache. ', 'terra-firma' ) . esc_html( (string) $sum['error'] ) . '</p>';
		}
		if ( TF_Settings::is_on( $this->id ) && in_array( $v, array( 'needs_extension', 'needs_server', 'needs_password', 'not_writable' ), true ) ) {
			echo '<p class="tf-small" style="margin:0 0 8px">' . esc_html__( 'The module is on. As soon as the server is ready, Terra Firma connects by itself (it checks twice a day, or press “Check again”).', 'terra-firma' ) . '</p>';
		}
		if ( 'ready' === $v && TF_Settings::is_on( $this->id ) && ! TF_Object_Cache::ours() ) {
			$err = (string) get_option( 'tf_oc_last_error', '' );
			if ( $err ) {
				echo '<p style="color:#b32d2e;margin:0 0 8px">' . esc_html( $err ) . '</p>';
			}
		}

		if ( ! empty( $rep['steps'] ) && 'running' !== $v ) {
			echo '<ol style="margin:0 0 10px 18px">';
			foreach ( $rep['steps'] as $s ) {
				echo '<li style="margin-bottom:6px">' . esc_html( $s['text'] );
				if ( ! empty( $s['cmd'] ) ) {
					echo '<br /><code style="display:inline-block;margin-top:4px;padding:4px 8px;user-select:all">' . esc_html( $s['cmd'] ) . '</code>';
				}
				echo '</li>';
			}
			echo '</ol>';
		}

		// What was found.
		$rows = array();
		$ext  = $rep['extension'];
		$rows[] = array( __( 'PHP extension', 'terra-firma' ), $ext['phpredis'] ? 'PhpRedis ' . $ext['phpredis'] : __( 'Not installed', 'terra-firma' ) );
		if ( $rep['endpoint'] ) {
			$ep     = $rep['endpoint'];
			$rows[] = array( __( 'Redis found at', 'terra-firma' ), ( $ep['socket'] ? $ep['socket'] : $ep['host'] . ':' . $ep['port'] ) . ( $ep['database'] ? ' · db ' . (int) $ep['database'] : '' ) . ' (' . $ep['source'] . ')' );
		}
		if ( $rep['server'] ) {
			$s      = $rep['server'];
			$rows[] = array( __( 'Server', 'terra-firma' ), trim( $s['server'] . ' ' . $s['version'] ) . ' · ' . sprintf( __( '%s ms per request', 'terra-firma' ), $s['latency'] ) );
			$rows[] = array( __( 'Memory', 'terra-firma' ), size_format( $s['used'] ) . ' ' . __( 'used', 'terra-firma' ) . ( $s['maxmemory'] ? ' / ' . size_format( $s['maxmemory'] ) . ' (' . $s['policy'] . ')' : ' · ' . __( 'no limit set', 'terra-firma' ) ) );
		}
		if ( ! empty( $sum['stats'] ) && null !== $sum['stats']['hit_rate'] ) {
			$st     = $sum['stats'];
			$rows[] = array( __( 'Hit rate', 'terra-firma' ), $st['hit_rate'] . '% · ' . sprintf( __( '%1$s page loads, %2$s ms of Redis time each', 'terra-firma' ), number_format_i18n( $st['requests'] ), $st['avg_ms'] ) );
		}
		if ( $rows ) {
			echo '<table class="tf-small" style="border-collapse:collapse;margin:0 0 8px">';
			foreach ( $rows as $r ) {
				echo '<tr><td style="padding:2px 12px 2px 0;color:#646970">' . esc_html( $r[0] ) . '</td><td style="padding:2px 0">' . esc_html( $r[1] ) . '</td></tr>';
			}
			echo '</table>';
		}
		foreach ( $rep['warnings'] as $w ) {
			echo '<p class="tf-small" style="margin:0 0 6px;color:#8A5A00">⚠ ' . esc_html( $w ) . '</p>';
		}
		if ( $rep['tried'] && ! $rep['endpoint'] ) {
			echo '<details class="tf-small" style="margin:0 0 8px"><summary>' . esc_html__( 'Where Terra Firma looked', 'terra-firma' ) . '</summary><ul style="margin:6px 0 0 18px">';
			foreach ( $rep['tried'] as $t ) {
				echo '<li>' . esc_html( $t['where'] . ' — ' . $t['source'] . ': ' . ( $t['ok'] ? 'OK' : $t['error'] ) ) . '</li>';
			}
			echo '</ul></details>';
		}

		echo '<p style="margin:8px 0 0">';
		echo $act( 'recheck', __( 'Check again', 'terra-firma' ), ! in_array( $v, array( 'running', 'ready', 'foreign' ), true ) ); // phpcs:ignore -- escaped in $act.
		if ( 'ready' === $v && ! TF_Settings::is_on( $this->id ) ) {
			echo $act( 'enable', __( 'Turn on Object Cache', 'terra-firma' ), true ); // phpcs:ignore
		}
		if ( TF_Object_Cache::active() ) {
			echo $act( 'flush', __( 'Empty object cache', 'terra-firma' ) ); // phpcs:ignore
		}
		if ( ! empty( $sum['stats'] ) ) {
			echo $act( 'reset', __( 'Reset hit rate', 'terra-firma' ) ); // phpcs:ignore
		}
		echo '<span class="tf-small tf-muted">' . esc_html( sprintf( __( 'Checked %s ago', 'terra-firma' ), human_time_diff( (int) $rep['checked'] ) ) ) . '</span>';
		echo '</p></div>';
	}
}

return new TF_Mod_Object_Cache();
