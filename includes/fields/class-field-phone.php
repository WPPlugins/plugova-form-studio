<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Phone extends FStudio_Field {

	public function __construct() {
		$this->type = 'phone';
		$this->name = __( 'Phone', 'plugova-form-studio' );
		$this->icon = 'phone';
	}

	protected function type_defaults() {
		return array(
			'label'           => __( 'Phone', 'plugova-form-studio' ),
			'format'          => 'international',
			'default_country' => '',
		);
	}

	protected function type_options() {
		return array(
			array(
				'key'     => 'format',
				'type'    => 'select',
				'label'   => __( 'Format', 'plugova-form-studio' ),
				'choices' => array(
					'international' => __( 'International (any format)', 'plugova-form-studio' ),
					'picker'        => __( 'International, with country flags and dial codes', 'plugova-form-studio' ),
					'us'            => __( 'US (10 digits)', 'plugova-form-studio' ),
				),
			),
			array(
				'key'     => 'default_country',
				'type'    => 'select',
				'label'   => __( 'Starting country', 'plugova-form-studio' ),
				'choices' => FStudio_Countries::choices( __( 'The visitor\'s country (from their browser)', 'plugova-form-studio' ) ),
				'show_if' => array( 'format' => 'picker' ),
			),
			$this->placeholder_option(),
			$this->default_option(),
		);
	}

	public function render_input( array $field, array $ctx ) {
		$value = (string) $this->current( $field, $ctx );
		if ( 'picker' !== $field['format'] ) {
			return '<input' . $this->attrs(
				$field,
				$ctx,
				array(
					'type'         => 'tel',
					'autocomplete' => 'tel',
					'value'        => $value,
				)
			) . '>';
		}

		// Number and country are posted together; sanitize_value() joins them ("+91 98765 43210").
		FStudio_Countries::enqueue();
		$country = (string) $field['default_country'];
		$html    = '<input' . $this->attrs(
			$field,
			$ctx,
			array(
				'type'                     => 'tel',
				'name'                     => $ctx['name'] . '[number]',
				'autocomplete'             => 'tel',
				'value'                    => $value,
				'data-fs-phone-picker'     => '1',
				'data-fs-default-country'  => $country,
			)
		) . '>';
		$html   .= '<input type="hidden" name="' . esc_attr( $ctx['name'] . '[country]' ) . '" value="' . esc_attr( '' !== $country ? $country : FStudio_Countries::site_default() ) . '" data-fs-phone-country>';
		return $html;
	}

	/**
	 * A plain number, or (country picker) the number and the chosen country joined into one.
	 *
	 * @param mixed $raw   Posted value.
	 * @param array $field Config.
	 * @return string
	 */
	public function sanitize_value( $raw, array $field ) {
		if ( ! is_array( $raw ) ) {
			return parent::sanitize_value( $raw, $field );
		}
		$number  = isset( $raw['number'] ) && is_scalar( $raw['number'] ) ? sanitize_text_field( (string) $raw['number'] ) : '';
		$country = isset( $raw['country'] ) && is_scalar( $raw['country'] ) ? strtolower( sanitize_key( (string) $raw['country'] ) ) : '';
		if ( ! FStudio_Countries::exists( $country ) ) {
			$country = '' !== (string) $field['default_country'] ? (string) $field['default_country'] : FStudio_Countries::site_default();
		}
		return FStudio_Countries::full_number( $country, $number );
	}

	public function validate( $value, array $field, array $form ) {
		$digits = preg_replace( '/\D/', '', $value );
		if ( 'us' === $field['format'] ) {
			if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
				$digits = substr( $digits, 1 );
			}
			return 10 === strlen( $digits ) ? '' : __( 'Please enter a 10-digit US phone number.', 'plugova-form-studio' );
		}
		if ( ! preg_match( '/^[0-9+().\-\s]+$/', $value ) || strlen( $digits ) < 6 || strlen( $digits ) > 15 ) {
			return __( 'Please enter a valid phone number.', 'plugova-form-studio' );
		}
		return '';
	}
}
