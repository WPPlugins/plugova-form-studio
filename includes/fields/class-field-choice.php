<?php
/**
 * Shared behaviour for fields with a list of choices (dropdown, radio,
 * checkboxes and their payment versions).
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

abstract class FStudio_Field_Choice extends FStudio_Field {

	/** @var bool Whether several choices may be picked. */
	protected $multiple = false;

	/** @var bool Whether choices carry a price. */
	protected $priced = false;

	public function __construct() {
		$this->has_choices = true;
	}

	public function label_for( array $field, $input_id ) {
		return 'select' === $this->type || ( isset( $field['display'] ) && 'select' === $field['display'] ) ? $input_id : '';
	}

	protected function type_defaults() {
		return array(
			'choices' => $this->default_choices( $this->priced ),
			'layout'  => 'vertical',
		);
	}

	/**
	 * Selected values: posted ones after a failed submit, otherwise defaults.
	 *
	 * @param array $field Config.
	 * @param array $ctx   Context.
	 * @return string[]
	 */
	protected function selected( array $field, array $ctx ) {
		if ( null !== $ctx['value'] ) {
			return array_map( 'strval', (array) $ctx['value'] );
		}
		$out = array();
		foreach ( (array) $field['choices'] as $c ) {
			if ( ! empty( $c['default'] ) ) {
				$out[] = (string) $c['value'];
			}
		}
		return $out;
	}

	protected function choice_label( array $choice ) {
		$label = $choice['label'];
		if ( $this->priced ) {
			$label .= ' – ' . FStudio_Settings::format_amount( $choice['price'] );
		}
		return $label;
	}

	protected function render_list( array $field, array $ctx, $input_type ) {
		$selected = $this->selected( $field, $ctx );
		$name     = 'checkbox' === $input_type ? $ctx['name'] . '[]' : $ctx['name'];
		$html     = '<ul class="fs-choices fs-layout-' . esc_attr( $field['layout'] ) . '" role="' . ( 'radio' === $input_type ? 'radiogroup' : 'group' ) . '" aria-labelledby="' . esc_attr( $ctx['input_id'] ) . '-label">';

		foreach ( array_values( (array) $field['choices'] ) as $i => $c ) {
			$id    = $ctx['input_id'] . '-' . $i;
			$attrs = array(
				'type'    => $input_type,
				'id'      => $id,
				'name'    => $name,
				'value'   => $c['value'],
				'checked' => in_array( (string) $c['value'], $selected, true ),
				'class'   => 'fs-choice-input',
			);
			if ( $this->priced ) {
				$attrs['data-price'] = $c['price'];
			}
			if ( $field['required'] && 'radio' === $input_type && 0 === $i ) {
				$attrs['required'] = true;
			}
			$html .= '<li class="fs-choice"><input' . self::attr_string( $attrs ) . '> <label for="' . esc_attr( $id ) . '">' . esc_html( $this->choice_label( $c ) ) . '</label></li>';
		}

		return $html . '</ul>';
	}

	protected function render_select( array $field, array $ctx ) {
		$selected = $this->selected( $field, $ctx );
		$html     = '<select' . $this->attrs( $field, $ctx ) . '>';
		$html    .= '<option value="">' . esc_html( '' !== $field['placeholder'] ? $field['placeholder'] : __( '— Select —', 'plugova-form-studio' ) ) . '</option>';
		foreach ( (array) $field['choices'] as $c ) {
			$attrs = array(
				'value'    => $c['value'],
				'selected' => in_array( (string) $c['value'], $selected, true ),
			);
			if ( $this->priced ) {
				$attrs['data-price'] = $c['price'];
			}
			$html .= '<option' . self::attr_string( $attrs ) . '>' . esc_html( $this->choice_label( $c ) ) . '</option>';
		}
		return $html . '</select>';
	}

	public function sanitize_value( $raw, array $field ) {
		if ( $this->multiple ) {
			$out = array();
			foreach ( (array) $raw as $v ) {
				if ( is_scalar( $v ) && $this->find_choice( $field, $v ) ) {
					$out[] = (string) $v;
				}
			}
			return array_values( array_unique( $out ) );
		}
		$raw = is_scalar( $raw ) ? (string) $raw : '';
		return $this->find_choice( $field, $raw ) ? $raw : '';
	}

	public function from_storage( $stored ) {
		if ( $this->multiple ) {
			$decoded = json_decode( (string) $stored, true );
			return is_array( $decoded ) ? $decoded : array();
		}
		return $stored;
	}

	/**
	 * Show labels rather than raw values.
	 *
	 * @param mixed $value Value.
	 * @param array $field Config.
	 * @return string
	 */
	public function format_text( $value, array $field ) {
		$out = array();
		foreach ( (array) $value as $v ) {
			$c     = $this->find_choice( $field, $v );
			$out[] = $c ? $this->choice_label( $c ) : (string) $v;
		}
		return implode( ', ', array_filter( $out, 'strlen' ) );
	}

	public function price( $value, array $field ) {
		if ( ! $this->priced ) {
			return 0.0;
		}
		$total = 0.0;
		foreach ( (array) $value as $v ) {
			$c = $this->find_choice( $field, $v );
			if ( $c ) {
				$total += (float) $c['price'];
			}
		}
		return $total;
	}
}
