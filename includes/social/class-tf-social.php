<?php
/**
 * Social Feeds engine.
 *
 * Accounts (option tf_social_accounts, not autoloaded), keyed:
 *   ig_{id}   Instagram professional account – token from the Terra Firma Connect hub, renewed here every few weeks.
 *   fb_{id}   Facebook Page – page token from the hub (doesn't expire).
 *   yt_{UC…}  YouTube channel – public RSS feed, no sign-in.
 *   woo       WooCommerce product reviews on this site.
 *
 * Posts for each account live in option tf_social_posts_{key}: only replaced after a successful fetch, so a
 * network outage leaves the last good posts showing. Pictures are copied into uploads/tf-social/{key}/.
 */

defined( 'ABSPATH' ) || exit;

class TF_Social {

	const ACCOUNTS = 'tf_social_accounts';
	const CPT      = 'tf_feed';
	const META     = '_tf_feed';
	const CRON     = 'tf_social_refresh';
	const GRAPH    = 'v24.0';
	const KEEP     = 40; // Posts kept per account.

	public static $opts = array(
		'refresh'  => 'hourly',
		'alert'    => true,
		'alert_to' => '',
		'cap'      => 'edit_pages',
	);

	public static function init( $opts ) {
		self::$opts = array_merge( self::$opts, $opts );
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( 'TF_Social_Render', 'block' ) );
		add_shortcode( 'tf_feed', array( 'TF_Social_Render', 'shortcode' ) );
		add_action( self::CRON, array( __CLASS__, 'refresh_all' ) );
		add_action( 'tf_social_refresh_one', array( __CLASS__, 'refresh' ) );
		add_action( 'init', array( 'TF_Social_Render', 'register_assets' ), 5 );
		self::schedule();
	}

	public static function cap() {
		return in_array( self::$opts['cap'], array( 'edit_pages', 'manage_options' ), true ) ? self::$opts['cap'] : 'edit_pages';
	}

	public static function hub() {
		$url = defined( 'TF_SOCIAL_HUB' ) ? TF_SOCIAL_HUB : 'https://terrafirma.software/wp-json/tfc/v1/';
		return trailingslashit( (string) apply_filters( 'terra_firma_social_hub', $url ) );
	}

	/* ------------------------------------------------------------------ */
	/* Schedule                                                            */
	/* ------------------------------------------------------------------ */

	public static function schedule() {
		$want = in_array( self::$opts['refresh'], array( 'hourly', 'twicedaily', 'daily' ), true ) ? self::$opts['refresh'] : 'hourly';
		$next = wp_get_scheduled_event( self::CRON );
		if ( $next && $next->schedule !== $want ) {
			wp_clear_scheduled_hook( self::CRON );
			$next = false;
		}
		if ( ! $next ) {
			wp_schedule_event( time() + 120, $want, self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/* ------------------------------------------------------------------ */
	/* Post type                                                           */
	/* ------------------------------------------------------------------ */

	public static function register() {
		$cap  = self::cap();
		$caps = 'manage_options' === $cap ? array(
			'edit_post'          => 'manage_options',
			'read_post'          => 'manage_options',
			'delete_post'        => 'manage_options',
			'edit_posts'         => 'manage_options',
			'edit_others_posts'  => 'manage_options',
			'publish_posts'      => 'manage_options',
			'read_private_posts' => 'manage_options',
			'delete_posts'       => 'manage_options',
		) : array();
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'               => __( 'Social Feeds', 'terra-firma' ),
					'singular_name'      => __( 'Social Feed', 'terra-firma' ),
					'add_new'            => __( 'Add feed', 'terra-firma' ),
					'add_new_item'       => __( 'Add social feed', 'terra-firma' ),
					'edit_item'          => __( 'Edit social feed', 'terra-firma' ),
					'search_items'       => __( 'Search feeds', 'terra-firma' ),
					'not_found'          => __( 'No feeds yet.', 'terra-firma' ),
					'not_found_in_trash' => __( 'No feeds in the Trash.', 'terra-firma' ),
					'menu_name'          => __( 'Social Feeds', 'terra-firma' ),
					'all_items'          => __( 'Social Feeds', 'terra-firma' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'terra-firma',
				'show_in_rest'    => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'page',
				'capabilities'    => $caps,
				'map_meta_cap'    => 'manage_options' !== $cap,
			)
		);
	}

	public static function defaults() {
		return array(
			'sources'   => array(),
			'layout'    => 'grid',       // grid | masonry | carousel | list
			'cols'      => array( 4, 3, 2 ), // desktop, tablet, phone
			'count'     => 12,
			'more'      => 1,            // "Load more" button
			'gap'       => 8,
			'radius'    => 6,
			'header'    => 1,
			'caption'   => 'hover',      // hover | below | none
			'stats'     => 1,            // likes / comments / views
			'lightbox'  => 1,
			'autoplay'  => 0,            // carousel only, seconds (0 = off)
			'follow'    => 1,
			'min_stars' => 4,            // reviews
			'hidden'    => array(),
			'shop'      => array(),      // post uid => URL
			'shop_text' => __( 'Shop this', 'terra-firma' ),
		);
	}

	public static function feed( $id ) {
		$d = get_post_meta( (int) $id, self::META, true );
		return self::clean_feed( is_array( $d ) ? $d : array() );
	}

	public static function clean_feed( $d ) {
		$def = self::defaults();
		$d   = array_merge( $def, is_array( $d ) ? $d : array() );
		$acc = self::accounts();
		$out = array(
			'sources'   => array_values( array_intersect( array_map( array( __CLASS__, 'key' ), (array) $d['sources'] ), array_keys( $acc ) ) ),
			'layout'    => in_array( $d['layout'], array( 'grid', 'masonry', 'carousel', 'list' ), true ) ? $d['layout'] : 'grid',
			'cols'      => array(),
			'count'     => max( 1, min( 60, (int) $d['count'] ) ),
			'more'      => $d['more'] ? 1 : 0,
			'gap'       => max( 0, min( 40, (int) $d['gap'] ) ),
			'radius'    => max( 0, min( 30, (int) $d['radius'] ) ),
			'header'    => $d['header'] ? 1 : 0,
			'caption'   => in_array( $d['caption'], array( 'hover', 'below', 'none' ), true ) ? $d['caption'] : 'hover',
			'stats'     => $d['stats'] ? 1 : 0,
			'lightbox'  => $d['lightbox'] ? 1 : 0,
			'autoplay'  => max( 0, min( 20, (int) $d['autoplay'] ) ),
			'follow'    => $d['follow'] ? 1 : 0,
			'min_stars' => max( 1, min( 5, (int) $d['min_stars'] ) ),
			'hidden'    => array_values( array_unique( array_filter( array_map( array( __CLASS__, 'uid' ), (array) $d['hidden'] ) ) ) ),
			'shop'      => array(),
			'shop_text' => sanitize_text_field( (string) $d['shop_text'] ),
		);
		$cols = array_values( (array) $d['cols'] );
		foreach ( array( 0, 1, 2 ) as $i ) {
			$out['cols'][ $i ] = max( 1, min( 8, (int) ( $cols[ $i ] ?? $def['cols'][ $i ] ) ) );
		}
		foreach ( (array) $d['shop'] as $uid => $url ) {
			$uid = self::uid( $uid );
			$url = esc_url_raw( trim( (string) $url ) );
			if ( $uid && $url ) {
				$out['shop'][ $uid ] = $url;
			}
		}
		if ( '' === $out['shop_text'] ) {
			$out['shop_text'] = $def['shop_text'];
		}
		return $out;
	}

	/** Account keys keep their case (YouTube channel ids are case-sensitive). */
	public static function key( $s ) {
		return substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $s ), 0, 64 );
	}

	/** A post's id across all accounts: "{account}:{post id}". */
	public static function uid( $s ) {
		return preg_replace( '/[^A-Za-z0-9_:.-]/', '', (string) $s );
	}

	/* ------------------------------------------------------------------ */
	/* Accounts                                                            */
	/* ------------------------------------------------------------------ */

	public static function accounts() {
		$a = get_option( self::ACCOUNTS, array() );
		return is_array( $a ) ? $a : array();
	}

	public static function account( $key ) {
		$a = self::accounts();
		return $a[ $key ] ?? null;
	}

	public static function save_account( $key, $data ) {
		$a         = self::accounts();
		$a[ $key ] = array_merge(
			array(
				'network'  => '',
				'id'       => '',
				'name'     => '',
				'username' => '',
				'avatar'   => '',
				'link'     => '',
				'token'    => '',
				'expires'  => 0,
				'added'    => time(),
				'fetched'  => 0,
				'error'    => '',
				'error_at' => 0,
				'alerted'  => 0,
			),
			$a[ $key ] ?? array(),
			$data
		);
		update_option( self::ACCOUNTS, $a, false );
		return $a[ $key ];
	}

	public static function remove_account( $key ) {
		$a = self::accounts();
		unset( $a[ $key ] );
		update_option( self::ACCOUNTS, $a, false );
		delete_option( 'tf_social_posts_' . $key );
		self::rmdir( self::dir( $key ) );
	}

	public static function label( $acc ) {
		$n = array(
			'instagram' => 'Instagram',
			'facebook'  => 'Facebook',
			'youtube'   => 'YouTube',
			'woo'       => __( 'Reviews', 'terra-firma' ),
			'google'    => __( 'Google reviews', 'terra-firma' ),
			'links'     => __( 'Hand-picked', 'terra-firma' ),
		);
		$name = $acc['username'] ? '@' . $acc['username'] : $acc['name'];
		return ( $n[ $acc['network'] ] ?? '' ) . ' – ' . $name;
	}

	/* Tokens are stored sealed with this site's keys, so a database copy alone doesn't expose them. */

	private static function key32() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'tf-social', true );
	}

	public static function seal( $plain ) {
		if ( '' === (string) $plain ) {
			return '';
		}
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( (string) $plain, $nonce, self::key32() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv = random_bytes( 16 );
			return 'o1:' . base64_encode( $iv . openssl_encrypt( (string) $plain, 'aes-256-cbc', self::key32(), OPENSSL_RAW_DATA, $iv ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		return 'p0:' . $plain;
	}

	public static function unseal( $sealed ) {
		$sealed = (string) $sealed;
		$tag    = substr( $sealed, 0, 3 );
		$raw    = base64_decode( substr( $sealed, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( 's1:' === $tag && false !== $raw && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$n   = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
			$out = sodium_crypto_secretbox_open( substr( $raw, $n ), substr( $raw, 0, $n ), self::key32() );
			return false === $out ? '' : $out;
		}
		if ( 'o1:' === $tag && false !== $raw && function_exists( 'openssl_decrypt' ) ) {
			$out = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::key32(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
			return false === $out ? '' : $out;
		}
		return 'p0:' === $tag ? substr( $sealed, 3 ) : '';
	}

	/* ------------------------------------------------------------------ */
	/* Hub (connect flow, this side)                                       */
	/* ------------------------------------------------------------------ */

	public static function hub_status() {
		$s = get_transient( 'tf_social_hub_status' );
		if ( is_array( $s ) ) {
			return $s;
		}
		$r = wp_remote_get( self::hub() . 'status', array( 'timeout' => 8 ) );
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$s = array(
			'reachable' => is_array( $j ),
			'instagram' => ! empty( $j['instagram'] ),
			'facebook'  => ! empty( $j['facebook'] ),
		);
		set_transient( 'tf_social_hub_status', $s, $s['reachable'] ? 30 * MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
		return $s;
	}

	/**
	 * Where to send the admin to connect. The license key goes to the hub server to server and comes back
	 * as a one-time ticket, so it never appears in a web address. Returns a URL or WP_Error.
	 */
	public static function connect_url( $network ) {
		$key = '';
		if ( class_exists( 'TF_License' ) ) {
			$lic = TF_License::data();
			$key = (string) ( $lic['key'] ?? '' );
		}
		$r = wp_remote_post(
			self::hub() . 'ticket',
			array(
				'timeout' => 15,
				'body'    => array(
					'network' => $network,
					'site'    => home_url( '/' ),
					'license' => $key,
				),
			)
		);
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( is_wp_error( $r ) || empty( $j['ticket'] ) ) {
			return new WP_Error( 'hub', ! empty( $j['message'] ) ? (string) $j['message'] : __( 'Couldn’t reach Terra Firma’s sign-in service. Please try again in a few minutes.', 'terra-firma' ) );
		}
		$state = wp_generate_password( 32, false );
		set_transient( 'tf_social_st_' . $state, array( 'user' => get_current_user_id(), 'network' => $network ), 20 * MINUTE_IN_SECONDS );
		return add_query_arg(
			array(
				'network' => $network,
				'site'    => rawurlencode( home_url( '/' ) ),
				'return'  => rawurlencode( admin_url( 'admin-post.php?action=tf_social_back' ) ),
				'state'   => $state,
				'ticket'  => preg_replace( '/[^A-Za-z0-9]/', '', (string) $j['ticket'] ),
			),
			self::hub() . 'start'
		);
	}

	/** Back from the hub: collect the result (once) and save the account(s). Returns array( added keys ) or WP_Error. */
	public static function finish( $state, $code ) {
		$state = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $state );
		$st    = '' === $state ? false : get_transient( 'tf_social_st_' . $state );
		if ( ! is_array( $st ) || (int) $st['user'] !== get_current_user_id() ) {
			return new WP_Error( 'state', __( 'That sign-in expired. Please click Connect again.', 'terra-firma' ) );
		}
		delete_transient( 'tf_social_st_' . $state );
		$r = wp_remote_post(
			self::hub() . 'claim',
			array(
				'timeout' => 20,
				'body'    => array(
					'code' => preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ),
					'site' => home_url( '/' ),
				),
			)
		);
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || empty( $j['data'] ) ) {
			return new WP_Error( 'claim', __( 'Couldn’t collect the connection from Terra Firma. Please click Connect again.', 'terra-firma' ) );
		}
		$added = array();
		if ( 'instagram' === $j['network'] ) {
			$a   = $j['data']['account'];
			$key = 'ig_' . preg_replace( '/[^0-9]/', '', (string) $a['id'] );
			self::save_account(
				$key,
				array(
					'network'  => 'instagram',
					'id'       => (string) $a['id'],
					'name'     => (string) $a['name'],
					'username' => (string) $a['username'],
					'avatar'   => self::keep_avatar( $key, (string) $a['avatar'] ),
					'link'     => 'https://www.instagram.com/' . rawurlencode( (string) $a['username'] ) . '/',
					'token'    => self::seal( (string) $j['data']['token'] ),
					'expires'  => (int) $j['data']['expires'],
					'error'    => '',
				)
			);
			$added[] = $key;
		} elseif ( 'facebook' === $j['network'] ) {
			foreach ( (array) $j['data']['pages'] as $p ) {
				$key = 'fb_' . preg_replace( '/[^0-9]/', '', (string) $p['id'] );
				self::save_account(
					$key,
					array(
						'network' => 'facebook',
						'id'      => (string) $p['id'],
						'name'    => (string) $p['name'],
						'avatar'  => self::keep_avatar( $key, (string) $p['avatar'] ),
						'link'    => $p['link'] ? (string) $p['link'] : 'https://www.facebook.com/' . rawurlencode( (string) $p['id'] ),
						'token'   => self::seal( (string) $p['token'] ),
						'expires' => 0,
						'error'   => '',
					)
				);
				$added[] = $key;
			}
		}
		foreach ( $added as $key ) {
			self::queue( $key );
		}
		return $added;
	}

	/* ------------------------------------------------------------------ */
	/* YouTube & WooCommerce (no sign-in)                                  */
	/* ------------------------------------------------------------------ */

	/** Accepts a channel link, @handle or UC… id. */
	public static function add_youtube( $input ) {
		$input = trim( (string) $input );
		$id    = '';
		if ( preg_match( '~(UC[A-Za-z0-9_-]{22})~', $input, $m ) ) {
			$id = $m[1];
		} else {
			$handle = '';
			if ( preg_match( '~youtube\.com/(@[^/?#\s]+)~i', $input, $m ) ) {
				$handle = $m[1];
			} elseif ( preg_match( '~^@?([A-Za-z0-9._-]{3,})$~', $input, $m ) ) {
				$handle = '@' . $m[1];
			}
			if ( $handle ) {
				$r = wp_remote_get( 'https://www.youtube.com/' . rawurlencode( $handle ), array( 'timeout' => 15, 'headers' => array( 'Accept-Language' => 'en' ) ) );
				$b = (string) wp_remote_retrieve_body( $r );
				if ( preg_match( '~<link rel="canonical" href="https://www\.youtube\.com/channel/(UC[A-Za-z0-9_-]{22})"~', $b, $m ) || preg_match( '~"(?:channelId|externalId)":"(UC[A-Za-z0-9_-]{22})"~', $b, $m ) ) {
					$id = $m[1];
				}
			}
		}
		if ( ! $id ) {
			return new WP_Error( 'yt', __( 'Couldn’t find that YouTube channel. Paste the channel’s link, e.g. https://www.youtube.com/@yourname', 'terra-firma' ) );
		}
		$feed = self::youtube_feed( $id );
		if ( is_wp_error( $feed ) ) {
			return $feed;
		}
		$key = 'yt_' . $id;
		self::save_account(
			$key,
			array(
				'network'  => 'youtube',
				'id'       => $id,
				'name'     => $feed['name'],
				'username' => '',
				'avatar'   => '',
				'link'     => 'https://www.youtube.com/channel/' . $id,
				'error'    => '',
			)
		);
		self::queue( $key );
		return $key;
	}

	public static function add_woo() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'woo', __( 'WooCommerce isn’t active.', 'terra-firma' ) );
		}
		self::save_account(
			'woo',
			array(
				'network' => 'woo',
				'id'      => 'woo',
				'name'    => get_bloginfo( 'name' ),
				'link'    => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
				'error'   => '',
			)
		);
		self::queue( 'woo' );
		return 'woo';
	}

	/* ------------------------------------------------------------------ */
	/* Fetching                                                            */
	/* ------------------------------------------------------------------ */

	public static function posts( $key ) {
		$p = get_option( 'tf_social_posts_' . $key, array() );
		return is_array( $p ) && isset( $p['posts'] ) ? (array) $p['posts'] : array();
	}

	/**
	 * Fetch a newly added account in the background a few seconds from now, so connecting never waits on
	 * dozens of picture downloads (which could outrun the server's time limit).
	 */
	public static function queue( $key ) {
		self::save_account( $key, array( 'pending' => 1 ) );
		if ( ! wp_next_scheduled( 'tf_social_refresh_one', array( $key ) ) ) {
			wp_schedule_single_event( time() + 2, 'tf_social_refresh_one', array( $key ) );
		}
		if ( function_exists( 'spawn_cron' ) && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			spawn_cron();
		}
	}

	public static function refresh_all() {
		foreach ( self::accounts() as $key => $acc ) {
			// Google bills per call: every 6 hours is plenty for reviews.
			if ( 'google' === $acc['network'] && ! $acc['error'] && time() - (int) $acc['fetched'] < 6 * HOUR_IN_SECONDS ) {
				continue;
			}
			self::refresh( $key );
		}
	}

	/** Fetch one account now. Keeps the previous posts when anything goes wrong. */
	public static function refresh( $key ) {
		$acc = self::account( $key );
		if ( ! $acc ) {
			return new WP_Error( 'missing', 'No such account.' );
		}
		if ( get_transient( 'tf_social_lock_' . $key ) ) {
			return true;
		}
		set_transient( 'tf_social_lock_' . $key, 1, 2 * MINUTE_IN_SECONDS );

		if ( 'instagram' === $acc['network'] ) {
			$acc = self::renew_instagram( $key, $acc );
		}
		switch ( $acc['network'] ) {
			case 'instagram':
				$posts = self::fetch_instagram( $acc );
				break;
			case 'facebook':
				$posts = self::fetch_facebook( $acc );
				break;
			case 'youtube':
				$posts = self::fetch_youtube( $acc );
				break;
			case 'woo':
				$posts = self::fetch_woo();
				break;
			case 'google':
				$posts = self::fetch_google( $key, $acc );
				break;
			case 'links':
				$posts = self::fetch_links( $acc );
				break;
			default:
				$posts = new WP_Error( 'network', 'Unknown network.' );
		}
		delete_transient( 'tf_social_lock_' . $key );

		if ( is_wp_error( $posts ) ) {
			$acc = self::save_account( $key, array( 'pending' => 0, 'error' => $posts->get_error_message(), 'error_at' => $acc['error_at'] ? $acc['error_at'] : time() ) );
			self::maybe_alert( $key, $acc );
			return $posts;
		}
		$posts = array_slice( $posts, 0, self::KEEP );
		$keep  = array();
		foreach ( $posts as &$p ) {
			$p['uid'] = $key . ':' . $p['id'];
			if ( $p['thumb'] ) {
				$local = self::keep_image( $key, $p['id'], $p['thumb'] );
				if ( $local ) {
					$p['thumb'] = $local['url'];
					$keep[]     = $local['file'];
				}
			}
		}
		unset( $p );
		update_option( 'tf_social_posts_' . $key, array( 'time' => time(), 'posts' => $posts ), false );
		self::prune( $key, $keep );
		self::save_account( $key, array( 'pending' => 0, 'fetched' => time(), 'error' => '', 'error_at' => 0, 'alerted' => 0 ) );
		return true;
	}

	private static function get_json( $url ) {
		$r = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $j ) ) {
			return new WP_Error( 'http', sprintf( /* translators: %d: HTTP status */ __( 'Unexpected answer (HTTP %d).', 'terra-firma' ), (int) wp_remote_retrieve_response_code( $r ) ) );
		}
		if ( isset( $j['error'] ) ) {
			$msg = (string) ( $j['error']['message'] ?? __( 'The network refused the request.', 'terra-firma' ) );
			if ( in_array( (int) ( $j['error']['code'] ?? 0 ), array( 190, 102, 463, 467 ), true ) ) {
				$msg = __( 'The connection was signed out (for example after a password change). Click Reconnect.', 'terra-firma' );
			}
			return new WP_Error( 'api', $msg );
		}
		return $j;
	}

	/** Instagram tokens last 60 days; renew when under 20 days left (needs to be at least a day old). */
	private static function renew_instagram( $key, $acc ) {
		if ( ! $acc['expires'] || $acc['expires'] - time() > 20 * DAY_IN_SECONDS || time() - (int) $acc['added'] < DAY_IN_SECONDS ) {
			return $acc;
		}
		$j = self::get_json( add_query_arg( array( 'grant_type' => 'ig_refresh_token', 'access_token' => self::unseal( $acc['token'] ) ), 'https://graph.instagram.com/refresh_access_token' ) );
		if ( is_wp_error( $j ) || empty( $j['access_token'] ) ) {
			return $acc;
		}
		return self::save_account( $key, array( 'token' => self::seal( $j['access_token'] ), 'expires' => time() + (int) ( $j['expires_in'] ?? 5184000 ) ) );
	}

	private static function fetch_instagram( $acc ) {
		$j = self::get_json(
			add_query_arg(
				array(
					'fields'       => 'id,caption,media_type,media_product_type,media_url,thumbnail_url,permalink,timestamp,like_count,comments_count,children{media_type,media_url,thumbnail_url}',
					'limit'        => 30,
					'access_token' => self::unseal( $acc['token'] ),
				),
				'https://graph.instagram.com/' . self::GRAPH . '/me/media'
			)
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$out = array();
		foreach ( (array) ( $j['data'] ?? array() ) as $m ) {
			$type  = strtolower( (string) $m['media_type'] );
			$video = 'video' === $type;
			$thumb = $video ? (string) ( $m['thumbnail_url'] ?? '' ) : (string) ( $m['media_url'] ?? '' );
			$extra = array();
			if ( 'carousel_album' === $type && ! empty( $m['children']['data'] ) ) {
				foreach ( $m['children']['data'] as $c ) {
					$extra[] = 'VIDEO' === $c['media_type'] ? (string) ( $c['thumbnail_url'] ?? '' ) : (string) ( $c['media_url'] ?? '' );
				}
				if ( ! $thumb ) {
					$thumb = $extra[0] ?? '';
				}
			}
			$out[] = array(
				'id'       => (string) $m['id'],
				'network'  => 'instagram',
				'type'     => $video ? ( 'REELS' === ( $m['media_product_type'] ?? '' ) ? 'reel' : 'video' ) : ( 'carousel_album' === $type ? 'album' : 'image' ),
				'text'     => (string) ( $m['caption'] ?? '' ),
				'thumb'    => $thumb,
				'video'    => $video ? (string) ( $m['media_url'] ?? '' ) : '',
				'embed'    => '',
				'link'     => (string) ( $m['permalink'] ?? '' ),
				'time'     => strtotime( (string) $m['timestamp'] ),
				'likes'    => isset( $m['like_count'] ) ? (int) $m['like_count'] : null,
				'comments' => isset( $m['comments_count'] ) ? (int) $m['comments_count'] : null,
				'views'    => null,
				'author'   => $acc['username'],
				'rating'   => 0,
				'title'    => '',
			);
		}
		return $out;
	}

	private static function fetch_facebook( $acc ) {
		$j = self::get_json(
			add_query_arg(
				array(
					'fields'       => 'id,message,created_time,permalink_url,full_picture,status_type,attachments{media_type,type,media,url,title},reactions.summary(total_count).limit(0),comments.summary(total_count).limit(0)',
					'limit'        => 30,
					'access_token' => self::unseal( $acc['token'] ),
				),
				'https://graph.facebook.com/' . self::GRAPH . '/' . rawurlencode( $acc['id'] ) . '/posts'
			)
		);
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$out = array();
		foreach ( (array) ( $j['data'] ?? array() ) as $p ) {
			$att   = $p['attachments']['data'][0] ?? array();
			$video = in_array( (string) ( $att['media_type'] ?? '' ), array( 'video' ), true ) || false !== strpos( (string) ( $att['type'] ?? '' ), 'video' );
			$text  = (string) ( $p['message'] ?? ( $att['title'] ?? '' ) );
			if ( '' === $text && empty( $p['full_picture'] ) ) {
				continue; // e.g. "updated their cover photo" with nothing to show.
			}
			$out[] = array(
				'id'       => (string) $p['id'],
				'network'  => 'facebook',
				'type'     => $video ? 'video' : ( empty( $p['full_picture'] ) ? 'text' : 'image' ),
				'text'     => $text,
				'thumb'    => (string) ( $p['full_picture'] ?? '' ),
				'video'    => $video ? (string) ( $att['media']['source'] ?? '' ) : '',
				'embed'    => '',
				'link'     => (string) ( $p['permalink_url'] ?? '' ),
				'time'     => strtotime( (string) $p['created_time'] ),
				'likes'    => isset( $p['reactions']['summary']['total_count'] ) ? (int) $p['reactions']['summary']['total_count'] : null,
				'comments' => isset( $p['comments']['summary']['total_count'] ) ? (int) $p['comments']['summary']['total_count'] : null,
				'views'    => null,
				'author'   => $acc['name'],
				'rating'   => 0,
				'title'    => '',
			);
		}
		return $out;
	}

	/** Public channel feed: the latest 15 videos. */
	public static function youtube_feed( $channel ) {
		$r = wp_remote_get( 'https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode( $channel ), array( 'timeout' => 20 ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return new WP_Error( 'yt', __( 'YouTube didn’t return that channel’s videos.', 'terra-firma' ) );
		}
		$prev = libxml_use_internal_errors( true );
		$xml  = simplexml_load_string( (string) wp_remote_retrieve_body( $r ), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		libxml_use_internal_errors( $prev );
		if ( ! $xml ) {
			return new WP_Error( 'yt', __( 'YouTube’s feed couldn’t be read.', 'terra-firma' ) );
		}
		$out = array( 'name' => (string) $xml->title, 'videos' => array() );
		foreach ( $xml->entry as $e ) {
			$yt    = $e->children( 'http://www.youtube.com/xml/schemas/2015' );
			$media = $e->children( 'http://search.yahoo.com/mrss/' )->group;
			$vid   = (string) $yt->videoId;
			$stats = $media ? $media->children( 'http://search.yahoo.com/mrss/' )->community : null;
			$views = null;
			if ( $stats && $stats->statistics ) {
				$views = (int) $stats->statistics->attributes()->views;
			}
			$out['videos'][] = array(
				'id'       => $vid,
				'network'  => 'youtube',
				'type'     => false !== strpos( (string) $e->link->attributes()->href, '/shorts/' ) ? 'short' : 'video',
				'title'    => (string) $e->title,
				'text'     => $media ? (string) $media->description : '',
				'thumb'    => 'https://i.ytimg.com/vi/' . rawurlencode( $vid ) . '/hqdefault.jpg',
				'video'    => '',
				'embed'    => 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $vid ) . '?autoplay=1&rel=0',
				'link'     => 'https://www.youtube.com/watch?v=' . rawurlencode( $vid ),
				'time'     => strtotime( (string) $e->published ),
				'likes'    => null,
				'comments' => null,
				'views'    => $views,
				'author'   => (string) $xml->title,
				'rating'   => 0,
			);
		}
		return $out;
	}

	private static function fetch_youtube( $acc ) {
		$f = self::youtube_feed( $acc['id'] );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		if ( $f['name'] && $f['name'] !== $acc['name'] ) {
			self::save_account( 'yt_' . $acc['id'], array( 'name' => $f['name'] ) );
		}
		return $f['videos'];
	}

	private static function fetch_woo() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'woo', __( 'WooCommerce isn’t active.', 'terra-firma' ) );
		}
		$out = array();
		foreach ( get_comments( array( 'type' => 'review', 'status' => 'approve', 'number' => self::KEEP, 'post_type' => 'product' ) ) as $c ) {
			$rating = (int) get_comment_meta( $c->comment_ID, 'rating', true );
			$img    = get_the_post_thumbnail_url( (int) $c->comment_post_ID, 'medium' );
			$out[]  = array(
				'id'       => (string) $c->comment_ID,
				'network'  => 'woo',
				'type'     => 'review',
				'title'    => get_the_title( (int) $c->comment_post_ID ),
				'text'     => wp_strip_all_tags( (string) $c->comment_content ),
				'thumb'    => '', // Already on this site; shown straight from the product.
				'image'    => $img ? $img : '',
				'video'    => '',
				'embed'    => '',
				'link'     => get_permalink( (int) $c->comment_post_ID ) . '#comment-' . $c->comment_ID,
				'time'     => strtotime( (string) $c->comment_date_gmt . ' UTC' ),
				'likes'    => null,
				'comments' => null,
				'views'    => null,
				'author'   => (string) $c->comment_author,
				'rating'   => $rating,
				'verified' => (bool) get_comment_meta( $c->comment_ID, 'verified', true ),
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Google reviews (the site's own Google Maps Platform key)            */
	/* ------------------------------------------------------------------ */

	const GOOGLE = 'tf_social_google';

	public static function google_key() {
		return self::unseal( (string) get_option( self::GOOGLE, '' ) );
	}

	public static function set_google_key( $key ) {
		$key = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $key );
		if ( '' === $key ) {
			delete_option( self::GOOGLE );
		} else {
			update_option( self::GOOGLE, self::seal( $key ), false );
		}
	}

	private static function google( $method, $path, $mask, $body = null ) {
		$key = self::google_key();
		if ( '' === $key ) {
			return new WP_Error( 'google', __( 'Add a Google API key first.', 'terra-firma' ) );
		}
		$args = array(
			'timeout' => 20,
			'method'  => $method,
			'headers' => array(
				'X-Goog-Api-Key'   => $key,
				'X-Goog-FieldMask' => $mask,
				'Content-Type'     => 'application/json',
				'Referer'          => home_url( '/' ),
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$r = wp_remote_request( 'https://places.googleapis.com/v1/' . $path, $args );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $j ) ) {
			return new WP_Error( 'google', __( 'Google gave an unexpected answer.', 'terra-firma' ) );
		}
		if ( isset( $j['error'] ) ) {
			$msg = (string) ( $j['error']['message'] ?? '' );
			if ( 403 === (int) ( $j['error']['code'] ?? 0 ) ) {
				$msg = __( 'Google refused the key. Check that “Places API (New)” is enabled for it and billing is set up on the project.', 'terra-firma' ) . ' (' . $msg . ')';
			}
			return new WP_Error( 'google', $msg );
		}
		return $j;
	}

	/** Find a business by name and town. Returns a list of id, name, address. */
	public static function google_search( $q ) {
		$j = self::google( 'POST', 'places:searchText', 'places.id,places.displayName,places.formattedAddress,places.rating,places.userRatingCount', array( 'textQuery' => (string) $q, 'pageSize' => 8 ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$out = array();
		foreach ( (array) ( $j['places'] ?? array() ) as $p ) {
			$out[] = array(
				'id'      => (string) $p['id'],
				'name'    => (string) ( $p['displayName']['text'] ?? '' ),
				'address' => (string) ( $p['formattedAddress'] ?? '' ),
				'rating'  => (float) ( $p['rating'] ?? 0 ),
				'count'   => (int) ( $p['userRatingCount'] ?? 0 ),
			);
		}
		return $out;
	}

	public static function add_google( $place ) {
		$place = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $place );
		if ( '' === $place ) {
			return new WP_Error( 'google', __( 'Choose a business.', 'terra-firma' ) );
		}
		$key     = 'gg_' . $place;
		$existed = (bool) self::account( $key );
		if ( ! $existed ) {
			self::save_account( $key, array( 'network' => 'google', 'id' => $place, 'error' => '' ) );
		}
		// One quick call with no pictures, so it runs straight away and a wrong key shows up at once.
		$r = self::refresh( $key );
		if ( is_wp_error( $r ) ) {
			if ( ! $existed ) {
				self::remove_account( $key );
			}
			return $r;
		}
		return $key;
	}

	/**
	 * Google gives the 5 most relevant reviews. New ones are added as they appear; each is kept while
	 * Google still lists it and for 30 days after (Google's terms don't allow keeping its content longer).
	 */
	private static function fetch_google( $key, $acc ) {
		$j = self::google( 'GET', 'places/' . rawurlencode( $acc['id'] ), 'id,displayName,rating,userRatingCount,googleMapsUri,reviews' );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		self::save_account(
			$key,
			array(
				'name'   => (string) ( $j['displayName']['text'] ?? $acc['name'] ),
				'link'   => (string) ( $j['googleMapsUri'] ?? '' ),
				'rating' => (float) ( $j['rating'] ?? 0 ),
				'count'  => (int) ( $j['userRatingCount'] ?? 0 ),
				'review' => 'https://search.google.com/local/writereview?placeid=' . rawurlencode( $acc['id'] ),
			)
		);
		$now  = time();
		$have = array();
		foreach ( self::posts( $key ) as $p ) {
			if ( $now - (int) ( $p['seen'] ?? $now ) < 30 * DAY_IN_SECONDS ) {
				$have[ $p['id'] ] = $p;
			}
		}
		foreach ( (array) ( $j['reviews'] ?? array() ) as $r ) {
			$id          = substr( md5( (string) ( $r['name'] ?? wp_json_encode( $r ) ) ), 0, 16 );
			$text        = (string) ( $r['originalText']['text'] ?? ( $r['text']['text'] ?? '' ) );
			$have[ $id ] = array(
				'id'       => $id,
				'network'  => 'google',
				'type'     => 'review',
				'title'    => '',
				'text'     => $text,
				'thumb'    => '',
				'image'    => (string) ( $r['authorAttribution']['photoUri'] ?? '' ),
				'video'    => '',
				'embed'    => '',
				'link'     => (string) ( $r['googleMapsUri'] ?? ( $r['authorAttribution']['uri'] ?? '' ) ),
				'time'     => strtotime( (string) ( $r['publishTime'] ?? '' ) ) ? strtotime( (string) $r['publishTime'] ) : $now,
				'likes'    => null,
				'comments' => null,
				'views'    => null,
				'author'   => (string) ( $r['authorAttribution']['displayName'] ?? '' ),
				'rating'   => (int) ( $r['rating'] ?? 0 ),
				'seen'     => $now,
			);
		}
		$out = array_values( $have );
		usort(
			$out,
			function ( $a, $b ) {
				return (int) $b['time'] - (int) $a['time'];
			}
		);
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Hand-picked posts: links pasted by the site owner                   */
	/* ------------------------------------------------------------------ */

	public static function save_links( $text ) {
		$old  = self::account( 'links' );
		$prev = array();
		foreach ( (array) ( $old['urls'] ?? array() ) as $u ) {
			$prev[ $u['url'] ] = $u['added'];
		}
		$urls = array();
		$i    = 0;
		foreach ( preg_split( '/\s+/', (string) $text ) as $u ) {
			$u = esc_url_raw( trim( $u ) );
			if ( ! $u || ! wp_http_validate_url( $u ) || isset( $urls[ $u ] ) ) {
				continue;
			}
			// Keep the order pasted: first line shows first.
			$urls[ $u ] = array( 'url' => $u, 'added' => $prev[ $u ] ?? ( time() - $i ) );
			$i++;
			if ( count( $urls ) >= 60 ) {
				break;
			}
		}
		if ( ! $urls ) {
			if ( $old ) {
				self::remove_account( 'links' );
			}
			return null;
		}
		self::save_account(
			'links',
			array(
				'network' => 'links',
				'id'      => 'links',
				'name'    => __( 'Posts', 'terra-firma' ),
				'urls'    => array_values( $urls ),
				'error'   => '',
			)
		);
		self::queue( 'links' );
		return 'links';
	}

	private static function oembed( $endpoint, $url ) {
		$r = wp_remote_get( add_query_arg( array( 'url' => rawurlencode( $url ), 'format' => 'json' ), $endpoint ), array( 'timeout' => 15 ) );
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		return is_array( $j ) ? $j : null;
	}

	/** One pasted link → one post. */
	public static function link_post( $url, $added ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$host = preg_replace( '/^(www|m|vm|mobile)\./', '', $host );
		$p    = array(
			'id'       => substr( md5( $url ), 0, 16 ),
			'network'  => 'web',
			'type'     => 'image',
			'title'    => '',
			'text'     => '',
			'thumb'    => '',
			'video'    => '',
			'embed'    => '',
			'link'     => $url,
			'time'     => (int) $added,
			'likes'    => null,
			'comments' => null,
			'views'    => null,
			'author'   => '',
			'rating'   => 0,
			'picked'   => 1,
			'posted'   => 0, // Real date when the network tells us; otherwise no date is shown.
		);
		if ( 'tiktok.com' === $host ) {
			$j = self::oembed( 'https://www.tiktok.com/oembed', $url );
			if ( $j ) {
				$p['network'] = 'tiktok';
				$p['type']    = 'video';
				$p['text']    = (string) ( $j['title'] ?? '' );
				$p['thumb']   = (string) ( $j['thumbnail_url'] ?? '' );
				$p['author']  = (string) ( $j['author_name'] ?? '' );
				$id           = (string) ( $j['embed_product_id'] ?? '' );
				if ( ! $id && preg_match( '~/video/(\d+)~', $url, $m ) ) {
					$id = $m[1];
				}
				$p['embed'] = $id ? 'https://www.tiktok.com/embed/v2/' . rawurlencode( $id ) : '';
				return $p;
			}
		} elseif ( in_array( $host, array( 'x.com', 'twitter.com' ), true ) ) {
			$j = self::oembed( 'https://publish.twitter.com/oembed', str_replace( 'x.com/', 'twitter.com/', $url ) );
			if ( $j && ! empty( $j['html'] ) ) {
				$p['network'] = 'x';
				$p['type']    = 'text';
				$text         = preg_match( '~<p[^>]*>(.*?)</p>~s', (string) $j['html'], $m ) ? $m[1] : '';
				$p['text']    = html_entity_decode( wp_strip_all_tags( str_replace( '<br>', "\n", $text ) ), ENT_QUOTES, 'UTF-8' );
				$p['author']  = (string) ( $j['author_name'] ?? '' );
				if ( preg_match( '~(?:—|&mdash;)\s*[^<]*\(@[^)]*\)\s*<a[^>]*>([^<]+)</a>~u', (string) $j['html'], $m ) && strtotime( $m[1] ) ) {
					$p['posted'] = strtotime( $m[1] );
				}
				return $p;
			}
		} elseif ( in_array( $host, array( 'youtube.com', 'youtu.be' ), true ) ) {
			$j = self::oembed( 'https://www.youtube.com/oembed', $url );
			if ( $j && preg_match( '~(?:v=|youtu\.be/|shorts/|embed/|live/)([A-Za-z0-9_-]{11})~', $url, $m ) ) {
				$p['network'] = 'youtube';
				$p['type']    = false !== strpos( $url, '/shorts/' ) ? 'short' : 'video';
				$p['title']   = (string) ( $j['title'] ?? '' );
				$p['thumb']   = 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg';
				$p['author']  = (string) ( $j['author_name'] ?? '' );
				$p['embed']   = 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0';
				return $p;
			}
		} elseif ( 'vimeo.com' === $host ) {
			$j = self::oembed( 'https://vimeo.com/api/oembed.json', $url );
			if ( $j && ! empty( $j['video_id'] ) ) {
				$p['network'] = 'vimeo';
				$p['type']    = 'video';
				$p['title']   = (string) ( $j['title'] ?? '' );
				$p['text']    = (string) ( $j['description'] ?? '' );
				$p['thumb']   = (string) ( $j['thumbnail_url'] ?? '' );
				$p['author']  = (string) ( $j['author_name'] ?? '' );
				$p['embed']   = 'https://player.vimeo.com/video/' . (int) $j['video_id'] . '?autoplay=1&dnt=1';
				return $p;
			}
		}
		// Anything else (Threads, Pinterest, a blog post…): the page's own preview picture and text.
		// Safe fetch: refuses private and local addresses, so a pasted link can't reach inside the server's network.
		$r = wp_safe_remote_get( $url, array( 'timeout' => 15, 'limit_response_size' => 600000, 'user-agent' => 'Mozilla/5.0 (compatible; TerraFirma; +' . home_url( '/' ) . ')' ) );
		$b = (string) wp_remote_retrieve_body( $r );
		$meta = function ( $prop ) use ( $b ) {
			if ( preg_match( '~<meta[^>]+(?:property|name)=["\']' . preg_quote( $prop, '~' ) . '["\'][^>]*content=["\']([^"\']*)~i', $b, $m ) || preg_match( '~<meta[^>]+content=["\']([^"\']*)["\'][^>]*(?:property|name)=["\']' . preg_quote( $prop, '~' ) . '["\']~i', $b, $m ) ) {
				return html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
			}
			return '';
		};
		$p['network'] = false !== strpos( $host, 'threads.' ) ? 'threads' : ( false !== strpos( $host, 'pinterest.' ) ? 'pinterest' : 'web' );
		$p['title']   = $meta( 'og:title' );
		$p['text']    = $meta( 'og:description' );
		$p['thumb']   = $meta( 'og:image' );
		$p['author']  = $meta( 'og:site_name' );
		if ( ! $p['thumb'] ) {
			$p['type'] = 'text';
		}
		if ( ! $p['title'] && ! $p['text'] && ! $p['thumb'] ) {
			return new WP_Error( 'link', $url );
		}
		return $p;
	}

	private static function fetch_links( $acc ) {
		$old = array();
		foreach ( self::posts( 'links' ) as $p ) {
			$old[ $p['link'] ] = $p;
		}
		$out  = array();
		$bad  = array();
		foreach ( (array) ( $acc['urls'] ?? array() ) as $u ) {
			// Links don't change; fetch each once (and again only if it failed before).
			if ( isset( $old[ $u['url'] ] ) ) {
				$p          = $old[ $u['url'] ];
				$p['time']  = (int) $u['added']; // Pasted order.
				$p['thumb'] = $p['thumb_src'] ?? $p['thumb'];
				$out[]      = $p;
				continue;
			}
			$p = self::link_post( $u['url'], $u['added'] );
			if ( is_wp_error( $p ) ) {
				$bad[] = $u['url'];
				continue;
			}
			$p['thumb_src'] = $p['thumb'];
			$out[]          = $p;
		}
		self::save_account( 'links', array( 'bad' => $bad ) );
		if ( $bad && ! $out ) {
			return new WP_Error( 'link', __( 'None of the links could be read.', 'terra-firma' ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Local copies of pictures                                            */
	/* ------------------------------------------------------------------ */

	public static function dir( $key ) {
		$u = wp_upload_dir( null, false );
		return array(
			'path' => trailingslashit( $u['basedir'] ) . 'tf-social/' . sanitize_key( $key ),
			'url'  => trailingslashit( $u['baseurl'] ) . 'tf-social/' . sanitize_key( $key ),
		);
	}

	/** Downloads once, scales to 720px wide, returns array( url, file ). */
	public static function keep_image( $key, $id, $src ) {
		$d    = self::dir( $key );
		$name = substr( md5( $key . '|' . $id ), 0, 16 ) . '.jpg';
		$file = $d['path'] . '/' . $name;
		if ( file_exists( $file ) ) {
			return array( 'url' => $d['url'] . '/' . $name, 'file' => $name );
		}
		if ( ! wp_http_validate_url( $src ) ) {
			return null;
		}
		wp_mkdir_p( $d['path'] );
		if ( ! file_exists( $d['path'] . '/index.html' ) ) {
			file_put_contents( $d['path'] . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = download_url( $src, 20 );
		if ( is_wp_error( $tmp ) ) {
			return null;
		}
		$ok  = false;
		$img = wp_get_image_editor( $tmp );
		if ( ! is_wp_error( $img ) ) {
			$size = $img->get_size();
			if ( $size['width'] > 720 ) {
				$img->resize( 720, null );
			}
			$img->set_quality( 82 );
			$ok = ! is_wp_error( $img->save( $file, 'image/jpeg' ) );
		}
		wp_delete_file( $tmp );
		return $ok ? array( 'url' => $d['url'] . '/' . $name, 'file' => $name ) : null;
	}

	private static function keep_avatar( $key, $src ) {
		if ( ! $src ) {
			return '';
		}
		$k = self::keep_image( $key, 'avatar-' . time(), $src );
		return $k ? $k['url'] : '';
	}

	/** Remove pictures of posts that dropped off the feed (keeps the avatar). */
	private static function prune( $key, $keep ) {
		$acc  = self::account( $key );
		$d    = self::dir( $key );
		$keep = array_flip( $keep );
		if ( ! empty( $acc['avatar'] ) ) {
			$keep[ basename( $acc['avatar'] ) ] = 1;
		}
		foreach ( (array) glob( $d['path'] . '/*.jpg' ) as $f ) {
			if ( ! isset( $keep[ basename( $f ) ] ) ) {
				wp_delete_file( $f );
			}
		}
	}

	private static function rmdir( $d ) {
		foreach ( (array) glob( $d['path'] . '/*' ) as $f ) {
			wp_delete_file( $f );
		}
		if ( is_dir( $d['path'] ) ) {
			rmdir( $d['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/* ------------------------------------------------------------------ */
	/* Alerts                                                              */
	/* ------------------------------------------------------------------ */

	private static function maybe_alert( $key, $acc ) {
		// Wait until it has failed for 3 hours (one-off hiccups are common), then at most once a day.
		if ( ! self::$opts['alert'] || time() - (int) $acc['error_at'] < 3 * HOUR_IN_SECONDS || time() - (int) $acc['alerted'] < DAY_IN_SECONDS ) {
			return;
		}
		$to = is_email( self::$opts['alert_to'] ) ? self::$opts['alert_to'] : get_option( 'admin_email' );
		/* translators: 1: account, 2: site name */
		$subject = sprintf( __( '%1$s has stopped updating on %2$s', 'terra-firma' ), self::label( $acc ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$body    = sprintf(
			/* translators: 1: account, 2: error, 3: link */
			__( "Terra Firma couldn't get new posts from %1\$s.\n\nWhat the network said: %2\$s\n\nYour feeds keep showing the last posts in the meantime. To fix it, open Social Accounts and click Reconnect:\n%3\$s", 'terra-firma' ),
			self::label( $acc ),
			$acc['error'],
			admin_url( 'admin.php?page=tf-social' )
		);
		wp_mail( $to, $subject, $body );
		self::save_account( $key, array( 'alerted' => time() ) );
	}
}
