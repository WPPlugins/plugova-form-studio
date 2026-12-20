<?php
/**
 * Plugin bootstrap: wires every component to WordPress.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Plugin {

	/** @var FStudio_Plugin|null */
	private static $instance = null;

	/** @var FStudio_Field_Registry */
	public $fields;

	/** @var FStudio_Renderer */
	public $renderer;

	/** @var FStudio_Submission */
	public $submission;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Translations come from translate.wordpress.org; WordPress loads them for the plugova-form-studio text domain on its own.
		FStudio_Install::maybe_upgrade();

		$this->fields     = new FStudio_Field_Registry();
		$this->renderer   = new FStudio_Renderer();
		$this->submission = new FStudio_Submission();

		add_action( 'init', array( 'FStudio_Form_Store', 'register_post_type' ) );
		add_action( 'init', array( $this->fields, 'register' ), 5 );

		$this->renderer->hooks();
		$this->submission->hooks();
		FStudio_Payments::init();
		FStudio_CF7::init();
		FStudio_Test_Mode::init();

		if ( is_admin() ) {
			new FStudio_Admin();
		}

		/**
		 * Form Studio is loaded; add-ons hook in here.
		 *
		 * @param FStudio_Plugin $plugin Main instance.
		 */
		do_action( 'formstudio_loaded', $this );
	}

	/**
	 * Capability needed to build forms, view entries and change settings.
	 *
	 * @return string
	 */
	public static function capability() {
		return apply_filters( 'formstudio_capability', 'manage_options' );
	}

	/**
	 * Whether Form Studio Pro is installed with an active license.
	 * Only used to decide whether to show upgrade prompts.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		return (bool) apply_filters( 'formstudio_is_pro', false );
	}

	/**
	 * Where "Upgrade to Pro" links go.
	 *
	 * @param string $campaign Where the link was clicked, for analytics.
	 * @return string
	 */
	public static function upgrade_url( $campaign = 'plugin' ) {
		return add_query_arg( 'utm_campaign', rawurlencode( $campaign ), apply_filters( 'formstudio_upgrade_url', FSTUDIO_UPGRADE_URL ) );
	}
}
