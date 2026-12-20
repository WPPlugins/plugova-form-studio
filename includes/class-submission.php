<?php
/**
 * Handles a submitted form: spam checks, validation, payment (via add-ons),
 * saving the entry, notifications and the confirmation.
 *
 * Works over AJAX (admin-ajax.php?action=fstudio_submit) and as a classic
 * POST to the page for visitors without JavaScript.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Submission {

	/** Nonce action of every form submission. */
	const NONCE = 'fstudio_submit';

	/** @var array<int,array> Results of non-AJAX submissions, by form ID. */
	private $results = array();

	public function hooks() {
		add_action( 'wp_ajax_fstudio_submit', array( $this, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_fstudio_submit', array( $this, 'ajax' ) );
		add_action( 'wp', array( $this, 'maybe_handle_post' ) );
	}

	public function result_for( $form_id ) {
		return isset( $this->results[ $form_id ] ) ? $this->results[ $form_id ] : null;
	}

	public function ajax() {
		// The nonce comes first: without a valid one nothing is read or stored.
		if ( ! self::nonce_ok() ) {
			wp_send_json_error(
				array(
					'errors'        => (object) array(),
					'form_error'    => self::expired_message(),
					// A page served from a cache can hold a nonce that has expired since; the form script
					// sends once more with this one. Another site cannot read this response, so it cannot use it.
					'nonce_expired' => true,
					'nonce'         => wp_create_nonce( self::NONCE ),
				),
				403
			);
		}
		if ( ! self::test_ok() ) {
			wp_send_json_error(
				array(
					'errors'     => (object) array(),
					'form_error' => self::test_expired_message(),
				),
				403
			);
		}
		$result = $this->process( $this->posted() );

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success(
				array(
					'confirmation' => $result['confirmation_html'],
					'redirect'     => $result['redirect'],
					'entry_id'     => $result['entry_id'],
					'test'         => isset( $result['test'] ) ? $result['test'] : null,
				)
			);
		}
		wp_send_json_error(
			array(
				'errors'          => (object) $result['errors'],
				'form_error'      => $result['form_error'],
				'requires_action' => ! empty( $result['requires_action'] ),
				'client_secret'   => isset( $result['client_secret'] ) ? $result['client_secret'] : '',
			)
		);
	}

	public function maybe_handle_post() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only whether this is a Form Studio post; the nonce is verified next.
		if ( wp_doing_ajax() || 'POST' !== $method || ! isset( $_POST['fstudio'] ) ) {
			return;
		}
		if ( ! self::nonce_ok() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only to show the error on the right form.
			$form_id = isset( $_POST['fstudio']['form_id'] ) ? absint( $_POST['fstudio']['form_id'] ) : 0;
			if ( $form_id ) {
				$this->results[ $form_id ] = self::failed( self::expired_message() );
			}
			return;
		}
		if ( ! self::test_ok() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above; only to show the error on the right form.
			$form_id = isset( $_POST['fstudio']['form_id'] ) ? absint( $_POST['fstudio']['form_id'] ) : 0;
			if ( $form_id ) {
				$this->results[ $form_id ] = self::failed( self::test_expired_message() );
			}
			return;
		}
		$posted = $this->posted();
		if ( empty( $posted['form_id'] ) ) {
			return;
		}
		$result = $this->process( $posted );
		if ( ! empty( $result['success'] ) && $result['redirect'] ) {
			wp_redirect( $result['redirect'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Admin-configured destination.
			exit;
		}
		$this->results[ absint( $posted['form_id'] ) ] = $result;
	}

	/**
	 * Whether the request carries a valid form nonce. Both handlers check it before reading anything else.
	 */
	private static function nonce_ok() {
		return isset( $_POST['fstudio_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fstudio_nonce'] ) ), self::NONCE );
	}

	/**
	 * A test from the builder must start test mode. If it can't (the test is more than a day old, or
	 * the admin signed out and in again), stop: carrying on would save, email and charge for real.
	 * Test mode for the form is switched on here, before the submitted fields are read, because the
	 * test form can have fields the saved one does not have yet.
	 *
	 * @return bool
	 */
	private static function test_ok() {
		return ! FStudio_Test_Mode::requested() || FStudio_Test_Mode::activate_from_post();
	}

	private static function test_expired_message() {
		return __( 'This test has expired, so nothing was sent. Click “Start again” in the Test tab.', 'plugova-form-studio' );
	}

	private static function expired_message() {
		return __( 'This page has expired. Please reload it and submit the form again.', 'plugova-form-studio' );
	}

	/**
	 * A result for a submission that was refused before it was processed.
	 */
	private static function failed( $message ) {
		return array(
			'success'           => false,
			'errors'            => array(),
			'form_error'        => $message,
			'values'            => array(),
			'confirmation_html' => '',
			'redirect'          => '',
			'entry_id'          => 0,
		);
	}

	/**
	 * The fstudio[...] part of the request, sanitised as it is read.
	 *
	 * @return array See sanitize_posted().
	 */
	private function posted() {
		// Both callers ran test_ok() first, so a test from the builder already uses its unsaved form.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Both callers (ajax(), maybe_handle_post()) verified the nonce first.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every value is sanitised by sanitize_posted(), each field by its own type.
		return self::sanitize_posted( isset( $_POST['fstudio'] ) && is_array( $_POST['fstudio'] ) ? wp_unslash( $_POST['fstudio'] ) : array() );
		// phpcs:enable
	}

	/**
	 * Clean and validate submitted data before anything else uses it:
	 * known keys only, each with the right function for its type, and every
	 * form field with the sanitiser of its field type. Nothing raw is kept.
	 *
	 * @param array $raw Unslashed fstudio[...] request data.
	 * @return array form_id, token, page_url, hp, captcha, fields (field_id => clean value),
	 *               _clean (marker), plus add-on keys (single-line text, e.g. a payment reference).
	 */
	public static function sanitize_posted( array $raw ) {
		$text = static function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? sanitize_text_field( (string) $raw[ $key ] ) : '';
		};
		$out  = array(
			'form_id'  => isset( $raw['form_id'] ) && is_scalar( $raw['form_id'] ) ? absint( $raw['form_id'] ) : 0,
			'token'    => preg_replace( '/[^0-9a-f.]/', '', $text( 'token' ) ),
			'page_url' => isset( $raw['page_url'] ) && is_scalar( $raw['page_url'] ) ? esc_url_raw( (string) $raw['page_url'] ) : '',
			'hp'       => $text( 'hp' ),
			'captcha'  => $text( 'captcha' ),
			'fields'   => array(),
			'_clean'   => true,
		);

		// Each input field, cleaned by its own type (email, number, choices…).
		$form = $out['form_id'] ? FStudio_Form_Store::get( $out['form_id'] ) : null;
		if ( $form ) {
			$registry = formstudio()->fields;
			$given    = isset( $raw['fields'] ) && is_array( $raw['fields'] ) ? $raw['fields'] : array();
			foreach ( $form['fields'] as $f ) {
				$obj = $registry->get( $f['type'] );
				if ( $obj && $obj->has_input ) {
					$out['fields'][ $f['id'] ] = $obj->sanitize_value( $obj->extract( $f, $given ), $f );
				}
			}
		}

		// Keys an add-on puts in the form: single-line text only; the add-on validates its own format.
		foreach ( $raw as $key => $value ) {
			$key = sanitize_key( $key );
			if ( '' !== $key && ! array_key_exists( $key, $out ) && is_scalar( $value ) ) {
				$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $out;
	}

	/**
	 * Which fields are shown for these values. Every field is visible unless
	 * an add-on (conditional logic) says otherwise.
	 *
	 * @param array $form   Form.
	 * @param array $values field_id => sanitised value.
	 * @return array<int,bool>
	 */
	public static function visibility( array $form, array $values ) {
		$visible = array();
		foreach ( $form['fields'] as $f ) {
			$visible[ $f['id'] ] = true;
		}
		return apply_filters( 'formstudio_visibility', $visible, $form, $values );
	}

	/**
	 * Run the whole submission.
	 *
	 * @param array $posted Sanitised fstudio[...] request data (see sanitize_posted()).
	 * @return array success, errors, form_error, values, confirmation_html, redirect, entry_id, requires_action, client_secret.
	 */
	public function process( array $posted ) {
		// posted() already sanitised it; anything else is cleaned the same way first.
		if ( empty( $posted['_clean'] ) ) {
			$posted = self::sanitize_posted( $posted );
		}
		$result = array(
			'success'           => false,
			'errors'            => array(),
			'form_error'        => '',
			'values'            => array(),
			'confirmation_html' => '',
			'redirect'          => '',
			'entry_id'          => 0,
		);

		$form = FStudio_Form_Store::get( isset( $posted['form_id'] ) ? $posted['form_id'] : 0 );
		if ( ! $form ) {
			$result['form_error'] = __( 'This form is no longer available.', 'plugova-form-studio' );
			return $result;
		}
		$s    = $form['settings'];
		$test = FStudio_Test_Mode::is_active( $form['id'] );

		if ( $s['require_login'] && ! is_user_logged_in() ) {
			$result['form_error'] = wp_strip_all_tags( $s['login_message'] );
			return $result;
		}
		if ( $s['limit_entries'] && FStudio_Entry_Store::count_for_form( $form['id'] ) >= $s['limit_entries'] ) {
			$result['form_error'] = wp_strip_all_tags( $s['limit_message'] );
			return $result;
		}

		// The person testing in the builder is no bot; the honeypot and time trap would only get in their way.
		$spam = $test ? '' : $this->spam_check( $form, $posted );
		if ( $spam ) {
			$result['form_error'] = $spam;
			return $result;
		}

		// Every input field, already cleaned by its own type in sanitize_posted().
		$registry         = formstudio()->fields;
		$values           = isset( $posted['fields'] ) && is_array( $posted['fields'] ) ? $posted['fields'] : array();
		$result['values'] = $values;

		$visible = self::visibility( $form, $values );

		// Validate visible fields only.
		$errors = array();
		foreach ( $form['fields'] as $f ) {
			$obj = $registry->get( $f['type'] );
			if ( ! $obj || ! $obj->has_input || empty( $visible[ $f['id'] ] ) ) {
				continue;
			}
			$value = $values[ $f['id'] ];
			$error = '';
			if ( $obj->is_empty( $value ) ) {
				if ( ! empty( $f['required'] ) ) {
					$error = __( 'This field is required.', 'plugova-form-studio' );
				}
			} else {
				$error = $obj->validate( $value, $f, $form );
			}
			/**
			 * Filter one field's error message ('' = valid).
			 */
			$error = apply_filters( 'formstudio_validate_field', $error, $value, $f, $form );
			if ( $error ) {
				$errors[ $f['id'] ] = $error;
			}
		}
		/**
		 * Filter all errors at once, e.g. for cross-field rules.
		 *
		 * @param array $errors  field_id => message.
		 * @param array $form    Form.
		 * @param array $values  field_id => value.
		 * @param array $visible field_id => bool.
		 */
		$errors = apply_filters( 'formstudio_validation', $errors, $form, $values, $visible );
		if ( $errors ) {
			$result['errors']     = $errors;
			$result['form_error'] = __( 'Please correct the highlighted fields.', 'plugova-form-studio' );
			return $result;
		}

		$total = $this->total( $form, $values, $visible );
		$ctx   = array(
			'form'          => $form,
			'values'        => $values,
			'visible'       => $visible,
			'entry_id'      => 0,
			'payment_total' => $total,
			'page_url'      => isset( $posted['page_url'] ) ? esc_url_raw( $posted['page_url'] ) : '',
		);

		if ( $test ) {
			return $this->test_result( $result, $form, $ctx, $total );
		}

		/**
		 * Take a payment. Return null when no payment is due, or an array:
		 * - requires_action + client_secret: the browser must finish 3-D Secure.
		 * - error: message for the visitor.
		 * - id, gateway, status, field_values, meta: a completed payment.
		 *
		 * @param null|array $payment Payment result.
		 * @param array      $form    Form.
		 * @param array      $ctx     Context.
		 * @param array      $posted  Sanitised request (see sanitize_posted()).
		 */
		$payment = apply_filters( 'formstudio_process_payment', null, $form, $ctx, $posted );
		if ( is_array( $payment ) ) {
			if ( ! empty( $payment['requires_action'] ) ) {
				$result['requires_action'] = true;
				$result['client_secret']   = $payment['client_secret'];
				return $result;
			}
			if ( ! empty( $payment['error'] ) ) {
				$result['form_error'] = $payment['error'];
				return $result;
			}
		} else {
			$payment = null;
		}

		// Keep visible input fields only, and let fields finish (move uploads…).
		$final = array();
		foreach ( $form['fields'] as $f ) {
			$obj = $registry->get( $f['type'] );
			if ( ! $obj || ! $obj->has_input || empty( $visible[ $f['id'] ] ) ) {
				continue;
			}
			$final[ $f['id'] ] = $obj->finalize( $values[ $f['id'] ], $f, $form );
		}
		if ( $payment && ! empty( $payment['field_values'] ) ) {
			foreach ( $payment['field_values'] as $id => $value ) {
				if ( array_key_exists( $id, $final ) ) {
					$final[ $id ] = $value;
				}
			}
		}

		/**
		 * Last chance to change values before they are stored.
		 */
		$final         = apply_filters( 'formstudio_entry_values', $final, $form, $ctx );
		$ctx['values'] = $final;

		$entry_id = 0;
		if ( $s['store_entries'] || $payment ) {
			$entry_id = FStudio_Entry_Store::create(
				$form,
				$final,
				array(
					'ip_address'     => $s['store_ip'] ? self::client_ip() : '',
					'user_agent'     => $s['store_ip'] && isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '',
					'source_url'     => $ctx['page_url'],
					'payment_status' => $payment ? ( isset( $payment['status'] ) ? $payment['status'] : 'completed' ) : '',
					'payment_total'  => $payment ? $total : 0,
					'currency'       => $payment ? FStudio_Settings::get( 'currency' ) : '',
					'transaction_id' => $payment && isset( $payment['id'] ) ? $payment['id'] : '',
				)
			);
			if ( $entry_id && $payment && ! empty( $payment['meta'] ) ) {
				FStudio_Entry_Store::update_meta( $entry_id, 'payment', $payment['meta'] );
			}
		}
		$ctx['entry_id'] = $entry_id;

		/**
		 * Fires after a successful submission (entry saved, before e-mails).
		 *
		 * @param int   $entry_id Entry ID (0 when entries are not stored).
		 * @param array $form     Form.
		 * @param array $values   field_id => value (visible fields).
		 * @param array $ctx      Full context.
		 */
		do_action( 'formstudio_after_submission', $entry_id, $form, $final, $ctx );
		if ( $payment ) {
			do_action( 'formstudio_payment_completed', $entry_id, $payment, $form, $ctx );
		}

		FStudio_Notifications::send_all( $form, $ctx );

		$confirmation = $this->confirmation( $form, $ctx );

		$result['success']           = true;
		$result['entry_id']          = $entry_id;
		$result['confirmation_html'] = $confirmation['html'];
		$result['redirect']          = $confirmation['redirect'];
		return $result;
	}

	/**
	 * A test from the builder, valid up to here: nothing is stored, sent or
	 * charged. The visitor's confirmation is shown, and the builder gets a
	 * report of what a real submission would have done.
	 *
	 * @param array $result Result so far.
	 * @param array $form   Form.
	 * @param array $ctx    Context.
	 * @param float $total  Payment total.
	 * @return array
	 */
	private function test_result( array $result, array $form, array $ctx, $total ) {
		$registry = formstudio()->fields;
		$final    = array();
		foreach ( $form['fields'] as $f ) {
			$obj = $registry->get( $f['type'] );
			if ( $obj && $obj->has_input && ! empty( $ctx['visible'][ $f['id'] ] ) ) {
				$final[ $f['id'] ] = $ctx['values'][ $f['id'] ]; // Not finalize(): that can move uploaded files.
			}
		}
		/** This filter is documented in process(). */
		$ctx['values'] = apply_filters( 'formstudio_entry_values', $final, $form, $ctx );

		$confirmation = $this->confirmation( $form, $ctx );
		$html         = $confirmation['html'];
		if ( $confirmation['redirect'] ) {
			// Stay in the test frame and say where visitors would go.
			$html = '<p>' . sprintf(
				/* translators: %s: address visitors are sent to after the form */
				esc_html__( 'Visitors would now go to %s', 'plugova-form-studio' ),
				'<a href="' . esc_url( $confirmation['redirect'] ) . '" target="_blank" rel="noopener">' . esc_html( $confirmation['redirect'] ) . '</a>'
			) . '</p>';
		}

		$result['success']           = true;
		$result['confirmation_html'] = $html;
		$result['test']              = FStudio_Test_Mode::report( $form, $ctx, $total, $confirmation['redirect'] );
		return $result;
	}

	/**
	 * Honeypot, minimum fill time and CAPTCHA.
	 *
	 * @return string Error, or '' when the submission looks human.
	 */
	private function spam_check( array $form, array $posted ) {
		$s       = $form['settings'];
		$blocked = __( 'Your submission could not be accepted. Please try again.', 'plugova-form-studio' );

		if ( $s['honeypot'] && ! empty( $posted['hp'] ) ) {
			return $blocked;
		}

		$issued = self::read_token( $form['id'], isset( $posted['token'] ) ? (string) $posted['token'] : '' );
		if ( ! $issued ) {
			return self::expired_message();
		}
		if ( $s['min_time'] && time() - $issued < $s['min_time'] ) {
			return __( 'That was quick! Please wait a few seconds and submit again.', 'plugova-form-studio' );
		}

		if ( 'none' !== $s['captcha'] ) {
			$response = isset( $posted['captcha'] ) ? sanitize_text_field( $posted['captcha'] ) : '';
			if ( 'recaptcha_v2' === $s['captcha'] && isset( $_POST['g-recaptcha-response'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce was verified first by ajax() / maybe_handle_post().
				$response = sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce was verified first by ajax() / maybe_handle_post().
			}
			if ( ! self::verify_captcha( $s['captcha'], $response ) ) {
				return __( 'Please confirm you are not a robot.', 'plugova-form-studio' );
			}
		}

		return apply_filters( 'formstudio_spam_check', '', $form, $posted );
	}

	/**
	 * Signed "form rendered at" timestamp. Not a nonce, so it keeps working
	 * on cached pages; it only proves the time was not made up.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function make_token( $form_id ) {
		$time = time();
		return $time . '.' . substr( hash_hmac( 'sha256', $form_id . '|' . $time, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/**
	 * @param int|string $form_id Form ID (or another key the token was made for).
	 * @param string     $token   Token from make_token().
	 * @return int Issue time, or 0 when the token is forged.
	 */
	public static function read_token( $form_id, $token ) {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return 0;
		}
		$expected = substr( hash_hmac( 'sha256', $form_id . '|' . $parts[0], wp_salt( 'nonce' ) ), 0, 20 );
		return hash_equals( $expected, $parts[1] ) ? (int) $parts[0] : 0;
	}

	/**
	 * Check a reCAPTCHA response with Google.
	 *
	 * @param string $type     recaptcha_v2|recaptcha_v3.
	 * @param string $response Response token from the browser.
	 * @return bool True when the visitor passed (or the check cannot run).
	 */
	public static function verify_captcha( $type, $response ) {
		$secret = FStudio_Settings::get( 'recaptcha_secret_key' );
		$url    = 'https://www.google.com/recaptcha/api/siteverify';
		if ( ! $secret ) {
			return true; // Not configured: the builder already warns about it.
		}
		if ( '' === $response ) {
			return false;
		}
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => $secret,
					'response' => $response,
					'remoteip' => self::client_ip(),
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return true; // Do not lose real submissions when the CAPTCHA service is down.
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['success'] ) ) {
			return false;
		}
		if ( 'recaptcha_v3' === $type && isset( $body['score'] ) ) {
			return (float) $body['score'] >= (float) FStudio_Settings::get( 'recaptcha_v3_score' );
		}
		return true;
	}

	/**
	 * Order total from visible priced fields, recalculated server-side.
	 */
	public function total( array $form, array $values, array $visible ) {
		$registry = formstudio()->fields;
		$total    = 0.0;
		foreach ( $form['fields'] as $f ) {
			$obj = $registry->get( $f['type'] );
			if ( $obj && $obj->is_payment && ! empty( $visible[ $f['id'] ] ) && isset( $values[ $f['id'] ] ) ) {
				$total += $obj->price( $values[ $f['id'] ], $f );
			}
		}
		return round( $total, 2 );
	}

	/**
	 * The first confirmation; add-ons may pick another (e.g. by conditions).
	 *
	 * @return array{html:string,redirect:string}
	 */
	private function confirmation( array $form, array $ctx ) {
		$list = $form['settings']['confirmations'];
		$c    = $list ? reset( $list ) : FStudio_Form_Store::default_confirmation();
		$c    = apply_filters( 'formstudio_confirmation', $c, $form, $ctx );

		if ( 'page' === $c['type'] && $c['page_id'] && get_permalink( $c['page_id'] ) ) {
			return array(
				'html'     => '',
				'redirect' => get_permalink( $c['page_id'] ),
			);
		}
		if ( 'redirect' === $c['type'] && '' !== $c['redirect'] ) {
			// Tags in a link are encoded, so answers cannot change where it goes. "{site_url}thanks/"
			// starts with the site's own address, which is kept as it is.
			$target = $c['redirect'];
			$lead   = '';
			if ( 0 === strpos( $target, '{site_url}' ) ) {
				$lead   = home_url( '/' );
				$target = ltrim( substr( $target, strlen( '{site_url}' ) ), '/' );
			}
			$url = esc_url_raw( $lead . FStudio_Smart_Tags::replace( $target, $ctx, 'url' ) );
			if ( $url ) {
				return array(
					'html'     => '',
					'redirect' => $url,
				);
			}
		}
		return array(
			'html'     => wp_kses_post( wpautop( FStudio_Smart_Tags::replace( $c['message'], $ctx, 'html' ) ) ),
			'redirect' => '',
		);
	}

	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filter the visitor IP, e.g. to read a trusted proxy header.
		 */
		$ip = apply_filters( 'formstudio_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
