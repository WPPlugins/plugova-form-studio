<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Textarea extends FStudio_Field {

	public function __construct() {
		$this->type = 'textarea';
		$this->name = __( 'Paragraph Text', 'plugova-form-studio' );
		$this->icon = 'text';
	}

	protected function type_defaults() {
		return array(
			'rows'       => 4,
			'max_length' => '',
		);
	}

	protected function type_options() {
		return array(
			$this->placeholder_option(),
			$this->default_option(),
			array( 'key' => 'rows', 'type' => 'number', 'label' => __( 'Rows', 'plugova-form-studio' ), 'section' => 'advanced' ),
			array( 'key' => 'max_length', 'type' => 'number', 'label' => __( 'Maximum characters', 'plugova-form-studio' ), 'section' => 'advanced' ),
		);
	}

	public function render_input( array $field, array $ctx ) {
		$extra = array( 'rows' => max( 2, (int) $field['rows'] ) );
		if ( $field['max_length'] ) {
			$extra['maxlength'] = (int) $field['max_length'];
		}
		return '<textarea' . $this->attrs( $field, $ctx, $extra ) . '>' . esc_textarea( (string) $this->current( $field, $ctx ) ) . '</textarea>';
	}

	public function sanitize_value( $raw, array $field ) {
		return is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';
	}

	public function validate( $value, array $field, array $form ) {
		if ( $field['max_length'] && mb_strlen( (string) $value ) > (int) $field['max_length'] ) {
			/* translators: %d: character limit */
			return sprintf( __( 'Please use %d characters or fewer.', 'plugova-form-studio' ), (int) $field['max_length'] );
		}
		return '';
	}
}
