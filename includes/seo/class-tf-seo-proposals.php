<?php
/**
 * Approval queue for changes proposed by AI agents. Nothing an agent sends
 * goes live until a person approves it (unless auto-approve is switched on
 * for low-risk text fields). Approved changes can be reverted.
 */

defined( 'ABSPATH' ) || exit;

class TF_SEO_Proposals {

	const OPTION = 'tf_seo_proposals';
	const KEEP   = 300;

	/** Fields auto-approve may apply without a person. */
	const LOW_RISK = array( 'title', 'description', 'focus_keyword', 'og_title', 'og_description' );

	public static function all() {
		$p = get_option( self::OPTION, array() );
		return is_array( $p ) ? $p : array();
	}

	private static function save_all( $list ) {
		// Keep every pending item; trim the oldest decided ones.
		if ( count( $list ) > self::KEEP ) {
			$pending = array_filter( $list, function ( $p ) { return 'pending' === $p['status']; } );
			$decided = array_filter( $list, function ( $p ) { return 'pending' !== $p['status']; } );
			$list    = array_merge( $pending, array_slice( $decided, 0, max( 0, self::KEEP - count( $pending ) ) ) );
			usort( $list, function ( $a, $b ) { return $b['created'] <=> $a['created']; } );
		}
		update_option( self::OPTION, array_values( $list ), false );
	}

	public static function get( $id ) {
		foreach ( self::all() as $p ) {
			if ( $p['id'] === $id ) {
				return $p;
			}
		}
		return null;
	}

	public static function count_pending() {
		return count( array_filter( self::all(), function ( $p ) { return 'pending' === $p['status']; } ) );
	}

	public static function list_by_status( $status = '', $types = null ) {
		$all = self::all();
		return array_values(
			array_filter(
				$all,
				function ( $p ) use ( $status, $types ) {
					return ( '' === $status || $p['status'] === $status ) && ( null === $types || in_array( $p['type'], (array) $types, true ) );
				}
			)
		);
	}

	public static function count_pending_types( $types ) {
		return count( self::list_by_status( 'pending', $types ) );
	}

	private static function update( $id, $changes ) {
		$all = self::all();
		foreach ( $all as $i => $p ) {
			if ( $p['id'] === $id ) {
				$all[ $i ] = array_merge( $p, $changes );
				self::save_all( $all );
				return $all[ $i ];
			}
		}
		return null;
	}

	/**
	 * Queue changes to a post's SEO fields.
	 *
	 * @return array|WP_Error The proposal.
	 */
	public static function propose_post( $post_id, $changes, $reason = '', $via = 'agent' ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'tf_seo_no_post', __( 'That post does not exist.', 'terra-firma' ) );
		}
		$fields  = TF_SEO::fields();
		$clean   = array();
		$current = array();
		foreach ( (array) $changes as $k => $v ) {
			if ( ! isset( $fields[ $k ] ) ) {
				continue;
			}
			$new = TF_SEO::clean( $k, $v );
			$old = TF_SEO::get( $post_id, $k );
			if ( $new === $old || ( is_string( $new ) && (string) $old === $new ) ) {
				continue;
			}
			$clean[ $k ]   = $new;
			$current[ $k ] = $old;
		}
		if ( ! $clean ) {
			return new WP_Error( 'tf_seo_no_change', __( 'None of the proposed values differ from what is already set.', 'terra-firma' ) );
		}
		$proposal = array(
			'id'       => 'p' . wp_generate_password( 12, false ),
			'type'     => 'post',
			'post_id'  => (int) $post_id,
			'changes'  => $clean,
			'before'   => $current,
			'reason'   => sanitize_textarea_field( (string) $reason ),
			'via'      => $via,
			'user'     => get_current_user_id(),
			'status'   => 'pending',
			'created'  => time(),
		);
		if ( class_exists( 'TF_SEO_Live' ) ) {
			$pv = TF_SEO_Live::preview( $post_id, $clean );
			if ( ! is_wp_error( $pv ) ) {
				$proposal['score'] = array( 'before' => $pv['before'], 'after' => $pv['after'], 'fixed' => $pv['fixed'], 'broken' => $pv['broken'] );
			}
		}
		$all = self::all();
		array_unshift( $all, $proposal );
		self::save_all( $all );

		if ( 'auto_meta' === TF_Settings::get_value( 'seo_ai', 'approval', 'always' ) && ! array_diff( array_keys( $clean ), self::LOW_RISK ) ) {
			$applied = self::approve( $proposal['id'], true );
			if ( ! is_wp_error( $applied ) ) {
				$proposal = $applied;
			}
		}
		return $proposal;
	}

	/** Queue a new redirect rule for Redirect Manager. */
	public static function propose_redirect( $from, $to, $code = '301', $reason = '' ) {
		$from = '/' . ltrim( sanitize_text_field( (string) $from ), '/' );
		$to   = trim( sanitize_text_field( (string) $to ) );
		$code = in_array( (string) $code, array( '301', '302', '307', '410' ), true ) ? (string) $code : '301';
		if ( '/' === $from || ( '' === $to && '410' !== $code ) ) {
			return new WP_Error( 'tf_seo_bad_redirect', __( 'A redirect needs a “from” path and a destination.', 'terra-firma' ) );
		}
		$proposal = array(
			'id'      => 'p' . wp_generate_password( 12, false ),
			'type'    => 'redirect',
			'post_id' => 0,
			'changes' => array( 'from' => $from, 'to' => $to, 'code' => $code ),
			'before'  => array(),
			'reason'  => sanitize_textarea_field( (string) $reason ),
			'via'     => 'agent',
			'user'    => get_current_user_id(),
			'status'  => 'pending',
			'created' => time(),
		);
		$all = self::all();
		array_unshift( $all, $proposal );
		self::save_all( $all );
		return $proposal;
	}

	/**
	 * Modules an agent may propose settings for. Kept to performance modules
	 * so an agent can't, say, switch off login protection.
	 */
	public static function settings_allowed() {
		return (array) apply_filters( 'terra_firma_agent_settings_modules', array( 'page_cache', 'cache_preload', 'file_optimization', 'media_optimization', 'cdn_cloudflare', 'database_cleanup', 'object_cache' ) );
	}

	/** Fields agents never touch, even inside allowed modules. */
	const SECRET_FIELDS = array( 'cf_token', 'api_key', 'psi_key', 'creds' );

	/**
	 * Queue Terra Firma settings changes.
	 *
	 * @param array $changes module_id => array( field => value, 'enabled' => bool ).
	 * @return array|WP_Error
	 */
	public static function propose_settings( $changes, $reason = '', $via = 'agent', $meta = array() ) {
		$flat   = array();
		$before = array();
		foreach ( (array) $changes as $mid => $vals ) {
			$mid = sanitize_key( $mid );
			if ( ! in_array( $mid, self::settings_allowed(), true ) || ! is_array( $vals ) ) {
				/* translators: %s: module id */
				return new WP_Error( 'tf_settings_module', sprintf( __( 'Agents can’t change the “%s” module.', 'terra-firma' ), $mid ) );
			}
			$module = TF_Plugin::instance()->module( $mid );
			if ( ! $module ) {
				continue;
			}
			$fields = array();
			foreach ( $module->fields() as $f ) {
				$fields[ $f['key'] ] = $f;
			}
			$stored = TF_Settings::module( $mid );
			$stored = $stored ? $stored : array_merge( array( 'enabled' => false ), TF_Settings::defaults( $module ) );
			foreach ( $vals as $k => $v ) {
				$k = sanitize_key( $k );
				if ( in_array( $k, self::SECRET_FIELDS, true ) || ( isset( $fields[ $k ] ) && ( 'password' === $fields[ $k ]['type'] || ! empty( $fields[ $k ]['secret'] ) ) ) ) {
					continue;
				}
				if ( 'enabled' === $k ) {
					$new = (bool) $v;
				} elseif ( isset( $fields[ $k ] ) ) {
					$new = TF_Settings::sanitize_field( $fields[ $k ], $v, $stored[ $k ] ?? ( $fields[ $k ]['default'] ?? '' ), $module );
				} else {
					continue;
				}
				$old = $stored[ $k ] ?? ( 'enabled' === $k ? false : ( $fields[ $k ]['default'] ?? '' ) );
				if ( $new == $old ) { // phpcs:ignore Universal.Operators.StrictComparisons
					continue;
				}
				$flat[ $mid . '.' . $k ]   = $new;
				$before[ $mid . '.' . $k ] = $old;
			}
		}
		if ( ! $flat ) {
			return new WP_Error( 'tf_seo_no_change', __( 'None of the proposed values differ from the current settings.', 'terra-firma' ) );
		}
		$proposal = array(
			'id'      => 'p' . wp_generate_password( 12, false ),
			'type'    => 'settings',
			'post_id' => 0,
			'changes' => $flat,
			'before'  => $before,
			'reason'  => sanitize_textarea_field( (string) $reason ),
			'via'     => $via,
			'user'    => get_current_user_id(),
			'status'  => 'pending',
			'created' => time(),
		) + array_intersect_key( (array) $meta, array_flip( array( 'baseline', 'expected' ) ) );
		$all = self::all();
		array_unshift( $all, $proposal );
		self::save_all( $all );
		return $proposal;
	}

	/** Write flat "module.field" values through the normal settings path. */
	private static function apply_settings( $flat, $context ) {
		$by = array();
		foreach ( (array) $flat as $key => $v ) {
			list( $mid, $field ) = array_pad( explode( '.', $key, 2 ), 2, '' );
			$by[ $mid ][ $field ] = $v;
		}
		TF_History::$context = $context;
		foreach ( $by as $mid => $vals ) {
			$enabled = array_key_exists( 'enabled', $vals ) ? (bool) $vals['enabled'] : null;
			unset( $vals['enabled'] );
			TF_Settings::save_module( $mid, $vals ? $vals : null, $enabled );
		}
		TF_History::$context = '';
	}

	/** @return array|WP_Error */
	/** Approve, then let listeners (impact tracking, scores) know. */
	public static function approve( $id, $auto = false ) {
		$res = self::do_approve( $id, $auto );
		if ( is_array( $res ) && 'approved' === ( $res['status'] ?? '' ) ) {
			do_action( 'terra_firma_proposal_approved', $res );
		}
		return $res;
	}

	private static function do_approve( $id, $auto = false ) {
		$p = self::get( $id );
		if ( ! $p || 'pending' !== $p['status'] ) {
			return new WP_Error( 'tf_seo_not_pending', __( 'That proposal is not waiting for approval.', 'terra-firma' ) );
		}
		if ( 'post' === $p['type'] ) {
			if ( ! $auto && ! current_user_can( 'edit_post', $p['post_id'] ) ) {
				return new WP_Error( 'tf_seo_cap', __( 'You can’t edit that post.', 'terra-firma' ) );
			}
			$before = array();
			foreach ( $p['changes'] as $k => $v ) {
				$before[ $k ] = TF_SEO::get( $p['post_id'], $k );
				TF_SEO::set( $p['post_id'], $k, $v );
			}
			TF_SEO_Analyzer::for_post( $p['post_id'] );
			return self::update( $id, array( 'status' => 'approved', 'before' => $before, 'decided' => time(), 'decided_by' => $auto ? 0 : get_current_user_id(), 'auto' => $auto ) );
		}
		if ( 'redirect' === $p['type'] ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'tf_seo_cap', __( 'Only administrators can approve redirects.', 'terra-firma' ) );
			}
			$rules   = (array) TF_Settings::get_value( 'redirect_manager', 'rules', array() );
			$rules[] = array( 'from' => $p['changes']['from'], 'to' => $p['changes']['to'], 'code' => $p['changes']['code'], 'enabled' => '1' );
			TF_History::$context = sprintf( /* translators: %s: path */ __( 'Approved an AI-proposed redirect from %s', 'terra-firma' ), $p['changes']['from'] );
			TF_Settings::save_module( 'redirect_manager', array( 'rules' => $rules, 'ignore_case' => TF_Settings::get_value( 'redirect_manager', 'ignore_case', true ) ), true );
			return self::update( $id, array( 'status' => 'approved', 'decided' => time(), 'decided_by' => get_current_user_id() ) );
		}
		if ( 'settings' === $p['type'] ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'tf_seo_cap', __( 'Only administrators can approve settings changes.', 'terra-firma' ) );
			}
			$before = array();
			foreach ( array_keys( $p['changes'] ) as $key ) {
				list( $mid, $field ) = array_pad( explode( '.', $key, 2 ), 2, '' );
				$before[ $key ] = 'enabled' === $field ? TF_Settings::is_enabled( $mid ) : TF_Settings::get_value( $mid, $field, $p['before'][ $key ] ?? '' );
			}
			self::apply_settings( $p['changes'], __( 'Approved an AI-proposed settings change', 'terra-firma' ) );
			return self::update( $id, array( 'status' => 'approved', 'before' => $before, 'decided' => time(), 'decided_by' => get_current_user_id() ) );
		}
		return new WP_Error( 'tf_seo_type', __( 'Unknown proposal type.', 'terra-firma' ) );
	}

	public static function reject( $id ) {
		$p = self::get( $id );
		if ( ! $p || 'pending' !== $p['status'] ) {
			return new WP_Error( 'tf_seo_not_pending', __( 'That proposal is not waiting for approval.', 'terra-firma' ) );
		}
		return self::update( $id, array( 'status' => 'rejected', 'decided' => time(), 'decided_by' => get_current_user_id() ) );
	}

	/** Undo an approved change. */
	public static function revert( $id ) {
		$res = self::do_revert( $id );
		if ( is_array( $res ) && 'reverted' === ( $res['status'] ?? '' ) ) {
			do_action( 'terra_firma_proposal_reverted', $res );
		}
		return $res;
	}

	private static function do_revert( $id ) {
		$p = self::get( $id );
		if ( ! $p || 'approved' !== $p['status'] ) {
			return new WP_Error( 'tf_seo_not_approved', __( 'Only approved changes can be reverted.', 'terra-firma' ) );
		}
		if ( 'post' === $p['type'] ) {
			if ( ! current_user_can( 'edit_post', $p['post_id'] ) ) {
				return new WP_Error( 'tf_seo_cap', __( 'You can’t edit that post.', 'terra-firma' ) );
			}
			foreach ( (array) $p['before'] as $k => $v ) {
				TF_SEO::set( $p['post_id'], $k, $v );
			}
			TF_SEO_Analyzer::for_post( $p['post_id'] );
		} elseif ( 'redirect' === $p['type'] ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'tf_seo_cap', __( 'Only administrators can change redirects.', 'terra-firma' ) );
			}
			$rules = array_values(
				array_filter(
					(array) TF_Settings::get_value( 'redirect_manager', 'rules', array() ),
					function ( $r ) use ( $p ) {
						return ! ( $r['from'] === $p['changes']['from'] && $r['to'] === $p['changes']['to'] );
					}
				)
			);
			TF_Settings::save_module( 'redirect_manager', array( 'rules' => $rules, 'ignore_case' => TF_Settings::get_value( 'redirect_manager', 'ignore_case', true ) ), null );
		} elseif ( 'settings' === $p['type'] ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'tf_seo_cap', __( 'Only administrators can change settings.', 'terra-firma' ) );
			}
			self::apply_settings( $p['before'], __( 'Reverted an AI-proposed settings change', 'terra-firma' ) );
		}
		return self::update( $id, array( 'status' => 'reverted', 'decided' => time(), 'decided_by' => get_current_user_id() ) );
	}

	/** Shape for API output. */
	public static function export( $p ) {
		$out = array(
			'id'      => $p['id'],
			'type'    => $p['type'],
			'status'  => $p['status'],
			'changes' => $p['changes'],
			'before'  => $p['before'],
			'reason'  => $p['reason'],
			'created' => gmdate( 'c', (int) $p['created'] ),
		);
		if ( 'post' === $p['type'] ) {
			$out['post_id']    = $p['post_id'];
			$out['post_title'] = get_the_title( $p['post_id'] );
		}
		if ( isset( $p['score'] ) ) {
			$out['seo_score'] = $p['score'];
		}
		if ( ! empty( $p['expected'] ) ) {
			$out['expected'] = $p['expected'];
		}
		return $out;
	}
}
