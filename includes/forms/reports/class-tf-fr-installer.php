<?php
defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the reporting tables.
 *
 * Why our own tables: Gravity Forms stores each field value as its own row in
 * wp_gf_entry_meta with an unindexed LONGTEXT value. Sorting or filtering by a
 * field across thousands of entries forces a full scan. We keep:
 *
 *   tf_fr_rows   - one row per entry (entry properties + display values as JSON)
 *   tf_fr_values - one row per entry+field with indexed sort keys
 *   tf_fr_views  - saved column/sort/filter setups
 */
class TF_FR_Installer {

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'tf_fr_' . $name;
	}

	public static function activate() {
		self::create_tables();
		update_option( 'tf_fr_db_version', TF_FR_DB_VERSION, false );

		// Forms start un-indexed; keep existing state if the plugin is reactivated.
		add_option( 'tf_fr_indexed_forms', array(), '', false );
		// Ask for the share-link URL rule to be registered on the next load.
		update_option( 'tf_fr_rewrite_version', '', false );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'tf_fr_db_version' ) !== TF_FR_DB_VERSION ) {
			self::create_tables();
			update_option( 'tf_fr_db_version', TF_FR_DB_VERSION, false );
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$rows    = self::table( 'rows' );
		$values  = self::table( 'values' );
		$views   = self::table( 'views' );
		$shares  = self::table( 'shares' );

		dbDelta( "CREATE TABLE {$rows} (
  entry_id bigint(20) unsigned NOT NULL,
  form_id mediumint(8) unsigned NOT NULL,
  date_created datetime NOT NULL,
  date_updated datetime DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  is_read tinyint(1) NOT NULL DEFAULT 0,
  is_starred tinyint(1) NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned DEFAULT NULL,
  ip varchar(45) DEFAULT NULL,
  source_url text,
  payment_status varchar(30) DEFAULT NULL,
  payment_amount decimal(19,2) DEFAULT NULL,
  data longtext,
  search_text longtext,
  indexed_at datetime NOT NULL,
  PRIMARY KEY  (entry_id),
  KEY form_date (form_id,date_created),
  KEY form_status (form_id,status)
) {$collate};" );

		dbDelta( "CREATE TABLE {$values} (
  entry_id bigint(20) unsigned NOT NULL,
  form_id mediumint(8) unsigned NOT NULL,
  field_key varchar(32) NOT NULL,
  val_text text,
  val_sort varchar(191) DEFAULT NULL,
  val_num decimal(30,6) DEFAULT NULL,
  PRIMARY KEY  (entry_id,field_key),
  KEY form_field_sort (form_id,field_key,val_sort(150)),
  KEY form_field_num (form_id,field_key,val_num)
) {$collate};" );

		dbDelta( "CREATE TABLE {$views} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id mediumint(8) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  name varchar(120) NOT NULL,
  config longtext NOT NULL,
  is_shared tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY form_user (form_id,user_id)
) {$collate};" );

		dbDelta( "CREATE TABLE {$shares} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token varchar(64) NOT NULL,
  form_id mediumint(8) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  name varchar(120) NOT NULL,
  config longtext NOT NULL,
  row_limit int(10) unsigned NOT NULL DEFAULT 100,
  allow_download tinyint(1) NOT NULL DEFAULT 0,
  show_logo tinyint(1) NOT NULL DEFAULT 1,
  show_charts tinyint(1) NOT NULL DEFAULT 0,
  expires_at datetime DEFAULT NULL,
  views bigint(20) unsigned NOT NULL DEFAULT 0,
  last_viewed_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  KEY form_id (form_id)
) {$collate};" );
	}

	public static function uninstall() {
		global $wpdb;
		foreach ( array( 'rows', 'values', 'views', 'shares' ) as $t ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( $t ) ); // phpcs:ignore
		}
		delete_option( 'tf_fr_db_version' );
		delete_option( 'tf_fr_indexed_forms' );
		delete_option( 'tf_fr_rewrite_version' );
		delete_option( 'tf_fr_branding' );
		delete_option( 'tf_fr_hub' );
		delete_option( 'tf_fr_hub_rewrite' );
		delete_metadata( 'user', 0, 'tf_fr_last_view', '', true );
	}
}
