<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Name extends FStudio_Field {

	public function __construct() {
		$this->type = 'name';
		$this->name = __( 'Name', 'plugova-form-studio' );
		$this->icon = 'admin-users';
	}

	protected function type_defaults() {
		return array(
			'label'  => __( 'Name', 'plugova-form-studio' ),
			'format' => 'first_last',
		);
	}

	protected function type_options() {
		return array(
			array(
				'key'     => 'format',
				'type'    => 'select',
				'label'   => __( 'Format', 'plugova-form-studio' ),
				'choices' => array(
					'first_last'        => __( 'First and last', 'plugova-form-studio' ),
					'first_middle_last' => __( 'First, middle and last', 'plugova-form-studio' ),
					'simple'            => __( 'Single box', 'plugova-form-studio' ),
				),
			),
		);
	}

	public function label_for( array $field, $input_id ) {
		return 'simple' === $field['format'] ? $input_id : $input_id . '-first';
	}

	/**
	 * @param array $field Config.
	 * @return array<string,string> part => sub-label
	 */
	private function parts( array $field ) {
		switch ( $field['format'] ) {
			case 'simple':
				return array( 'full' => '' );
			case 'first_middle_last':
				return array(
					'first'  => __( 'First', 'plugova-form-studio' ),
					'middle' => __( 'Middle', 'plugova-form-studio' ),
					'last'   => __( 'Last', 'plugova-form-studio' ),
				);
			default:
				return array(
					'first' => __( 'First', 'plugova-form-studio' ),
					'last'  => __( 'Last', 'plugova-form-studio' ),
				);
		}
	}

	public function render_input( array $field, array $ctx ) {
		$value = (array) $this->current( $field, $ctx );
		$parts = $this->parts( $field );
		$html  = '<div class="fs-row fs-row-name">';
		foreach ( $parts as $part => $sub ) {
			$id    = 'full' === $part ? $ctx['input_id'] : $ctx['input_id'] . '-' . $part;
			$auto  = array(
				'full'   => 'name',
				'first'  => 'given-name',
				'middle' => 'additional-name',
				'last'   => 'family-name',
			);
			$attrs = array(
				'type'         => 'text',
				'id'           => $id,
				'name'         => 'full' === $part ? $ctx['name'] : $ctx['name'] . '[' . $part . ']',
				'value'        => 'full' === $part ? ( isset( $value[0] ) && ! isset( $value['first'] ) ? $value[0] : ( isset( $value['full'] ) ? $value['full'] : '' ) ) : ( isset( $value[ $part ] ) ? $value[ $part ] : '' ),
				'autocomplete' => $auto[ $part ],
			);
			if ( 'middle' === $part ) {
				$field_attrs = $this->attrs( array_merge( $field, array( 'required' => false ) ), $ctx, $attrs );
			} else {
				$field_attrs = $this->attrs( $field, $ctx, $attrs );
			}
			$html .= '<div class="fs-col">' . '<input' . $field_attrs . '>';
			if ( '' !== $sub ) {
				$html .= '<label class="fs-sublabel" for="' . esc_attr( $id ) . '">' . esc_html( $sub ) . '</label>';
			}
			$html .= '</div>';
		}
		return $html . '</div>';
	}

	public function sanitize_value( $raw, array $field ) {
		if ( 'simple' === $field['format'] ) {
			return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
		}
		$out = array();
		foreach ( array_keys( $this->parts( $field ) ) as $part ) {
			$out[ $part ] = isset( $raw[ $part ] ) && is_scalar( $raw[ $part ] ) ? sanitize_text_field( $raw[ $part ] ) : '';
		}
		return $out;
	}

	public function validate( $value, array $field, array $form ) {
		if ( $field['required'] && is_array( $value ) && ( '' === $value['first'] || '' === $value['last'] ) ) {
			return __( 'Please enter both your first and last name.', 'plugova-form-studio' );
		}
		return '';
	}

	public function from_storage( $stored ) {
		$decoded = json_decode( (string) $stored, true );
		return is_array( $decoded ) ? $decoded : $stored;
	}

	public function format_text( $value, array $field ) {
		return is_array( $value ) ? trim( implode( ' ', array_filter( $value, 'strlen' ) ) ) : (string) $value;
	}

	public function logic_value( $value, array $field ) {
		return $this->format_text( $value, $field );
	}
}
