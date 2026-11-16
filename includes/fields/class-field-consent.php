<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Consent extends FStudio_Field {

	public function __construct() {
		$this->type  = 'consent';
		$this->name  = __( 'Consent / Agreement', 'plugova-form-studio' );
		$this->icon  = 'shield';
		$this->group = 'fancy';
	}

	public function label_for( array $field, $input_id ) {
		return '';
	}

	protected function type_defaults() {
		return array(
			'label'    => __( 'Consent', 'plugova-form-studio' ),
			'required' => true,
			'text'     => __( 'I agree to the storage of my data as described in the privacy policy.', 'plugova-form-studio' ),
		);
	}

	protected function type_options() {
		return array(
			array( 'key' => 'text', 'type' => 'textarea', 'label' => __( 'Agreement text', 'plugova-form-studio' ), 'help' => __( 'Links are allowed.', 'plugova-form-studio' ) ),
		);
	}

	public function render_input( array $field, array $ctx ) {
		$checked = null !== $ctx['value'] ? '1' === (string) $ctx['value'] : false;
		$attrs   = array(
			'type'    => 'checkbox',
			'value'   => '1',
			'checked' => $checked,
			'class'   => 'fs-choice-input',
		);
		return '<div class="fs-consent"><input' . $this->attrs( $field, $ctx, $attrs ) . '> <label for="' . esc_attr( $ctx['input_id'] ) . '">' . wp_kses_post( $field['text'] ) . '</label></div>';
	}

	public function sanitize_value( $raw, array $field ) {
		return '1' === (string) ( is_scalar( $raw ) ? $raw : '' ) ? '1' : '';
	}

	public function format_text( $value, array $field ) {
		return '1' === (string) $value ? __( 'Agreed', 'plugova-form-studio' ) : '';
	}

	public function logic_value( $value, array $field ) {
		return '1' === (string) $value ? 'checked' : '';
	}
}
