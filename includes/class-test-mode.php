<?php
/**
 * Test mode: the builder's Test tab shows the form, with the builder's
 * unsaved changes, in a frame. A test submission is checked like a real one,
 * but nothing is saved, no e-mail is sent and no payment is taken; the
 * builder gets a report of what would have happened instead.
 *
 * Only users who can edit forms get test mode, and only with a nonce for
 * that form: the frame address and the test form carry it.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Test_Mode {

	/**
	 * Forms in test mode for this request: form ID => nonce. Set only by activate().
	 *
	 * @var array
	 */
	private static $active = array();

	public static function init() {
		add_action( 'wp_ajax_fstudio_test_draft', array( __CLASS__, 'ajax_draft' ) );
		add_filter( 'formstudio_hidden_inputs', array( __CLASS__, 'hidden_input' ), 10, 2 );
	}

	private static function draft_key( $form_id ) {
		return 'fstudio_test_' . get_current_user_id() . '_' . absint( $form_id );
	}

	private static function nonce_action( $form_id ) {
		return 'fstudio_test_' . absint( $form_id );
	}

	/**
	 * The builder sends the form as it is on screen (saved or not); keep it
	 * for this user and answer with the address of the test frame.
	 */
	public static function ajax_draft() {
		check_ajax_referer( 'fstudio_builder', 'nonce' );
		if ( ! current_user_can( FStudio_Plugin::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to edit forms.', 'plugova-form-studio' ) ), 403 );
		}
		$id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		if ( ! FStudio_Form_Store::get( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Form not found.', 'plugova-form-studio' ) ), 404 );
		}
		// As in the builder's save: json_decode() only parses the JSON, and the result goes straight
		// through FStudio_Form_Store::sanitize(), which cleans every field config and setting by its type.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised on the next lines.
		$decoded = isset( $_POST['data'] ) && is_string( $_POST['data'] ) ? json_decode( wp_unslash( $_POST['data'] ), true ) : null;
		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => __( 'The form data was not valid.', 'plugova-form-studio' ) ), 400 );
		}
		set_transient(
			self::draft_key( $id ),
			array(
				'title' => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'data'  => FStudio_Form_Store::sanitize( $decoded ),
			),
			12 * HOUR_IN_SECONDS
		);
		wp_send_json_success( array( 'url' => self::frame_url( $id ) ) );
	}

	/**
	 * Address of the form in test mode.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function frame_url( $form_id ) {
		return add_query_arg(
			array(
				'fstudio_preview' => absint( $form_id ),
				'fstudio_test'    => wp_create_nonce( self::nonce_action( $form_id ) ),
				't'               => time(), // A fresh page every time, never one from a cache.
			),
			home_url( '/' )
		);
	}

	/**
	 * Put a form in test mode for this request, with the user's unsaved
	 * changes from the builder when there are any.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $nonce   Test nonce for this form.
	 * @return bool
	 */
	public static function activate( $form_id, $nonce ) {
		$form_id = absint( $form_id );
		if ( ! $form_id || '' === $nonce || ! current_user_can( FStudio_Plugin::capability() ) || ! wp_verify_nonce( $nonce, self::nonce_action( $form_id ) ) ) {
			return false;
		}
		$draft = get_transient( self::draft_key( $form_id ) );
		if ( is_array( $draft ) && isset( $draft['data'] ) && is_array( $draft['data'] ) ) {
			if ( ! FStudio_Form_Store::use_draft( $form_id, $draft['data'], isset( $draft['title'] ) ? (string) $draft['title'] : '' ) ) {
				return false;
			}
		} elseif ( ! FStudio_Form_Store::get( $form_id ) ) {
			return false;
		}
		self::$active[ $form_id ] = $nonce;
		return true;
	}

	/**
	 * Test mode from the frame address (?fstudio_preview=ID&fstudio_test=nonce).
	 *
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	public static function activate_from_query( $form_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This value is the nonce; activate() verifies it.
		$nonce = isset( $_GET['fstudio_test'] ) && is_string( $_GET['fstudio_test'] ) ? sanitize_text_field( wp_unslash( $_GET['fstudio_test'] ) ) : '';
		return '' !== $nonce && self::activate( $form_id, $nonce );
	}

	/**
	 * Test mode from a submission. Runs before the submitted fields are read,
	 * because the test form can have fields the saved form does not have yet.
	 *
	 * @return bool
	 */
	public static function activate_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller verified the submission nonce; fstudio[test] is a nonce as well, verified by activate().
		if ( ! isset( $_POST['fstudio']['test'], $_POST['fstudio']['form_id'] ) || ! is_string( $_POST['fstudio']['test'] ) || ! is_scalar( $_POST['fstudio']['form_id'] ) ) {
			return false;
		}
		$form_id = absint( $_POST['fstudio']['form_id'] );
		$nonce   = sanitize_text_field( wp_unslash( $_POST['fstudio']['test'] ) );
		// phpcs:enable
		return self::activate( $form_id, $nonce );
	}

	/**
	 * Whether a submission says it comes from the builder's Test tab, before that is checked.
	 * Such a submission must never be handled as a real one, even when its test has expired.
	 *
	 * @return bool
	 */
	public static function requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only whether the field is there; activate() verifies it.
		return ! empty( $_POST['fstudio']['test'] );
	}

	/**
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	public static function is_active( $form_id ) {
		return isset( self::$active[ absint( $form_id ) ] );
	}

	/**
	 * The test form sends its nonce back, so its submission is a test too.
	 *
	 * @param string $html Hidden inputs.
	 * @param array  $form Form.
	 * @return string
	 */
	public static function hidden_input( $html, $form ) {
		if ( isset( $form['id'] ) && self::is_active( $form['id'] ) ) {
			$html .= '<input type="hidden" name="fstudio[test]" value="' . esc_attr( self::$active[ absint( $form['id'] ) ] ) . '">';
		}
		return $html;
	}

	/**
	 * What a real submission would have done.
	 *
	 * @param array  $form     Form.
	 * @param array  $ctx      Submission context; values = what would be stored.
	 * @param float  $total    Payment total.
	 * @param string $redirect Where visitors would go next ('' = the confirmation message).
	 * @return array
	 */
	public static function report( array $form, array $ctx, $total, $redirect ) {
		$registry = formstudio()->fields;
		$entry    = array();
		foreach ( $form['fields'] as $f ) {
			if ( ! array_key_exists( $f['id'], $ctx['values'] ) ) {
				continue;
			}
			$obj     = $registry->get( $f['type'] );
			$entry[] = array(
				'label' => '' !== (string) $f['label'] ? (string) $f['label'] : ( $obj ? $obj->name : $f['type'] ),
				'value' => $obj ? $obj->format_text( $ctx['values'][ $f['id'] ], $f ) : '',
			);
		}
		return array(
			'stored'   => ! empty( $form['settings']['store_entries'] ),
			'entry'    => $entry,
			'emails'   => FStudio_Notifications::describe_all( $form, $ctx ),
			'payment'  => (float) $total,
			'currency' => FStudio_Settings::get( 'currency' ),
			'redirect' => (string) $redirect,
		);
	}
}
