<?php
/**
 * Contact Form 7 form-tags for a country dropdown with flags and an
 * international phone field with a country picker:
 *
 *   [fs_country* your-country default:in "Select your country"]
 *   [fs_phone* your-phone default:in]
 *
 * The country is posted as its name (readable in mails), the phone as
 * "+91 98765 43210" (the number joined with the chosen dial code here).
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_CF7_Fields {

	/** Suffix of the hidden field that carries the phone field's country. */
	const CC = '__fscc';

	public static function init() {
		add_action( 'wpcf7_init', array( __CLASS__, 'add_tags' ) );
		foreach ( array( 'fs_country', 'fs_country*' ) as $type ) {
			add_filter( 'wpcf7_validate_' . $type, array( __CLASS__, 'validate_country' ), 10, 2 );
		}
		foreach ( array( 'fs_phone', 'fs_phone*' ) as $type ) {
			add_filter( 'wpcf7_validate_' . $type, array( __CLASS__, 'validate_phone' ), 10, 2 );
		}
		add_filter( 'wpcf7_posted_data', array( __CLASS__, 'join_phone' ), 5 );
		add_action( 'wpcf7_admin_init', array( __CLASS__, 'tag_generators' ), 60 );
	}

	public static function add_tags() {
		wpcf7_add_form_tag( array( 'fs_country', 'fs_country*' ), array( __CLASS__, 'country_tag' ), array( 'name-attr' => true ) );
		wpcf7_add_form_tag( array( 'fs_phone', 'fs_phone*' ), array( __CLASS__, 'phone_tag' ), array( 'name-attr' => true ) );
	}

	/**
	 * Two-letter code of the tag's default:xx option, if valid.
	 *
	 * @param WPCF7_FormTag $tag Form-tag.
	 * @return string
	 */
	public static function default_code( $tag ) {
		$code = strtolower( (string) $tag->get_option( 'default', '[A-Za-z]{2}', true ) );
		return FStudio_Countries::exists( $code ) ? $code : '';
	}

	private static function control_atts( $tag, $class ) {
		$error = wpcf7_get_validation_error( $tag->name );
		$atts  = array(
			'class'        => $tag->get_class_option( $class . ( $error ? ' wpcf7-not-valid' : '' ) ),
			'id'           => $tag->get_id_option(),
			'name'         => $tag->name,
			'tabindex'     => $tag->get_option( 'tabindex', 'signed_int', true ),
			'aria-invalid' => $error ? 'true' : 'false',
		);
		if ( $tag->is_required() ) {
			$atts['aria-required'] = 'true';
		}
		if ( $error ) {
			$atts['aria-describedby'] = wpcf7_get_validation_error_reference( $tag->name );
		}
		return array( $atts, $error );
	}

	public static function country_tag( $tag ) {
		if ( empty( $tag->name ) ) {
			return '';
		}
		FStudio_Countries::enqueue();
		list( $atts, $error ) = self::control_atts( $tag, wpcf7_form_controls_class( $tag->type ) . ' wpcf7-select' );
		$atts['autocomplete']    = 'country';
		$atts['data-fs-country'] = '1';

		$default     = self::default_code( $tag );
		$posted      = (string) wpcf7_get_hangover( $tag->name, '' );
		$chosen      = '' !== $posted ? FStudio_Countries::code_for_name( $posted ) : $default;
		$placeholder = isset( $tag->values[0] ) && '' !== $tag->values[0] ? $tag->values[0] : __( 'Select a country', 'plugova-form-studio' );

		$options = '<option value="">' . esc_html( $placeholder ) . '</option>';
		foreach ( FStudio_Countries::all() as $code => $name ) {
			$options .= '<option value="' . esc_attr( $name ) . '" data-code="' . esc_attr( $code ) . '"' . selected( $chosen, $code, false ) . '>' . esc_html( $name ) . '</option>';
		}
		return sprintf(
			'<span class="wpcf7-form-control-wrap" data-name="%1$s"><select %2$s>%3$s</select>%4$s</span>',
			esc_attr( $tag->name ),
			wpcf7_format_atts( $atts ),
			$options,
			$error
		);
	}

	public static function phone_tag( $tag ) {
		if ( empty( $tag->name ) ) {
			return '';
		}
		FStudio_Countries::enqueue();
		list( $atts, $error ) = self::control_atts( $tag, wpcf7_form_controls_class( $tag->type, 'wpcf7-text' ) . ' wpcf7-tel' );
		$default = self::default_code( $tag );

		$atts['type']                    = 'tel';
		$atts['autocomplete']            = 'tel';
		$atts['value']                   = (string) wpcf7_get_hangover( $tag->name, '' );
		$atts['data-fs-phone-picker']    = '1';
		$atts['data-fs-default-country'] = $default;
		if ( $tag->has_option( 'placeholder' ) && isset( $tag->values[0] ) ) {
			$atts['placeholder'] = $tag->values[0];
		}
		return sprintf(
			'<span class="wpcf7-form-control-wrap" data-name="%1$s"><input %2$s /><input type="hidden" name="%3$s" value="%4$s" data-fs-phone-country />%5$s</span>',
			esc_attr( $tag->name ),
			wpcf7_format_atts( $atts ),
			esc_attr( $tag->name . self::CC ),
			esc_attr( '' !== $default ? $default : FStudio_Countries::site_default() ),
			$error
		);
	}

	/**
	 * Joins each phone number with its chosen country ("+91 98765 43210") and drops the helper field.
	 *
	 * @param array $posted Contact Form 7's posted data.
	 * @return array
	 */
	public static function join_phone( $posted ) {
		$posted = (array) $posted;
		foreach ( array_keys( $posted ) as $key ) {
			if ( ! is_string( $key ) || self::CC !== substr( $key, -strlen( self::CC ) ) ) {
				continue;
			}
			$base = substr( $key, 0, -strlen( self::CC ) );
			$code = is_scalar( $posted[ $key ] ) ? strtolower( sanitize_key( (string) $posted[ $key ] ) ) : '';
			if ( isset( $posted[ $base ] ) && is_scalar( $posted[ $base ] ) && FStudio_Countries::exists( $code ) ) {
				$posted[ $base ] = FStudio_Countries::full_number( $code, sanitize_text_field( (string) $posted[ $base ] ) );
			}
			unset( $posted[ $key ] );
		}
		return $posted;
	}

	private static function message( $key, $fallback ) {
		$message = function_exists( 'wpcf7_get_message' ) ? (string) wpcf7_get_message( $key ) : '';
		return '' !== $message ? $message : $fallback;
	}

	private static function posted( $name ) {
		$submission = WPCF7_Submission::get_instance();
		return $submission ? trim( (string) $submission->get_posted_string( $name ) ) : '';
	}

	public static function validate_country( $result, $tag ) {
		$value = self::posted( $tag->name );
		if ( '' === $value ) {
			if ( $tag->is_required() ) {
				$result->invalidate( $tag, self::message( 'invalid_required', __( 'Please fill out this field.', 'plugova-form-studio' ) ) );
			}
		} elseif ( '' === FStudio_Countries::code_for_name( $value ) ) {
			$result->invalidate( $tag, __( 'Please choose a country from the list.', 'plugova-form-studio' ) );
		}
		return $result;
	}

	public static function validate_phone( $result, $tag ) {
		$value  = self::posted( $tag->name );
		$digits = preg_replace( '/\D/', '', $value );
		if ( '' === $value ) {
			if ( $tag->is_required() ) {
				$result->invalidate( $tag, self::message( 'invalid_required', __( 'Please fill out this field.', 'plugova-form-studio' ) ) );
			}
		} elseif ( ! preg_match( '/^[0-9+().\-\s]+$/', $value ) || strlen( $digits ) < 6 || strlen( $digits ) > 15 ) {
			$result->invalidate( $tag, self::message( 'invalid_tel', __( 'Please enter a valid phone number.', 'plugova-form-studio' ) ) );
		}
		return $result;
	}

	/* ---------------------------------------------------------------------
	 * Buttons in Contact Form 7's form editor
	 * ------------------------------------------------------------------ */

	public static function tag_generators() {
		if ( ! class_exists( 'WPCF7_TagGenerator' ) || ! class_exists( 'WPCF7_TagGeneratorGenerator' ) ) {
			return; // Older Contact Form 7: the form-tags still work when typed.
		}
		$generator = WPCF7_TagGenerator::get_instance();
		$generator->add( 'fs_country', __( 'country (flags)', 'plugova-form-studio' ), array( __CLASS__, 'generator_country' ), array( 'version' => '2' ) );
		$generator->add( 'fs_phone', __( 'phone (flags)', 'plugova-form-studio' ), array( __CLASS__, 'generator_phone' ), array( 'version' => '2' ) );
	}

	public static function generator_country( $contact_form, $options ) {
		self::generator(
			$options,
			'fs_country',
			__( 'Country drop-down with flags', 'plugova-form-studio' ),
			__( 'A searchable list of countries with their flags (by Form Studio). The mail gets the country name.', 'plugova-form-studio' ),
			true
		);
	}

	public static function generator_phone( $contact_form, $options ) {
		self::generator(
			$options,
			'fs_phone',
			__( 'Phone number with country flags', 'plugova-form-studio' ),
			__( 'A phone field with a flag and dial code picker (by Form Studio). The mail gets the full number, e.g. +91 98765 43210.', 'plugova-form-studio' ),
			false
		);
	}

	private static function generator( $options, $type, $heading, $description, $with_placeholder ) {
		$tgg = new WPCF7_TagGeneratorGenerator( $options['content'] );
		?>
		<header class="description-box">
			<h3><?php echo esc_html( $heading ); ?></h3>
			<p><?php echo esc_html( $description ); ?></p>
		</header>
		<div class="control-box">
			<?php
			$tgg->print(
				'field_type',
				array(
					'with_required'  => true,
					'select_options' => array( $type => $heading ),
				)
			);
			$tgg->print( 'field_name' );
			?>
			<fieldset>
				<legend id="<?php echo esc_attr( $tgg->ref( 'default-legend' ) ); ?>"><?php esc_html_e( 'Starting country', 'plugova-form-studio' ); ?></legend>
				<select data-tag-part="option" data-tag-option="default:" aria-labelledby="<?php echo esc_attr( $tgg->ref( 'default-legend' ) ); ?>">
					<?php foreach ( FStudio_Countries::choices( $with_placeholder ? __( 'None', 'plugova-form-studio' ) : __( 'The visitor\'s country (from their browser)', 'plugova-form-studio' ) ) as $code => $name ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			</fieldset>
			<?php if ( $with_placeholder ) : ?>
				<fieldset>
					<legend id="<?php echo esc_attr( $tgg->ref( 'value-legend' ) ); ?>"><?php esc_html_e( 'Text before a country is chosen', 'plugova-form-studio' ); ?></legend>
					<input type="text" data-tag-part="value" aria-labelledby="<?php echo esc_attr( $tgg->ref( 'value-legend' ) ); ?>" placeholder="<?php esc_attr_e( 'Select a country', 'plugova-form-studio' ); ?>" />
				</fieldset>
			<?php endif; ?>
			<?php $tgg->print( 'class_attr' ); ?>
		</div>
		<footer class="insert-box">
			<?php
			$tgg->print( 'insert_box_content' );
			$tgg->print( 'mail_tag_tip' );
			?>
		</footer>
		<?php
	}
}
