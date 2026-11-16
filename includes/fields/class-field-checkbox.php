<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Checkbox extends FStudio_Field_Choice {

	public function __construct() {
		parent::__construct();
		$this->type     = 'checkbox';
		$this->name     = __( 'Checkboxes', 'plugova-form-studio' );
		$this->icon     = 'yes-alt';
		$this->multiple = true;
	}

	protected function type_defaults() {
		return array_merge( parent::type_defaults(), array( 'max_choices' => '' ) );
	}

	protected function type_options() {
		return array(
			$this->choice_options(),
			$this->layout_option(),
			array( 'key' => 'max_choices', 'type' => 'number', 'label' => __( 'Maximum selections', 'plugova-form-studio' ), 'section' => 'advanced' ),
		);
	}

	public function render_input( array $field, array $ctx ) {
		$html = $this->render_list( $field, $ctx, 'checkbox' );
		if ( $field['max_choices'] ) {
			$html = str_replace( '<ul class="fs-choices', '<ul data-max="' . (int) $field['max_choices'] . '" class="fs-choices', $html );
		}
		return $html;
	}

	public function validate( $value, array $field, array $form ) {
		if ( $field['max_choices'] && count( (array) $value ) > (int) $field['max_choices'] ) {
			/* translators: %d: maximum number of choices */
			return sprintf( __( 'Please pick no more than %d.', 'plugova-form-studio' ), (int) $field['max_choices'] );
		}
		return '';
	}
}
