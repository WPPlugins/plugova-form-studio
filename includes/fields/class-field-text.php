<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Text extends FStudio_Field {

	public function __construct() {
		$this->type = 'text';
		$this->name = __( 'Single Line Text', 'plugova-form-studio' );
		$this->icon = 'editor-textcolor';
	}

	protected function type_defaults() {
		return array( 'max_length' => '' );
	}

	protected function type_options() {
		return array(
			$this->placeholder_option(),
			$this->default_option(),
			array( 'key' => 'max_length', 'type' => 'number', 'label' => __( 'Maximum characters', 'plugova-form-studio' ), 'section' => 'advanced' ),
		);
	}

	public function render_input( array $field, array $ctx ) {
		$extra = array(
			'type'  => 'text',
			'value' => (string) $this->current( $field, $ctx ),
		);
		if ( $field['max_length'] ) {
			$extra['maxlength'] = (int) $field['max_length'];
		}
		return '<input' . $this->attrs( $field, $ctx, $extra ) . '>';
	}

	public function validate( $value, array $field, array $form ) {
		if ( $field['max_length'] && mb_strlen( (string) $value ) > (int) $field['max_length'] ) {
			/* translators: %d: character limit */
			return sprintf( __( 'Please use %d characters or fewer.', 'plugova-form-studio' ), (int) $field['max_length'] );
		}
		return '';
	}
}
