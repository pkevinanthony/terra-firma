<?php
/**
 * Extra knowledge about modules used by the dashboard: which ones are risky
 * and which other plugins already do the same job.
 */

defined( 'ABSPATH' ) || exit;

class TF_Meta {

	/** @var string[]|null */
	private static $active = null;

	/**
	 * @return array|null array( 'label', 'text', 'emergency' ) or null when the module is safe.
	 */
	public static function risk( $id ) {
		$generic = __( 'Rename the wp-content/plugins/terra-firma folder (by FTP or your host’s file manager) to switch every module off.', 'terra-firma' );
		$map     = array(
			'change_login_url'    => array( __( 'Can lock you out', 'terra-firma' ), __( 'If you forget the new address you can’t reach the login page.', 'terra-firma' ), "define( 'TF_DISABLE_CUSTOM_LOGIN_URL', true );" ),
			'two_factor'          => array( __( 'Can lock you out', 'terra-firma' ), __( 'Anyone who loses their phone needs a backup code or an administrator to reset them.', 'terra-firma' ), '' ),
			'code_snippets'       => array( __( 'Runs your code', 'terra-firma' ), __( 'Broken PHP snippets are switched off automatically, but test new code on a staging site first.', 'terra-firma' ), "define( 'TF_SNIPPETS_SAFE_MODE', true );" ),
			'password_protection' => array( __( 'Hides the whole site', 'terra-firma' ), __( 'Visitors and search engines will only see a password prompt.', 'terra-firma' ), '' ),
			'maintenance_mode'    => array( __( 'Hides the whole site', 'terra-firma' ), __( 'Visitors get a maintenance page instead of your content.', 'terra-firma' ), '' ),
			'disable_rest_api'    => array( __( 'Can break plugins', 'terra-firma' ), __( 'Forms, shops and page builders that call the REST API for visitors may stop working unless you allow their routes.', 'terra-firma' ), '' ),
			'disable_updates'     => array( __( 'Security risk', 'terra-firma' ), __( 'Skipped updates can leave known security holes open.', 'terra-firma' ), '' ),
			'firewall'            => array( __( 'Can block real visitors', 'terra-firma' ), __( 'Unusual but legitimate requests may be blocked. Start in Learning mode on complex sites and use “Allow” on anything wrongly blocked.', 'terra-firma' ), "define( 'TF_DISABLE_FIREWALL', true );" ),
			'mcp_server'          => array( __( 'Gives AI apps access', 'terra-firma' ), __( 'Anyone holding a key can act as its user. Use read-only keys where possible and revoke keys you no longer use.', 'terra-firma' ), '' ),
			'file_optimization'   => array( __( 'Can break scripts', 'terra-firma' ), __( 'Deferring or delaying JavaScript can stop sliders, menus or forms from working. Check key pages logged out after switching it on, and add exclusions if needed.', 'terra-firma' ), "define( 'TF_DISABLE_OPTIMIZE', true );" ),
			'database_cleanup'    => array( __( 'Deletes data', 'terra-firma' ), __( 'Removed revisions, trashed posts and comments can’t be brought back. Keep a recent backup.', 'terra-firma' ), '' ),
			'object_cache'        => array( __( 'Changes how WordPress stores data', 'terra-firma' ), __( 'A few plugins assume nothing is remembered between page loads. If something looks out of date, press “Empty object cache”, or list that plugin’s cache group under “Never store these cache groups”.', 'terra-firma' ), "define( 'TF_DISABLE_OBJECT_CACHE', true );" ),
			'page_cache'          => array( __( 'Visitors may see older pages', 'terra-firma' ), __( 'Pages update when you edit them, but content changed by other plugins may need a manual Clear cache.', 'terra-firma' ), "define( 'TF_DISABLE_CACHE', true );" ),
			'dashboard_access'    => array( __( 'Locks roles out of wp-admin', 'terra-firma' ), __( 'Users in the chosen roles won’t be able to open the dashboard at all.', 'terra-firma' ), '' ),
			'file_manager'        => array( __( 'Can change site files', 'terra-firma' ), __( 'Anyone who passes the extra check can edit, upload and delete files in wp-content. Deleted files go to Trash and edits keep the old version, but keep a backup.', 'terra-firma' ), "define( 'TF_DISABLE_FILE_MANAGER', true );" ),
		);
		if ( ! isset( $map[ $id ] ) ) {
			return null;
		}
		return array(
			'label'     => $map[ $id ][0],
			'text'      => $map[ $id ][1],
			'emergency' => $map[ $id ][2],
			'fallback'  => $generic,
		);
	}

	/** Plugins that overlap each module: plugin file => name. */
	private static function overlaps() {
		return array(
			'limit_login_attempts' => array(
				'wordfence/wordfence.php'                                  => 'Wordfence',
				'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' => 'Limit Login Attempts Reloaded',
				'loginizer/loginizer.php'                                  => 'Loginizer',
				'better-wp-security/better-wp-security.php'                => 'Solid Security',
				'all-in-one-wp-security-and-firewall/wp-security.php'      => 'All-In-One Security',
			),
			'two_factor'           => array(
				'two-factor/two-factor.php'           => 'Two Factor',
				'wp-2fa/wp-2fa.php'                   => 'WP 2FA',
				'wordfence/wordfence.php'             => 'Wordfence',
				'better-wp-security/better-wp-security.php' => 'Solid Security',
			),
			'email_smtp'           => array(
				'wp-mail-smtp/wp_mail_smtp.php'       => 'WP Mail SMTP',
				'post-smtp/postman-smtp.php'          => 'Post SMTP',
				'fluent-smtp/fluent-smtp.php'         => 'FluentSMTP',
				'easy-wp-smtp/easy-wp-smtp.php'       => 'Easy WP SMTP',
			),
			'redirect_manager'     => array(
				'redirection/redirection.php'         => 'Redirection',
				'seo-by-rank-math/rank-math.php'      => 'Rank Math',
				'wordpress-seo-premium/wp-seo-premium.php' => 'Yoast SEO Premium',
			),
			'slick_cart'           => array(
				'slick-cart/slick-cart.php'           => 'Slick Cart (stand-alone)',
				'side-cart-woocommerce/xoo-wsc-main.php' => 'Side Cart WooCommerce',
			),
			'store_labels'         => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_product_display' => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_catalog'        => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_checkout'       => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
				'woo-checkout-field-editor-pro/checkout-form-designer.php' => 'Checkout Field Editor',
			),
			'store_orders'         => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
				'woocommerce-sequential-order-numbers/woocommerce-sequential-order-numbers.php' => 'Sequential Order Numbers',
				'custom-order-numbers-for-woocommerce/custom-order-numbers-for-woocommerce.php' => 'Custom Order Numbers',
			),
			'store_pricing'        => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
				'wholesale-prices/woocommerce-wholesale-prices.bootstrap.php' => 'Wholesale Prices',
				'woo-discount-rules/woo-discount-rules.php' => 'Discount Rules',
			),
			'store_cost_of_goods'  => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
				'cost-of-goods-for-woocommerce/cost-of-goods-for-woocommerce.php' => 'Cost of Goods',
			),
			'store_wishlist'       => array(
				'yith-woocommerce-wishlist/init.php' => 'YITH Wishlist',
				'ti-woocommerce-wishlist/ti-woocommerce-wishlist.php' => 'TI Wishlist',
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_my_account'     => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_invoices'       => array(
				'woocommerce-pdf-invoices-packing-slips/woocommerce-pdf-invoices-packingslips.php' => 'PDF Invoices & Packing Slips',
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_abandoned_cart' => array(
				'woo-cart-abandonment-recovery/woo-cart-abandonment-recovery.php' => 'Cart Abandonment Recovery',
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_product_addons' => array(
				'woocommerce-product-addons/woocommerce-product-addons.php' => 'Product Add-Ons',
				'product-extras-for-woocommerce/product-extras-for-woocommerce.php' => 'Product Add-Ons Ultimate',
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_feeds'          => array(
				'google-listings-and-ads/google-listings-and-ads.php' => 'Google for WooCommerce',
				'woo-product-feed-pro/woocommerce-sea.php' => 'Product Feed PRO',
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_preorders'      => array(
				'woocommerce-pre-orders/woocommerce-pre-orders.php' => 'WooCommerce Pre-Orders',
				'pre-orders-for-woocommerce/pre-orders-for-woocommerce.php' => 'Pre-Orders for WooCommerce',
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_access'         => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_shipping'       => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_currency'       => array(
				'woocommerce-multilingual/wpml-woocommerce.php' => 'WooCommerce Multilingual & Multicurrency',
				'woo-multi-currency/woo-multi-currency.php' => 'CURCY Multi Currency',
				'currency-switcher-woocommerce/currency-switcher-woocommerce.php' => 'Currency Switcher',
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_eu_vat'         => array(
				'woocommerce-eu-vat-number/woocommerce-eu-vat-number.php' => 'EU VAT Number',
				'eu-vat-for-woocommerce/eu-vat-for-woocommerce.php' => 'EU/UK VAT for WooCommerce',
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'store_fbt'            => array(
				'woocommerce-jetpack/woocommerce-jetpack.php' => 'Booster for WooCommerce',
			),
			'forms_limits'         => array(
				'gp-limit-submissions/gp-limit-submissions.php' => 'GP Limit Submissions',
				'gp-email-validator/gp-email-validator.php' => 'GP Email Validator',
				'gp-blocklist/gp-blocklist.php'       => 'GP Blocklist',
				'gp-disable-entry-creation/gp-disable-entry-creation.php' => 'GP Disable Entry Creation',
			),
			'forms_fields'         => array(
				'gp-unique-id/gp-unique-id.php'       => 'GP Unique ID',
				'gp-word-count/gp-word-count.php'     => 'GP Word Count',
				'gp-limit-checkboxes/gp-limit-checkboxes.php' => 'GP Limit Checkboxes',
				'gp-limit-dates/gp-limit-dates.php'   => 'GP Limit Dates',
				'gp-read-only/gp-read-only.php'       => 'GP Read Only',
				'gp-copy-cat/gp-copy-cat.php'         => 'GP Copy Cat',
				'gp-terms-of-service/gp-terms-of-service.php' => 'GP Terms of Service',
			),
			'forms_flow'           => array(
				'gp-reload-form/gp-reload-form.php'   => 'GP Reload Form',
				'gp-multi-page-navigation/gp-multi-page-navigation.php' => 'GP Multi-Page Navigation',
				'gp-preview-submission/gp-preview-submission.php' => 'GP Preview Submission',
				'gp-submit-to-access/gp-submit-to-access.php' => 'GP Submit to Access',
				'gp-easy-passthrough/gp-easy-passthrough.php' => 'GP Easy Passthrough',
				'gp-post-content-merge-tags/gp-post-content-merge-tags.php' => 'GP Post Content Merge Tags',
				'gp-auto-login/gp-auto-login.php'     => 'GP Auto Login',
				'gp-page-transitions/gp-page-transitions.php' => 'GP Page Transitions',
				'gp-advanced-save-and-continue/gp-advanced-save-and-continue.php' => 'GP Advanced Save & Continue',
			),
			'forms_files'          => array(
				'gp-file-renamer/gp-file-renamer.php' => 'GP File Renamer',
				'gp-media-library/gp-media-library.php' => 'GP Media Library',
			),
			'forms_commerce'       => array(
				'gp-conditional-pricing/gp-conditional-pricing.php' => 'GP Conditional Pricing',
				'gp-ecommerce-fields/gp-ecommerce-fields.php' => 'GP eCommerce Fields',
				'gp-inventory/gp-inventory.php'       => 'GP Inventory',
				'gp-pay-per-word/gp-pay-per-word.php' => 'GP Pay Per Word',
				'gp-price-range/gp-price-range.php'   => 'GP Price Range',
				'gp-advanced-calculations/gp-advanced-calculations.php' => 'GP Advanced Calculations',
			),
			'forms_inputs'         => array(
				'gp-advanced-phone-field/gp-advanced-phone-field.php' => 'GP Advanced Phone Field',
				'gp-address-autocomplete/gp-address-autocomplete.php' => 'GP Address Autocomplete',
				'gp-advanced-select/gp-advanced-select.php' => 'GP Advanced Select',
				'gp-auto-list-field/gp-auto-list-field.php' => 'GP Auto List Field',
				'gp-advanced-conditional-logic/gp-advanced-conditional-logic.php' => 'GP Advanced Conditional Logic',
				'gp-qr-code/gp-qr-code.php'           => 'GP QR Code',
			),
			'forms_notify'         => array(
				'gp-notification-scheduler/gp-notification-scheduler.php' => 'GP Notification Scheduler',
				'gp-email-users/gp-email-users.php'   => 'GP Email Users',
				'gp-better-user-activation/gp-better-user-activation.php' => 'GP Better User Activation',
			),
			'forms_reports'        => array(
				'delta-form-reports/delta-form-reports.php' => 'Delta Form Reports',
				'gf-live-reports/gf-live-reports.php' => 'GF Live Reports',
				'gravityview/gravityview.php'         => 'GravityView',
			),
			'forms_populate'       => array(
				'gp-populate-anything/gp-populate-anything.php' => 'GP Populate Anything',
			),
			'forms_entries'        => array(
				'gravityrevisions/gravityrevisions.php' => 'GravityRevisions',
				'gravityactions/gravityactions.php'   => 'GravityActions',
				'gravityimport/gravityimport.php'     => 'GravityImport',
				'gravitycalendar/gravitycalendar.php' => 'GravityCalendar',
			),
			'seo_404_monitor'      => array(
				'redirection/redirection.php'         => 'Redirection',
				'404-to-301/404-to-301.php'           => '404 to 301',
			),
			'code_snippets'        => array(
				'code-snippets/code-snippets.php'     => 'Code Snippets',
				'insert-headers-and-footers/ihaf.php' => 'WPCode',
			),
			'insert_code'          => array(
				'insert-headers-and-footers/ihaf.php' => 'WPCode',
			),
			'captcha'              => array(
				'simple-cloudflare-turnstile/simple-cloudflare-turnstile.php' => 'Simple Cloudflare Turnstile',
				'advanced-google-recaptcha/advanced-google-recaptcha.php'     => 'Advanced Google reCAPTCHA',
			),
			'database_backup'      => array(
				'updraftplus/updraftplus.php'         => 'UpdraftPlus',
				'backwpup/backwpup.php'               => 'BackWPup',
				'wpvivid-backuprestore/wpvivid-backuprestore.php' => 'WPvivid',
				'blogvault-real-time-backup/blogvault.php' => 'BlogVault',
			),
			'change_login_url'     => array(
				'wps-hide-login/wps-hide-login.php'   => 'WPS Hide Login',
			),
			'brand_theme'          => array(
				'loginpress/loginpress.php'                         => 'LoginPress',
				'login-customizer/login-customizer.php'             => 'Login Customizer',
				'custom-login/custom-login.php'                     => 'Custom Login',
				'white-label-cms/wlcms-plugin.php'                  => 'White Label CMS',
				'ultimate-branding/ultimate-branding.php'           => 'Branda',
			),
			'disable_comments'     => array(
				'disable-comments/disable-comments.php' => 'Disable Comments',
			),
			'custom_content_types' => array(
				'custom-post-type-ui/custom-post-type-ui.php' => 'Custom Post Type UI',
			),
			'admin_menu_organizer' => array(
				'admin-menu-editor/menu-editor.php'   => 'Admin Menu Editor',
			),
			'svg_upload'           => array(
				'safe-svg/safe-svg.php'               => 'Safe SVG',
			),
			'content_duplication'  => array(
				'duplicate-post/duplicate-post.php'   => 'Yoast Duplicate Post',
			),
			'maintenance_mode'     => array(
				'coming-soon/coming-soon.php'         => 'SeedProd',
			),
			'file_manager'         => array(
				'wp-file-manager/file_folder_manager.php' => 'WP File Manager',
				'filester/ninja-file-manager.php'         => 'Filester',
			),
			'seo_core'             => array(
				'wordpress-seo/wp-seo.php'                    => 'Yoast SEO',
				'seo-by-rank-math/rank-math.php'              => 'Rank Math',
				'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO',
				'wp-seopress/seopress.php'                    => 'SEOPress',
				'autodescription/autodescription.php'         => 'The SEO Framework',
				'slim-seo/slim-seo.php'                       => 'Slim SEO',
			),
			'object_cache'         => array(
				'redis-cache/redis-cache.php'           => 'Redis Object Cache',
				'object-cache-pro/object-cache-pro.php' => 'Object Cache Pro',
				'wp-redis/wp-redis.php'                 => 'WP Redis',
				'docket-cache/docket-cache.php'         => 'Docket Cache',
			),
			'page_cache'           => array(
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
				'wp-optimize/wp-optimize.php'                => 'WP-Optimize',
			),
			'file_optimization'    => array(
				'wp-rocket/wp-rocket.php'                    => 'WP Rocket',
				'autoptimize/autoptimize.php'                => 'Autoptimize',
				'perfmatters/perfmatters.php'                => 'Perfmatters',
				'litespeed-cache/litespeed-cache.php'        => 'LiteSpeed Cache',
				'flying-press/flying-press.php'              => 'FlyingPress',
				'w3-total-cache/w3-total-cache.php'          => 'W3 Total Cache',
			),
			'media_optimization'   => array(
				'wp-rocket/wp-rocket.php'                    => 'WP Rocket',
				'perfmatters/perfmatters.php'                => 'Perfmatters',
				'a3-lazy-load/a3-lazy-load.php'              => 'a3 Lazy Load',
				'flying-press/flying-press.php'              => 'FlyingPress',
			),
			'database_cleanup'     => array(
				'wp-optimize/wp-optimize.php'                => 'WP-Optimize',
				'advanced-database-cleaner/advanced-db-cleaner.php' => 'Advanced Database Cleaner',
			),
			'firewall'             => array(
				'wordfence/wordfence.php'                             => 'Wordfence',
				'better-wp-security/better-wp-security.php'           => 'Solid Security',
				'all-in-one-wp-security-and-firewall/wp-security.php' => 'All-In-One Security',
				'ninjafirewall/ninjafirewall.php'                     => 'NinjaFirewall',
				'sucuri-scanner/sucuri.php'                           => 'Sucuri Security',
				'bbq-firewall/block-bad-queries.php'                  => 'BBQ Firewall',
			),
			'malware_scanner'      => array(
				'wordfence/wordfence.php'                             => 'Wordfence',
				'sucuri-scanner/sucuri.php'                           => 'Sucuri Security',
				'malcare-security/malcare.php'                        => 'MalCare',
				'gotmls/index.php'                                    => 'Anti-Malware Security',
			),
			'security_headers'     => array(
				'headers-security-advanced-hsts-wp/headers-security-advanced-hsts-wp.php' => 'Headers Security Advanced & HSTS WP',
				'http-headers/http-headers.php'                       => 'HTTP Headers',
			),
			'backup_migration'     => array(
				'all-in-one-wp-migration/all-in-one-wp-migration.php' => 'All-in-One WP Migration',
				'updraftplus/updraftplus.php'                         => 'UpdraftPlus',
				'duplicator/duplicator.php'                           => 'Duplicator',
				'backwpup/backwpup.php'                               => 'BackWPup',
				'wpvivid-backuprestore/wpvivid-backuprestore.php'     => 'WPvivid',
			),
			'google_analytics'     => array(
				'google-site-kit/google-site-kit.php'        => 'Site Kit by Google',
				'google-analytics-for-wordpress/googleanalytics.php' => 'MonsterInsights',
				'google-analytics-dashboard-for-wp/gadwp.php' => 'ExactMetrics',
				'ga-google-analytics/ga-google-analytics.php' => 'GA Google Analytics',
				'duracelltomi-google-tag-manager/duracelltomi-google-tag-manager-for-wordpress.php' => 'GTM4WP',
				'woocommerce-google-analytics-integration/woocommerce-google-analytics-integration.php' => 'Google Analytics for WooCommerce',
			),
			'cdn_cloudflare'       => array(
				'cloudflare/cloudflare.php'                  => 'Cloudflare',
			),
			'user_role_manager'    => array(
				'members/members.php'                 => 'Members',
				'user-role-editor/user-role-editor.php' => 'User Role Editor',
			),
		);
	}

	public static function active_plugins() {
		if ( null === self::$active ) {
			$list = (array) get_option( 'active_plugins', array() );
			if ( is_multisite() ) {
				$list = array_merge( $list, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
			}
			self::$active = array_flip( $list );
		}
		return self::$active;
	}

	/** @return string[] Names of active plugins that overlap this module. */
	public static function conflicts( $id ) {
		$map = self::overlaps();
		if ( empty( $map[ $id ] ) ) {
			return array();
		}
		$active = self::active_plugins();
		$out    = array();
		foreach ( $map[ $id ] as $file => $name ) {
			if ( isset( $active[ $file ] ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}
}
