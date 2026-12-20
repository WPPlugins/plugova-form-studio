<?php
/**
 * Global functions. Kept out of the main file so that file can stop early,
 * before anything is declared, when another copy of the plugin is running.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin instance.
 *
 * @return FStudio_Plugin
 */
function formstudio() {
	return FStudio_Plugin::instance();
}

/**
 * Address of the page being shown. The path in REQUEST_URI already holds the folder WordPress
 * is in (example.com/site2/contact/), so it goes after the site's scheme and host only.
 *
 * @return string
 */
function fstudio_current_url() {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return '';
	}
	$home   = wp_parse_url( home_url() );
	$origin = ( isset( $home['scheme'] ) ? $home['scheme'] : 'https' ) . '://' . ( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
	return esc_url_raw( $origin . '/' . ltrim( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '/' ) );
}
