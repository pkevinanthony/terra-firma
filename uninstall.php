<?php
/**
 * Removes Terra Firma data when the plugin is deleted from the Plugins screen.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'terra_firma' );
delete_option( 'tf_lla_log' );
delete_option( 'tf_snippets_active' );
delete_option( 'tf_columns_seen' );
delete_option( 'tf_history' );
delete_option( 'tf_ui' );
delete_metadata( 'user', 0, 'tf_layout', '', true );
delete_option( 'tf_seo_audit' );
delete_option( 'tf_seo_proposals' );
delete_option( 'tf_seo_inlinks' );
delete_option( 'tf_seo_import_state' );
delete_option( 'tf_indexnow_key' );
delete_option( 'tf_indexnow_log' );
delete_option( 'tf_404_db' );
delete_transient( 'slick_cart_fs_threshold' );
delete_option( 'tf_order_seq' );
delete_option( 'tf_invoice_seq' );
delete_option( 'tf_credit_seq' );
delete_option( 'tf_country_hidden_products' );
delete_option( 'tf_carts_db' );
delete_option( 'tf_cart_unsub' );
delete_option( 'tf_restricted_products' );
wp_clear_scheduled_hook( 'tf_preorders_release' );
delete_option( 'tf_currency_rates' );
wp_clear_scheduled_hook( 'tf_currency_rates_update' );
wp_clear_scheduled_hook( 'tf_fbt_rebuild' );
wp_clear_scheduled_hook( 'tf_abandoned_cart_cron' );
$GLOBALS['wpdb']->query( "DROP TABLE IF EXISTS {$GLOBALS['wpdb']->prefix}tf_carts" ); // phpcs:ignore WordPress.DB
wp_clear_scheduled_hook( 'tf_404_prune' );
$GLOBALS['wpdb']->query( "DROP TABLE IF EXISTS {$GLOBALS['wpdb']->prefix}tf_404_log" ); // phpcs:ignore WordPress.DB
// SEO titles and descriptions stored on posts (_tf_seo_*) are kept so they aren't lost by accident.
$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE 'tf\\_gf\\_limit\\_log\\_%' OR option_name LIKE '\\_transient\\_tf\\_mx\\_%' OR option_name LIKE '\\_transient\\_timeout\\_tf\\_mx\\_%'" ); // phpcs:ignore WordPress.DB
$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->usermeta} WHERE meta_key LIKE 'tf\\_gate\\_%'" ); // phpcs:ignore WordPress.DB
delete_option( 'tf_gf_bulk_job' );
delete_option( 'tf_gf_unsub' );
wp_clear_scheduled_hook( 'tf_gf_bulk_email' );
wp_unschedule_hook( 'tf_gf_scheduled_notification' ); // Scheduled notifications are dropped with the plugin.
foreach ( array( 'rows', 'values', 'views', 'shares' ) as $tf_fr_t ) {
	$GLOBALS['wpdb']->query( "DROP TABLE IF EXISTS {$GLOBALS['wpdb']->prefix}tf_fr_{$tf_fr_t}" ); // phpcs:ignore WordPress.DB
}
foreach ( array( 'tf_fr_db_version', 'tf_fr_indexed_forms', 'tf_fr_rewrite_version', 'tf_fr_branding', 'tf_fr_hub', 'tf_fr_hub_rewrite' ) as $tf_fr_o ) {
	delete_option( $tf_fr_o );
}
delete_metadata( 'user', 0, 'tf_fr_last_view', '', true );
delete_option( 'tf_fr_export_sent' );
$GLOBALS['wpdb']->query( "DROP TABLE IF EXISTS {$GLOBALS['wpdb']->prefix}tf_wpf_entries" ); // phpcs:ignore WordPress.DB
delete_option( 'tf_wpf_db' );
wp_clear_scheduled_hook( 'tf_wpf_prune' );
wp_unschedule_hook( 'tf_wpf_send' );
wp_clear_scheduled_hook( 'tf_wpf_draft_prune' );
$tf_wpf_up = wp_upload_dir( null, false );
$tf_wpf_up = trailingslashit( $tf_wpf_up['basedir'] ) . 'tf-wpf-uploads';
if ( is_dir( $tf_wpf_up ) ) {
	$tf_wpf_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tf_wpf_up, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $tf_wpf_it as $tf_wpf_f ) {
		$tf_wpf_f->isDir() ? @rmdir( $tf_wpf_f->getPathname() ) : wp_delete_file( $tf_wpf_f->getPathname() ); // phpcs:ignore
	}
	@rmdir( $tf_wpf_up ); // phpcs:ignore
}
$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE 'tf\\_gf\\_import\\_job\\_%'" ); // phpcs:ignore WordPress.DB
// Entry change history (tf_revisions entry meta) is kept with the entries.
wp_clear_scheduled_hook( 'tf_fr_scheduled_exports' );
// Gravity Forms unique-ID counters (tf_gf_uid_*) are kept so reference numbers never repeat if the plugin comes back.
delete_option( 'tf_custom_presets' );
delete_option( 'tf_flush_rewrites' );
delete_option( 'tf_backup_dir' ); // Backup files themselves are left in uploads so nothing is lost.
wp_clear_scheduled_hook( 'tf_scheduled_backup' );
wp_clear_scheduled_hook( 'tf_2fa_daily' );
delete_option( 'tf_2fa_rollout' );
foreach ( array( 'tf_2fa_secret', 'tf_2fa_pending', 'tf_2fa_backup', 'tf_2fa_last_step', 'tf_2fa_login', 'tf_2fa_phone', 'tf_2fa_phone_pending', 'tf_2fa_email_on', 'tf_2fa_email_pending', 'tf_2fa_primary', 'tf_2fa_trusted', 'tf_2fa_pass', 'tf_2fa_pass_requested', 'tf_2fa_reminded', 'tf_2fa_passkeys', 'tf_2fa_pk_id', 'tf_2fa_pk_handle', 'tf_view_as_role', 'tf_avatar_id' ) as $tf_meta ) {
	delete_metadata( 'user', 0, $tf_meta, '', true );
}
delete_option( 'tf_snippet_errors' );
delete_option( 'tf_snippet_tamper' );
delete_option( 'tf_snippets_sealed' );
// Performance & cache.
foreach ( array( 'tf_preload_queue', 'tf_preload_state', 'tf_fonts_map', 'tf_cache_last_purge', 'tf_psi_history', 'tf_db_cleanup_last', 'tf_ai_migrated' ) as $tf_opt ) {
	delete_option( $tf_opt );
}
foreach ( array( 'tf_perf_changes', 'tf_mcp_groups_v2', 'tf_mail_log', 'tf_scan_state', 'tf_scan_results', 'tf_scan_ignored', 'tf_waf_exceptions', 'tf_mcp_keys', 'tf_mcp_log', 'tf_backup_last', 'tf_backup_cron_job', 'tf_backup_remote', 'tf_backup_remote_index', 'tf_backup_remote_last', 'tf_backup_push_queue', 'tf_license', 'tf_license_locked', 'tf_mail_log_db', 'tf_fm_trash', 'tf_fm_log' ) as $tf_opt ) {
	delete_option( $tf_opt );
}
delete_metadata( 'user', 0, 'tf_known_ips', '', true );
// Firewall: keep a no-op bootstrap (PHP may still prepend it for a few minutes), remove the rest.
$tf_waf = WP_CONTENT_DIR . '/terra-firma-waf';
if ( is_dir( $tf_waf ) ) {
	$tf_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tf_waf, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $tf_it as $tf_f ) {
		if ( 'bootstrap.php' !== $tf_f->getFilename() ) {
			$tf_f->isDir() ? @rmdir( $tf_f->getPathname() ) : @unlink( $tf_f->getPathname() ); // phpcs:ignore
		}
	}
	@file_put_contents( $tf_waf . '/bootstrap.php', "<?php\nreturn;\n" ); // phpcs:ignore
}
// Backups in wp-content/terra-firma-backups are kept on purpose; delete them yourself if you don't need them.
foreach ( array( 'tf_preload_batch', 'tf_db_cleanup', 'tf_psi_scheduled', 'tf_perf_measure', 'tf_cache_gc', 'tf_security_scan', 'tf_security_scan_continue', 'tf_security_digest', 'tf_backup_scheduled', 'tf_backup_continue', 'tf_backup_push_continue', 'tf_license_check' ) as $tf_hook ) {
	wp_clear_scheduled_hook( $tf_hook );
}
// Object cache: remove Terra Firma's drop-in if deactivation didn't (it only ever removes its own).
$tf_oc = WP_CONTENT_DIR . '/object-cache.php';
if ( is_file( $tf_oc ) && false !== strpos( (string) @file_get_contents( $tf_oc, false, null, 0, 4096 ), 'Terra Firma object cache drop-in' ) ) { // phpcs:ignore
	@unlink( $tf_oc ); // phpcs:ignore
}
@unlink( WP_CONTENT_DIR . '/cache/tf-object-cache.down' ); // phpcs:ignore
foreach ( array( 'tf_oc_installed', 'tf_oc_last_error' ) as $tf_opt ) {
	delete_option( $tf_opt );
}
delete_transient( 'tf_oc_detect' );
wp_clear_scheduled_hook( 'tf_oc_check' );

// Deactivation already removed the drop-in and WP_CACHE line; delete cached files.
$tf_cache_dir = WP_CONTENT_DIR . '/cache/terra-firma';
if ( is_dir( $tf_cache_dir ) ) {
	$tf_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tf_cache_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $tf_it as $tf_f ) {
		$tf_f->isDir() ? @rmdir( $tf_f->getPathname() ) : @unlink( $tf_f->getPathname() ); // phpcs:ignore
	}
	@rmdir( $tf_cache_dir ); // phpcs:ignore
}
delete_metadata( 'user', 0, 'tf_account_disabled', '', true );
// Snippet posts are left in place so code is never lost by accident.
delete_transient( 'tf_missed_schedule_lock' );
delete_metadata( 'user', 0, 'tf_last_login', '', true );

global $wpdb;
// Lockout transients: tf_lla_<hash>.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_tf\\_lla\\_%' OR option_name LIKE '\\_transient\\_timeout\\_tf\\_lla\\_%'" ); // phpcs:ignore WordPress.DB
// Email log table and its daily clean-up.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tf_mail_log" ); // phpcs:ignore WordPress.DB
wp_clear_scheduled_hook( 'tf_mail_log_prune' );
// File manager: unlocks, pending codes and the daily Trash clean-up. The Trash
// folder (wp-content/terra-firma-trash) is left so nothing is lost by accident.
delete_metadata( 'user', 0, 'tf_fm_unlock', '', true );
delete_metadata( 'user', 0, 'tf_fm_code', '', true );
wp_clear_scheduled_hook( 'tf_fm_trash_cleanup' );

// Social Feeds: connected accounts (and their sign-ins), saved posts and the schedule. Feeds themselves are kept.
wp_clear_scheduled_hook( 'tf_social_refresh' );
delete_option( 'tf_social_accounts' );
delete_option( 'tf_social_google' ); // The saved Google API key.
wp_unschedule_hook( 'tf_social_refresh_one' );
$tf_social_up = wp_upload_dir( null, false );
$tf_social_dir = trailingslashit( $tf_social_up['basedir'] ) . 'tf-social';
if ( is_dir( $tf_social_dir ) ) {
	$tf_social_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tf_social_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $tf_social_it as $tf_social_f ) {
		$tf_social_f->isDir() ? rmdir( $tf_social_f->getPathname() ) : unlink( $tf_social_f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	rmdir( $tf_social_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}
$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE 'tf\\_social\\_posts\\_%'" ); // phpcs:ignore WordPress.DB

// Encryption bookkeeping for saved passwords and API keys.
delete_option( 'tf_secrets_version' );
delete_option( 'tf_secrets_reseal' );
delete_option( 'tf_secrets_dbkey' );
delete_option( 'tf_secrets_error' );

// Email connection indicator.
delete_option( 'tf_mail_status' );
wp_clear_scheduled_hook( 'tf_mail_status_check' );

// Crash guard and update channel.
delete_option( 'tf_guard' );
delete_option( 'tf_update_channel' );
delete_option( 'tf_sig_last' );
foreach ( array( 'tf_fw_base', 'tf_fw_changes', 'tf_fw_state', 'tf_fw_selftest', 'tf_backup_exposure', 'tf_mcp_approvals', 'tf_mcp_keys_sealed', 'tf_csp_seen', 'tf_el_known' ) as $tf_opt ) {
	delete_option( $tf_opt );
}
wp_clear_scheduled_hook( 'tf_file_watch' );
wp_clear_scheduled_hook( 'tf_file_watch_soon' );
$tf_up = wp_get_upload_dir();
if ( ! empty( $tf_up['basedir'] ) && is_file( $tf_up['basedir'] . '/.htaccess' ) ) {
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	insert_with_markers( $tf_up['basedir'] . '/.htaccess', 'Terra Firma: no PHP in uploads', array() );
}
