<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Hidden extends FStudio_Field {

	public function __construct() {
		$this->type  = 'hidden';
		$this->name  = __( 'Hidden Field', 'plugova-form-studio' );
		$this->icon  = 'hidden';
		$this->group      = 'fancy';
		$this->show_label = false;
	}

	protected function type_defaults() {
		return array( 'label' => __( 'Hidden field', 'plugova-form-studio' ) );
	}

	public function options() {
		return array(
			array( 'key' => 'label', 'type' => 'text', 'label' => __( 'Label (only shown in entries)', 'plugova-form-studio' ), 'section' => 'general' ),
			array_merge( $this->default_option(), array( 'section' => 'general', 'label' => __( 'Value', 'plugova-form-studio' ) ) ),
		);
	}

	protected function type_options() {
		return array( $this->default_option() );
	}

	public function render_input( array $field, array $ctx ) {
		return '<input type="hidden" id="' . esc_attr( $ctx['input_id'] ) . '" name="' . esc_attr( $ctx['name'] ) . '" value="' . esc_attr( (string) $this->current( $field, $ctx ) ) . '">';
	}
}
