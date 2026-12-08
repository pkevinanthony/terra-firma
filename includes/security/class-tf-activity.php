<?php
/**
 * Activity log: who did what, when and from where.
 *
 * Stored in its own table ({prefix}tf_activity) so it stays fast with many thousands of entries.
 * TF_Activity::log() is safe to call from anywhere: it does nothing while the Activity Log module is off.
 */

defined( 'ABSPATH' ) || exit;

class TF_Activity {

	const MOD     = 'activity_log';
	const DB_VER  = 1;
	const PURGE   = 'tf_activity_purge';
	const WATCHED = array( 'siteurl', 'home', 'admin_email', 'users_can_register', 'default_role', 'blog_public', 'permalink_structure', 'active_plugins', 'template', 'stylesheet' );

	private static $table_ok = null;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tf_activity';
	}

	public static function on() {
		return class_exists( 'TF_Settings' ) && TF_Settings::is_enabled( self::MOD );
	}

	/** Event names, grouped for the filter. */
	public static function events() {
		return array(
			'login'          => array( 'users', __( 'Signed in', 'terra-firma' ) ),
			'login_failed'   => array( 'users', __( 'Failed sign-in', 'terra-firma' ) ),
			'logout'         => array( 'users', __( 'Signed out', 'terra-firma' ) ),
			'user_created'   => array( 'users', __( 'User created', 'terra-firma' ) ),
			'user_deleted'   => array( 'users', __( 'User deleted', 'terra-firma' ) ),
			'user_updated'   => array( 'users', __( 'User changed', 'terra-firma' ) ),
			'role_changed'   => array( 'users', __( 'Role changed', 'terra-firma' ) ),
			'plugin'         => array( 'software', __( 'Plugin', 'terra-firma' ) ),
			'theme'          => array( 'software', __( 'Theme', 'terra-firma' ) ),
			'core'           => array( 'software', __( 'WordPress updated', 'terra-firma' ) ),
			'content'        => array( 'content', __( 'Content', 'terra-firma' ) ),
			'setting'        => array( 'settings', __( 'Site setting', 'terra-firma' ) ),
			'tf_settings'    => array( 'settings', __( 'Terra Firma settings', 'terra-firma' ) ),
			'ai'             => array( 'ai', __( 'AI agent', 'terra-firma' ) ),
			'security'       => array( 'security', __( 'Security', 'terra-firma' ) ),
		);
	}

	public static function groups() {
		return array(
			'users'    => __( 'Users & sign-ins', 'terra-firma' ),
			'software' => __( 'Plugins, themes & updates', 'terra-firma' ),
			'content'  => __( 'Content', 'terra-firma' ),
			'settings' => __( 'Settings', 'terra-firma' ),
			'ai'       => __( 'AI agents', 'terra-firma' ),
			'security' => __( 'Security', 'terra-firma' ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	public static function install() {
		if ( (int) get_option( 'tf_activity_db' ) >= self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			t int(10) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			login varchar(60) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			event varchar(40) NOT NULL,
			level varchar(10) NOT NULL DEFAULT 'info',
			object varchar(190) NOT NULL DEFAULT '',
			details text NULL,
			PRIMARY KEY  (id),
			KEY t (t),
			KEY event (event),
			KEY user_id (user_id)
			) $c;"
		);
		update_option( 'tf_activity_db', self::DB_VER, true );
		self::$table_ok = null;
	}

	private static function table_ok() {
		if ( null === self::$table_ok ) {
			self::$table_ok = (int) get_option( 'tf_activity_db' ) >= self::DB_VER;
		}
		return self::$table_ok;
	}

	public static function ip() {
		if ( function_exists( 'tf_waf_ip' ) ) {
			return (string) tf_waf_ip();
		}
		return isset( $_SERVER['REMOTE_ADDR'] ) ? preg_replace( '/[^0-9a-fA-F:.]/', '', (string) $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * Record an event.
	 *
	 * @param string $event   Key from events().
	 * @param string $object  What it happened to, e.g. a plugin name or post title.
	 * @param string $details One plain sentence.
	 * @param string $level   info | warning | critical
	 * @param int    $user_id Who did it (default: the signed-in user).
	 */
	public static function log( $event, $object = '', $details = '', $level = 'info', $user_id = null ) {
		if ( ! self::on() || ! self::table_ok() ) {
			return;
		}
		global $wpdb;
		$uid   = null === $user_id ? ( function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0 ) : (int) $user_id;
		$login = '';
		if ( $uid && function_exists( 'get_userdata' ) ) {
			$u     = get_userdata( $uid );
			$login = $u ? $u->user_login : '';
		} elseif ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			$login = 'WP-Cron';
		} elseif ( defined( 'WP_CLI' ) && WP_CLI ) {
			$login = 'WP-CLI';
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				't'       => time(),
				'user_id' => $uid,
				'login'   => substr( (string) $login, 0, 60 ),
				'ip'      => substr( self::ip(), 0, 45 ),
				'event'   => substr( sanitize_key( $event ), 0, 40 ),
				'level'   => in_array( $level, array( 'info', 'warning', 'critical' ), true ) ? $level : 'info',
				'object'  => substr( wp_strip_all_tags( (string) $object ), 0, 190 ),
				'details' => substr( wp_strip_all_tags( (string) $details ), 0, 2000 ),
			)
		);
	}

	/**
	 * Tell a person about a security event: through the Security Alerts module (email + webhook) when it's on,
	 * otherwise by email to the site admin. Identical alerts aren't repeated within an hour.
	 */
	public static function alert( $event, $text, $detail = '' ) {
		if ( class_exists( 'TF_Settings' ) && TF_Settings::is_enabled( 'security_alerts' ) && has_action( 'terra_firma_security_alert' ) ) {
			do_action( 'terra_firma_security_alert', $event, $text, $detail );
			return;
		}
		$key = 'tf_alert_' . md5( $event . $text );
		if ( get_transient( $key ) || ! function_exists( 'wp_mail' ) ) {
			return;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		wp_mail( get_option( 'admin_email' ), sprintf( '[%s] %s', $site, $text ), $text . ( $detail ? "\n\n" . $detail : '' ) . "\n\n— " . home_url() . "\n" . admin_url( 'admin.php?page=terra-firma-security' ) );
	}

	public static function query( $args = array() ) {
		global $wpdb;
		if ( ! self::table_ok() ) {
			return array( 'rows' => array(), 'total' => 0 );
		}
		$a     = wp_parse_args( $args, array( 'group' => '', 'level' => '', 'user' => '', 's' => '', 'page' => 1, 'per' => 50 ) );
		$where = array( '1=1' );
		$vals  = array();
		if ( $a['group'] ) {
			$ev = array_keys(
				array_filter(
					self::events(),
					function ( $e ) use ( $a ) {
						return $e[0] === $a['group'];
					}
				)
			);
			if ( $ev ) {
				$where[] = 'event IN (' . implode( ',', array_fill( 0, count( $ev ), '%s' ) ) . ')';
				$vals    = array_merge( $vals, $ev );
			}
		}
		if ( $a['level'] ) {
			$where[] = 'level = %s';
			$vals[]  = $a['level'];
		}
		if ( '' !== $a['user'] ) {
			$where[] = 'login = %s';
			$vals[]  = $a['user'];
		}
		if ( '' !== $a['s'] ) {
			$like    = '%' . $wpdb->esc_like( $a['s'] ) . '%';
			$where[] = '(object LIKE %s OR details LIKE %s OR ip LIKE %s OR login LIKE %s)';
			array_push( $vals, $like, $like, $like, $like );
		}
		$w     = implode( ' AND ', $where );
		$t     = self::table();
		$per   = max( 1, min( 5000, (int) $a['per'] ) );
		$off   = ( max( 1, (int) $a['page'] ) - 1 ) * $per;
		// phpcs:disable WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE $w", $vals ) : "SELECT COUNT(*) FROM $t WHERE $w" );
		$sql   = "SELECT * FROM $t WHERE $w ORDER BY id DESC LIMIT $per OFFSET $off";
		$rows  = $wpdb->get_results( $vals ? $wpdb->prepare( $sql, $vals ) : $sql, ARRAY_A );
		// phpcs:enable
		return array( 'rows' => (array) $rows, 'total' => $total );
	}

	public static function purge() {
		global $wpdb;
		$days = (int) TF_Settings::get_value( self::MOD, 'keep', 90 );
		if ( $days > 0 && self::table_ok() ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE t < %d', time() - $days * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB
		}
	}

	/* ------------------------------------------------------------------ */
	/* What gets recorded                                                  */
	/* ------------------------------------------------------------------ */

	public static function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'install' ) );
		add_action( self::PURGE, array( __CLASS__, 'purge' ) );
		if ( ! wp_next_scheduled( self::PURGE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PURGE );
		}

		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 10, 2 );
		add_action( 'wp_login_failed', array( __CLASS__, 'on_login_failed' ) );
		add_action( 'wp_logout', array( __CLASS__, 'on_logout' ) );
		add_action( 'user_register', array( __CLASS__, 'on_user_register' ) );
		add_action( 'delete_user', array( __CLASS__, 'on_delete_user' ) );
		add_action( 'set_user_role', array( __CLASS__, 'on_role' ), 10, 3 );
		add_action( 'profile_update', array( __CLASS__, 'on_profile' ), 10, 2 );
		add_action( 'activated_plugin', array( __CLASS__, 'on_plugin_activated' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'on_plugin_deactivated' ) );
		add_action( 'deleted_plugin', array( __CLASS__, 'on_plugin_deleted' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'on_upgrade' ), 10, 2 );
		add_action( 'switch_theme', array( __CLASS__, 'on_theme' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'updated_option', array( __CLASS__, 'on_option' ), 10, 3 );
		add_action( 'update_option_' . TF_OPTION, array( __CLASS__, 'on_tf_settings' ), 30, 2 );
		add_action(
			'terra_firma_login_lockout',
			function ( $ip ) {
				/* translators: %s: IP */
				self::log( 'security', (string) $ip, __( 'Locked out after too many failed sign-ins.', 'terra-firma' ), 'warning', 0 );
			}
		);
		add_action(
			'terra_firma_backup_done',
			function ( $job ) {
				self::log( 'security', (string) ( $job['c']['archive'] ?? '' ), ! empty( $job['encrypted'] ) ? __( 'Backup made (encrypted).', 'terra-firma' ) : __( 'Backup made.', 'terra-firma' ) );
			}
		);
	}

	private static function plugin_name( $file ) {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$path = WP_PLUGIN_DIR . '/' . $file;
		if ( is_file( $path ) ) {
			$d = get_plugin_data( $path, false, false );
			if ( ! empty( $d['Name'] ) ) {
				return $d['Name'] . ( ! empty( $d['Version'] ) ? ' ' . $d['Version'] : '' );
			}
		}
		return (string) $file;
	}

	public static function on_login( $login, $user ) {
		self::log( 'login', $login, '', in_array( 'administrator', (array) $user->roles, true ) ? 'warning' : 'info', $user->ID );
	}

	public static function on_login_failed( $username ) {
		self::log( 'login_failed', (string) $username, __( 'Wrong username or password.', 'terra-firma' ), 'warning', 0 );
	}

	public static function on_logout( $user_id = 0 ) {
		self::log( 'logout', '', '', 'info', (int) $user_id );
	}

	public static function on_user_register( $id ) {
		$u = get_userdata( $id );
		self::log( 'user_created', $u ? $u->user_login : '#' . $id, $u ? implode( ', ', (array) $u->roles ) : '', ( $u && in_array( 'administrator', (array) $u->roles, true ) ) ? 'critical' : 'info' );
	}

	public static function on_delete_user( $id ) {
		$u = get_userdata( $id );
		self::log( 'user_deleted', $u ? $u->user_login : '#' . $id, '', 'warning' );
	}

	public static function on_role( $id, $role, $old ) {
		$u = get_userdata( $id );
		/* translators: 1: old roles, 2: new role */
		self::log( 'role_changed', $u ? $u->user_login : '#' . $id, sprintf( __( '%1$s → %2$s', 'terra-firma' ), implode( ', ', (array) $old ) ? implode( ', ', (array) $old ) : '—', $role ), 'administrator' === $role ? 'critical' : 'warning' );
	}

	public static function on_profile( $id, $old ) {
		$u = get_userdata( $id );
		if ( ! $u || ! $old ) {
			return;
		}
		$what = array();
		if ( $u->user_email !== $old->user_email ) {
			$what[] = __( 'email changed', 'terra-firma' );
		}
		if ( $u->user_pass !== $old->user_pass ) {
			$what[] = __( 'password changed', 'terra-firma' );
		}
		if ( $what ) {
			self::log( 'user_updated', $u->user_login, implode( ', ', $what ), 'warning' );
		}
	}

	public static function on_plugin_activated( $file ) {
		self::log( 'plugin', self::plugin_name( $file ), __( 'Activated', 'terra-firma' ), 'warning' );
	}

	public static function on_plugin_deactivated( $file ) {
		self::log( 'plugin', self::plugin_name( $file ), __( 'Deactivated', 'terra-firma' ), 'warning' );
	}

	public static function on_plugin_deleted( $file, $deleted ) {
		if ( $deleted ) {
			self::log( 'plugin', (string) $file, __( 'Deleted', 'terra-firma' ), 'warning' );
		}
	}

	public static function on_upgrade( $upgrader, $extra ) {
		$type   = $extra['type'] ?? '';
		$action = 'install' === ( $extra['action'] ?? '' ) ? __( 'Installed', 'terra-firma' ) : __( 'Updated', 'terra-firma' );
		if ( 'plugin' === $type ) {
			$files = ! empty( $extra['plugins'] ) ? (array) $extra['plugins'] : ( ! empty( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
			if ( ! $files && isset( $upgrader->new_plugin_data['Name'] ) ) {
				self::log( 'plugin', $upgrader->new_plugin_data['Name'] . ' ' . ( $upgrader->new_plugin_data['Version'] ?? '' ), $action, 'warning' );
			}
			foreach ( $files as $f ) {
				self::log( 'plugin', self::plugin_name( $f ), $action, 'warning' );
			}
		} elseif ( 'theme' === $type ) {
			foreach ( (array) ( $extra['themes'] ?? array( $extra['theme'] ?? '' ) ) as $t ) {
				self::log( 'theme', (string) $t, $action, 'warning' );
			}
		} elseif ( 'core' === $type ) {
			self::log( 'core', 'WordPress ' . get_bloginfo( 'version' ), $action, 'warning' );
		}
	}

	public static function on_theme( $name ) {
		self::log( 'theme', (string) $name, __( 'Activated', 'terra-firma' ), 'warning' );
	}

	private static function tracked( $post ) {
		if ( ! $post || wp_is_post_revision( $post ) || in_array( $post->post_type, array( 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles' ), true ) ) {
			return false;
		}
		$o = get_post_type_object( $post->post_type );
		return $o && ( $o->public || $o->show_ui );
	}

	public static function on_status( $new, $old, $post ) {
		if ( $new === $old || 'auto-draft' === $new || ! self::tracked( $post ) ) {
			return;
		}
		$what = '';
		if ( 'publish' === $new ) {
			$what = __( 'Published', 'terra-firma' );
		} elseif ( 'publish' === $old ) {
			$what = 'trash' === $new ? __( 'Trashed (was published)', 'terra-firma' ) : __( 'Unpublished', 'terra-firma' );
		} elseif ( 'trash' === $new ) {
			$what = __( 'Trashed', 'terra-firma' );
		}
		if ( $what ) {
			$type = get_post_type_object( $post->post_type );
			self::log( 'content', ( $type ? $type->labels->singular_name . ': ' : '' ) . get_the_title( $post ), $what );
		}
	}

	public static function on_delete_post( $id ) {
		$post = get_post( $id );
		if ( self::tracked( $post ) && 'auto-draft' !== $post->post_status ) {
			self::log( 'content', get_the_title( $post ), __( 'Deleted permanently', 'terra-firma' ), 'warning' );
		}
	}

	public static function on_option( $option, $old, $new ) {
		if ( ! in_array( $option, self::WATCHED, true ) || in_array( $option, array( 'active_plugins', 'template', 'stylesheet' ), true ) ) {
			return; // Plugin and theme switches are recorded above.
		}
		$show = function ( $v ) {
			return is_scalar( $v ) ? (string) $v : wp_json_encode( $v );
		};
		self::log( 'setting', $option, $show( $old ) . ' → ' . $show( $new ), in_array( $option, array( 'siteurl', 'home', 'admin_email', 'users_can_register', 'default_role' ), true ) ? 'critical' : 'warning' );
	}

	public static function on_tf_settings( $old, $new ) {
		$o = (array) ( $old['modules'] ?? array() );
		$n = (array) ( $new['modules'] ?? array() );
		$changed = array();
		foreach ( array_unique( array_merge( array_keys( $o ), array_keys( $n ) ) ) as $id ) {
			$a = $o[ $id ] ?? array();
			$b = $n[ $id ] ?? array();
			if ( wp_json_encode( $a ) === wp_json_encode( $b ) ) {
				continue;
			}
			$m     = class_exists( 'TF_Plugin' ) ? TF_Plugin::instance()->module( $id ) : null;
			$title = $m ? $m->title() : $id;
			if ( ! empty( $a['enabled'] ) !== ! empty( $b['enabled'] ) ) {
				$title .= ' (' . ( ! empty( $b['enabled'] ) ? __( 'switched on', 'terra-firma' ) : __( 'switched off', 'terra-firma' ) ) . ')';
			}
			$changed[] = $title;
		}
		if ( $changed ) {
			self::log( 'tf_settings', implode( ', ', array_slice( $changed, 0, 8 ) ) . ( count( $changed ) > 8 ? ' …' : '' ), '' );
		}
	}
}
