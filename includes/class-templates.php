<?php
/**
 * Starter templates offered on "Add New".
 *
 * A template is name, description, icon, fields (configs without IDs) and
 * extra form settings. Add-ons register more through `formstudio_templates`.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Templates {

	/**
	 * @return array<string,array> key => name, description, icon, fields, settings, locked
	 */
	public static function all() {
		$name  = array( 'type' => 'name', 'label' => __( 'Name', 'plugova-form-studio' ), 'required' => true );
		$email = array( 'type' => 'email', 'label' => __( 'Email', 'plugova-form-studio' ), 'required' => true );

		$templates = array(
			'blank'    => array(
				'name'        => __( 'Blank form', 'plugova-form-studio' ),
				'description' => __( 'Start from scratch.', 'plugova-form-studio' ),
				'icon'        => 'plus-alt2',
				'title'       => __( 'Untitled form', 'plugova-form-studio' ),
				'fields'      => array(),
			),
			'contact'  => array(
				'name'        => __( 'Contact form', 'plugova-form-studio' ),
				'description' => __( 'Name, email, subject and message.', 'plugova-form-studio' ),
				'icon'        => 'email-alt',
				'title'       => __( 'Contact form', 'plugova-form-studio' ),
				'fields'      => array(
					$name,
					$email,
					array( 'type' => 'text', 'label' => __( 'Subject', 'plugova-form-studio' ) ),
					array( 'type' => 'textarea', 'label' => __( 'Message', 'plugova-form-studio' ), 'required' => true, 'rows' => 6 ),
				),
				'settings'    => array(
					'notifications' => array( array_merge( FStudio_Form_Store::default_notification(), array( 'reply_to' => '{field:2}' ) ) ),
				),
			),
			'feedback' => array(
				'name'        => __( 'Feedback survey', 'plugova-form-studio' ),
				'description' => __( 'Satisfaction, how they found you and comments.', 'plugova-form-studio' ),
				'icon'        => 'star-half',
				'title'       => __( 'Feedback survey', 'plugova-form-studio' ),
				'fields'      => array(
					array(
						'type'     => 'radio',
						'label'    => __( 'How would you rate us?', 'plugova-form-studio' ),
						'required' => true,
						'layout'   => 'inline',
						'choices'  => self::choices( array( __( 'Excellent', 'plugova-form-studio' ), __( 'Good', 'plugova-form-studio' ), __( 'Okay', 'plugova-form-studio' ), __( 'Poor', 'plugova-form-studio' ) ) ),
					),
					array(
						'type'    => 'radio',
						'label'   => __( 'How did you hear about us?', 'plugova-form-studio' ),
						'choices' => self::choices( array( __( 'Search engine', 'plugova-form-studio' ), __( 'Social media', 'plugova-form-studio' ), __( 'A friend', 'plugova-form-studio' ), __( 'Other', 'plugova-form-studio' ) ) ),
					),
					array( 'type' => 'textarea', 'label' => __( 'What could we do better?', 'plugova-form-studio' ) ),
					array( 'type' => 'email', 'label' => __( 'Email (if you would like a reply)', 'plugova-form-studio' ) ),
				),
			),
		);

		/**
		 * Add or change templates.
		 *
		 * @param array $templates key => name, description, icon, title, fields, settings.
		 */
		$templates = apply_filters( 'formstudio_templates', $templates );

		// Show what Pro adds, greyed out, until Pro provides these templates.
		$teasers = array(
			'registration' => array( __( 'Event registration (multi-step)', 'plugova-form-studio' ), __( 'Three steps with questions that only show for guests who attend.', 'plugova-form-studio' ), 'tickets-alt' ),
			'order'        => array( __( 'Order / payment form', 'plugova-form-studio' ), __( 'Products with prices, live total and card payment.', 'plugova-form-studio' ), 'cart' ),
			'application'  => array( __( 'Job application', 'plugova-form-studio' ), __( 'Contact details, CV upload and a cover letter.', 'plugova-form-studio' ), 'id' ),
		);
		foreach ( $teasers as $key => $t ) {
			if ( ! isset( $templates[ $key ] ) ) {
				$templates[ $key ] = array(
					'name'        => $t[0],
					'description' => $t[1],
					'icon'        => $t[2],
					'locked'      => true,
				);
			}
		}

		return $templates;
	}

	/**
	 * Form title and data for a template.
	 *
	 * @param string $key Template key.
	 * @return array{title:string,data:array}|null Null for unknown or locked templates.
	 */
	public static function build( $key ) {
		$all = self::all();
		if ( empty( $all[ $key ] ) || ! empty( $all[ $key ]['locked'] ) ) {
			return null;
		}
		$t   = wp_parse_args(
			$all[ $key ],
			array(
				'title'    => __( 'Untitled form', 'plugova-form-studio' ),
				'fields'   => array(),
				'settings' => array(),
			)
		);
		$out = array();
		$id  = 0;
		foreach ( $t['fields'] as $f ) {
			$obj = formstudio()->fields->get( $f['type'] );
			if ( $obj ) {
				$out[] = array_merge( $obj->defaults(), $f, array( 'id' => ++$id ) );
			}
		}

		return array(
			'title' => $t['title'],
			'data'  => array(
				'fields'   => $out,
				'settings' => array_merge( FStudio_Form_Store::default_settings(), $t['settings'] ),
				'next_id'  => $id + 1,
			),
		);
	}

	public static function choices( array $labels ) {
		return array_map(
			static function ( $l ) {
				return array( 'label' => $l, 'value' => $l, 'price' => 0, 'default' => false );
			},
			$labels
		);
	}
}
