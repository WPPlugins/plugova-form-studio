<?php
/**
 * Contact Form 7 support.
 *
 * When Contact Form 7 is active, Form Studio can, per Contact Form 7 form:
 * save every submission in Form Studio → Entries, block spam with a hidden
 * honeypot and a time trap, show a reCAPTCHA v2 checkbox and redirect after
 * sending. The settings live in a "Form Studio" panel of Contact Form 7's
 * editor (see FStudio_Admin_CF7), stored as the contact form's `fstudio`
 * property.
 *
 * Saved submissions use Form Studio's entry tables. Each Contact Form 7 form
 * gets a read-only form definition for the Entries screens (never for the
 * shortcode or the submit handler, which only load real Form Studio forms):
 * its field names are mapped to stable numeric field IDs, kept in post meta
 * so entries stay labelled after fields are renamed or removed.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_CF7 {

	/** Contact form property (Contact Form 7 stores it as the `_fstudio` post meta). */
	const PROP = 'fstudio';

	/** Post meta with the field name => field ID map. */
	const FIELDS_META = '_fstudio_cf7_fields';

	/** Hidden honeypot field. */
	const HONEYPOT = 'fstudio-hp';

	/** Hidden "form shown at" token for the time trap. */
	const TOKEN = 'fstudio-t';

	/** Form-tag types that never hold an answer worth saving. */
	const SKIP_TYPES = array( 'submit', 'quiz', 'captchac', 'captchar', 'recaptcha', 'turnstile', 'response', 'count', 'stripe' );

	/** Form-tag types that can add to a payment: choices with prices, or a number the visitor types. */
	const PRICE_TYPES = array( 'select', 'radio', 'checkbox', 'number', 'range' );

	/**
	 * Our hidden fields from the submission being processed, taken out of
	 * Contact Form 7's posted data so they are never mailed or stored.
	 *
	 * @var array
	 */
	private static $posted = array();

	/**
	 * What visitors picked in choice fields, before Contact Form 7 swaps in a
	 * piped value ("Support|support@example.com" posts "support@example.com").
	 * The entry shows the choice, not the hidden routing value.
	 *
	 * @var array<string,mixed>
	 */
	private static $chosen = array();

	/** @var string Payment page for the submission being processed (sent back to the browser). */
	private static $pay_url = '';

	/** @var string Why the payment could not be started. */
	private static $pay_error = '';

	public static function active() {
		return class_exists( 'WPCF7_ContactForm' ) && class_exists( 'WPCF7_Submission' );
	}

	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_filter( 'wpcf7_pre_construct_contact_form_properties', array( __CLASS__, 'register_property' ), 10, 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_filter( 'wpcf7_form_hidden_fields', array( __CLASS__, 'hidden_fields' ) );
		add_filter( 'wpcf7_form_elements', array( __CLASS__, 'form_elements' ) );
		add_filter( 'wpcf7_form_additional_atts', array( __CLASS__, 'form_atts' ) );
		foreach ( array( 'select', 'select*', 'checkbox', 'checkbox*', 'radio', 'radio*' ) as $type ) {
			add_filter( 'wpcf7_posted_data_' . $type, array( __CLASS__, 'keep_choice' ), 10, 3 );
		}
		add_filter( 'wpcf7_posted_data', array( __CLASS__, 'take_posted' ) );
		add_filter( 'wpcf7_spam', array( __CLASS__, 'spam' ), 20, 2 );
		add_action( 'wpcf7_submit', array( __CLASS__, 'save_entry' ), 10, 2 );
		add_filter( 'wpcf7_feedback_response', array( __CLASS__, 'feedback' ), 10, 2 );
		add_filter( 'formstudio_entries_form', array( __CLASS__, 'entries_form' ), 10, 2 );
		FStudio_CF7_Fields::init();

		if ( is_admin() ) {
			FStudio_Admin_CF7::init();
		}
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public static function register_property( $properties ) {
		return (array) $properties + array( self::PROP => array() );
	}

	public static function defaults() {
		return array(
			'save'      => true,
			'spam'      => true,
			'min_time'  => 3,
			'recaptcha'    => false,
			'redirect'     => '',
			'pay'          => false,
			'pay_amount'   => 0,
			'pay_field'    => '',
			'pay_item'     => '',
			'pay_methods'  => array( 'stripe', 'paypal' ),
			'pay_currency' => '',
			'pay_return'   => '',
			'pay_notify'   => true,
		);
	}

	/**
	 * Settings of one contact form; forms saved before Form Studio was active get the defaults.
	 *
	 * @param WPCF7_ContactForm $cf Contact form.
	 * @return array
	 */
	public static function settings( $cf ) {
		$prop = $cf ? $cf->prop( self::PROP ) : array();
		return self::sanitize_settings( wp_parse_args( is_array( $prop ) ? $prop : array(), self::defaults() ) );
	}

	/**
	 * @param array $raw Raw settings (from the editor panel or post meta).
	 * @return array
	 */
	public static function sanitize_settings( array $raw ) {
		$redirect = isset( $raw['redirect'] ) && is_scalar( $raw['redirect'] ) ? trim( (string) $raw['redirect'] ) : '';
		$redirect = '' !== $redirect ? esc_url_raw( $redirect, array( 'http', 'https' ) ) : '';
		$return   = isset( $raw['pay_return'] ) && is_scalar( $raw['pay_return'] ) ? trim( (string) $raw['pay_return'] ) : '';
		$methods  = isset( $raw['pay_methods'] ) ? array_values( array_intersect( array( 'stripe', 'paypal' ), array_map( 'strval', array_filter( (array) $raw['pay_methods'], 'is_scalar' ) ) ) ) : array( 'stripe', 'paypal' );
		$currency = isset( $raw['pay_currency'] ) && is_scalar( $raw['pay_currency'] ) ? strtoupper( (string) $raw['pay_currency'] ) : '';
		$all      = FStudio_Settings::currencies();
		return array(
			'save'         => ! empty( $raw['save'] ),
			'spam'         => ! empty( $raw['spam'] ),
			'min_time'     => isset( $raw['min_time'] ) ? min( 60, absint( $raw['min_time'] ) ) : 3,
			'recaptcha'    => ! empty( $raw['recaptcha'] ),
			'redirect'     => $redirect,
			'pay'          => ! empty( $raw['pay'] ),
			'pay_amount'   => isset( $raw['pay_amount'] ) && is_scalar( $raw['pay_amount'] ) ? FStudio_Field::parse_price( $raw['pay_amount'] ) : 0,
			'pay_field'    => isset( $raw['pay_field'] ) && is_scalar( $raw['pay_field'] ) ? preg_replace( '/[^A-Za-z0-9_:.\-]/', '', (string) $raw['pay_field'] ) : '',
			'pay_item'     => isset( $raw['pay_item'] ) && is_scalar( $raw['pay_item'] ) ? sanitize_text_field( (string) $raw['pay_item'] ) : '',
			'pay_methods'  => $methods,
			'pay_currency' => isset( $all[ $currency ] ) ? $currency : '',
			'pay_return'   => '' !== $return ? esc_url_raw( $return, array( 'http', 'https' ) ) : '',
			'pay_notify'   => ! empty( $raw['pay_notify'] ),
		);
	}

	/**
	 * Whether the reCAPTCHA v2 checkbox can be offered: Form Studio has keys, and
	 * Contact Form 7's own reCAPTCHA (v3) is off, so Google's script is not loaded twice.
	 *
	 * @return bool
	 */
	public static function recaptcha_available() {
		if ( '' === FStudio_Settings::get( 'recaptcha_site_key' ) || '' === FStudio_Settings::get( 'recaptcha_secret_key' ) ) {
			return false;
		}
		return ! self::cf7_recaptcha_on();
	}

	public static function cf7_recaptcha_on() {
		return class_exists( 'WPCF7_RECAPTCHA' ) && WPCF7_RECAPTCHA::get_instance()->is_active();
	}

	/**
	 * Payment methods this form takes, among those with keys in Form Studio → Settings → Payments.
	 *
	 * @param array $s Form settings.
	 * @return array<string,string> method => label.
	 */
	public static function pay_methods( array $s ) {
		if ( empty( $s['pay'] ) ) {
			return array();
		}
		return array_intersect_key( FStudio_Payments::available_methods(), array_flip( $s['pay_methods'] ) );
	}

	private static function recaptcha_on( $cf ) {
		$s = self::settings( $cf );
		return $s['recaptcha'] && self::recaptcha_available();
	}

	/* ---------------------------------------------------------------------
	 * Front end
	 * ------------------------------------------------------------------ */

	public static function register_assets() {
		wp_register_script( 'fstudio-cf7', FSTUDIO_URL . 'assets/js/cf7.js', array(), FSTUDIO_VERSION, true );
	}

	private static function token_key( $cf ) {
		return 'cf7:' . (int) $cf->id();
	}

	public static function hidden_fields( $fields ) {
		$cf = WPCF7_ContactForm::get_current();
		if ( $cf && self::settings( $cf )['spam'] ) {
			$fields                = (array) $fields;
			$fields[ self::TOKEN ] = FStudio_Submission::make_token( self::token_key( $cf ) );
		}
		return $fields;
	}

	/**
	 * Adds the honeypot and the reCAPTCHA checkbox to the form.
	 *
	 * @param string $content Form HTML.
	 * @return string
	 */
	public static function form_elements( $content ) {
		$cf = WPCF7_ContactForm::get_current();
		if ( ! $cf ) {
			return $content;
		}
		$s = self::settings( $cf );

		if ( $s['spam'] ) {
			// Off-screen, not display:none (some bots skip hidden inputs); away from autofill and keyboard focus.
			$content .= '<span class="fstudio-hp" aria-hidden="true" style="position:absolute !important;left:-9999px !important;width:1px;height:1px;overflow:hidden;">'
				. '<label>' . esc_html__( 'Leave this field empty', 'plugova-form-studio' )
				. ' <input type="text" name="' . esc_attr( self::HONEYPOT ) . '" value="" tabindex="-1" autocomplete="off"></label></span>';
		}

		if ( self::recaptcha_on( $cf ) ) {
			$widget = '<div class="fstudio-cf7-captcha" style="margin:0 0 1em;"><div class="g-recaptcha" data-sitekey="' . esc_attr( FStudio_Settings::get( 'recaptcha_site_key' ) ) . '"></div></div>';
			// Right above the submit button when there is one.
			$with    = preg_replace_callback(
				'/<input\b[^>]*\bwpcf7-submit\b[^>]*>/i',
				static function ( $m ) use ( $widget ) {
					return $widget . $m[0];
				},
				$content,
				1,
				$count
			);
			$content = $count ? $with : $content . $widget;
			wp_enqueue_script( 'google-recaptcha', 'https://www.google.com/recaptcha/api.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's reCAPTCHA loader is versioned by Google; the same handle Form Studio forms use, so it loads once.
		}

		$methods = self::pay_methods( $s );
		if ( $methods ) {
			$content = self::before_submit( $content, self::pay_block( $s, $methods ) );
		}

		if ( ( '' !== $s['redirect'] || self::recaptcha_on( $cf ) || $methods ) && wp_script_is( 'fstudio-cf7', 'registered' ) ) {
			wp_enqueue_script( 'fstudio-cf7' );
		}
		return $content;
	}

	/**
	 * Puts HTML right above the submit button (or at the end when there is none).
	 *
	 * @param string $content Form HTML.
	 * @param string $html    HTML to add.
	 * @return string
	 */
	private static function before_submit( $content, $html ) {
		$with = preg_replace_callback(
			'/<input\b[^>]*\bwpcf7-submit\b[^>]*>/i',
			static function ( $m ) use ( $html ) {
				return $html . $m[0];
			},
			$content,
			1,
			$count
		);
		return $count ? $with : $content . $html;
	}

	/**
	 * "Payment: $19.00", the choice between card and PayPal, and a note about the next step.
	 *
	 * @param array $s       Form settings.
	 * @param array $methods method => label.
	 * @return string
	 */
	private static function pay_block( array $s, array $methods ) {
		$html = '<div class="fstudio-pay" style="margin:0 0 1em;">';
		if ( $s['pay_amount'] > 0 && '' === $s['pay_field'] ) {
			$currency = '' !== $s['pay_currency'] ? $s['pay_currency'] : FStudio_Settings::get( 'currency' );
			/* translators: %s: amount */
			$html .= '<p class="fstudio-pay-amount" style="margin:0 0 .5em;">' . sprintf( esc_html__( 'Payment: %s', 'plugova-form-studio' ), '<strong>' . esc_html( FStudio_Settings::format_amount( $s['pay_amount'], $currency ) ) . '</strong>' ) . '</p>';
		}
		if ( count( $methods ) > 1 ) {
			$html .= '<div class="fstudio-pay-methods" role="radiogroup" aria-label="' . esc_attr__( 'Payment method', 'plugova-form-studio' ) . '" style="display:flex;flex-wrap:wrap;gap:6px 18px;align-items:center;margin:0 0 .5em;"><span>' . esc_html__( 'Pay with', 'plugova-form-studio' ) . '</span>';
			$first = true;
			foreach ( $methods as $key => $label ) {
				$html .= '<label style="display:inline-flex;align-items:center;gap:6px;margin:0;font-weight:inherit;"><input type="radio" name="fstudio-pay-method" value="' . esc_attr( $key ) . '"' . ( $first ? ' checked' : '' ) . '> ' . esc_html( $label ) . '</label>';
				$first = false;
			}
			$html .= '</div>';
		}
		return $html . '<p class="fstudio-pay-note" style="margin:0;font-size:.9em;opacity:.8;">' . esc_html__( 'After sending, you will go to a secure payment page.', 'plugova-form-studio' ) . '</p></div>';
	}

	public static function form_atts( $atts ) {
		$cf = WPCF7_ContactForm::get_current();
		if ( $cf ) {
			$s = self::settings( $cf );
			if ( '' !== $s['redirect'] ) {
				$atts                         = (array) $atts;
				$atts['data-fstudio-redirect'] = $s['redirect'];
			}
		}
		return $atts;
	}

	/* ---------------------------------------------------------------------
	 * Submission
	 * ------------------------------------------------------------------ */

	/**
	 * Remembers the option a visitor picked (Contact Form 7 may replace it with a piped value).
	 *
	 * @param mixed         $value      Value after pipes.
	 * @param mixed         $value_orig Value as posted.
	 * @param WPCF7_FormTag $tag        Form-tag.
	 * @return mixed Unchanged $value.
	 */
	public static function keep_choice( $value, $value_orig, $tag = null ) {
		if ( $tag && '' !== (string) $tag->name ) {
			self::$chosen[ (string) $tag->name ] = $value_orig;
		}
		return $value;
	}

	/**
	 * Takes our hidden fields out of the posted data, keeping them for the spam check.
	 *
	 * @param array $posted_data Contact Form 7's posted data.
	 * @return array
	 */
	public static function take_posted( $posted_data ) {
		$posted_data  = (array) $posted_data;
		self::$posted = array();
		foreach ( array( self::HONEYPOT, self::TOKEN, 'fstudio-pay-method' ) as $key ) {
			self::$posted[ $key ] = isset( $posted_data[ $key ] ) && is_scalar( $posted_data[ $key ] ) ? sanitize_text_field( (string) $posted_data[ $key ] ) : null;
			unset( $posted_data[ $key ] );
		}
		// Left in place: another plugin's reCAPTCHA may read it too.
		self::$posted['captcha'] = isset( $posted_data['g-recaptcha-response'] ) && is_scalar( $posted_data['g-recaptcha-response'] ) ? sanitize_text_field( (string) $posted_data['g-recaptcha-response'] ) : '';
		return $posted_data;
	}

	/**
	 * Honeypot, time trap and reCAPTCHA for Contact Form 7 submissions.
	 *
	 * @param bool             $spam       Spam so far.
	 * @param WPCF7_Submission $submission Submission.
	 * @return bool
	 */
	public static function spam( $spam, $submission ) {
		if ( $spam || ! $submission ) {
			return $spam;
		}
		$cf = $submission->get_contact_form();
		if ( ! $cf ) {
			return $spam;
		}
		$s = self::settings( $cf );

		if ( $s['spam'] ) {
			if ( ! empty( self::$posted[ self::HONEYPOT ] ) ) {
				return self::block( $submission, __( 'The hidden honeypot field was filled in.', 'plugova-form-studio' ) );
			}
			// The time trap needs a token we signed. A missing or unverifiable one (a page cached
			// before this was switched on, or before the site's salts changed) is not held against
			// the visitor: Contact Form 7 forms cannot fetch a fresh token like Form Studio forms do.
			$token  = isset( self::$posted[ self::TOKEN ] ) ? (string) self::$posted[ self::TOKEN ] : '';
			$issued = '' !== $token ? FStudio_Submission::read_token( self::token_key( $cf ), $token ) : 0;
			if ( $issued && $s['min_time'] && time() - $issued < $s['min_time'] ) {
				return self::block( $submission, __( 'The form was sent faster than a person can fill it in.', 'plugova-form-studio' ) );
			}
		}

		if ( self::recaptcha_on( $cf ) && ! FStudio_Submission::verify_captcha( 'recaptcha_v2', isset( self::$posted['captcha'] ) ? self::$posted['captcha'] : '' ) ) {
			return self::block( $submission, __( 'The reCAPTCHA check failed.', 'plugova-form-studio' ) );
		}
		return false;
	}

	private static function block( $submission, $reason ) {
		if ( method_exists( $submission, 'add_spam_log' ) ) {
			$submission->add_spam_log(
				array(
					'agent'  => 'formstudio',
					'reason' => $reason,
				)
			);
		}
		return true;
	}

	/**
	 * Saves a sent (or failed-to-mail) submission as a Form Studio entry.
	 *
	 * @param WPCF7_ContactForm $cf     Contact form.
	 * @param array             $result Submission result.
	 */
	public static function save_entry( $cf, $result ) {
		if ( ! $cf || empty( $result['status'] ) || ! in_array( $result['status'], array( 'mail_sent', 'mail_failed' ), true ) ) {
			return;
		}
		self::$pay_url   = '';
		self::$pay_error = '';
		$s               = self::settings( $cf );
		$methods         = self::pay_methods( $s );
		if ( $cf->in_demo_mode() || ( ! $s['save'] && ! $methods ) ) {
			return;
		}
		$submission = WPCF7_Submission::get_instance();
		// A payment needs its entry, so do_not_store only applies to forms without one.
		if ( ! $submission || ( $submission->get_meta( 'do_not_store' ) && ! $methods ) ) {
			return;
		}

		$form   = self::form_for( $cf, true );
		$posted = (array) $submission->get_posted_data();
		$files  = method_exists( $submission, 'uploaded_files' ) ? (array) $submission->uploaded_files() : array();
		$values = array();
		foreach ( $form['fields'] as $f ) {
			if ( empty( $f['cf7_live'] ) || ! empty( $f['cf7_do_not_store'] ) ) {
				continue;
			}
			$name = $f['cf7_name'];
			if ( 'file' === $f['cf7_type'] ) {
				$names = array();
				foreach ( isset( $files[ $name ] ) ? (array) $files[ $name ] : array() as $path ) {
					$names[] = sanitize_file_name( wp_basename( (string) $path ) );
				}
				$values[ $f['id'] ] = implode( ', ', array_filter( $names ) );
				continue;
			}
			if ( array_key_exists( $name, self::$chosen ) ) {
				$values[ $f['id'] ] = self::clean_value( self::$chosen[ $name ], $f['type'] );
			} elseif ( array_key_exists( $name, $posted ) ) {
				$values[ $f['id'] ] = self::clean_value( $posted[ $name ], $f['type'] );
			}
		}

		$data = array(
			'user_id'    => (int) $submission->get_meta( 'current_user_id' ),
			'ip_address' => (string) filter_var( (string) $submission->get_meta( 'remote_ip' ), FILTER_VALIDATE_IP ),
			'user_agent' => substr( sanitize_text_field( (string) $submission->get_meta( 'user_agent' ) ), 0, 255 ),
			'source_url' => esc_url_raw( (string) $submission->get_meta( 'url' ) ),
		);
		$entry_id = FStudio_Entry_Store::create( $form, $values, $data );
		if ( $entry_id && $methods ) {
			self::start_payment( $entry_id, $cf, $s, $methods, $posted, $submission );
		}

		/**
		 * A Contact Form 7 submission was saved as a Form Studio entry.
		 *
		 * @param int               $entry_id   Entry ID.
		 * @param WPCF7_ContactForm $cf         Contact form.
		 * @param WPCF7_Submission  $submission Submission.
		 */
		do_action( 'formstudio_cf7_entry_saved', $entry_id, $cf, $submission );
	}

	/**
	 * Amount to charge: the fixed amount plus the number in the chosen field
	 * (Contact Form 7's piped value, so "Gold|49" charges 49).
	 *
	 * @param array                  $s      Form settings.
	 * @param array                  $posted Posted data.
	 * @param WPCF7_ContactForm|null $cf     The form, to check the answer against the field's own choices.
	 * @return float
	 */
	public static function amount( array $s, array $posted, $cf = null ) {
		$amount = (float) $s['pay_amount'];
		if ( '' !== $s['pay_field'] && isset( $posted[ $s['pay_field'] ] ) ) {
			$choices = self::price_choices( $cf, $s['pay_field'] );
			if ( false !== $choices ) {
				foreach ( array_filter( (array) $posted[ $s['pay_field'] ], 'is_scalar' ) as $v ) {
					// A changed or typed-in answer is not one of the choices, so it adds nothing.
					if ( null === $choices || in_array( (string) $v, $choices, true ) ) {
						$amount += FStudio_Field::parse_price( $v );
					}
				}
			}
		}
		return round( $amount, 2 );
	}

	/**
	 * What a field may add to the price.
	 *
	 * Visitors can send any value, and not every Contact Form 7 version refuses values that are not
	 * in the list, so a choice field only counts its own choices. A number field counts what was typed:
	 * Contact Form 7 checks its min: and max:. Other fields (text, hidden…) never set the price.
	 *
	 * @param WPCF7_ContactForm|null $cf   Contact form.
	 * @param string                 $name Field name.
	 * @return string[]|null|false The allowed values, null for any number, or false when the field cannot set the price.
	 */
	public static function price_choices( $cf, $name ) {
		if ( ! $cf || ! is_object( $cf ) || ! method_exists( $cf, 'scan_form_tags' ) ) {
			return false;
		}
		$tags = (array) $cf->scan_form_tags( array( 'name' => (string) $name ) );
		$tag  = $tags ? reset( $tags ) : null;
		if ( ! $tag || ! in_array( (string) $tag->basetype, self::PRICE_TYPES, true ) ) {
			return false;
		}
		if ( in_array( (string) $tag->basetype, array( 'number', 'range' ), true ) ) {
			return null;
		}
		$choices = ( isset( $tag->pipes ) && $tag->pipes instanceof WPCF7_Pipes ) ? $tag->pipes->collect_afters() : (array) $tag->values;
		return array_map( 'strval', $choices );
	}

	private static function start_payment( $entry_id, $cf, array $s, array $methods, array $posted, $submission ) {
		$amount = self::amount( $s, $posted, $cf );
		if ( $amount <= 0 ) {
			return; // Nothing to pay (e.g. a free option was chosen): the entry stays a plain entry.
		}
		$chosen = isset( self::$posted['fstudio-pay-method'] ) ? (string) self::$posted['fstudio-pay-method'] : '';
		$method = isset( $methods[ $chosen ] ) ? $chosen : (string) key( $methods );
		$email  = '';
		foreach ( (array) $cf->scan_form_tags( array( 'basetype' => 'email' ) ) as $tag ) {
			if ( isset( $posted[ $tag->name ] ) && is_scalar( $posted[ $tag->name ] ) && is_email( (string) $posted[ $tag->name ] ) ) {
				$email = (string) $posted[ $tag->name ];
				break;
			}
		}
		$item = '' !== $s['pay_item'] && function_exists( 'wpcf7_mail_replace_tags' ) ? wpcf7_mail_replace_tags( $s['pay_item'] ) : $s['pay_item'];
		$item = trim( wp_strip_all_tags( (string) $item ) );
		$url  = FStudio_Payments::start(
			$entry_id,
			$method,
			array(
				'amount'     => $amount,
				'currency'   => '' !== $s['pay_currency'] ? $s['pay_currency'] : FStudio_Settings::get( 'currency' ),
				'item'       => '' !== $item ? $item : $cf->title(),
				'email'      => $email,
				'return_url' => $s['pay_return'],
				'back_url'   => (string) $submission->get_meta( 'url' ),
				'notify'     => $s['pay_notify'],
			)
		);
		if ( is_wp_error( $url ) ) {
			self::$pay_error = $url->get_error_message();
		} else {
			self::$pay_url = $url;
		}
	}

	/**
	 * Sends the payment page address back to the browser (assets/js/cf7.js goes there).
	 *
	 * @param array $response Contact Form 7's response.
	 * @param array $result   Submission result.
	 * @return array
	 */
	public static function feedback( $response, $result ) {
		if ( '' !== self::$pay_url ) {
			$response['fstudio_pay_url'] = self::$pay_url;
			$response['message']         = __( 'Thank you! Taking you to the secure payment page…', 'plugova-form-studio' );
		} elseif ( '' !== self::$pay_error ) {
			// The provider's own words (which can mention the site's keys) are only in the entry's notes.
			$response['message'] = trim( ( isset( $response['message'] ) ? (string) $response['message'] : '' ) . ' ' . __( 'The payment could not be started. Please contact us to pay.', 'plugova-form-studio' ) );
		}
		return $response;
	}

	/**
	 * @param mixed  $raw  Posted value.
	 * @param string $type Form Studio field type it is stored as.
	 * @return string|array
	 */
	private static function clean_value( $raw, $type ) {
		$list = array_values( array_filter( array_map( 'strval', array_filter( (array) $raw, 'is_scalar' ) ), 'strlen' ) );
		switch ( $type ) {
			case 'checkbox':
				return array_map( 'sanitize_text_field', $list );
			case 'consent':
				return $list ? '1' : '';
			case 'textarea':
				return sanitize_textarea_field( implode( "\n", $list ) );
			default:
				return sanitize_text_field( implode( ', ', $list ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Form definition for the Entries screens
	 * ------------------------------------------------------------------ */

	/**
	 * `formstudio_entries_form`: the definition of a Contact Form 7 form.
	 *
	 * @param array|null $form Form found so far.
	 * @param int        $id   Post ID.
	 * @return array|null
	 */
	public static function entries_form( $form, $id ) {
		if ( $form || ! $id || WPCF7_ContactForm::post_type !== get_post_type( $id ) ) {
			return $form;
		}
		$cf = WPCF7_ContactForm::get_instance( $id );
		return $cf ? self::form_for( $cf, false ) : $form;
	}

	/**
	 * Form Studio form array for a contact form: fields of its current template plus
	 * fields that were removed but still have saved answers.
	 *
	 * @param WPCF7_ContactForm $cf     Contact form.
	 * @param bool              $update Give new fields an ID and store the map.
	 * @return array
	 */
	public static function form_for( $cf, $update ) {
		$id   = (int) $cf->id();
		$map  = get_post_meta( $id, self::FIELDS_META, true );
		$map  = is_array( $map ) ? $map : array();
		$map  = array(
			'next'   => isset( $map['next'] ) ? max( 1, (int) $map['next'] ) : 1,
			'fields' => isset( $map['fields'] ) && is_array( $map['fields'] ) ? $map['fields'] : array(),
		);
		$live = self::tags( $cf );

		$changed = false;
		foreach ( $live as $name => $info ) {
			if ( ! isset( $map['fields'][ $name ]['id'] ) ) {
				if ( ! $update ) {
					continue; // No answers can exist yet; it gets an ID on the first save.
				}
				$map['fields'][ $name ] = array( 'id' => $map['next']++ );
				$changed                = true;
			}
			$stored = array(
				'id'    => (int) $map['fields'][ $name ]['id'],
				'type'  => $info['type'],
				'label' => $info['label'],
			);
			if ( $stored !== $map['fields'][ $name ] ) {
				$map['fields'][ $name ] = $stored;
				$changed                = true;
			}
		}
		if ( $update && $changed ) {
			update_post_meta( $id, self::FIELDS_META, $map );
		}

		$registry = formstudio()->fields;
		$fields   = array();
		$ordered  = array_merge( array_intersect_key( $live, $map['fields'] ), array_diff_key( $map['fields'], $live ) );
		foreach ( array_keys( $ordered ) as $name ) {
			$saved = $map['fields'][ $name ];
			$info  = isset( $live[ $name ] ) ? $live[ $name ] : null;
			$type  = $info ? $info['type'] : ( isset( $saved['type'] ) ? $saved['type'] : 'text' );
			$obj   = $registry->get( $type );
			if ( ! $obj ) {
				$type = 'text';
				$obj  = $registry->get( 'text' );
			}
			$fields[] = array_merge(
				$obj->defaults(),
				array(
					'id'               => (int) $saved['id'],
					'type'             => $type,
					'label'            => $info ? $info['label'] : ( isset( $saved['label'] ) ? (string) $saved['label'] : (string) $name ),
					'choices'          => array(),
					'cf7_name'         => (string) $name,
					'cf7_type'         => $info ? $info['cf7_type'] : '',
					'cf7_live'         => (bool) $info,
					'cf7_do_not_store' => $info ? $info['do_not_store'] : false,
				)
			);
		}

		$post = get_post( $id );
		return array(
			'id'       => $id,
			'title'    => $cf->title(),
			'created'  => $post ? $post->post_date : '',
			'fields'   => $fields,
			'settings' => FStudio_Form_Store::default_settings(),
			'next_id'  => $map['next'],
			'external' => 'cf7',
			'edit_url' => admin_url( 'admin.php?page=wpcf7&post=' . $id . '&action=edit' ),
		);
	}

	/**
	 * The answer-holding form-tags of a contact form, in template order.
	 *
	 * @param WPCF7_ContactForm $cf Contact form.
	 * @return array<string,array> name => type (Form Studio storage type), cf7_type, label, do_not_store.
	 */
	public static function tags( $cf ) {
		$template = (string) $cf->prop( 'form' );
		$out      = array();
		foreach ( (array) $cf->scan_form_tags() as $tag ) {
			$name = (string) $tag->name;
			$base = (string) $tag->basetype;
			if ( '' === $name || in_array( $base, self::SKIP_TYPES, true ) || isset( $out[ $name ] ) ) {
				continue;
			}
			$out[ $name ] = array(
				'type'         => self::storage_type( $tag ),
				'cf7_type'     => $base,
				'label'        => self::label( $template, $tag ),
				'do_not_store' => (bool) $cf->scan_form_tags(
					array(
						'name'    => $name,
						'feature' => 'do-not-store',
					)
				),
			);
		}
		return $out;
	}

	/**
	 * Form Studio field type an answer is stored and shown as.
	 *
	 * @param WPCF7_FormTag $tag Form-tag.
	 * @return string
	 */
	private static function storage_type( $tag ) {
		switch ( $tag->basetype ) {
			case 'email':
				return 'email';
			case 'tel':
				return 'phone';
			case 'number':
			case 'range':
				return 'number';
			case 'textarea':
				return 'textarea';
			case 'acceptance':
				return 'consent';
			case 'hidden':
				return 'hidden';
			case 'checkbox':
				return $tag->has_option( 'exclusive' ) ? 'radio' : 'checkbox';
			case 'select':
				return $tag->has_option( 'multiple' ) ? 'checkbox' : 'radio';
			case 'radio':
				return 'radio';
			default:
				return 'text';
		}
	}

	/**
	 * A field's label: the text written right before its form-tag in the template
	 * (e.g. "Your name" in `<label> Your name [text* your-name] </label>`), else its
	 * placeholder, else its name made readable.
	 *
	 * @param string        $template Form template.
	 * @param WPCF7_FormTag $tag      Form-tag.
	 * @return string
	 */
	public static function label( $template, $tag ) {
		$label = '';
		if ( preg_match( '/\[' . preg_quote( (string) $tag->type, '/' ) . '\s+' . preg_quote( (string) $tag->name, '/' ) . '(?=[\s\]])/', $template, $m, PREG_OFFSET_CAPTURE ) ) {
			$before = substr( $template, 0, $m[0][1] );
			$end    = strrpos( $before, ']' );
			$chunk  = false === $end ? $before : substr( $before, $end + 1 );
			$chunk  = preg_replace( '#<\s*/?\s*(p|div|br|li|ul|ol|tr|td|th|table|h[1-6]|fieldset|legend|section)\b[^>]*>#i', "\n", $chunk );
			$lines  = array_filter( array_map( 'trim', explode( "\n", wp_strip_all_tags( $chunk, false ) ) ), 'strlen' );
			$label  = $lines ? trim( (string) end( $lines ), " \t:*" ) : '';
		}
		if ( '' === $label && $tag->has_option( 'placeholder' ) && ! empty( $tag->values[0] ) ) {
			$label = (string) $tag->values[0];
		}
		if ( '' === $label ) {
			$label = ucfirst( trim( str_replace( array( '-', '_' ), ' ', (string) $tag->name ) ) );
		}
		return sanitize_text_field( function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 100 ) : substr( $label, 0, 100 ) );
	}

	/**
	 * Contact forms that have Form Studio saving on or already have entries.
	 *
	 * @return array<int,string> ID => title.
	 */
	public static function forms_with_entries() {
		if ( ! self::active() ) {
			return array();
		}
		$counts = FStudio_Entry_Store::counts_by_form();
		$out    = array();
		foreach ( WPCF7_ContactForm::find( array( 'orderby' => 'title', 'order' => 'ASC' ) ) as $cf ) {
			if ( ! empty( $counts[ $cf->id() ] ) || self::settings( $cf )['save'] ) {
				$out[ (int) $cf->id() ] = $cf->title();
			}
		}
		return $out;
	}
}
