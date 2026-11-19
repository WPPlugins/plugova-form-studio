<?php
/**
 * Removes Form Studio data, but only when "Delete all data when the plugin
 * is deleted" is on in Settings → General.
 *
 * @package FormStudio
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$fstudio_settings = (array) get_option( 'fstudio_settings', array() );
if ( empty( $fstudio_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// phpcs:disable WordPress.DB -- Removes the plugin's own tables, only when "Delete all data" is on.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fstudio_entry_values, {$wpdb->prefix}fstudio_entry_meta, {$wpdb->prefix}fstudio_entries" );
$fstudio_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'fstudio_form' ) );
// phpcs:enable
foreach ( $fstudio_ids as $fstudio_id ) {
	wp_delete_post( (int) $fstudio_id, true );
}

wp_clear_scheduled_hook( 'fstudio_check_pending_payments' );

// Contact Form 7 forms keep working; only Form Studio's settings and field map on them go.
delete_post_meta_by_key( '_fstudio' );
delete_post_meta_by_key( '_fstudio_cf7_fields' );

delete_option( 'fstudio_settings' );
delete_option( 'fstudio_db_version' );

$fstudio_uploads = wp_upload_dir( null, false );
$fstudio_dir     = trailingslashit( $fstudio_uploads['basedir'] ) . 'formstudio';
if ( is_dir( $fstudio_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$wp_filesystem->rmdir( $fstudio_dir, true );
	}
}
