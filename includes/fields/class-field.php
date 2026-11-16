<?php
/**
 * Base class for every field type.
 *
 * A field type describes itself to the builder (name, group, icon, default
 * config and the option controls shown in "Field Options"), renders its
 * input, and turns a raw request value into a validated, storable value.
 * Third-party types extend this class and register through the
 * `formstudio_register_fields` action.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

abstract class FStudio_Field {

	/** @var string Machine name, e.g. "text". */
	public $type = '';

	/** @var string Shown in the builder palette. */
	public $name = '';

	/** @var string standard|fancy|layout|payment */
	public $group = 'standard';

	/** @var string Dashicon name without the "dashicons-" prefix. */
	public $icon = 'edit';

	/** @var bool Whether the field collects a value. */
	public $has_input = true;

	/** @var bool Whether conditional logic rules may look at this field. */
	public $logic_source = true;

	/** @var bool Whether the field has a choices list. */
	public $has_choices = false;

	/** @var bool Whether the field contributes to the payment total. */
	public $is_payment = false;

	/** @var bool|null Whether a label is printed above it; null = when it has an input. */
	public $show_label = null;

	public function shows_label() {
		return null === $this->show_label ? $this->has_input : (bool) $this->show_label;
	}

	/**
	 * Type-specific defaults merged over the common ones.
	 *
	 * @return array
	 */
	protected function type_defaults() {
		return array();
	}

	/**
	 * Type-specific builder controls, see options().
	 *
	 * @return array
	 */
	protected function type_options() {
		return array();
	}

	/**
	 * Render the input (without label, description or wrapper).
	 *
	 * @param array $field Field config.
	 * @param array $ctx   form, value (current value or null), input_id, name.
	 * @return string
	 */
	abstract public function render_input( array $field, array $ctx );

	/**
	 * ID the field label points at; '' renders the label as plain text
	 * (for groups such as radios, where the group is labelled via ARIA).
	 *
	 * @param array  $field    Config.
	 * @param string $input_id Base input ID.
	 * @return string
	 */
	public function label_for( array $field, $input_id ) {
		return $input_id;
	}

	public function defaults() {
		return array_merge(
			array(
				'id'          => 0,
				'type'        => $this->type,
				'label'       => $this->name,
				'description' => '',
				'required'    => false,
				'placeholder' => '',
				'default'     => '',
				'size'        => 'medium',
				'css_class'   => '',
				'hide_label'  => false,
			),
			$this->type_defaults()
		);
	}

	/**
	 * Controls shown in the builder's Field Options panel.
	 *
	 * Each control: key, type (text|textarea|checkbox|select|number|choices|html),
	 * label, optional help, choices (for select), section (general|advanced),
	 * show_if (array key => value) and smart_tags (bool).
	 *
	 * @return array
	 */
	public function options() {
		$general = array(
			array( 'key' => 'label', 'type' => 'text', 'label' => __( 'Label', 'plugova-form-studio' ) ),
			array( 'key' => 'description', 'type' => 'textarea', 'label' => __( 'Description', 'plugova-form-studio' ) ),
		);
		if ( $this->has_input ) {
			$general[] = array( 'key' => 'required', 'type' => 'checkbox', 'label' => __( 'Required', 'plugova-form-studio' ) );
		}

		$advanced = array();
		if ( $this->has_input ) {
			$advanced[] = array(
				'key'     => 'size',
				'type'    => 'select',
				'label'   => __( 'Field size', 'plugova-form-studio' ),
				'choices' => array(
					'small'  => __( 'Small', 'plugova-form-studio' ),
					'medium' => __( 'Medium', 'plugova-form-studio' ),
					'large'  => __( 'Large', 'plugova-form-studio' ),
				),
			);
		}
		$advanced[] = array( 'key' => 'css_class', 'type' => 'text', 'label' => __( 'CSS classes', 'plugova-form-studio' ), 'help' => __( 'Separate multiple classes with spaces. Use fs-half or fs-third for columns.', 'plugova-form-studio' ) );
		if ( $this->has_input ) {
			$advanced[] = array( 'key' => 'hide_label', 'type' => 'checkbox', 'label' => __( 'Hide label', 'plugova-form-studio' ) );
		}

		$options = array_merge( $general, $advanced );
		foreach ( $options as $i => $o ) {
			$options[ $i ]['section'] = $i < count( $general ) ? 'general' : 'advanced';
		}

		foreach ( $this->type_options() as $o ) {
			$o += array( 'section' => 'general' );
			$options[] = $o;
		}

		return $options;
	}

	/**
	 * Clean a field config coming from the builder.
	 *
	 * @param array $raw Raw config.
	 * @return array
	 */
	public function sanitize_config( array $raw ) {
		$clean = array(
			'id'          => absint( $raw['id'] ),
			'type'        => $this->type,
			'label'       => isset( $raw['label'] ) ? sanitize_text_field( $raw['label'] ) : '',
			'description' => isset( $raw['description'] ) ? FStudio_Form_Store::rich_text( $raw['description'] ) : '',
			'required'    => ! empty( $raw['required'] ),
			'placeholder' => isset( $raw['placeholder'] ) ? sanitize_text_field( $raw['placeholder'] ) : '',
			'default'     => isset( $raw['default'] ) ? sanitize_text_field( $raw['default'] ) : '',
			'size'        => isset( $raw['size'] ) && in_array( $raw['size'], array( 'small', 'medium', 'large' ), true ) ? $raw['size'] : 'medium',
			'css_class'   => isset( $raw['css_class'] ) ? FStudio_Form_Store::css_classes( $raw['css_class'] ) : '',
			'hide_label'  => ! empty( $raw['hide_label'] ),
		);

		foreach ( $this->type_options() as $o ) {
			$key = $o['key'];
			$val = isset( $raw[ $key ] ) ? $raw[ $key ] : null;
			switch ( $o['type'] ) {
				case 'checkbox':
					$clean[ $key ] = ! empty( $val );
					break;
				case 'number':
					$clean[ $key ] = is_numeric( $val ) ? $val + 0 : '';
					break;
				case 'select':
					$clean[ $key ] = isset( $o['choices'][ $val ] ) ? $val : key( $o['choices'] );
					break;
				case 'choices':
					$clean[ $key ] = $this->sanitize_choices( $val );
					break;
				case 'html':
				case 'textarea':
					$clean[ $key ] = FStudio_Form_Store::rich_text( $val );
					break;
				default:
					$clean[ $key ] = sanitize_text_field( (string) $val );
			}
		}

		// Keep keys owned by add-ons (e.g. conditional logic rules).
		foreach ( array_diff_key( $raw, $clean, $this->defaults() ) as $key => $value ) {
			$clean[ sanitize_key( $key ) ] = FStudio_Form_Store::sanitize_extra( $value );
		}

		return $clean;
	}

	/**
	 * @param mixed $choices Raw choices.
	 * @return array
	 */
	protected function sanitize_choices( $choices ) {
		$out = array();
		foreach ( (array) $choices as $c ) {
			$c     = (array) $c;
			$label = isset( $c['label'] ) ? sanitize_text_field( $c['label'] ) : '';
			$value = isset( $c['value'] ) && '' !== trim( (string) $c['value'] ) ? sanitize_text_field( $c['value'] ) : $label;
			if ( '' === $label && '' === $value ) {
				continue;
			}
			$out[] = array(
				'label'   => $label,
				'value'   => $value,
				'price'   => isset( $c['price'] ) ? FStudio_Field::parse_price( $c['price'] ) : 0,
				'default' => ! empty( $c['default'] ),
			);
		}
		return $out;
	}

	/**
	 * Read this field's raw value out of the submitted data.
	 *
	 * @param array $field Config.
	 * @param array $posted The fstudio[fields] array (unslashed).
	 * @return mixed
	 */
	public function extract( array $field, array $posted ) {
		return isset( $posted[ $field['id'] ] ) ? $posted[ $field['id'] ] : '';
	}

	/**
	 * Normalise the raw request value.
	 *
	 * @param mixed $raw   Raw value.
	 * @param array $field Config.
	 * @return mixed
	 */
	public function sanitize_value( $raw, array $field ) {
		return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
	}

	/**
	 * Return an error message, or '' when the value is acceptable.
	 * Required-ness is checked by the caller.
	 *
	 * @param mixed $value Sanitised value.
	 * @param array $field Config.
	 * @param array $form  Form.
	 * @return string
	 */
	public function validate( $value, array $field, array $form ) {
		return '';
	}

	/**
	 * Last step before the value is stored, run only once the whole
	 * submission is valid (file fields move their uploads here).
	 *
	 * @param mixed $value Validated value.
	 * @param array $field Config.
	 * @param array $form  Form.
	 * @return mixed
	 */
	public function finalize( $value, array $field, array $form ) {
		return $value;
	}

	public function is_empty( $value ) {
		if ( is_array( $value ) ) {
			return ! array_filter( $value, static function ( $v ) {
				return '' !== $v && null !== $v;
			} );
		}
		return '' === trim( (string) $value );
	}

	public function to_storage( $value ) {
		return is_array( $value ) ? wp_json_encode( $value ) : (string) $value;
	}

	public function from_storage( $stored ) {
		return $stored;
	}

	/**
	 * Plain-text representation for e-mails, CSV and admin columns.
	 *
	 * @param mixed $value Value.
	 * @param array $field Config.
	 * @return string
	 */
	public function format_text( $value, array $field ) {
		return is_array( $value ) ? implode( ', ', array_filter( array_map( 'strval', $value ), 'strlen' ) ) : (string) $value;
	}

	/**
	 * HTML representation for the entry screen and HTML e-mails.
	 *
	 * @param mixed $value Value.
	 * @param array $field Config.
	 * @return string
	 */
	public function format_html( $value, array $field ) {
		return nl2br( esc_html( $this->format_text( $value, $field ) ) );
	}

	/**
	 * Value used by conditional logic; arrays are kept for "contains" checks.
	 *
	 * @param mixed $value Value.
	 * @param array $field Config.
	 * @return string|array
	 */
	public function logic_value( $value, array $field ) {
		return is_array( $value ) ? array_values( array_map( 'strval', $value ) ) : (string) $value;
	}

	/**
	 * Amount this field adds to the order total.
	 *
	 * @param mixed $value Value.
	 * @param array $field Config.
	 * @return float
	 */
	public function price( $value, array $field ) {
		return 0.0;
	}

	/**
	 * Builder-side metadata sent to the JavaScript builder.
	 *
	 * @return array
	 */
	public function to_builder() {
		return array(
			'type'         => $this->type,
			'name'         => $this->name,
			'group'        => $this->group,
			'icon'         => $this->icon,
			'has_input'    => $this->has_input,
			'logic_source' => $this->logic_source,
			'has_choices'  => $this->has_choices,
			'is_payment'   => $this->is_payment,
			'defaults'     => $this->defaults(),
			'options'      => $this->options(),
		);
	}

	/* ---------------------------------------------------------------------
	 * Helpers for subclasses
	 * ------------------------------------------------------------------ */

	/**
	 * Common attributes for a single input element.
	 *
	 * @param array $field Config.
	 * @param array $ctx   Render context.
	 * @param array $extra Extra attributes.
	 * @return string
	 */
	protected function attrs( array $field, array $ctx, array $extra = array() ) {
		$attrs = array_merge(
			array(
				'id'    => $ctx['input_id'],
				'name'  => $ctx['name'],
				'class' => 'fs-input fs-size-' . $field['size'],
			),
			$extra
		);
		if ( '' !== $field['placeholder'] && ! isset( $attrs['placeholder'] ) ) {
			$attrs['placeholder'] = $field['placeholder'];
		}
		if ( $field['required'] ) {
			$attrs['required']      = true;
			$attrs['aria-required'] = 'true';
		}
		if ( '' !== $field['description'] ) {
			$attrs['aria-describedby'] = $ctx['input_id'] . '-desc';
		}
		return self::attr_string( $attrs );
	}

	public static function attr_string( array $attrs ) {
		$out = '';
		foreach ( $attrs as $k => $v ) {
			if ( false === $v || null === $v ) {
				continue;
			}
			$out .= true === $v ? ' ' . esc_attr( $k ) : sprintf( ' %s="%s"', esc_attr( $k ), esc_attr( $v ) );
		}
		return $out;
	}

	/**
	 * Current value for display: the posted value after a failed submit,
	 * otherwise the configured default (with smart tags resolved).
	 *
	 * @param array $field Config.
	 * @param array $ctx   Render context.
	 * @return mixed
	 */
	protected function current( array $field, array $ctx ) {
		if ( null !== $ctx['value'] ) {
			return $ctx['value'];
		}
		return '' !== $field['default'] ? FStudio_Smart_Tags::replace_defaults( $field['default'] ) : '';
	}

	public static function parse_price( $value ) {
		$value = preg_replace( '/[^0-9.\-]/', '', str_replace( ',', '.', (string) $value ) );
		return max( 0, round( (float) $value, 2 ) );
	}

	protected function placeholder_option() {
		return array(
			'key'     => 'placeholder',
			'type'    => 'text',
			'label'   => __( 'Placeholder', 'plugova-form-studio' ),
			'section' => 'advanced',
		);
	}

	protected function default_option() {
		return array(
			'key'        => 'default',
			'type'       => 'text',
			'label'      => __( 'Default value', 'plugova-form-studio' ),
			'section'    => 'advanced',
			'smart_tags' => true,
			'help'       => __( 'Smart tags such as {user_email} or {query:utm_source} are allowed.', 'plugova-form-studio' ),
		);
	}

	protected function choice_options() {
		return array(
			'key'   => 'choices',
			'type'  => 'choices',
			'label' => __( 'Choices', 'plugova-form-studio' ),
		);
	}

	protected function layout_option() {
		return array(
			'key'     => 'layout',
			'type'    => 'select',
			'label'   => __( 'Choice layout', 'plugova-form-studio' ),
			'section' => 'advanced',
			'choices' => array(
				'vertical' => __( 'One per line', 'plugova-form-studio' ),
				'inline'   => __( 'Inline', 'plugova-form-studio' ),
				'columns2' => __( 'Two columns', 'plugova-form-studio' ),
				'columns3' => __( 'Three columns', 'plugova-form-studio' ),
			),
		);
	}

	protected function default_choices( $with_price = false ) {
		$out = array();
		foreach ( array( __( 'First choice', 'plugova-form-studio' ), __( 'Second choice', 'plugova-form-studio' ), __( 'Third choice', 'plugova-form-studio' ) ) as $i => $label ) {
			$out[] = array(
				'label'   => $label,
				'value'   => $label,
				'price'   => $with_price ? ( $i + 1 ) * 10 : 0,
				'default' => false,
			);
		}
		return $out;
	}

	/**
	 * Find the choice whose value matches.
	 *
	 * @param array  $field Config.
	 * @param string $value Submitted value.
	 * @return array|null
	 */
	protected function find_choice( array $field, $value ) {
		foreach ( (array) $field['choices'] as $c ) {
			if ( (string) $c['value'] === (string) $value ) {
				return $c;
			}
		}
		return null;
	}
}
