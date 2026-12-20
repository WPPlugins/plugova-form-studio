<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Number extends FStudio_Field {

	public function __construct() {
		$this->type = 'number';
		$this->name = __( 'Number', 'plugova-form-studio' );
		$this->icon = 'calculator';
	}

	protected function type_defaults() {
		return array(
			'min'  => '',
			'max'  => '',
			'step' => '',
		);
	}

	protected function type_options() {
		return array(
			array( 'key' => 'min', 'type' => 'number', 'label' => __( 'Minimum', 'plugova-form-studio' ) ),
			array( 'key' => 'max', 'type' => 'number', 'label' => __( 'Maximum', 'plugova-form-studio' ) ),
			array( 'key' => 'step', 'type' => 'number', 'label' => __( 'Step', 'plugova-form-studio' ), 'help' => __( 'Leave empty for whole numbers; use 0.01 for decimals.', 'plugova-form-studio' ), 'section' => 'advanced' ),
			$this->placeholder_option(),
			$this->default_option(),
		);
	}

	public function render_input( array $field, array $ctx ) {
		$extra = array(
			'type'      => 'number',
			'inputmode' => 'decimal',
			'value'     => (string) $this->current( $field, $ctx ),
			'min'       => '' !== $field['min'] ? $field['min'] : null,
			'max'       => '' !== $field['max'] ? $field['max'] : null,
			'step'      => '' !== $field['step'] ? $field['step'] : 'any',
		);
		return '<input' . $this->attrs( $field, $ctx, $extra ) . '>';
	}

	public function sanitize_value( $raw, array $field ) {
		// Cleaned like any text first: a hidden field is never validated, but its value is still passed on.
		return is_scalar( $raw ) ? str_replace( ',', '.', sanitize_text_field( (string) $raw ) ) : '';
	}

	public function validate( $value, array $field, array $form ) {
		if ( ! is_numeric( $value ) ) {
			return __( 'Please enter a number.', 'plugova-form-studio' );
		}
		if ( '' !== $field['min'] && $value < $field['min'] ) {
			/* translators: %s: minimum */
			return sprintf( __( 'Please enter %s or more.', 'plugova-form-studio' ), $field['min'] );
		}
		if ( '' !== $field['max'] && $value > $field['max'] ) {
			/* translators: %s: maximum */
			return sprintf( __( 'Please enter %s or less.', 'plugova-form-studio' ), $field['max'] );
		}
		return '';
	}
}
