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
