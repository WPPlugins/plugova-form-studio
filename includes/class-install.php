<?php
/**
 * Database tables and version upgrades.
 *
 * Entries live in their own tables (one row per entry, one row per field
 * value, plus a key/value meta table for notes and payment details) so
 * large sites can search and export them without touching wp_postmeta.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Install {

	public static function activate() {
		self::create_tables();
		add_option( 'fstudio_settings', FStudio_Settings::defaults() );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'fstudio_db_version' ) !== FSTUDIO_DB_VERSION ) {
			self::create_tables();
		}
	}

	public static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		dbDelta(
			"CREATE TABLE {$p}fstudio_entries (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				form_id bigint(20) unsigned NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'active',
				is_read tinyint(1) NOT NULL DEFAULT 0,
				is_starred tinyint(1) NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				ip_address varchar(100) NOT NULL DEFAULT '',
				user_agent varchar(255) NOT NULL DEFAULT '',
				source_url text NULL,
				payment_status varchar(20) NOT NULL DEFAULT '',
				payment_total decimal(19,4) NOT NULL DEFAULT 0,
				currency varchar(3) NOT NULL DEFAULT '',
				transaction_id varchar(100) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY form_status (form_id,status),
				KEY transaction_id (transaction_id)
			) $charset;
			CREATE TABLE {$p}fstudio_entry_values (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				entry_id bigint(20) unsigned NOT NULL,
				form_id bigint(20) unsigned NOT NULL,
				field_id int(10) unsigned NOT NULL,
				value longtext NULL,
				PRIMARY KEY  (id),
				KEY entry_id (entry_id),
				KEY form_field (form_id,field_id)
			) $charset;
			CREATE TABLE {$p}fstudio_entry_meta (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				entry_id bigint(20) unsigned NOT NULL,
				meta_key varchar(191) NOT NULL,
				meta_value longtext NULL,
				PRIMARY KEY  (id),
				KEY entry_id (entry_id),
				KEY meta_key (meta_key)
			) $charset;"
		);

		update_option( 'fstudio_db_version', FSTUDIO_DB_VERSION );
	}
}
