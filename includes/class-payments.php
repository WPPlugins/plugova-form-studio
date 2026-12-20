<?php
/**
 * Hosted checkout payments with Stripe Checkout and PayPal, used by Contact
 * Form 7 forms (see FStudio_CF7). After a form is sent its entry is saved as
 * "pending" and the visitor goes to Stripe's or PayPal's own payment page, so
 * card details never touch this site. When the visitor comes back through a
 * signed link, the payment is confirmed with the provider before the entry
 * is marked paid. Pending payments are re-checked hourly for two days, and
 * an admin can check one from its entry.
 *
 * Both providers are called through their REST APIs; no SDK is bundled.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Payments {

	const STRIPE_API     = 'https://api.stripe.com/v1/';
	const STRIPE_VERSION = '2024-06-20';
	const CRON           = 'fstudio_check_pending_payments';
	const LINK_LIFETIME  = 172800; // Return links work for two days, as long as the hourly check runs.

	public static function init() {
		add_filter( 'formstudio_settings_defaults', array( __CLASS__, 'defaults' ), 5 );
		add_filter( 'formstudio_settings_schema', array( __CLASS__, 'schema' ), 5 );
		add_filter( 'formstudio_settings_saved', array( __CLASS__, 'test_connection' ), 5, 2 );
		add_action( 'formstudio_admin_notices_print', array( __CLASS__, 'connection_notice' ) );
		add_filter( 'formstudio_admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_return' ), 1 );
		add_filter( 'formstudio_entry_buttons', array( __CLASS__, 'entry_buttons' ), 10, 2 );
		add_filter( 'formstudio_entry_action', array( __CLASS__, 'entry_action' ), 10, 3 );
		add_filter( 'formstudio_transaction_url', array( __CLASS__, 'transaction_url' ), 20, 2 );
		add_action( self::CRON, array( __CLASS__, 'check_pending' ) );
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public static function defaults( $defaults ) {
		return array_merge(
			(array) $defaults,
			array(
				'stripe_mode'              => 'test',
				'stripe_test_sk'           => '',
				'stripe_live_sk'           => '',
				'paypal_mode'              => 'sandbox',
				'paypal_sandbox_client_id' => '',
				'paypal_sandbox_secret'    => '',
				'paypal_live_client_id'    => '',
				'paypal_live_secret'       => '',
			)
		);
	}

	public static function schema( $schema ) {
		$currencies = array();
		foreach ( FStudio_Settings::currencies() as $code => $name ) {
			$currencies[ $code ] = $code . ' — ' . $name;
		}
		$schema['payments'] = array(
			'title'       => __( 'Payments', 'plugova-form-studio' ),
			'icon'        => 'money-alt',
			'description' => __( 'Connect Stripe and PayPal to take payments with Contact Form 7 forms (switch it on in the Form Studio tab of each form). Visitors pay on Stripe\'s or PayPal\'s own secure page.', 'plugova-form-studio' ),
			'fields'      => array(
				array( 'key' => 'currency', 'type' => 'select', 'label' => __( 'Currency', 'plugova-form-studio' ), 'choices' => $currencies ),
				array( 'type' => 'heading', 'label' => 'Stripe', 'help' => __( 'Find your secret keys in the Stripe dashboard under Developers → API keys.', 'plugova-form-studio' ), 'link' => 'https://dashboard.stripe.com/apikeys' ),
				array(
					'key'     => 'stripe_mode',
					'type'    => 'select',
					'label'   => __( 'Mode', 'plugova-form-studio' ),
					'choices' => array(
						'test' => __( 'Test (no real money)', 'plugova-form-studio' ),
						'live' => __( 'Live', 'plugova-form-studio' ),
					),
				),
				array( 'key' => 'stripe_test_sk', 'type' => 'password', 'label' => __( 'Test secret key', 'plugova-form-studio' ), 'placeholder' => 'sk_test_…' ),
				array( 'key' => 'stripe_live_sk', 'type' => 'password', 'label' => __( 'Live secret key', 'plugova-form-studio' ), 'placeholder' => 'sk_live_…' ),
				array( 'type' => 'heading', 'label' => 'PayPal', 'help' => __( 'Create an app in the PayPal Developer Dashboard (Apps & Credentials) and copy its client ID and secret.', 'plugova-form-studio' ), 'link' => 'https://developer.paypal.com/dashboard/applications' ),
				array(
					'key'     => 'paypal_mode',
					'type'    => 'select',
					'label'   => __( 'Mode', 'plugova-form-studio' ),
					'choices' => array(
						'sandbox' => __( 'Sandbox (no real money)', 'plugova-form-studio' ),
						'live'    => __( 'Live', 'plugova-form-studio' ),
					),
				),
				array( 'key' => 'paypal_sandbox_client_id', 'type' => 'text', 'label' => __( 'Sandbox client ID', 'plugova-form-studio' ) ),
				array( 'key' => 'paypal_sandbox_secret', 'type' => 'password', 'label' => __( 'Sandbox secret', 'plugova-form-studio' ) ),
				array( 'key' => 'paypal_live_client_id', 'type' => 'text', 'label' => __( 'Live client ID', 'plugova-form-studio' ) ),
				array( 'key' => 'paypal_live_secret', 'type' => 'password', 'label' => __( 'Live secret', 'plugova-form-studio' ) ),
			),
		);
		return $schema;
	}

	public static function test_connection( $args, $tab ) {
		if ( 'payments' !== $tab ) {
			return $args;
		}
		$results = array();
		if ( '' !== self::stripe_key() ) {
			$account = self::stripe( 'GET', 'account' );
			if ( isset( $account['error'] ) ) {
				$results['Stripe'] = array( false, (string) $account['error']['message'] );
			} else {
				$name              = isset( $account['settings']['dashboard']['display_name'] ) ? $account['settings']['dashboard']['display_name'] : ( isset( $account['email'] ) ? $account['email'] : (string) ( isset( $account['id'] ) ? $account['id'] : '' ) );
				$results['Stripe'] = array( true, (string) $name );
			}
		}
		if ( self::paypal_configured() ) {
			$token             = self::paypal_token( true );
			$results['PayPal'] = is_wp_error( $token ) ? array( false, $token->get_error_message() ) : array( true, '' );
		}
		if ( $results ) {
			// Kept for this admin only, not put in the address, so a link cannot show made-up messages.
			set_transient( 'fstudio_pay_check_' . get_current_user_id(), $results, MINUTE_IN_SECONDS );
			$args['fs_pay_checked'] = 1;
		}
		return $args;
	}

	public static function connection_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: whether to show the connection test that just ran.
		if ( empty( $_GET['fs_pay_checked'] ) ) {
			return;
		}
		$key     = 'fstudio_pay_check_' . get_current_user_id();
		$results = get_transient( $key );
		delete_transient( $key );
		foreach ( is_array( $results ) ? $results : array() as $name => $result ) {
			list( $ok, $detail ) = $result;
			if ( $ok && '' !== $detail ) {
				/* translators: 1: Stripe or PayPal, 2: account name */
				FStudio_Admin::alert( 'success', sprintf( __( '%1$s connected: %2$s', 'plugova-form-studio' ), $name, $detail ) );
			} elseif ( $ok ) {
				/* translators: %s: Stripe or PayPal */
				FStudio_Admin::alert( 'success', sprintf( __( '%s connected.', 'plugova-form-studio' ), $name ) );
			} else {
				/* translators: 1: Stripe or PayPal, 2: error message */
				FStudio_Admin::alert( 'warning', sprintf( __( '%1$s check failed: %2$s', 'plugova-form-studio' ), $name, $detail ) );
			}
		}
	}

	public static function notices( $messages ) {
		$messages['payment_checked'] = array( 'success', __( 'Payment status checked with the payment provider.', 'plugova-form-studio' ) );
		return $messages;
	}

	/* ---------------------------------------------------------------------
	 * Providers
	 * ------------------------------------------------------------------ */

	public static function stripe_key() {
		return (string) FStudio_Settings::get( 'live' === FStudio_Settings::get( 'stripe_mode' ) ? 'stripe_live_sk' : 'stripe_test_sk' );
	}

	public static function paypal_live() {
		return 'live' === FStudio_Settings::get( 'paypal_mode' );
	}

	private static function paypal_credentials() {
		$live = self::paypal_live();
		return array(
			(string) FStudio_Settings::get( $live ? 'paypal_live_client_id' : 'paypal_sandbox_client_id' ),
			(string) FStudio_Settings::get( $live ? 'paypal_live_secret' : 'paypal_sandbox_secret' ),
		);
	}

	public static function paypal_configured() {
		list( $id, $secret ) = self::paypal_credentials();
		return '' !== $id && '' !== $secret;
	}

	/**
	 * Payment methods with keys in place.
	 *
	 * @return array<string,string> stripe|paypal => label.
	 */
	public static function available_methods() {
		$out = array();
		if ( '' !== self::stripe_key() ) {
			$out['stripe'] = __( 'Card (Stripe)', 'plugova-form-studio' );
		}
		if ( self::paypal_configured() ) {
			$out['paypal'] = 'PayPal';
		}
		return $out;
	}

	public static function minor_units( $amount, $currency ) {
		return FStudio_Settings::is_zero_decimal( $currency ) ? (int) round( $amount ) : (int) round( $amount * 100 );
	}

	/**
	 * Calls the Stripe API.
	 *
	 * @return array Decoded response; on failure array( 'error' => array( 'message' => … ) ).
	 */
	public static function stripe( $method, $path, array $params = array(), $idempotency_key = '' ) {
		$headers = array(
			'Authorization'  => 'Bearer ' . self::stripe_key(),
			'Stripe-Version' => self::STRIPE_VERSION,
		);
		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = $idempotency_key;
		}
		$url  = self::STRIPE_API . $path;
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => $headers,
		);
		if ( 'GET' === $method ) {
			$url = $params ? $url . '?' . http_build_query( $params ) : $url;
		} else {
			$args['body'] = http_build_query( $params );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return array( 'error' => array( 'message' => $res->get_error_message() ) );
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		return is_array( $body ) ? $body : array( 'error' => array( 'message' => __( 'Stripe sent an unreadable answer.', 'plugova-form-studio' ) ) );
	}

	private static function paypal_base() {
		return self::paypal_live() ? 'https://api-m.paypal.com/' : 'https://api-m.sandbox.paypal.com/';
	}

	/**
	 * OAuth access token for the PayPal REST API, cached until shortly before it expires.
	 *
	 * @param bool $fresh Skip the cache (connection test).
	 * @return string|WP_Error
	 */
	private static function paypal_token( $fresh = false ) {
		list( $id, $secret ) = self::paypal_credentials();
		$cache               = 'fstudio_pp_token_' . md5( $id . '|' . ( self::paypal_live() ? 'live' : 'sandbox' ) );
		$token               = $fresh ? false : get_transient( $cache );
		if ( $token ) {
			return $token;
		}
		$res = wp_remote_post(
			self::paypal_base() . 'v1/oauth2/token',
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $id . ':' . $secret ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication, as the PayPal API requires.
					'Accept'        => 'application/json',
				),
				'body'    => array( 'grant_type' => 'client_credentials' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['access_token'] ) ) {
			return new WP_Error( 'paypal_auth', isset( $body['error_description'] ) ? (string) $body['error_description'] : __( 'PayPal did not accept the client ID and secret.', 'plugova-form-studio' ) );
		}
		set_transient( $cache, $body['access_token'], max( 60, (int) ( isset( $body['expires_in'] ) ? $body['expires_in'] : 3600 ) - 120 ) );
		return $body['access_token'];
	}

	/**
	 * Calls the PayPal REST API.
	 *
	 * @return array array( 'code' => HTTP status, 'body' => decoded body ) or array( 'error' => message ).
	 */
	public static function paypal( $method, $path, $body = null, $request_id = '' ) {
		$token = self::paypal_token();
		if ( is_wp_error( $token ) ) {
			return array( 'error' => $token->get_error_message() );
		}
		$headers = array(
			'Authorization' => 'Bearer ' . $token,
			'Content-Type'  => 'application/json',
			'Accept'        => 'application/json',
		);
		if ( '' !== $request_id ) {
			$headers['PayPal-Request-Id'] = $request_id;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => $headers,
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::paypal_base() . $path, $args );
		if ( is_wp_error( $res ) ) {
			return array( 'error' => $res->get_error_message() );
		}
		$decoded = json_decode( wp_remote_retrieve_body( $res ), true );
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $res ),
			'body' => is_array( $decoded ) ? $decoded : array(),
		);
	}

	private static function paypal_error( array $res ) {
		if ( isset( $res['error'] ) ) {
			return (string) $res['error'];
		}
		$b = isset( $res['body'] ) ? $res['body'] : array();
		if ( ! empty( $b['details'][0]['description'] ) ) {
			return (string) $b['details'][0]['description'];
		}
		return ! empty( $b['message'] ) ? (string) $b['message'] : __( 'PayPal did not accept the request.', 'plugova-form-studio' );
	}

	/* ---------------------------------------------------------------------
	 * Checkout
	 * ------------------------------------------------------------------ */

	/**
	 * @param int    $entry_id Entry.
	 * @param string $action   return|cancel.
	 * @param int    $expires  When the link stops working (0 on links made before 1.3.0).
	 * @return string
	 */
	private static function sign( $entry_id, $action, $expires = 0 ) {
		$data = 'fstudio-pay|' . (int) $entry_id . '|' . $action . ( $expires ? '|' . (int) $expires : '' );
		return substr( hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * Link back from the payment page. Its HMAC proves the link was made here, for this entry and
	 * this action, and until when it works. It is not tied to a login: Contact Form 7 sends forms
	 * signed out, and the visitor may come back signed in (or the other way round).
	 *
	 * @param int    $entry_id Entry.
	 * @param string $action   return|cancel.
	 * @return string
	 */
	public static function return_url( $entry_id, $action ) {
		$expires = time() + self::LINK_LIFETIME;
		return add_query_arg(
			array(
				'fstudio_pay' => $action,
				'entry'       => (int) $entry_id,
				'exp'         => $expires,
				'sig'         => self::sign( $entry_id, $action, $expires ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Starts a hosted checkout for an entry.
	 *
	 * @param int    $entry_id Entry.
	 * @param string $method   stripe|paypal.
	 * @param array  $order    amount, currency, item, email, return_url (thank-you page or ''), back_url (form page), notify (bool).
	 * @return string|WP_Error Address of the payment page.
	 */
	public static function start( $entry_id, $method, array $order ) {
		$currency = strtoupper( (string) $order['currency'] );
		$zero     = FStudio_Settings::is_zero_decimal( $currency );
		$amount   = round( (float) $order['amount'], $zero ? 0 : 2 );
		$item     = trim( (string) $order['item'] );
		$item     = '' !== $item ? $item : get_bloginfo( 'name' );
		$email    = is_email( (string) $order['email'] ) ? (string) $order['email'] : '';
		$methods  = self::available_methods();
		if ( ! isset( $methods[ $method ] ) ) {
			return self::fail( $entry_id, __( 'This payment method is not set up.', 'plugova-form-studio' ) );
		}

		FStudio_Entry_Store::update(
			$entry_id,
			array(
				'payment_status' => 'pending',
				'payment_total'  => $amount,
				'currency'       => $currency,
			)
		);

		if ( 'stripe' === $method ) {
			$params = array(
				'mode'                => 'payment',
				'success_url'         => self::return_url( $entry_id, 'return' ) . '&session_id={CHECKOUT_SESSION_ID}',
				'cancel_url'          => self::return_url( $entry_id, 'cancel' ),
				'client_reference_id' => (string) $entry_id,
				'metadata'            => array( 'fstudio_entry' => (string) $entry_id ),
				'line_items'          => array(
					array(
						'quantity'   => 1,
						'price_data' => array(
							'currency'     => strtolower( $currency ),
							'unit_amount'  => self::minor_units( $amount, $currency ),
							'product_data' => array( 'name' => mb_substr( $item, 0, 250 ) ),
						),
					),
				),
			);
			if ( '' !== $email ) {
				$params['customer_email'] = $email;
			}
			$res = self::stripe( 'POST', 'checkout/sessions', $params, 'fstudio-checkout-' . $entry_id . '-' . wp_hash( (string) $entry_id . home_url() ) );
			if ( empty( $res['id'] ) || empty( $res['url'] ) ) {
				return self::fail( $entry_id, isset( $res['error']['message'] ) ? $res['error']['message'] : __( 'Stripe did not start the payment.', 'plugova-form-studio' ) );
			}
			$ref  = (string) $res['id'];
			$url  = (string) $res['url'];
			$mode = FStudio_Settings::get( 'stripe_mode' );
		} else {
			$paypal = array(
				'experience_context' => array(
					'brand_name'          => mb_substr( (string) get_bloginfo( 'name' ), 0, 127 ),
					'shipping_preference' => 'NO_SHIPPING',
					'user_action'         => 'PAY_NOW',
					'return_url'          => self::return_url( $entry_id, 'return' ),
					'cancel_url'          => self::return_url( $entry_id, 'cancel' ),
				),
			);
			if ( '' !== $email ) {
				$paypal['email_address'] = $email;
			}
			$res = self::paypal(
				'POST',
				'v2/checkout/orders',
				array(
					'intent'         => 'CAPTURE',
					'purchase_units' => array(
						array(
							'reference_id' => 'entry-' . $entry_id,
							'custom_id'    => (string) $entry_id,
							'description'  => mb_substr( $item, 0, 127 ),
							'amount'       => array(
								'currency_code' => $currency,
								'value'         => number_format( $amount, $zero ? 0 : 2, '.', '' ),
							),
						),
					),
					'payment_source' => array( 'paypal' => $paypal ),
				),
				'fstudio-order-' . $entry_id . '-' . wp_hash( (string) $entry_id . home_url() )
			);
			$url = '';
			foreach ( isset( $res['body']['links'] ) ? (array) $res['body']['links'] : array() as $link ) {
				if ( isset( $link['rel'], $link['href'] ) && in_array( $link['rel'], array( 'payer-action', 'approve' ), true ) ) {
					$url = (string) $link['href'];
				}
			}
			if ( empty( $res['body']['id'] ) || '' === $url ) {
				return self::fail( $entry_id, self::paypal_error( $res ) );
			}
			$ref  = (string) $res['body']['id'];
			$mode = self::paypal_live() ? 'live' : 'test';
		}

		FStudio_Entry_Store::update_meta(
			$entry_id,
			'payment',
			array(
				'gateway'    => $method,
				'checkout'   => true,
				'mode'       => $mode,
				'ref'        => $ref,
				'amount'     => $amount,
				'currency'   => $currency,
				'return_url' => esc_url_raw( (string) $order['return_url'] ),
				'back_url'   => esc_url_raw( (string) $order['back_url'] ),
				'notify'     => ! empty( $order['notify'] ),
			)
		);
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::CRON );
		}
		return $url;
	}

	private static function fail( $entry_id, $message ) {
		FStudio_Entry_Store::update( $entry_id, array( 'payment_status' => 'failed' ) );
		/* translators: %s: error from the payment provider */
		FStudio_Entry_Store::add_note( $entry_id, sprintf( __( 'The payment could not be started: %s', 'plugova-form-studio' ), $message ), 0 );
		return new WP_Error( 'fstudio_payment', $message );
	}

	/**
	 * Asks the provider whether an entry's checkout was paid, and records the answer.
	 *
	 * @param int $entry_id Entry.
	 * @return string completed|pending|cancelled|failed|none
	 */
	public static function confirm( $entry_id ) {
		$entry = FStudio_Entry_Store::get( $entry_id );
		$meta  = FStudio_Entry_Store::get_meta_single( $entry_id, 'payment' );
		if ( ! $entry || ! is_array( $meta ) || empty( $meta['checkout'] ) || empty( $meta['ref'] ) ) {
			return 'none';
		}
		if ( 'completed' === $entry['payment_status'] ) {
			return 'completed';
		}
		$amount   = (float) $meta['amount'];
		$currency = strtoupper( (string) $meta['currency'] );

		if ( 'stripe' === $meta['gateway'] ) {
			$s = self::stripe( 'GET', 'checkout/sessions/' . rawurlencode( (string) $meta['ref'] ) );
			if ( isset( $s['payment_status'] ) && 'paid' === $s['payment_status'] ) {
				if ( (int) $s['amount_total'] !== self::minor_units( $amount, $currency ) || strtoupper( (string) $s['currency'] ) !== $currency ) {
					return self::mismatch( $entry_id );
				}
				return self::mark_paid( $entry_id, is_string( $s['payment_intent'] ) ? $s['payment_intent'] : (string) $meta['ref'], $meta );
			}
			if ( isset( $s['status'] ) && 'expired' === $s['status'] ) {
				FStudio_Entry_Store::update( $entry_id, array( 'payment_status' => 'cancelled' ) );
				return 'cancelled';
			}
			return 'pending';
		}

		// PayPal: look at the order first, and capture it only once the payer has approved it.
		$ref   = (string) $meta['ref'];
		$order = 'v2/checkout/orders/' . rawurlencode( $ref );
		$get   = self::paypal( 'GET', $order );
		$o     = isset( $get['body'] ) ? $get['body'] : array();
		if ( isset( $o['status'] ) && 'APPROVED' === $o['status'] ) {
			// The request id is unique to this order, so a repeat (two tabs, or the hourly check at the
			// same moment) gets the same capture back instead of a second one.
			$res = self::paypal( 'POST', $order . '/capture', new stdClass(), 'fstudio-capture-' . $ref );
			$o   = isset( $res['body'] ) ? $res['body'] : array();
			if ( isset( $o['details'][0]['issue'] ) && 'ORDER_ALREADY_CAPTURED' === $o['details'][0]['issue'] ) {
				$get = self::paypal( 'GET', $order );
				$o   = isset( $get['body'] ) ? $get['body'] : array();
			}
		}
		// Only this order, made for this entry, can mark it paid.
		if ( ! isset( $o['id'] ) || $ref !== (string) $o['id'] || ( isset( $o['purchase_units'][0]['custom_id'] ) && (string) $entry_id !== (string) $o['purchase_units'][0]['custom_id'] ) ) {
			return 'pending';
		}
		$capture = isset( $o['purchase_units'][0]['payments']['captures'][0] ) ? $o['purchase_units'][0]['payments']['captures'][0] : null;
		if ( isset( $o['status'] ) && 'COMPLETED' === $o['status'] && $capture ) {
			if ( abs( (float) $capture['amount']['value'] - $amount ) > 0.001 || strtoupper( (string) $capture['amount']['currency_code'] ) !== $currency ) {
				return self::mismatch( $entry_id );
			}
			if ( 'COMPLETED' === $capture['status'] ) {
				return self::mark_paid( $entry_id, (string) $capture['id'], $meta );
			}
		}
		return 'pending';
	}

	private static function mismatch( $entry_id ) {
		FStudio_Entry_Store::update( $entry_id, array( 'payment_status' => 'failed' ) );
		FStudio_Entry_Store::add_note( $entry_id, __( 'The amount paid does not match the amount asked for. Check the payment with the provider.', 'plugova-form-studio' ), 0 );
		return 'failed';
	}

	private static function mark_paid( $entry_id, $transaction_id, array $meta ) {
		if ( ! FStudio_Entry_Store::complete_payment( $entry_id, mb_substr( $transaction_id, 0, 100 ) ) ) {
			return 'completed'; // Another check recorded it a moment ago, and sent the email.
		}
		$meta['paid_at'] = time();
		FStudio_Entry_Store::update_meta( $entry_id, 'payment', $meta );
		if ( ! empty( $meta['notify'] ) ) {
			self::notify( $entry_id, $meta );
		}
		/**
		 * A hosted checkout payment (Stripe Checkout or PayPal) was confirmed.
		 *
		 * @param int   $entry_id Entry.
		 * @param array $meta     gateway, mode, ref, amount, currency.
		 */
		do_action( 'formstudio_checkout_completed', $entry_id, $meta );
		return 'completed';
	}

	private static function notify( $entry_id, array $meta ) {
		$entry = FStudio_Entry_Store::get( $entry_id );
		$form  = $entry ? FStudio_Form_Store::get_for_entries( $entry['form_id'] ) : null;
		$money = FStudio_Settings::format_amount( (float) $meta['amount'], (string) $meta['currency'] );
		/* translators: 1: amount, 2: form title */
		$subject = sprintf( __( 'Payment received: %1$s (%2$s)', 'plugova-form-studio' ), $money, $form ? $form['title'] : '#' . $entry_id );
		/* translators: 1: amount, 2: Stripe or PayPal, 3: entry number, 4: link to the entry */
		$body = sprintf( __( "A payment of %1\$s was received through %2\$s for entry #%3\$d.\n\nSee the entry: %4\$s", 'plugova-form-studio' ), $money, 'paypal' === $meta['gateway'] ? 'PayPal' : 'Stripe', $entry_id, FStudio_Admin::url( 'formstudio-entries', array( 'view' => 'entry', 'entry_id' => $entry_id ) ) );
		wp_mail( (string) get_option( 'admin_email' ), $subject, $body );
	}

	/* ---------------------------------------------------------------------
	 * Coming back from the payment page
	 * ------------------------------------------------------------------ */

	public static function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Which link this is; its HMAC (and on older links the nonce) is verified right below, before anything changes.
		if ( empty( $_GET['fstudio_pay'] ) ) {
			return;
		}
		$action   = sanitize_key( wp_unslash( $_GET['fstudio_pay'] ) );
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		$expires  = isset( $_GET['exp'] ) ? absint( $_GET['exp'] ) : 0;
		$sig      = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sig'] ) ) : '';
		// phpcs:enable
		if ( ! in_array( $action, array( 'return', 'cancel' ), true ) || ! $entry_id || ! hash_equals( self::sign( $entry_id, $action, $expires ), $sig ) ) {
			return;
		}
		// The entry only changes while the link is fresh. Older links (before 1.3.0) carried the nonce of
		// the visitor who sent the form instead. Otherwise the page still answers, and the hourly check
		// records the payment.
		$nonce_ok = $expires ? time() <= $expires : ( isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'fstudio_pay_' . $action . '_' . $entry_id ) );
		nocache_headers();
		$entry = FStudio_Entry_Store::get( $entry_id );
		$meta  = FStudio_Entry_Store::get_meta_single( $entry_id, 'payment' );
		if ( ! $entry || ! is_array( $meta ) ) {
			wp_die( esc_html__( 'This payment link is no longer valid.', 'plugova-form-studio' ), esc_html__( 'Payment', 'plugova-form-studio' ), array( 'response' => 404 ) );
		}
		// Only addresses on this site (wp_safe_redirect() would fall back to wp-admin otherwise).
		$back = wp_validate_redirect( ! empty( $meta['back_url'] ) ? $meta['back_url'] : '', home_url( '/' ) );

		if ( 'cancel' === $action ) {
			if ( $nonce_ok && 'pending' === $entry['payment_status'] ) {
				FStudio_Entry_Store::update( $entry_id, array( 'payment_status' => 'cancelled' ) );
			}
			wp_safe_redirect( $back, 303 );
			exit;
		}

		$status = $nonce_ok ? self::confirm( $entry_id ) : ( 'completed' === $entry['payment_status'] ? 'completed' : 'pending' );
		$thanks = wp_validate_redirect( ! empty( $meta['return_url'] ) ? $meta['return_url'] : '', '' );
		if ( 'completed' === $status && '' !== $thanks ) {
			wp_safe_redirect( $thanks, 303, 'Form Studio' );
			exit;
		}
		$money = FStudio_Settings::format_amount( (float) $meta['amount'], (string) $meta['currency'] );
		if ( 'completed' === $status ) {
			$title = __( 'Payment received', 'plugova-form-studio' );
			/* translators: %s: amount */
			$text = sprintf( __( 'Thank you! Your payment of %s was received.', 'plugova-form-studio' ), $money );
		} elseif ( 'pending' === $status ) {
			$title = __( 'Payment in progress', 'plugova-form-studio' );
			$text  = __( 'We have not received the payment confirmation yet. If you completed the payment, there is nothing more to do; it will show up shortly.', 'plugova-form-studio' );
		} else {
			$title = __( 'Payment not completed', 'plugova-form-studio' );
			$text  = __( 'The payment was not completed. Please contact us if you were charged.', 'plugova-form-studio' );
		}
		wp_die(
			'<h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $text ) . '</p>',
			esc_html( $title ),
			array(
				'response'  => 200,
				'link_url'  => esc_url( $back ),
				'link_text' => esc_html__( 'Back to the site', 'plugova-form-studio' ),
			)
		);
	}

	/**
	 * Re-checks recent pending payments (for visitors who closed the tab before coming back).
	 */
	public static function check_pending() {
		$ids = FStudio_Entry_Store::pending_payment_ids( 2 * DAY_IN_SECONDS, 25 );
		foreach ( $ids as $id ) {
			self::confirm( $id );
		}
		if ( FStudio_Entry_Store::pending_payment_ids( 2 * DAY_IN_SECONDS, 1 ) && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::CRON );
		}
	}

	/* ---------------------------------------------------------------------
	 * Entry screen
	 * ------------------------------------------------------------------ */

	public static function entry_buttons( $buttons, $entry ) {
		$meta = FStudio_Entry_Store::get_meta_single( $entry['id'], 'payment' );
		if ( is_array( $meta ) && ! empty( $meta['checkout'] ) && in_array( $entry['payment_status'], array( 'pending', 'cancelled', 'failed' ), true ) ) {
			$buttons['check_payment'] = '<a class="fs-btn fs-btn-secondary" href="' . esc_url( FStudio_Admin_Entries_Table::action_url( $entry, 'check_payment' ) ) . '"><span class="dashicons dashicons-update"></span>' . esc_html__( 'Check payment', 'plugova-form-studio' ) . '</a>';
		}
		return $buttons;
	}

	public static function entry_action( $notice, $do, $ids ) {
		if ( 'check_payment' !== $do ) {
			return $notice;
		}
		foreach ( (array) $ids as $id ) {
			self::confirm( (int) $id );
		}
		return 'payment_checked';
	}

	public static function transaction_url( $url, $entry ) {
		if ( '' !== (string) $url || empty( $entry['transaction_id'] ) ) {
			return $url;
		}
		$meta = FStudio_Entry_Store::get_meta_single( $entry['id'], 'payment' );
		if ( ! is_array( $meta ) || empty( $meta['checkout'] ) ) {
			return $url;
		}
		$test = 'live' !== ( isset( $meta['mode'] ) ? $meta['mode'] : '' );
		if ( 'paypal' === $meta['gateway'] ) {
			return 'https://www.' . ( $test ? 'sandbox.' : '' ) . 'paypal.com/activity/payment/' . rawurlencode( $entry['transaction_id'] );
		}
		return 'https://dashboard.stripe.com/' . ( $test ? 'test/' : '' ) . 'payments/' . rawurlencode( $entry['transaction_id'] );
	}
}
