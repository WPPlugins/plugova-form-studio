<?php
/**
 * Country dropdown with flags and search. Stores the two-letter country
 * code and shows the country's name in entries, emails and exports.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Field_Country extends FStudio_Field {

	public function __construct() {
		$this->type = 'country';
		$this->name = __( 'Country', 'plugova-form-studio' );
		$this->icon  = 'admin-site-alt3';
		$this->group = 'fancy';
	}

	protected function type_defaults() {
		return array(
			'label'           => __( 'Country', 'plugova-form-studio' ),
			'placeholder'     => __( 'Select a country', 'plugova-form-studio' ),
			'default_country' => '',
		);
	}

	protected function type_options() {
		return array(
			array(
				'key'     => 'default_country',
				'type'    => 'select',
				'label'   => __( 'Preselected country', 'plugova-form-studio' ),
				'choices' => FStudio_Countries::choices( __( 'None', 'plugova-form-studio' ) ),
			),
			array_merge( $this->placeholder_option(), array( 'help' => __( 'Shown until a country is chosen.', 'plugova-form-studio' ) ) ),
		);
	}

	public function render_input( array $field, array $ctx ) {
		FStudio_Countries::enqueue();
		$current = strtolower( (string) $this->current( $field, $ctx ) );
		if ( '' === $current || ! FStudio_Countries::exists( $current ) ) {
			$current = (string) $field['default_country'];
		}
		$html  = '<select' . $this->attrs(
			$field,
			$ctx,
			array(
				'data-fs-country' => '1',
				'autocomplete'    => 'country',
				'placeholder'     => false,
			)
		) . '>';
		$html .= '<option value="">' . esc_html( '' !== $field['placeholder'] ? $field['placeholder'] : __( 'Select a country', 'plugova-form-studio' ) ) . '</option>';
		foreach ( FStudio_Countries::all() as $code => $name ) {
			$html .= '<option value="' . esc_attr( $code ) . '"' . selected( $current, $code, false ) . '>' . esc_html( $name ) . '</option>';
		}
		return $html . '</select>';
	}

	public function sanitize_value( $raw, array $field ) {
		$code = is_scalar( $raw ) ? strtolower( sanitize_key( (string) $raw ) ) : '';
		return FStudio_Countries::exists( $code ) ? $code : '';
	}

	public function format_text( $value, array $field ) {
		$name = FStudio_Countries::name( (string) $value );
		return '' !== $name ? $name : (string) $value;
	}
}
