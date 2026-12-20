<?php
/**
 * Plugin Name:       Plugova Form Studio – Drag and Drop Contact Form Builder
 * Description:       Drag and drop contact form builder with saved entries, spam protection and phone fields with flags. Adds Stripe and PayPal payments to Contact Form 7.
 * Version:           1.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Plugova
 * Author URI:        https://plugova.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       plugova-form-studio
 */

defined( 'ABSPATH' ) || exit;

// Another copy of Form Studio is already running (for example an older one in a different
// plugins folder). Loading this one too would declare everything twice, so stay idle and
// explain how to switch over. Both copies use the same forms, entries and settings.
if ( defined( 'FSTUDIO_FILE' ) || function_exists( 'formstudio' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			$other  = defined( 'FSTUDIO_FILE' ) ? FSTUDIO_FILE : ( new ReflectionFunction( 'formstudio' ) )->getFileName();
			$other  = plugin_basename( $other );
			$action = wp_nonce_url( admin_url( 'plugins.php?action=deactivate&plugin=' . rawurlencode( $other ) ), 'deactivate-plugin_' . $other );
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Plugova Form Studio is not running yet.', 'plugova-form-studio' ) . '</strong> ';
			/* translators: %s: plugin folder and file, e.g. formstudio/formstudio.php */
			echo esc_html( sprintf( __( 'An older copy of Form Studio is active (%s). Deactivate it and this copy takes over with the same forms, entries and settings. Then delete the old copy under Plugins, with "Delete all data when the plugin is deleted" left off in Form Studio → Settings.', 'plugova-form-studio' ), $other ) );
			echo '</p><p><a class="button button-primary" href="' . esc_url( $action ) . '">' . esc_html__( 'Deactivate the old copy', 'plugova-form-studio' ) . '</a></p></div>';
		}
	);
	return;
}

define( 'FSTUDIO_VERSION', '1.3.0' );
define( 'FSTUDIO_DB_VERSION', '1' );
define( 'FSTUDIO_FILE', __FILE__ );
define( 'FSTUDIO_DIR', plugin_dir_path( __FILE__ ) );
define( 'FSTUDIO_URL', plugin_dir_url( __FILE__ ) );

// Sales page for Form Studio Pro. Must match the product's address on the store.
if ( ! defined( 'FSTUDIO_UPGRADE_URL' ) ) {
	define( 'FSTUDIO_UPGRADE_URL', 'https://plugova.com/product/form-studio-pro/' );
}

/**
 * Class autoloader: FStudio_Entry_Store -> includes/class-entry-store.php,
 * looked up in includes/ and its fields and admin subfolders.
 * (FStudio_Pro_* classes belong to the Pro add-on.)
 */
spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'FStudio_' ) || 0 === strpos( $class, 'FStudio_Pro_' ) ) {
			return;
		}
		$file = 'class-' . strtolower( str_replace( '_', '-', substr( $class, 8 ) ) ) . '.php';
		foreach ( array( '', 'fields/', 'admin/' ) as $dir ) {
			$path = FSTUDIO_DIR . 'includes/' . $dir . $file;
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
);

require_once FSTUDIO_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'FStudio_Install', 'activate' ) );

add_action( 'plugins_loaded', 'formstudio' );
