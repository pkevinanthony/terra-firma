<?php
/**
 * Terra Firma cache engine: installs the advanced-cache.php drop-in, manages
 * WP_CACHE in wp-config.php, writes the cache config, stores and clears pages,
 * detects host caching and produces Nginx/Apache rules.
 */

defined( 'ABSPATH' ) || exit;

require_once TF_DIR . 'includes/perf/serve.php';

class TF_Cache {

	const MOD          = 'page_cache';
	const DROPIN_MARK  = 'Terra Firma page cache drop-in';
	const CONFIG_MARK  = '// Added by Terra Firma (page cache)';

	/** @var string[] Paths already cleared this request. */
	private static $purged = array();
	private static $purged_all = false;

	public static function init() {
		// Keep the drop-in, config and wp-config in step with settings.
		add_action( 'update_option_' . TF_OPTION, array( __CLASS__, 'on_settings_change' ), 20 );
		add_action( 'add_option_' . TF_OPTION, array( __CLASS__, 'on_settings_change' ), 20 );
	}

	public static function dir() {
		return tf_cache_dir();
	}

	public static function enabled() {
		return TF_Settings::is_enabled( self::MOD );
	}

	/** Reasons the cache must not serve pages right now (other modules hide the site). */
	public static function blockers() {
		$out = array();
		if ( TF_Settings::is_enabled( 'maintenance_mode' ) ) {
			$out[] = __( 'Maintenance Mode is on', 'terra-firma' );
		}
		if ( TF_Settings::is_enabled( 'password_protection' ) && '' !== (string) TF_Settings::get_value( 'password_protection', 'password', '' ) ) {
			$out[] = __( 'Site-wide Password Protection is on', 'terra-firma' );
		}
		return $out;
	}

	public static function on_settings_change() {
		self::sync();
		self::purge_all( 'settings' );
	}

	private static function lines( $text ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) $text ) ) ) );
	}

	/** Hosts the cache answers for (blocks cache folders for spoofed Host headers). */
	private static function hosts() {
		$hosts = array();
		foreach ( array( home_url(), site_url() ) as $u ) {
			$h = strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) );
			$p = wp_parse_url( $u, PHP_URL_PORT );
			if ( $h ) {
				$hosts[] = $p ? $h . '_' . $p : $h;
			}
		}
		return array_values( array_unique( $hosts ) );
	}

	/** Never-cache paths, including WooCommerce / EDD account pages. */
	private static function excluded_paths() {
		$list = self::lines( TF_Settings::get_value( self::MOD, 'exclude_urls', "/cart/*\n/checkout/*\n/my-account/*" ) );
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				$id = (int) wc_get_page_id( $page );
				if ( $id > 0 ) {
					$path = (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH );
					if ( $path ) {
						$list[] = rtrim( $path, '/' ) . '/*';
						$list[] = $path;
					}
				}
			}
		}
		return array_values( array_unique( $list ) );
	}

	public static function config() {
		$old   = tf_cache_config();
		$token = ! empty( $old['token'] ) ? $old['token'] : wp_generate_password( 32, false );
		return array(
			'enabled'   => self::enabled() && ! self::blockers(),
			'lifespan'  => max( 0, (int) TF_Settings::get_value( self::MOD, 'lifespan', 10 ) ) * HOUR_IN_SECONDS,
			'mobile'    => (bool) TF_Settings::get_value( self::MOD, 'mobile', false ),
			'exclude'   => self::excluded_paths(),
			'cookies'   => self::lines( TF_Settings::get_value( self::MOD, 'exclude_cookies', '' ) ),
			'agents'    => self::lines( TF_Settings::get_value( self::MOD, 'exclude_agents', '' ) ),
			'allow_qs'  => self::lines( TF_Settings::get_value( self::MOD, 'allow_qs', '' ) ),
			'ignore_qs' => self::lines( TF_Settings::get_value( self::MOD, 'ignore_qs', self::default_ignored_qs() ) ),
			'hosts'     => self::hosts(),
			'charset'   => get_option( 'blog_charset', 'UTF-8' ),
			'token'     => $token,
			'headers'   => TF_Settings::is_enabled( 'security_headers' ) && class_exists( 'TF_Mod_Security_Headers' ) ? TF_Mod_Security_Headers::headers() : array(),
		);
	}

	public static function default_ignored_qs() {
		return "utm_*\nfbclid\ngclid\ngbraid\nwbraid\nmsclkid\ndclid\nmc_cid\nmc_eid\n_ga\n_gl\nref\nyclid\ntwclid\nigshid\nsi\nsrsltid";
	}

	private static function ensure_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		// No index.html placeholders here: index*.html files are the cached pages.
		return is_dir( $dir ) && wp_is_writable( $dir );
	}

	/** Write config, drop-in and WP_CACHE so they match the settings. */
	public static function sync() {
		$dir = self::dir();
		if ( ! self::ensure_dir( $dir ) ) {
			return;
		}
		self::ensure_dir( $dir . '/pages' );
		foreach ( array( $dir, $dir . '/pages' ) as $d ) {
			if ( ! file_exists( $d . '/index.php' ) ) {
				@file_put_contents( $d . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore -- blocks directory listings.
			}
		}
		@file_put_contents( $dir . '/.htaccess', "# Cached pages are served by Terra Firma.\n<IfModule mod_autoindex.c>\nOptions -Indexes\n</IfModule>\n" ); // phpcs:ignore
		$cfg = self::config();
		self::write_php( $dir . '/config.php', "<?php\n// Generated by Terra Firma. Changes are overwritten when settings are saved.\ndefined( 'ABSPATH' ) || exit;\nreturn " . var_export( $cfg, true ) . ";\n" );

		if ( self::enabled() && 'plugin' !== TF_Settings::get_value( self::MOD, 'mode', 'auto' ) ) {
			self::install_dropin();
			self::set_wp_cache( true );
		} else {
			self::remove_dropin();
			self::set_wp_cache( false );
		}
		if ( self::is_apache() ) {
			self::write_htaccess( self::enabled() && (bool) TF_Settings::get_value( self::MOD, 'server_rules', true ) );
		}
	}

	private static function write_php( $file, $code ) {
		$tmp = $file . '.' . wp_generate_password( 6, false ) . '.tmp';
		if ( false !== @file_put_contents( $tmp, $code, LOCK_EX ) ) { // phpcs:ignore
			@rename( $tmp, $file ); // phpcs:ignore
			if ( function_exists( 'opcache_invalidate' ) ) {
				@opcache_invalidate( $file, true ); // phpcs:ignore
			}
			return true;
		}
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Drop-in and wp-config.php                                           */
	/* ------------------------------------------------------------------ */

	public static function dropin_path() {
		return WP_CONTENT_DIR . '/advanced-cache.php';
	}

	public static function dropin_is_ours() {
		$f = self::dropin_path();
		return is_file( $f ) && false !== strpos( (string) @file_get_contents( $f ), self::DROPIN_MARK ); // phpcs:ignore
	}

	public static function dropin_foreign() {
		return is_file( self::dropin_path() ) && ! self::dropin_is_ours();
	}

	public static function install_dropin() {
		if ( self::dropin_foreign() ) {
			return false; // Another cache plugin owns it.
		}
		$serve = TF_DIR . 'includes/perf/serve.php';
		$code  = "<?php\n/**\n * " . self::DROPIN_MARK . ".\n * Generated automatically — removed when the Page Cache module or the plugin is turned off.\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\nif ( ! defined( 'TF_CACHE_DROPIN' ) ) {\n\tdefine( 'TF_CACHE_DROPIN', true );\n}\n\$tf_waf_boot = WP_CONTENT_DIR . '/terra-firma-waf/bootstrap.php';\nif ( is_file( \$tf_waf_boot ) ) {\n\tinclude_once \$tf_waf_boot; // Firewall first.\n}\n\$tf_cache_serve_file = " . var_export( $serve, true ) . ";\nif ( is_file( \$tf_cache_serve_file ) ) {\n\tinclude_once \$tf_cache_serve_file;\n}\n";
		if ( ! wp_is_writable( WP_CONTENT_DIR ) && ! ( is_file( self::dropin_path() ) && wp_is_writable( self::dropin_path() ) ) ) {
			return false;
		}
		return self::write_php( self::dropin_path(), $code );
	}

	public static function remove_dropin() {
		if ( self::dropin_is_ours() ) {
			wp_delete_file( self::dropin_path() );
		}
	}

	public static function config_file() {
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			return ABSPATH . 'wp-config.php';
		}
		if ( file_exists( dirname( ABSPATH ) . '/wp-config.php' ) && ! file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			return dirname( ABSPATH ) . '/wp-config.php';
		}
		return '';
	}

	/** Add or remove our define( 'WP_CACHE', true ) line. Returns whether WP_CACHE ends up as wanted. */
	public static function set_wp_cache( $on ) {
		$file = self::config_file();
		if ( ! $file || ! is_writable( $file ) ) {
			return defined( 'WP_CACHE' ) && WP_CACHE === $on;
		}
		$src  = (string) file_get_contents( $file ); // phpcs:ignore
		$ours = "define( 'WP_CACHE', true ); " . self::CONFIG_MARK;
		$has  = false !== strpos( $src, self::CONFIG_MARK );

		if ( $on ) {
			if ( $has || ( defined( 'WP_CACHE' ) && WP_CACHE ) || preg_match( '/define\s*\(\s*[\'"]WP_CACHE[\'"]/', $src ) ) {
				return defined( 'WP_CACHE' ) && WP_CACHE;
			}
			$new = preg_replace( '/^<\?php\s*/', "<?php\n" . $ours . "\n", $src, 1, $count );
		} else {
			if ( ! $has ) {
				return true;
			}
			$new   = preg_replace( '/^.*' . preg_quote( self::CONFIG_MARK, '/' ) . '.*\R?/m', '', $src, -1, $count );
		}
		if ( empty( $count ) || ! is_string( $new ) || strlen( $new ) < strlen( $src ) - 120 ) {
			return false; // Refuse anything unexpected.
		}
		return false !== file_put_contents( $file, $new, LOCK_EX ); // phpcs:ignore
	}

	/** How pages are currently being served. */
	public static function mode() {
		if ( ! self::enabled() ) {
			return 'off';
		}
		if ( self::blockers() ) {
			return 'paused';
		}
		if ( defined( 'WP_CACHE' ) && WP_CACHE && self::dropin_is_ours() ) {
			return 'dropin';
		}
		return 'plugin';
	}

	/* ------------------------------------------------------------------ */
	/* Storing pages                                                       */
	/* ------------------------------------------------------------------ */

	/** Decide whether the page WordPress just built may be stored. */
	public static function can_store( $html ) {
		if ( empty( $GLOBALS['tf_cache_request'] ) || ! self::enabled() || self::blockers() ) {
			return false;
		}
		if ( is_user_logged_in() || is_admin() || is_preview() || is_404() || is_search() || is_feed() || is_trackback() || is_robots() ) {
			return false;
		}
		if ( ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) || http_response_code() !== 200 ) {
			return false;
		}
		if ( is_singular() && post_password_required() ) {
			return false;
		}
		if ( is_singular() && get_post_meta( get_queried_object_id(), '_tf_no_cache', true ) ) {
			return false;
		}
		foreach ( headers_list() as $h ) {
			if ( 0 === stripos( $h, 'Set-Cookie' ) || preg_match( '/^Cache-Control:.*(no-store|private)/i', $h ) || ( 0 === stripos( $h, 'Content-Type:' ) && false === stripos( $h, 'text/html' ) ) ) {
				return false;
			}
		}
		if ( strlen( $html ) < 255 || false === stripos( $html, '</html>' ) ) {
			return false; // Incomplete or not a full page.
		}
		// Single-use tokens in forms would break for later visitors.
		if ( false !== strpos( $html, 'tf_captcha_token' ) ) {
			return false;
		}
		return (bool) apply_filters( 'terra_firma_cache_can_store', true, $html );
	}

	public static function store( $html ) {
		$key = $GLOBALS['tf_cache_request'];
		if ( ! self::ensure_dir( $key['dir'] ) ) {
			return false;
		}
		$stamp = "\n<!-- Cached by Terra Firma on " . gmdate( 'Y-m-d H:i:s' ) . ' UTC -->';
		$html  = $html . $stamp;
		$file  = $key['dir'] . '/' . $key['file'];
		$tmp   = $file . '.' . wp_generate_password( 6, false ) . '.tmp';
		if ( false === @file_put_contents( $tmp, $html, LOCK_EX ) ) { // phpcs:ignore
			return false;
		}
		@rename( $tmp, $file ); // phpcs:ignore
		if ( function_exists( 'gzencode' ) ) {
			$gz = gzencode( $html, 6 );
			if ( false !== $gz ) {
				@file_put_contents( $tmp, $gz, LOCK_EX ); // phpcs:ignore
				@rename( $tmp, $file . '.gz' ); // phpcs:ignore
			}
		}
		self::bump( 'misses' );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Clearing                                                            */
	/* ------------------------------------------------------------------ */

	private static function host_dirs() {
		$out = array();
		foreach ( self::hosts() as $h ) {
			$out[] = self::dir() . '/pages/' . $h;
		}
		return $out;
	}

	private static function rrmdir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = @scandir( $dir ); // phpcs:ignore
		foreach ( (array) $items as $i ) {
			if ( '.' === $i || '..' === $i ) {
				continue;
			}
			$p = $dir . '/' . $i;
			if ( is_dir( $p ) && ! is_link( $p ) ) {
				self::rrmdir( $p );
			} else {
				@unlink( $p ); // phpcs:ignore
			}
		}
		@rmdir( $dir ); // phpcs:ignore
	}

	/** Delete the cached copies of one page (and its /page/N/ pagination when asked). */
	public static function purge_path( $path, $pagination = false ) {
		$path = '/' . trim( (string) $path, '/' );
		if ( isset( self::$purged[ $path ] ) || self::$purged_all ) {
			return;
		}
		self::$purged[ $path ] = true;
		$rel = '/' === $path ? '' : preg_replace( '#[^\pL\pN/_.\-~%@]#u', '_', rawurldecode( $path ) );
		if ( false !== strpos( $rel, '..' ) ) {
			return;
		}
		foreach ( self::host_dirs() as $hd ) {
			$dir = $hd . $rel;
			foreach ( (array) glob( $dir . '/index*.html*' ) as $f ) {
				@unlink( $f ); // phpcs:ignore
			}
			if ( $pagination ) {
				self::rrmdir( $dir . '/page' );
			}
		}
	}

	public static function purge_url( $url, $pagination = false ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( null !== $path && false !== $path ) {
			self::purge_path( '' === $path ? '/' : $path, $pagination );
		}
	}

	/**
	 * Delete pages older than the lifespan. PHP serving checks age itself, but
	 * pages served straight by Nginx/Apache rules rely on this hourly sweep.
	 */
	public static function purge_expired() {
		$life = max( 0, (int) TF_Settings::get_value( self::MOD, 'lifespan', 10 ) ) * HOUR_IN_SECONDS;
		if ( ! $life ) {
			return 0;
		}
		$n = 0;
		foreach ( self::host_dirs() as $hd ) {
			if ( ! is_dir( $hd ) ) {
				continue;
			}
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $hd, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( $f->isFile() && 0 === strpos( $f->getFilename(), 'index' ) && time() - $f->getMTime() > $life ) {
					@unlink( $f->getPathname() ); // phpcs:ignore
					$n++;
				}
			}
		}
		if ( $n && TF_Settings::is_enabled( 'cache_preload' ) ) {
			do_action( 'terra_firma_preload_start' );
		}
		return $n;
	}

	/** Clear everything. */
	public static function purge_all( $reason = 'manual' ) {
		if ( self::$purged_all ) {
			return;
		}
		self::$purged_all = true;
		foreach ( self::host_dirs() as $hd ) {
			self::rrmdir( $hd );
		}
		update_option( 'tf_cache_last_purge', array( 'time' => time(), 'reason' => $reason ), false );
		self::host_purge_all();
		do_action( 'terra_firma_cache_purged_all', $reason );
	}

	/** URLs that show a post: the post, home, blog page, its terms, author and post type archive. */
	public static function related_urls( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return array();
		}
		$urls = array( home_url( '/' ) );
		$link = get_permalink( $post );
		if ( $link ) {
			$urls[] = $link;
		}
		if ( get_option( 'page_for_posts' ) ) {
			$urls[] = get_permalink( get_option( 'page_for_posts' ) );
		}
		foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
			$terms = get_the_terms( $post, $tax );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $t ) {
					$l = get_term_link( $t );
					if ( ! is_wp_error( $l ) ) {
						$urls[] = $l;
					}
				}
			}
		}
		$urls[] = get_author_posts_url( (int) $post->post_author );
		$archive = get_post_type_archive_link( $post->post_type );
		if ( $archive ) {
			$urls[] = $archive;
		}
		foreach ( get_post_ancestors( $post ) as $anc ) {
			$urls[] = get_permalink( $anc );
		}
		return array_values( array_unique( array_filter( (array) apply_filters( 'terra_firma_cache_related_urls', $urls, $post ) ) ) );
	}

	public static function purge_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || wp_is_post_revision( $post ) || 'nav_menu_item' === $post->post_type || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		$urls = self::related_urls( $post );
		foreach ( $urls as $u ) {
			self::purge_url( $u, $u !== get_permalink( $post ) );
		}
		do_action( 'terra_firma_cache_purged_urls', $urls );
	}

	/** Ask known host caches to clear too. */
	public static function host_purge_all() {
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( class_exists( 'WpeCommon' ) ) {
			if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
				WpeCommon::purge_memcached();
			}
			if ( method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
				WpeCommon::purge_varnish_cache();
			}
		}
		do_action( 'litespeed_purge_all' );
		do_action( 'rt_nginx_helper_purge_all' );
		if ( function_exists( 'wp_cache_flush' ) && wp_using_ext_object_cache() && apply_filters( 'terra_firma_flush_object_cache', false ) ) {
			wp_cache_flush();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Stats                                                               */
	/* ------------------------------------------------------------------ */

	private static function bump( $what ) {
		if ( 'misses' !== $what ) {
			return;
		}
		$f = self::dir() . '/stats-misses.txt';
		$n = is_file( $f ) ? (int) @file_get_contents( $f ) : 0; // phpcs:ignore
		@file_put_contents( $f, (string) ( $n + 1 ), LOCK_EX ); // phpcs:ignore
	}

	public static function stats() {
		$hits   = (int) @file_get_contents( self::dir() . '/stats-hits.txt' ); // phpcs:ignore
		$misses = (int) @file_get_contents( self::dir() . '/stats-misses.txt' ); // phpcs:ignore
		$files  = 0;
		$bytes  = 0;
		foreach ( self::host_dirs() as $hd ) {
			if ( ! is_dir( $hd ) ) {
				continue;
			}
			$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $hd, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( preg_match( '/index.*\.html$/', $f->getFilename() ) ) {
					$files++;
				}
				$bytes += $f->getSize();
			}
		}
		$total = $hits + $misses;
		return array(
			'hits'       => $hits,
			'misses'     => $misses,
			'hit_rate'   => $total ? (int) round( $hits / $total * 100 ) : null,
			'pages'      => $files,
			'bytes'      => $bytes,
			'last_purge' => get_option( 'tf_cache_last_purge', array() ),
		);
	}

	public static function reset_stats() {
		wp_delete_file( self::dir() . '/stats-hits.txt' );
		wp_delete_file( self::dir() . '/stats-misses.txt' );
	}

	/* ------------------------------------------------------------------ */
	/* Environment                                                         */
	/* ------------------------------------------------------------------ */

	public static function server() {
		$s = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		if ( false !== strpos( $s, 'litespeed' ) ) {
			return 'litespeed';
		}
		if ( false !== strpos( $s, 'nginx' ) || false !== strpos( $s, 'openresty' ) ) {
			return 'nginx';
		}
		if ( false !== strpos( $s, 'apache' ) ) {
			return 'apache';
		}
		if ( false !== strpos( $s, 'microsoft-iis' ) ) {
			return 'iis';
		}
		return $s ? $s : 'unknown';
	}

	public static function is_apache() {
		return in_array( self::server(), array( 'apache', 'litespeed' ), true ) && function_exists( 'insert_with_markers' );
	}

	/** Host-level page caching that makes ours redundant. */
	public static function host_cache() {
		if ( defined( 'KINSTAMU_VERSION' ) ) {
			return 'Kinsta';
		}
		if ( class_exists( 'WpeCommon' ) || getenv( 'IS_WPE' ) ) {
			return 'WP Engine';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) || defined( 'SiteGround_Optimizer\VERSION' ) ) {
			return 'SiteGround';
		}
		if ( defined( 'FLYWHEEL_CONFIG_DIR' ) ) {
			return 'Flywheel';
		}
		if ( defined( 'WPCOMSH_VERSION' ) || defined( 'IS_ATOMIC' ) ) {
			return 'WordPress.com';
		}
		if ( defined( 'PAGELYBIN' ) ) {
			return 'Pagely';
		}
		if ( defined( 'GD_SYSTEM_PLUGIN_DIR' ) ) {
			return 'GoDaddy';
		}
		if ( isset( $_SERVER['HTTP_X_VARNISH'] ) ) {
			return 'Varnish';
		}
		return '';
	}

	public static function other_cache_plugin() {
		$known  = array(
			'wp-rocket/wp-rocket.php'                    => 'WP Rocket',
			'w3-total-cache/w3-total-cache.php'          => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'                => 'WP Super Cache',
			'litespeed-cache/litespeed-cache.php'        => 'LiteSpeed Cache',
			'wp-fastest-cache/wpFastestCache.php'        => 'WP Fastest Cache',
			'cache-enabler/cache-enabler.php'            => 'Cache Enabler',
			'breeze/breeze.php'                          => 'Breeze',
			'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird',
			'sg-cachepress/sg-cachepress.php'            => 'SiteGround Speed Optimizer',
			'flying-press/flying-press.php'              => 'FlyingPress',
			'swift-performance-lite/performance.php'     => 'Swift Performance',
			'wp-optimize/wp-optimize.php'                => 'WP-Optimize',
		);
		$active = TF_Meta::active_plugins();
		foreach ( $known as $file => $name ) {
			if ( isset( $active[ $file ] ) ) {
				return $name;
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Server rules                                                        */
	/* ------------------------------------------------------------------ */

	private static function cache_url_path() {
		$rel = str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( self::dir() ) );
		$home_path = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		return $home_path . '/' . ltrim( $rel, '/' ) . '/pages';
	}

	public static function nginx_rules() {
		$path    = self::cache_url_path();
		$cookies = 'wordpress_logged_in|wp-postpass_|comment_author_|woocommerce_items_in_cart|wp_woocommerce_session_|woocommerce_cart_hash|tf_site_pass|tf_currency|tf_gate_|tf_ep_';
		return "# Terra Firma page cache — serve cached pages straight from Nginx.\n"
			. "# Put this inside your server { } block, before the existing location / { }.\n"
			. "set \$tf_cache_file \"\";\n"
			. "set \$tf_https \"\";\n"
			. "if (\$https = on) { set \$tf_https \"-https\"; }\n"
			. "if (\$http_x_forwarded_proto = https) { set \$tf_https \"-https\"; }\n"
			. "if (\$request_method = GET) { set \$tf_cache_file \"{$path}/\$host\${uri}/index\${tf_https}.html\"; }\n"
			. "if (\$query_string != \"\") { set \$tf_cache_file \"\"; }\n"
			. "if (\$http_cookie ~* \"({$cookies})\") { set \$tf_cache_file \"\"; }\n"
			. "if (\$http_x_tf_preload != \"\") { set \$tf_cache_file \"\"; }\n"
			. ( TF_Settings::get_value( self::MOD, 'mobile', false ) ? "if (\$http_user_agent ~* \"(Mobile|Android|Silk/|Kindle|BlackBerry|Opera Mini|Opera Mobi|iPhone|iPod)\") { set \$tf_cache_file \"\"; }\n" : '' )
			. "\n"
			. "# Then change the try_files line in location / { } to:\n"
			. "#   try_files \$tf_cache_file \$uri \$uri/ /index.php?\$args;\n\n"
			. "# Optional: long browser caching for static files.\n"
			. "location ~* \\.(css|js|mjs|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot|mp4|webm)\$ {\n"
			. "    expires 1y;\n"
			. "    add_header Cache-Control \"public, immutable\";\n"
			. "    access_log off;\n"
			. "    try_files \$uri =404;\n"
			. "}\n"
			. "gzip on;\n"
			. "gzip_types text/css application/javascript application/json image/svg+xml text/plain text/xml;\n";
	}

	public static function apache_rules() {
		$path = self::cache_url_path();
		$base = trailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		$r    = array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteBase ' . $base,
			'RewriteCond %{HTTPS} on [OR]',
			'RewriteCond %{HTTP:X-Forwarded-Proto} https',
			'RewriteRule .* - [E=TF_HTTPS:-https]',
			'RewriteCond %{REQUEST_METHOD} GET',
			'RewriteCond %{QUERY_STRING} ^$',
			'RewriteCond %{HTTP:X-TF-Preload} ^$',
			'RewriteCond %{HTTP:Cookie} !(wordpress_logged_in|wp-postpass_|comment_author_|woocommerce_items_in_cart|wp_woocommerce_session_|woocommerce_cart_hash|tf_site_pass|tf_currency|tf_gate_|tf_ep_) [NC]',
			'RewriteCond %{HTTP_USER_AGENT} ' . ( TF_Settings::get_value( self::MOD, 'mobile', false ) ? '!(Mobile|Android|Silk/|Kindle|BlackBerry|Opera\ Mini|Opera\ Mobi|iPhone|iPod) [NC]' : '.*' ),
			'RewriteCond %{DOCUMENT_ROOT}' . $path . '/%{HTTP_HOST}%{REQUEST_URI}/index%{ENV:TF_HTTPS}.html -f',
			'RewriteRule ^(.*)$ ' . $path . '/%{HTTP_HOST}%{REQUEST_URI}/index%{ENV:TF_HTTPS}.html [L]',
			'</IfModule>',
			'<IfModule mod_expires.c>',
			'ExpiresActive On',
			'ExpiresByType text/css "access plus 1 year"',
			'ExpiresByType application/javascript "access plus 1 year"',
			'ExpiresByType image/webp "access plus 1 year"',
			'ExpiresByType image/avif "access plus 1 year"',
			'ExpiresByType image/jpeg "access plus 1 year"',
			'ExpiresByType image/png "access plus 1 year"',
			'ExpiresByType image/svg+xml "access plus 1 year"',
			'ExpiresByType font/woff2 "access plus 1 year"',
			'ExpiresByType text/html "access plus 0 seconds"',
			'</IfModule>',
			'<IfModule mod_deflate.c>',
			'AddOutputFilterByType DEFLATE text/html text/css application/javascript application/json image/svg+xml text/plain text/xml',
			'</IfModule>',
		);
		return $r;
	}

	public static function write_htaccess( $on ) {
		$file = get_home_path() . '.htaccess';
		if ( ( file_exists( $file ) && ! is_writable( $file ) ) || ( ! file_exists( $file ) && ! is_writable( dirname( $file ) ) ) ) {
			return false;
		}
		// Our block goes first so cached files win before WordPress's own rules.
		$lines = $on ? self::apache_rules() : array();
		$src   = file_exists( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore
		$src   = preg_replace( '/# BEGIN Terra Firma.*?# END Terra Firma\R?/s', '', $src );
		$block = $lines ? "# BEGIN Terra Firma\n" . implode( "\n", $lines ) . "\n# END Terra Firma\n\n" : '';
		return false !== file_put_contents( $file, $block . ltrim( $src ), LOCK_EX ); // phpcs:ignore
	}

	public static function htaccess_active() {
		$file = function_exists( 'get_home_path' ) ? get_home_path() . '.htaccess' : ABSPATH . '.htaccess';
		return is_file( $file ) && false !== strpos( (string) file_get_contents( $file ), '# BEGIN Terra Firma' ); // phpcs:ignore
	}

	/* ------------------------------------------------------------------ */
	/* Deactivation                                                        */
	/* ------------------------------------------------------------------ */

	public static function teardown() {
		self::remove_dropin();
		self::set_wp_cache( false );
		if ( function_exists( 'get_home_path' ) || ( file_exists( ABSPATH . 'wp-admin/includes/file.php' ) && require_once ABSPATH . 'wp-admin/includes/file.php' ) ) {
			if ( self::is_apache() ) {
				self::write_htaccess( false );
			}
		}
		self::rrmdir( self::dir() );
		foreach ( array( 'tf_cache_gc', 'tf_preload_batch' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
