<?php
defined( 'ABSPATH' ) || exit;

class FStudio_Field_Html extends FStudio_Field {

	public function __construct() {
		$this->type         = 'html';
		$this->name         = __( 'HTML / Text Block', 'plugova-form-studio' );
		$this->icon         = 'editor-code';
		$this->group        = 'layout';
		$this->has_input    = false;
		$this->logic_source = false;
	}

	protected function type_defaults() {
		return array(
			'label'   => __( 'Text block', 'plugova-form-studio' ),
			'content' => '<p>' . __( 'Add your text here.', 'plugova-form-studio' ) . '</p>',
		);
	}

	public function options() {
		return array(
			array( 'key' => 'label', 'type' => 'text', 'label' => __( 'Name (only shown in the builder)', 'plugova-form-studio' ), 'section' => 'general' ),
			array( 'key' => 'content', 'type' => 'html', 'label' => __( 'Content', 'plugova-form-studio' ), 'section' => 'general' ),
			array( 'key' => 'css_class', 'type' => 'text', 'label' => __( 'CSS classes', 'plugova-form-studio' ), 'section' => 'advanced' ),
		);
	}

	protected function type_options() {
		return array( array( 'key' => 'content', 'type' => 'html' ) );
	}

	public function render_input( array $field, array $ctx ) {
		return '<div class="fs-html">' . do_shortcode( wp_kses_post( $field['content'] ) ) . '</div>';
	}
}
