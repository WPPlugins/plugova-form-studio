<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Select extends FStudio_Field_Choice {

	public function __construct() {
		parent::__construct();
		$this->type = 'select';
		$this->name = __( 'Dropdown', 'plugova-form-studio' );
		$this->icon = 'arrow-down-alt2';
	}

	protected function type_options() {
		return array(
			$this->choice_options(),
			array_merge( $this->placeholder_option(), array( 'help' => __( 'Text of the empty first option.', 'plugova-form-studio' ) ) ),
		);
	}

	public function render_input( array $field, array $ctx ) {
		return $this->render_select( $field, $ctx );
	}
}
