<?php
/**
 * Overview data: security checklist with one-click fixes, a score, stats and
 * things that need attention.
 */

defined( 'ABSPATH' ) || exit;

class TF_Health {

	private static function on( $id ) {
		return TF_Settings::is_enabled( $id );
	}

	private static function val( $id, $key, $default = null ) {
		return TF_Settings::get_value( $id, $key, $default );
	}

	/** @return array[] Each: id, label, detail, ok, weight, action (fix|link), button, confirm, href. */
	public static function checks() {
		$checks = array();

		$req = (array) self::val( 'two_factor', 'roles_required', array() );
		$tfa = self::on( 'two_factor' ) && in_array( 'administrator', $req, true );
		$ext = TF_Meta::conflicts( 'two_factor' );
		$admins = count( get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 50 ) ) );
		$checks[] = array(
			'id'      => 'two_factor_admins',
			'label'   => __( 'Two-factor login for administrators', 'terra-firma' ),
			'detail'  => $tfa ? __( 'Required for every administrator', 'terra-firma' )
				: ( $ext ? sprintf( /* translators: %s: plugin */ __( 'Handled by %s', 'terra-firma' ), $ext[0] )
				: sprintf( /* translators: %d: number of admins */ _n( '%d administrator can log in with a password alone', '%d administrators can log in with a password alone', $admins, 'terra-firma' ), $admins ) ),
			'ok'      => $tfa || (bool) $ext,
			'weight'  => 20,
			'action'  => 'fix',
			'button'  => __( 'Require 2FA', 'terra-firma' ),
			'confirm' => __( 'You’ll be taken to your profile to set up two-factor login right after this. Continue?', 'terra-firma' ),
		);

		$slug  = (string) self::val( 'change_login_url', 'slug', '' );
		$login = self::on( 'change_login_url' ) && '' !== $slug;
		$ext   = TF_Meta::conflicts( 'change_login_url' );
		$checks[] = array(
			'id'     => 'login_url',
			'label'  => __( 'Custom login URL', 'terra-firma' ),
			'detail' => $login ? sprintf( /* translators: %s: path */ __( 'wp-login.php is hidden · you log in at /%s/', 'terra-firma' ), $slug )
				: ( $ext ? sprintf( __( 'Handled by %s', 'terra-firma' ), $ext[0] ) : __( 'Bots can find your login page at wp-login.php', 'terra-firma' ) ),
			'ok'     => $login || (bool) $ext,
			'weight' => 15,
			'action' => 'link',
			'button' => __( 'Set up', 'terra-firma' ),
			'href'   => admin_url( 'admin.php?page=terra-firma-modules#module-change_login_url' ),
		);

		$lla = self::on( 'limit_login_attempts' );
		$ext = TF_Meta::conflicts( 'limit_login_attempts' );
		$checks[] = array(
			'id'     => 'limit_login',
			'label'  => __( 'Limit login attempts', 'terra-firma' ),
			'detail' => $lla ? sprintf( /* translators: 1: attempts 2: minutes */ __( '%1$d tries, then a %2$d-minute lockout', 'terra-firma' ), (int) self::val( 'limit_login_attempts', 'max', 5 ), (int) self::val( 'limit_login_attempts', 'minutes', 20 ) )
				: ( $ext ? sprintf( __( 'Handled by %s', 'terra-firma' ), $ext[0] ) : __( 'Bots can guess passwords without limit', 'terra-firma' ) ),
			'ok'     => $lla || (bool) $ext,
			'weight' => 15,
			'action' => 'fix',
			'button' => __( 'Turn on', 'terra-firma' ),
		);

		$jetpack = isset( TF_Meta::active_plugins()['jetpack/jetpack.php'] );
		$checks[] = array(
			'id'     => 'xmlrpc',
			'label'  => self::on( 'disable_xmlrpc' ) ? __( 'XML-RPC is off', 'terra-firma' ) : __( 'XML-RPC is still open', 'terra-firma' ),
			'detail' => $jetpack ? __( 'Left on because Jetpack needs it', 'terra-firma' ) : __( 'A common brute-force target that most sites don’t need', 'terra-firma' ),
			'ok'     => self::on( 'disable_xmlrpc' ) || $jetpack,
			'weight' => 10,
			'action' => 'fix',
			'button' => __( 'Turn off', 'terra-firma' ),
		);

		$bk_on    = self::on( 'database_backup' );
		$schedule = (string) self::val( 'database_backup', 'schedule', 'off' );
		$ext      = TF_Meta::conflicts( 'database_backup' );
		$daily    = $bk_on && 'daily' === $schedule;
		$checks[] = array(
			'id'     => 'backups',
			'label'  => $bk_on && 'weekly' === $schedule ? __( 'Backups are weekly', 'terra-firma' ) : __( 'Automatic daily backups', 'terra-firma' ),
			'detail' => $daily ? __( 'Database backed up every day', 'terra-firma' )
				: ( $ext ? sprintf( __( 'Handled by %s', 'terra-firma' ), $ext[0] )
				: ( $bk_on && 'weekly' === $schedule ? __( 'Daily is safer if you publish or sell often', 'terra-firma' ) : __( 'No automatic database backups yet', 'terra-firma' ) ) ),
			'ok'     => $daily || (bool) $ext,
			'weight' => 15,
			'action' => 'fix',
			'button' => $bk_on ? __( 'Make daily', 'terra-firma' ) : __( 'Turn on daily', 'terra-firma' ),
		);

		$checks[] = array(
			'id'     => 'user_enum',
			'label'  => __( 'Hide usernames from bots', 'terra-firma' ),
			'detail' => self::on( 'block_user_enumeration' ) ? __( 'Usernames can’t be found through ?author=1 or the REST API', 'terra-firma' ) : __( 'Login names are visible to anyone who looks', 'terra-firma' ),
			'ok'     => self::on( 'block_user_enumeration' ),
			'weight' => 10,
			'action' => 'fix',
			'button' => __( 'Turn on', 'terra-firma' ),
		);

		$checks[] = array(
			'id'     => 'password_policy',
			'label'  => __( 'Strong password rules', 'terra-firma' ),
			'detail' => self::on( 'password_policy' ) ? sprintf( /* translators: %d: length */ __( 'At least %d characters with mixed types', 'terra-firma' ), (int) self::val( 'password_policy', 'min', 12 ) ) : __( 'Users can pick short, weak passwords', 'terra-firma' ),
			'ok'     => self::on( 'password_policy' ),
			'weight' => 15,
			'action' => 'fix',
			'button' => __( 'Turn on', 'terra-firma' ),
		);

		// Not-done first, so the to-do list is on top.
		usort(
			$checks,
			function ( $a, $b ) {
				return (int) $a['ok'] - (int) $b['ok'];
			}
		);
		return $checks;
	}

	public static function score( $checks ) {
		$total = 0;
		$got   = 0;
		foreach ( $checks as $c ) {
			$total += $c['weight'];
			$got   += $c['ok'] ? $c['weight'] : 0;
		}
		return $total ? (int) round( $got / $total * 100 ) : 100;
	}

	public static function verdict( $score ) {
		if ( $score >= 90 ) {
			return __( 'Excellent', 'terra-firma' );
		}
		if ( $score >= 70 ) {
			return __( 'Good', 'terra-firma' );
		}
		if ( $score >= 50 ) {
			return __( 'Fair', 'terra-firma' );
		}
		return __( 'Needs work', 'terra-firma' );
	}

	/** @return bool|string True when fixed, or an error message. */
	public static function fix( $id ) {
		$plugin = TF_Plugin::instance();
		switch ( $id ) {
			case 'two_factor_admins':
				$req   = (array) self::val( 'two_factor', 'roles_required', array() );
				$req[] = 'administrator';
				$changes = array( 'two_factor' => array( 'enabled' => true, 'roles_required' => array_values( array_unique( $req ) ) ) );
				// Admins must be allowed to use it too.
				$allowed = (array) self::val( 'two_factor', 'roles_allowed', array_keys( wp_roles()->get_names() ) );
				if ( ! in_array( 'administrator', $allowed, true ) ) {
					$allowed[] = 'administrator';
				}
				$changes['two_factor']['roles_allowed'] = $allowed;
				$label = __( 'Required two-factor login for administrators', 'terra-firma' );
				break;
			case 'limit_login':
				$changes = array( 'limit_login_attempts' => array( 'enabled' => true ) );
				$label   = __( 'Turned on Limit Login Attempts', 'terra-firma' );
				break;
			case 'xmlrpc':
				$changes = array( 'disable_xmlrpc' => array( 'enabled' => true ) );
				$label   = __( 'Turned off XML-RPC', 'terra-firma' );
				break;
			case 'backups':
				$changes = array( 'database_backup' => array( 'enabled' => true, 'schedule' => 'daily' ) );
				$label   = __( 'Set database backups to daily', 'terra-firma' );
				break;
			case 'user_enum':
				$changes = array( 'block_user_enumeration' => array( 'enabled' => true ) );
				$label   = __( 'Turned on Block Username Discovery', 'terra-firma' );
				break;
			case 'password_policy':
				$changes = array( 'password_policy' => array( 'enabled' => true ) );
				$label   = __( 'Turned on Password Policy', 'terra-firma' );
				break;
			default:
				return __( 'Unknown fix.', 'terra-firma' );
		}
		foreach ( array_keys( $changes ) as $mid ) {
			if ( ! $plugin->module( $mid ) ) {
				return __( 'That module is missing.', 'terra-firma' );
			}
		}
		TF_History::$context = $label;
		TF_Settings::apply_changes( $changes );
		return true;
	}

	/** @return array[] Each: tone (warn|error|info), title, text, link, link_text. */
	public static function attention() {
		$out = array();
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			$out[] = array( 'warn', __( 'Search engines are blocked.', 'terra-firma' ), __( 'Launched sites should allow indexing.', 'terra-firma' ), admin_url( 'options-reading.php' ), __( 'Open Reading settings', 'terra-firma' ) );
		}
		if ( self::on( 'maintenance_mode' ) ) {
			$out[] = array( 'warn', __( 'Maintenance mode is on.', 'terra-firma' ), __( 'Visitors see the maintenance page, not your site.', 'terra-firma' ), admin_url( 'admin.php?page=terra-firma-modules#module-maintenance_mode' ), __( 'Change', 'terra-firma' ) );
		}
		if ( self::on( 'password_protection' ) && '' !== (string) self::val( 'password_protection', 'password', '' ) ) {
			$out[] = array( 'warn', __( 'The whole site is password protected.', 'terra-firma' ), __( 'Visitors need the shared password.', 'terra-firma' ), admin_url( 'admin.php?page=terra-firma-modules#module-password_protection' ), __( 'Change', 'terra-firma' ) );
		}
		if ( self::on( 'disable_updates' ) && ! self::val( 'disable_updates', 'auto_only', true ) && (array) self::val( 'disable_updates', 'what', array() ) ) {
			$out[] = array( 'warn', __( 'Update checks are switched off.', 'terra-firma' ), __( 'You won’t hear about security fixes.', 'terra-firma' ), admin_url( 'admin.php?page=terra-firma-modules#module-disable_updates' ), __( 'Review', 'terra-firma' ) );
		}
		if ( self::on( 'code_snippets' ) && post_type_exists( 'tf_snippet' ) ) {
			$broken = get_posts(
				array(
					'post_type'      => 'tf_snippet',
					'post_status'    => 'any',
					'posts_per_page' => 3,
					'meta_key'       => '_tf_error', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_compare'   => 'EXISTS',
					'no_found_rows'  => true,
				)
			);
			foreach ( $broken as $p ) {
				/* translators: %s: snippet title */
				$out[] = array( 'error', __( 'Snippet switched off:', 'terra-firma' ), sprintf( __( '“%s” has an error.', 'terra-firma' ), get_the_title( $p ) ), get_edit_post_link( $p->ID, 'raw' ), __( 'View snippet', 'terra-firma' ) );
			}
		}
		foreach ( TF_Plugin::instance()->modules() as $id => $m ) {
			if ( ! self::on( $id ) ) {
				continue;
			}
			$c = TF_Meta::conflicts( $id );
			if ( $c ) {
				/* translators: 1: other plugin, 2: module name */
				$out[] = array( 'info', __( 'Overlap:', 'terra-firma' ), sprintf( __( '%1$s is active and also does what %2$s does. Keep one of them.', 'terra-firma' ), $c[0], $m->title() ), admin_url( 'admin.php?page=terra-firma-modules#module-' . $id ), __( 'Review', 'terra-firma' ) );
			}
		}
		return $out;
	}

	/** Lockouts recorded in the last 7 days: [count, distinct IPs]. */
	public static function lockouts_week() {
		$log  = (array) get_option( 'tf_lla_log', array() );
		$recent = array_filter(
			$log,
			function ( $r ) {
				return isset( $r['t'] ) && $r['t'] >= time() - WEEK_IN_SECONDS;
			}
		);
		return array( count( $recent ), count( array_unique( wp_list_pluck( $recent, 'ip' ) ) ) );
	}

	/** Newest backup file time, or 0. */
	/** Newest backup of any kind: database backups and full-site backups. */
	public static function last_backup() {
		$t = 0;
		if ( class_exists( 'TF_Backup' ) ) {
			foreach ( TF_Backup::backups() as $b ) {
				$t = max( $t, (int) $b['time'] );
			}
		}
		$name = (string) get_option( 'tf_backup_dir', '' );
		if ( '' === $name ) {
			return $t;
		}
		$up    = wp_upload_dir( null, false );
		$files = glob( trailingslashit( $up['basedir'] ) . $name . '/*.sql*' );
		foreach ( (array) $files as $f ) {
			$t = max( $t, (int) filemtime( $f ) );
		}
		return $t;
	}
}
