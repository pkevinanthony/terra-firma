<?php
/**
 * Starter setups. A preset only turns modules on and adjusts their settings;
 * it never switches anything off.
 */

defined( 'ABSPATH' ) || exit;

class TF_Presets {

	const CUSTOM = 'tf_custom_presets';

	public static function builtin() {
		return array(
			'blog'     => array(
				'title'       => __( 'Blog', 'terra-firma' ),
				'description' => __( 'Clean admin, comments guarded, faster pages', 'terra-firma' ),
				'icon'        => 'pen',
				'modules'     => array(
					'smaller_components'        => array(),
					'disable_dashboard_widgets' => array(),
					'clean_admin_bar'           => array(),
					'hide_admin_notices'        => array(),
					'content_duplication'       => array(),
					'revisions_heartbeat'       => array(),
					'limit_login_attempts'      => array(),
					'block_user_enumeration'    => array(),
					'disable_xmlrpc'            => array(),
					'captcha'                   => array( 'provider' => 'math', 'forms' => array( 'login', 'comments' ) ),
					'image_upload_control'      => array(),
					'clean_media_filenames'     => array(),
					'external_links_new_tab'    => array(),
					'missed_schedule'           => array(),
				),
			),
			'business' => array(
				'title'       => __( 'Business site', 'terra-firma' ),
				'description' => __( 'Comments off, SMTP, redirects, tidy dashboard', 'terra-firma' ),
				'icon'        => 'briefcase',
				'modules'     => array(
					'disable_comments'          => array( 'scope' => 'all' ),
					'email_smtp'                => array(),
					'redirect_manager'          => array(),
					'redirect_404'              => array(),
					'content_duplication'       => array(),
					'disable_dashboard_widgets' => array(),
					'clean_admin_bar'           => array(),
					'hide_admin_notices'        => array(),
					'smaller_components'        => array(),
					'limit_login_attempts'      => array(),
					'block_user_enumeration'    => array(),
					'disable_xmlrpc'            => array(),
					'svg_upload'                => array(),
					'system_summary'            => array(),
					'search_visibility_status'  => array(),
					'image_upload_control'      => array(),
					'enhance_list_tables'       => array(),
				),
			),
			'store'    => array(
				'title'       => __( 'Store or membership', 'terra-firma' ),
				'description' => __( 'Members kept out of wp-admin, CAPTCHA, avatars', 'terra-firma' ),
				'icon'        => 'people',
				'modules'     => array(
					'dashboard_access'       => array( 'roles' => array( 'subscriber', 'customer' ) ),
					'hide_admin_bar'         => array( 'roles' => array( 'subscriber', 'customer' ) ),
					'captcha'                => array( 'provider' => 'math', 'forms' => array( 'login', 'register', 'lostpass' ) ),
					'limit_login_attempts'   => array(),
					'password_policy'        => array(),
					'local_avatar'           => array(),
					'login_site_identity'    => array(),
					'email_smtp'             => array(),
					'block_user_enumeration' => array(),
					'user_columns'           => array(),
					'disable_xmlrpc'         => array(),
					'smaller_components'     => array(),
					'content_duplication'    => array(),
					'redirect_manager'       => array(),
					'enhance_list_tables'    => array(),
					'system_summary'         => array(),
					'hide_admin_notices'     => array(),
					'database_backup'        => array( 'schedule' => 'daily' ),
					'disable_user_account'   => array(),
				),
			),
			'security' => array(
				'title'       => __( 'Maximum security', 'terra-firma' ),
				'description' => __( '2FA, lockouts, CAPTCHA, XML-RPC off, daily backups', 'terra-firma' ),
				'icon'        => 'shield',
				'modules'     => array(
					'two_factor'             => array( 'roles_required' => array( 'administrator' ) ),
					'captcha'                => array( 'forms' => array( 'login', 'register', 'lostpass' ) ),
					'limit_login_attempts'   => array( 'minutes' => 60 ),
					'password_policy'        => array(),
					'block_user_enumeration' => array(),
					'disable_xmlrpc'         => array(),
					'database_backup'        => array( 'schedule' => 'daily' ),
					'user_columns'           => array(),
					'disable_user_account'   => array(),
					'email_obfuscator'       => array(),
					'search_visibility_status' => array(),
					'system_summary'         => array(),
				),
			),
		);
	}

	public static function custom() {
		$c = get_option( self::CUSTOM, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function get( $id ) {
		$all = self::builtin() + self::custom();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/** Drop role names that don't exist on this site. */
	private static function clean_values( $id, $vals ) {
		foreach ( array( 'roles', 'roles_required', 'roles_allowed' ) as $k ) {
			if ( isset( $vals[ $k ] ) ) {
				$vals[ $k ] = array_values(
					array_filter(
						(array) $vals[ $k ],
						function ( $r ) {
							return (bool) get_role( $r );
						}
					)
				);
			}
		}
		return $vals;
	}

	/**
	 * What applying the preset would do.
	 *
	 * @return array{on: string[], changed: string[], same: int, notes: string[], changes: array}
	 */
	public static function preview( $preset ) {
		$plugin  = TF_Plugin::instance();
		$out     = array( 'on' => array(), 'changed' => array(), 'same' => 0, 'notes' => array(), 'changes' => array() );
		foreach ( $preset['modules'] as $id => $vals ) {
			$m = $plugin->module( $id );
			if ( ! $m ) {
				continue;
			}
			$vals    = self::clean_values( $id, (array) $vals );
			$current = TF_Settings::module( $id );
			$enabled = ! empty( $current['enabled'] );
			$diff    = array();
			foreach ( $vals as $k => $v ) {
				$cur = array_key_exists( $k, $current ) ? $current[ $k ] : null;
				if ( $cur != $v ) { // phpcs:ignore Universal.Operators.StrictComparisons
					$diff[ $k ] = $v;
				}
			}
			if ( ! $enabled ) {
				$out['on'][] = $m->title();
			} elseif ( $diff ) {
				$out['changed'][] = $m->title();
			} else {
				$out['same']++;
				continue;
			}
			$out['changes'][ $id ] = array_merge( array( 'enabled' => true ), $vals );

			if ( 'two_factor' === $id && ! empty( $vals['roles_required'] ) ) {
				$out['notes'][] = __( 'Administrators (including you) will be asked to set up two-factor login right after applying.', 'terra-firma' );
			}
			if ( 'email_smtp' === $id && '' === (string) TF_Settings::get_value( 'email_smtp', 'mailer', '' ) ) {
				$out['notes'][] = __( 'Email Delivery needs a mailer and its credentials before it does anything.', 'terra-firma' );
			}
			if ( 'dashboard_access' === $id ) {
				$out['notes'][] = __( 'Subscribers and customers will no longer be able to open wp-admin.', 'terra-firma' );
			}
		}
		return $out;
	}

	public static function apply( $id ) {
		$preset = self::get( $id );
		if ( ! $preset ) {
			return false;
		}
		$p = self::preview( $preset );
		if ( ! $p['changes'] ) {
			return true;
		}
		/* translators: %s: preset name */
		TF_History::$context = sprintf( __( 'Applied preset “%s”', 'terra-firma' ), $preset['title'] );
		TF_Settings::apply_changes( $p['changes'] );
		return true;
	}

	/** Save the currently active modules and their settings as a preset. */
	public static function save_current( $name ) {
		$modules = array();
		foreach ( TF_Settings::all()['modules'] as $id => $vals ) {
			if ( ! empty( $vals['enabled'] ) && TF_Plugin::instance()->module( $id ) ) {
				unset( $vals['enabled'] );
				// Secrets don't travel with presets.
				foreach ( TF_Plugin::instance()->module( $id )->fields() as $f ) {
					if ( 'password' === ( $f['type'] ?? '' ) ) {
						unset( $vals[ $f['key'] ] );
					}
				}
				$modules[ $id ] = $vals;
			}
		}
		$custom  = self::custom();
		$key     = 'custom_' . substr( md5( $name . microtime() ), 0, 8 );
		$custom[ $key ] = array(
			'title'       => $name,
			/* translators: %d: number of modules */
			'description' => sprintf( __( 'Your saved setup · %d modules', 'terra-firma' ), count( $modules ) ),
			'icon'        => 'star',
			'modules'     => $modules,
			'custom'      => true,
		);
		update_option( self::CUSTOM, $custom, false );
		return $key;
	}

	public static function delete_custom( $id ) {
		$custom = self::custom();
		unset( $custom[ $id ] );
		update_option( self::CUSTOM, $custom, false );
	}
}
