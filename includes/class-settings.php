<?php
/**
 * Global (site-wide) settings stored in the fstudio_settings option.
 *
 * The settings screen is built from schema(); add-ons add tabs and fields
 * through the `formstudio_settings_schema` and `formstudio_settings_defaults`
 * filters.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Settings {

	const OPTION = 'fstudio_settings';

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		return apply_filters(
			'formstudio_settings_defaults',
			array(
				'currency'             => 'USD',
				'email_template'       => 'html',
				'email_from_name'      => '',
				'email_from_address'   => '',
				'recaptcha_site_key'   => '',
				'recaptcha_secret_key' => '',
				'recaptcha_v3_score'   => '0.5',
				'load_css'             => '1',
				'delete_on_uninstall'  => '',
			)
		);
	}

	/**
	 * Settings screen layout: tab => title, icon, description and fields.
	 *
	 * Field types: text, password, number, select, toggle, heading, copy.
	 * A tab may instead provide a `render` callback (and `form` => false).
	 *
	 * @return array
	 */
	public static function schema() {
		return apply_filters(
			'formstudio_settings_schema',
			array(
				'general' => array(
					'title'       => __( 'General', 'plugova-form-studio' ),
					'icon'        => 'admin-settings',
					'description' => __( 'Basics that apply to every form on this site.', 'plugova-form-studio' ),
					'fields'      => array(
						array( 'key' => 'load_css', 'type' => 'toggle', 'label' => __( 'Use Form Studio styling', 'plugova-form-studio' ), 'help' => __( 'Turn off to style forms with your theme only.', 'plugova-form-studio' ) ),
						array( 'key' => 'delete_on_uninstall', 'type' => 'toggle', 'danger' => true, 'label' => __( 'Delete all data when the plugin is deleted', 'plugova-form-studio' ), 'help' => __( 'Removes forms, entries and settings. This cannot be undone.', 'plugova-form-studio' ) ),
					),
				),
				'email'   => array(
					'title'       => __( 'Email', 'plugova-form-studio' ),
					'icon'        => 'email-alt',
					'description' => __( 'How notification emails look and who they come from.', 'plugova-form-studio' ),
					'fields'      => array(
						array(
							'key'     => 'email_template',
							'type'    => 'select',
							'label'   => __( 'Email format', 'plugova-form-studio' ),
							'choices' => array(
								'html'  => __( 'Styled HTML', 'plugova-form-studio' ),
								'plain' => __( 'Plain text', 'plugova-form-studio' ),
							),
						),
						array( 'key' => 'email_from_name', 'type' => 'text', 'label' => __( 'Default "From" name', 'plugova-form-studio' ), 'help' => __( 'Used when a notification leaves it empty. Defaults to the site name.', 'plugova-form-studio' ), 'placeholder' => get_bloginfo( 'name' ) ),
						array( 'key' => 'email_from_address', 'type' => 'text', 'label' => __( 'Default "From" address', 'plugova-form-studio' ), 'help' => __( 'Use an address on your own domain so emails are not marked as spam.', 'plugova-form-studio' ), 'placeholder' => get_option( 'admin_email' ) ),
					),
				),
				'spam'    => array(
					'title'       => __( 'Spam protection', 'plugova-form-studio' ),
					'icon'        => 'shield',
					'description' => __( 'Keys for Google reCAPTCHA, which you can switch on per form. The honeypot and time trap need no setup.', 'plugova-form-studio' ),
					'fields'      => array(
						array( 'type' => 'heading', 'label' => 'Google reCAPTCHA', 'help' => __( 'Create keys at google.com/recaptcha/admin. Pick v2 Checkbox or v3 to match the option you choose in each form.', 'plugova-form-studio' ), 'link' => 'https://www.google.com/recaptcha/admin' ),
						array( 'key' => 'recaptcha_site_key', 'type' => 'text', 'label' => __( 'Site key', 'plugova-form-studio' ) ),
						array( 'key' => 'recaptcha_secret_key', 'type' => 'password', 'label' => __( 'Secret key', 'plugova-form-studio' ) ),
						array( 'key' => 'recaptcha_v3_score', 'type' => 'number', 'label' => __( 'v3 minimum score', 'plugova-form-studio' ), 'help' => __( 'Between 0 and 1. Lower-scoring submissions are blocked. 0.5 is a good start.', 'plugova-form-studio' ), 'step' => '0.1', 'min' => '0', 'max' => '1' ),
					),
				),
			)
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			self::$cache = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		}
		return self::$cache;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : '';
	}

	/**
	 * Save the fields of one settings tab; other tabs keep their values.
	 *
	 * @param string $tab    Tab key.
	 * @param array  $values Posted values, already unslashed; sanitised here per field type.
	 */
	public static function update( $tab, array $values ) {
		$schema = self::schema();
		$all    = self::all();
		if ( empty( $schema[ $tab ]['fields'] ) ) {
			return;
		}
		foreach ( $schema[ $tab ]['fields'] as $f ) {
			if ( empty( $f['key'] ) || in_array( $f['type'], array( 'heading', 'copy' ), true ) ) {
				continue;
			}
			$key = $f['key'];
			$raw = isset( $values[ $key ] ) && is_scalar( $values[ $key ] ) ? (string) $values[ $key ] : ''; // Every setting is a single value.
			switch ( $f['type'] ) {
				case 'toggle':
					$clean = '' !== $raw ? '1' : '';
					break;
				case 'select':
					$clean = isset( $f['choices'][ $raw ] ) ? (string) $raw : (string) key( $f['choices'] );
					break;
				case 'number':
					$clean = is_numeric( $raw ) ? (string) ( $raw + 0 ) : '';
					break;
				default:
					$clean = sanitize_text_field( (string) $raw );
			}
			if ( isset( $f['sanitize'] ) && is_callable( $f['sanitize'] ) ) {
				$clean = call_user_func( $f['sanitize'], $clean, $raw );
			}
			$all[ $key ] = $clean;
		}

		unset( $all['turnstile_site_key'], $all['turnstile_secret_key'] ); // No longer offered; don't keep its secret.
		$all['email_from_address'] = sanitize_email( $all['email_from_address'] );
		$all['recaptcha_v3_score'] = (string) min( 1, max( 0, (float) $all['recaptcha_v3_score'] ) );

		update_option( self::OPTION, $all );
		self::$cache = null;
	}

	public static function currencies() {
		return array(
			'USD' => __( 'US Dollar', 'plugova-form-studio' ),
			'EUR' => __( 'Euro', 'plugova-form-studio' ),
			'GBP' => __( 'Pound Sterling', 'plugova-form-studio' ),
			'INR' => __( 'Indian Rupee', 'plugova-form-studio' ),
			'AUD' => __( 'Australian Dollar', 'plugova-form-studio' ),
			'CAD' => __( 'Canadian Dollar', 'plugova-form-studio' ),
			'NZD' => __( 'New Zealand Dollar', 'plugova-form-studio' ),
			'SGD' => __( 'Singapore Dollar', 'plugova-form-studio' ),
			'IDR' => __( 'Indonesian Rupiah', 'plugova-form-studio' ),
			'AED' => __( 'UAE Dirham', 'plugova-form-studio' ),
			'CHF' => __( 'Swiss Franc', 'plugova-form-studio' ),
			'SEK' => __( 'Swedish Krona', 'plugova-form-studio' ),
			'NOK' => __( 'Norwegian Krone', 'plugova-form-studio' ),
			'DKK' => __( 'Danish Krone', 'plugova-form-studio' ),
			'PLN' => __( 'Polish Zloty', 'plugova-form-studio' ),
			'BRL' => __( 'Brazilian Real', 'plugova-form-studio' ),
			'MXN' => __( 'Mexican Peso', 'plugova-form-studio' ),
			'ZAR' => __( 'South African Rand', 'plugova-form-studio' ),
			'HKD' => __( 'Hong Kong Dollar', 'plugova-form-studio' ),
			'JPY' => __( 'Japanese Yen', 'plugova-form-studio' ),
			'KRW' => __( 'South Korean Won', 'plugova-form-studio' ),
		);
	}

	/**
	 * Currencies charged in whole units (no cents).
	 *
	 * @param string $currency ISO code.
	 * @return bool
	 */
	public static function is_zero_decimal( $currency ) {
		return in_array( strtoupper( $currency ), array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' ), true );
	}

	/**
	 * Human readable money, e.g. "$12.50", "€12.50" or "SEK 12.50", matching
	 * what the browser shows for live totals.
	 *
	 * @param float  $amount   Amount in major units.
	 * @param string $currency ISO code; defaults to the site currency.
	 * @return string
	 */
	public static function format_amount( $amount, $currency = '' ) {
		$currency = $currency ? strtoupper( $currency ) : self::get( 'currency' );
		$decimals = self::is_zero_decimal( $currency ) ? 0 : 2;
		$symbols  = array(
			'USD' => '$',
			'EUR' => '€',
			'GBP' => '£',
			'INR' => '₹',
			'JPY' => '¥',
			'KRW' => '₩',
			'AUD' => 'A$',
			'CAD' => 'CA$',
			'NZD' => 'NZ$',
			'SGD' => 'SGD ',
			'HKD' => 'HK$',
			'BRL' => 'R$',
			'MXN' => 'MX$',
			'IDR' => 'IDR ',
		);
		$prefix = isset( $symbols[ $currency ] ) ? $symbols[ $currency ] : $currency . ' ';
		return $prefix . number_format_i18n( (float) $amount, $decimals );
	}
}
