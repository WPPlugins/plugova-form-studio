<?php
/**
 * Removes Form Studio data, but only when "Delete all data when the plugin
 * is deleted" is on in Settings → General.
 *
 * @package FormStudio
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes one site's data, if that site turned "Delete all data" on.
 */
function fstudio_uninstall_site() {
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

	// Short-lived data: builder test drafts, the PayPal access token, payment connection results.
	// phpcs:ignore WordPress.DB -- WordPress has no call to delete transients by prefix.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_fstudio_' ) . '%', $wpdb->esc_like( '_transient_timeout_fstudio_' ) . '%' ) );

	$fstudio_uploads = wp_upload_dir( null, false );
	$fstudio_dir     = trailingslashit( $fstudio_uploads['basedir'] ) . 'formstudio';
	if ( is_dir( $fstudio_dir ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( WP_Filesystem() ) {
			global $wp_filesystem;
			$wp_filesystem->rmdir( $fstudio_dir, true );
		}
	}
}

// On a network, every site has its own forms, entries and settings.
if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $fstudio_site_id ) {
		switch_to_blog( $fstudio_site_id );
		fstudio_uninstall_site();
		restore_current_blog();
	}
} else {
	fstudio_uninstall_site();
}
