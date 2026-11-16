<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Email extends FStudio_Field {

	/** @var array<int,string> Confirmation values seen during extract(). */
	private $confirm = array();

	public function __construct() {
		$this->type = 'email';
		$this->name = __( 'Email', 'plugova-form-studio' );
		$this->icon = 'email';
	}

	protected function type_defaults() {
		return array(
			'label'         => __( 'Email', 'plugova-form-studio' ),
			'confirm'       => false,
			'confirm_label' => __( 'Confirm email', 'plugova-form-studio' ),
		);
	}

	protected function type_options() {
		return array(
			array( 'key' => 'confirm', 'type' => 'checkbox', 'label' => __( 'Ask to type it twice', 'plugova-form-studio' ) ),
			array( 'key' => 'confirm_label', 'type' => 'text', 'label' => __( 'Confirmation label', 'plugova-form-studio' ), 'show_if' => array( 'confirm' => true ) ),
			$this->placeholder_option(),
			$this->default_option(),
		);
	}

	public function render_input( array $field, array $ctx ) {
		$value = (string) $this->current( $field, $ctx );
		$html  = '<input' . $this->attrs( $field, $ctx, array( 'type' => 'email', 'value' => $value, 'autocomplete' => 'email' ) ) . '>';
		if ( $field['confirm'] ) {
			$id    = $ctx['input_id'] . '-confirm';
			$html  = '<div class="fs-row fs-row-email"><div class="fs-col">' . $html . '</div>';
			$html .= '<div class="fs-col"><input' . $this->attrs(
				$field,
				array_merge( $ctx, array( 'input_id' => $id ) ),
				array(
					'type'            => 'email',
					'name'            => 'fstudio[fields][' . $field['id'] . '_confirm]',
					'value'           => isset( $this->confirm[ $field['id'] ] ) ? $this->confirm[ $field['id'] ] : $value,
					'placeholder'     => $field['confirm_label'],
					'aria-label'      => $field['confirm_label'],
					'data-fs-confirm' => $ctx['input_id'],
				)
			) . '></div></div>';
		}
		return $html;
	}

	public function extract( array $field, array $posted ) {
		$key = $field['id'] . '_confirm';
		if ( $field['confirm'] ) {
			$this->confirm[ $field['id'] ] = isset( $posted[ $key ] ) && is_scalar( $posted[ $key ] ) ? sanitize_email( $posted[ $key ] ) : '';
		}
		return parent::extract( $field, $posted );
	}

	public function sanitize_value( $raw, array $field ) {
		// Keep what was typed so a typo gets "invalid email", not "required";
		// validate() only lets through values is_email() accepts.
		return is_scalar( $raw ) ? sanitize_text_field( trim( (string) $raw ) ) : '';
	}

	public function validate( $value, array $field, array $form ) {
		if ( ! is_email( $value ) ) {
			return __( 'Please enter a valid email address.', 'plugova-form-studio' );
		}
		if ( $field['confirm'] && strtolower( $value ) !== strtolower( isset( $this->confirm[ $field['id'] ] ) ? $this->confirm[ $field['id'] ] : '' ) ) {
			return __( 'The two email addresses do not match.', 'plugova-form-studio' );
		}
		return '';
	}

	public function format_html( $value, array $field ) {
		return '' === $value ? '' : '<a href="mailto:' . esc_attr( $value ) . '">' . esc_html( $value ) . '</a>';
	}
}
