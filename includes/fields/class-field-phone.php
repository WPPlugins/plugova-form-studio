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
			'label'  => __( 'Phone', 'plugova-form-studio' ),
			'format' => 'international',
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
					'us'            => __( 'US (10 digits)', 'plugova-form-studio' ),
				),
			),
			$this->placeholder_option(),
			$this->default_option(),
		);
	}

	public function render_input( array $field, array $ctx ) {
		return '<input' . $this->attrs(
			$field,
			$ctx,
			array(
				'type'         => 'tel',
				'autocomplete' => 'tel',
				'value'        => (string) $this->current( $field, $ctx ),
			)
		) . '>';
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
