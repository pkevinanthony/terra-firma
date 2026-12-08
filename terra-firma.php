<?php
/**
 * Plugin Name:       Terra Firma
 * Description:       One modular toolkit for WordPress: content tools, admin clean-up, login security, custom code, SEO with AI agents, page caching and performance, a firewall and malware scanner, backups and migration, and a native MCP server for AI apps. Turn on only what you need.
 * Version:           0.47.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Terra Firma
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       terra-firma
 * Update URI:        terra-firma
 */

defined( 'ABSPATH' ) || exit;

define( 'TF_VERSION', '0.47.0' );
define( 'TF_FILE', __FILE__ );
define( 'TF_DIR', plugin_dir_path( __FILE__ ) );
define( 'TF_URL', plugin_dir_url( __FILE__ ) );
define( 'TF_OPTION', 'terra_firma' );

// The site running Simple License Server, e.g. 'https://your-store.com'.
// Empty = licensing off (everything works). Can also be set in wp-config.php.
if ( ! defined( 'TF_LICENSE_SERVER' ) ) {
	define( 'TF_LICENSE_SERVER', '' );
}

// Where updates come from while no license server is set: GitHub releases
// with a terra-firma.zip asset. Empty turns update checks off.
if ( ! defined( 'TF_UPDATE_REPO' ) ) {
	define( 'TF_UPDATE_REPO', 'pkevinanthony/terra-firma' );
}

// Crash guard first: an error in Terra Firma must never take the whole site down.
require_once TF_DIR . 'includes/class-tf-guard.php';
TF_Guard::start();
if ( TF_Guard::safe_mode() ) {
	// Safe mode: only what's needed to receive a (signed) fixed update.
	require_once TF_DIR . 'includes/class-tf-license.php';
	require_once TF_DIR . 'includes/class-tf-updater.php';
	require_once TF_DIR . 'includes/class-tf-signature.php';
	TF_Updater::init();
	TF_Signature::init();
	add_filter( 'pre_set_site_transient_update_plugins', array( 'TF_License', 'update_check' ) );
	add_filter( 'plugins_api', array( 'TF_License', 'plugin_info' ), 20, 3 );
	return;
}

require_once TF_DIR . 'includes/class-tf-module.php';
require_once TF_DIR . 'includes/class-tf-settings.php';
require_once TF_DIR . 'includes/class-tf-secrets.php';
require_once TF_DIR . 'includes/class-tf-license.php';
require_once TF_DIR . 'includes/class-tf-updater.php';
require_once TF_DIR . 'includes/class-tf-signature.php';
require_once TF_DIR . 'includes/security/class-tf-activity.php';
require_once TF_DIR . 'includes/class-tf-plugin.php';
require_once TF_DIR . 'includes/class-tf-meta.php';
require_once TF_DIR . 'includes/class-tf-history.php';
require_once TF_DIR . 'includes/perf/serve.php';
require_once TF_DIR . 'includes/perf/class-tf-cache.php';
require_once TF_DIR . 'includes/perf/class-tf-object-cache.php';
require_once TF_DIR . 'includes/perf/class-tf-output.php';
require_once TF_DIR . 'includes/perf/class-tf-css-prune.php';
require_once TF_DIR . 'includes/security/class-tf-firewall.php';
require_once TF_DIR . 'includes/security/class-tf-scanner.php';
require_once TF_DIR . 'includes/security/class-tf-file-watch.php';
require_once TF_DIR . 'includes/security/class-tf-csp.php';
add_action( 'admin_init', array( 'TF_File_Watch', 'sync' ) );
require_once TF_DIR . 'includes/security/class-tf-2fa.php';
require_once TF_DIR . 'includes/security/class-tf-passkey.php';
require_once TF_DIR . 'includes/backup/class-tf-backup.php';
require_once TF_DIR . 'includes/backup/class-tf-backup-crypt.php';
require_once TF_DIR . 'includes/backup/class-tf-remote.php';
require_once TF_DIR . 'includes/analytics/class-tf-ga.php';
require_once TF_DIR . 'includes/mcp/class-tf-mcp.php';
require_once TF_DIR . 'includes/mcp/class-tf-mcp-tools.php';
require_once TF_DIR . 'includes/mail/class-tf-mail.php';
require_once TF_DIR . 'includes/mail/class-tf-mail-status.php';
require_once TF_DIR . 'includes/mail/class-tf-mail-log.php';
require_once TF_DIR . 'includes/mail/class-tf-mail-admin.php';
require_once TF_DIR . 'includes/files/class-tf-files.php';
require_once TF_DIR . 'includes/perf/class-tf-psi.php';
require_once TF_DIR . 'includes/perf/class-tf-perf-impact.php';
require_once TF_DIR . 'includes/seo/class-tf-seo-live.php';

if ( is_admin() ) {
	require_once TF_DIR . 'includes/class-tf-presets.php';
	require_once TF_DIR . 'includes/class-tf-health.php';
	require_once TF_DIR . 'includes/class-tf-admin.php';
	require_once TF_DIR . 'includes/perf/class-tf-perf-admin.php';
	require_once TF_DIR . 'includes/security/class-tf-sec-admin.php';
	require_once TF_DIR . 'includes/security/class-tf-2fa-admin.php';
	require_once TF_DIR . 'includes/backup/class-tf-backup-admin.php';
	require_once TF_DIR . 'includes/mcp/class-tf-mcp-admin.php';
	require_once TF_DIR . 'includes/files/class-tf-files-admin.php';
}

TF_Settings::init();
TF_Secrets::init();
TF_License::init();
TF_Updater::init();
TF_Signature::init();
TF_History::init();
TF_Cache::init();
TF_Object_Cache::init();
TF_Output::init();
TF_Firewall::init();
TF_MCP::init();
TF_Remote::init();
TF_Perf_Impact::init();

// Remove the cache drop-in, WP_CACHE and server rules on deactivation; settings stay.
register_deactivation_hook(
	__FILE__,
	function () {
		TF_Cache::teardown();
		TF_Object_Cache::teardown();
		TF_Firewall::teardown();
		TF_License::unschedule();
		TF_Mail_Log::unschedule();
		wp_clear_scheduled_hook( 'tf_fm_trash_cleanup' );
		wp_clear_scheduled_hook( 'tf_2fa_daily' );
	}
);
// Tell WooCommerce that Terra Firma works with its order tables (HPOS) and the block cart and checkout.
// Done here, not in a module, so it holds whichever store modules are switched on.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TF_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TF_FILE, true );
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		if ( TF_Settings::is_enabled( 'page_cache' ) ) {
			TF_Cache::sync();
		}
		if ( TF_Settings::is_enabled( 'firewall' ) ) {
			TF_Firewall::sync();
		}
		if ( TF_Settings::is_enabled( 'object_cache' ) ) {
			TF_Object_Cache::sync();
		}
	}
);

TF_Plugin::instance()->boot();

if ( is_admin() ) {
	TF_Perf_Admin::boot();
	new TF_Sec_Admin();
	new TF_2FA_Admin();
	new TF_Backup_Admin();
	new TF_MCP_Admin();
	new TF_Mail_Admin();
	new TF_Files_Admin();
}
