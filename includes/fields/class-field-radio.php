<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Radio extends FStudio_Field_Choice {

	public function __construct() {
		parent::__construct();
		$this->type = 'radio';
		$this->name = __( 'Multiple Choice', 'plugova-form-studio' );
		$this->icon = 'marker';
	}

	protected function type_options() {
		return array( $this->choice_options(), $this->layout_option() );
	}

	public function render_input( array $field, array $ctx ) {
		return $this->render_list( $field, $ctx, 'radio' );
	}
}
