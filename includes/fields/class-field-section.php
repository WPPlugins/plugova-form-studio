<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Section extends FStudio_Field {

	public function __construct() {
		$this->type         = 'section';
		$this->name         = __( 'Section Heading', 'plugova-form-studio' );
		$this->icon         = 'minus';
		$this->group        = 'layout';
		$this->has_input    = false;
		$this->logic_source = false;
	}

	protected function type_defaults() {
		return array( 'label' => __( 'Section heading', 'plugova-form-studio' ) );
	}

	public function render_input( array $field, array $ctx ) {
		return '';
	}
}
