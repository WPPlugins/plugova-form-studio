<?php
/**
 * Form storage.
 *
 * A form is a private `fstudio_form` post. The title is the post title and
 * everything else (fields, settings, notifications, confirmations) is one
 * JSON document in post_content, so a form is loaded with a single query.
 *
 * Data this plugin does not understand (fields or settings added by an
 * add-on that is currently inactive) is kept, cleaned generically, so
 * switching an add-on off and saving a form never loses anything.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Form_Store {

	/** CAPTCHAs a form can use. */
	const CAPTCHAS = array( 'none', 'recaptcha_v2', 'recaptcha_v3' );

	const POST_TYPE = 'fstudio_form';

	/** @var array<int,array> */
	private static $cache = array();

	public static function register_post_type() {
		// Forms are only for people who can use Form Studio. With the usual post rights, Authors and
		// Editors could create or change forms through XML-RPC, where nothing checks the form data.
		$cap = FStudio_Plugin::capability();
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Forms', 'plugova-form-studio' ),
					'singular_name' => __( 'Form', 'plugova-form-studio' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'rewrite'         => false,
				'query_var'       => false,
				'can_export'      => true,
				'supports'        => array( 'title', 'author', 'revisions' ),
				'capabilities'    => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'create_posts' ), $cap ),
				'map_meta_cap'    => false,
			)
		);
	}

	/**
	 * Load a form, normalised so every setting key exists.
	 *
	 * @param int $id Form ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$id = absint( $id );
		if ( isset( self::$cache[ $id ] ) ) {
			return self::$cache[ $id ];
		}
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$data = json_decode( $post->post_content, true );
		$form = self::normalize( is_array( $data ) ? $data : array() );

		$form['id']      = $post->ID;
		$form['title']   = $post->post_title;
		$form['created'] = $post->post_date;

		self::$cache[ $id ] = $form;
		return $form;
	}

	/**
	 * A form as the Entries screens see it: a Form Studio form, or a read-only
	 * definition of another plugin's form whose submissions are saved here
	 * (Contact Form 7). Never use it to render or process a form.
	 *
	 * @param int $id Form ID.
	 * @return array|null
	 */
	public static function get_for_entries( $id ) {
		$form = self::get( $id );
		if ( $form ) {
			return $form;
		}
		/**
		 * Definition of a non-Form Studio form for the Entries screens.
		 *
		 * @param array|null $form Null.
		 * @param int        $id   Post ID.
		 */
		$form = apply_filters( 'formstudio_entries_form', null, absint( $id ) );
		return is_array( $form ) && ! empty( $form['id'] ) && isset( $form['fields'] ) ? $form : null;
	}

	/**
	 * @param array $args Extra get_posts() args.
	 * @return WP_Post[]
	 */
	public static function all( array $args = array() ) {
		return get_posts(
			wp_parse_args(
				$args,
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			)
		);
	}

	/**
	 * Create a form and return its ID.
	 *
	 * @param string $title Title.
	 * @param array  $data  Form data (fields, settings).
	 * @return int|WP_Error
	 */
	public static function create( $title, array $data = array(), $sanitized = false ) {
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( $title ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		self::save( $id, $title, $data, $sanitized );
		return $id;
	}

	/**
	 * Sanitise and store a form.
	 *
	 * @param int    $id        Form ID.
	 * @param string $title     Title.
	 * @param array  $data      Form data.
	 * @param bool   $sanitized True when $data already went through sanitize().
	 * @return array|WP_Error|null The stored (clean) form, or why it was not saved.
	 */
	public static function save( $id, $title, array $data, $sanitized = false ) {
		$clean = $sanitized ? $data : self::sanitize( $data );

		// kses would mangle the HTML inside our JSON; content is sanitised field by field instead.
		kses_remove_filters();
		$result = wp_update_post(
			array(
				'ID'           => absint( $id ),
				'post_title'   => sanitize_text_field( $title ),
				'post_content' => wp_slash( wp_json_encode( $clean ) ),
			),
			true
		);
		kses_init(); // Restores the filters exactly as WordPress had them for this user.

		unset( self::$cache[ absint( $id ) ] );
		if ( is_wp_error( $result ) ) {
			return $result; // Not saved (a database error, or another plugin refused it): never say "Saved".
		}
		return self::get( $id );
	}

	/**
	 * For the rest of this request, get( $id ) returns this unsaved version of
	 * the form (the builder's Test tab). Nothing is written.
	 *
	 * @param int    $id    Form ID.
	 * @param array  $data  Form data, already cleaned by sanitize().
	 * @param string $title Title ('' keeps the saved one).
	 * @return array|null The form, or null when there is no such form.
	 */
	public static function use_draft( $id, array $data, $title = '' ) {
		$saved = self::get( $id );
		if ( ! $saved ) {
			return null;
		}
		$form            = self::normalize( $data );
		$form['id']      = $saved['id'];
		$form['title']   = '' !== $title ? $title : $saved['title'];
		$form['created'] = $saved['created'];

		self::$cache[ $saved['id'] ] = $form;
		return $form;
	}

	public static function duplicate( $id ) {
		$form = self::get( $id );
		if ( ! $form ) {
			return 0;
		}
		/* translators: %s: form title */
		$new = self::create( sprintf( __( '%s (copy)', 'plugova-form-studio' ), $form['title'] ), $form );
		return is_wp_error( $new ) ? 0 : $new;
	}

	public static function trash( $id ) {
		$post = get_post( $id );
		if ( $post && self::POST_TYPE === $post->post_type ) {
			wp_trash_post( $post->ID );
			unset( self::$cache[ $post->ID ] );
		}
	}

	public static function default_settings() {
		return apply_filters(
			'formstudio_default_form_settings',
			array(
				'description'     => '',
				'submit_text'     => __( 'Submit', 'plugova-form-studio' ),
				'processing_text' => __( 'Sending…', 'plugova-form-studio' ),
				'css_class'       => '',
				'ajax'            => true,
				'store_entries'   => true,
				'store_ip'        => true,
				'limit_entries'   => 0,
				'limit_message'   => __( 'This form is no longer accepting submissions.', 'plugova-form-studio' ),
				'require_login'   => false,
				'login_message'   => __( 'Please log in to fill in this form.', 'plugova-form-studio' ),
				'honeypot'        => true,
				'min_time'        => 3,
				'captcha'         => 'none',
				'notifications'   => array( self::default_notification() ),
				'confirmations'   => array( self::default_confirmation() ),
			)
		);
	}

	public static function default_notification() {
		return array(
			'id'         => 1,
			'name'       => __( 'Admin notification', 'plugova-form-studio' ),
			'enabled'    => true,
			'to'         => '{admin_email}',
			'cc'         => '',
			'bcc'        => '',
			'subject'    => __( 'New entry: {form_title}', 'plugova-form-studio' ),
			'from_name'  => '{site_name}',
			'from_email' => '{admin_email}',
			'reply_to'   => '',
			'message'    => '{all_fields}',
		);
	}

	public static function default_confirmation() {
		return array(
			'id'       => 1,
			'name'     => __( 'Default confirmation', 'plugova-form-studio' ),
			'type'     => 'message',
			'message'  => __( 'Thanks! We have received your submission.', 'plugova-form-studio' ),
			'page_id'  => 0,
			'redirect' => '',
		);
	}

	/**
	 * Fill in missing keys without sanitising (used on load).
	 *
	 * @param array $data Stored data.
	 * @return array
	 */
	public static function normalize( array $data ) {
		$settings = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
		$settings = wp_parse_args( $settings, self::default_settings() );
		// A CAPTCHA that is no longer offered (Turnstile, in early builds) means none.
		if ( ! in_array( $settings['captcha'], self::CAPTCHAS, true ) ) {
			$settings['captcha'] = 'none';
		}

		foreach ( (array) $settings['notifications'] as $i => $n ) {
			$settings['notifications'][ $i ] = wp_parse_args( (array) $n, self::default_notification() );
		}
		foreach ( (array) $settings['confirmations'] as $i => $c ) {
			$settings['confirmations'][ $i ] = wp_parse_args( (array) $c, self::default_confirmation() );
		}

		$fields = array();
		$max    = 0;
		foreach ( isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array() as $field ) {
			if ( ! is_array( $field ) || empty( $field['id'] ) || empty( $field['type'] ) ) {
				continue;
			}
			$obj      = formstudio()->fields->get( $field['type'] );
			$fields[] = $obj ? wp_parse_args( $field, $obj->defaults() ) : $field; // Unknown types are kept as they are.
			$max      = max( $max, (int) $field['id'] );
		}

		return array(
			'fields'   => $fields,
			'settings' => $settings,
			'next_id'  => max( $max + 1, isset( $data['next_id'] ) ? (int) $data['next_id'] : 1 ),
		);
	}

	/**
	 * Sanitise a whole form document coming from the builder or an import.
	 *
	 * @param array $data Raw data.
	 * @return array
	 */
	public static function sanitize( array $data ) {
		$registry = formstudio()->fields;
		$fields   = array();
		$used     = array();

		foreach ( isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array() as $raw ) {
			$raw  = (array) $raw;
			$id   = isset( $raw['id'] ) ? absint( $raw['id'] ) : 0;
			$type = isset( $raw['type'] ) ? sanitize_key( $raw['type'] ) : '';
			if ( ! $id || '' === $type || isset( $used[ $id ] ) ) {
				continue;
			}
			$used[ $id ] = true;
			$obj         = $registry->get( $type );
			if ( $obj ) {
				$clean = $obj->sanitize_config( wp_parse_args( $raw, $obj->defaults() ) );
			} else {
				$clean         = self::sanitize_extra( $raw );
				$clean['id']   = $id;
				$clean['type'] = $type;
			}
			/**
			 * Clean one field config; add-ons sanitise the keys they own.
			 *
			 * @param array $clean Cleaned config.
			 * @param array $raw   Raw config.
			 */
			$fields[] = apply_filters( 'formstudio_sanitize_field', $clean, $raw );
		}

		$raw_settings = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
		$s            = wp_parse_args( $raw_settings, self::default_settings() );

		$settings = array(
			'description'     => self::rich_text( $s['description'] ),
			'submit_text'     => sanitize_text_field( $s['submit_text'] ),
			'processing_text' => sanitize_text_field( $s['processing_text'] ),
			'css_class'       => self::css_classes( $s['css_class'] ),
			'ajax'            => ! empty( $s['ajax'] ),
			'store_entries'   => ! empty( $s['store_entries'] ),
			'store_ip'        => ! empty( $s['store_ip'] ),
			'limit_entries'   => absint( $s['limit_entries'] ),
			'limit_message'   => self::rich_text( $s['limit_message'] ),
			'require_login'   => ! empty( $s['require_login'] ),
			'login_message'   => self::rich_text( $s['login_message'] ),
			'honeypot'        => ! empty( $s['honeypot'] ),
			'min_time'        => min( 60, absint( $s['min_time'] ) ),
			'captcha'         => in_array( $s['captcha'], self::CAPTCHAS, true ) ? $s['captcha'] : 'none',
			'notifications'   => array(),
			'confirmations'   => array(),
		);

		$n_id = 0;
		foreach ( (array) $s['notifications'] as $n ) {
			$raw = (array) $n;
			$n   = wp_parse_args( $raw, self::default_notification() );
			$out = self::sanitize_extra( array_diff_key( $raw, self::default_notification() ) );

			$settings['notifications'][] = array_merge(
				$out,
				array(
					'id'         => ++$n_id,
					'name'       => sanitize_text_field( $n['name'] ),
					'enabled'    => ! empty( $n['enabled'] ),
					'to'         => self::single_line( $n['to'] ),
					'cc'         => self::single_line( $n['cc'] ),
					'bcc'        => self::single_line( $n['bcc'] ),
					'subject'    => self::single_line( $n['subject'] ),
					'from_name'  => self::single_line( $n['from_name'] ),
					'from_email' => self::single_line( $n['from_email'] ),
					'reply_to'   => self::single_line( $n['reply_to'] ),
					'message'    => self::rich_text( $n['message'] ),
				)
			);
		}

		$c_id = 0;
		foreach ( (array) $s['confirmations'] as $c ) {
			$raw = (array) $c;
			$c   = wp_parse_args( $raw, self::default_confirmation() );
			$out = self::sanitize_extra( array_diff_key( $raw, self::default_confirmation() ) );

			$settings['confirmations'][] = array_merge(
				$out,
				array(
					'id'       => ++$c_id,
					'name'     => sanitize_text_field( $c['name'] ),
					'type'     => in_array( $c['type'], array( 'message', 'page', 'redirect' ), true ) ? $c['type'] : 'message',
					'message'  => self::rich_text( $c['message'] ),
					'page_id'  => absint( $c['page_id'] ),
					'redirect' => self::single_line( $c['redirect'] ),
				)
			);
		}
		if ( ! $settings['confirmations'] ) {
			$settings['confirmations'] = array( self::default_confirmation() );
		}

		// Keep settings owned by add-ons (cleaned generically until the add-on refines them).
		foreach ( $raw_settings as $key => $value ) {
			$key = sanitize_key( $key );
			if ( '' !== $key && ! array_key_exists( $key, $settings ) ) {
				$settings[ $key ] = self::sanitize_extra( $value );
			}
		}

		/**
		 * Clean form settings; add-ons sanitise the keys they own.
		 *
		 * @param array $settings Cleaned settings.
		 * @param array $raw      Raw settings.
		 */
		$settings = apply_filters( 'formstudio_sanitize_settings', $settings, $raw_settings );

		$max = 0;
		foreach ( $fields as $f ) {
			$max = max( $max, (int) $f['id'] );
		}

		return array(
			'fields'   => $fields,
			'settings' => $settings,
			'next_id'  => max( $max + 1, isset( $data['next_id'] ) ? absint( $data['next_id'] ) : 1 ),
		);
	}

	/**
	 * Generic, structure-preserving clean-up for data this plugin does not
	 * own: keys become slugs, numbers and booleans stay, text is filtered
	 * like post content.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function sanitize_extra( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_key( $k ) ] = self::sanitize_extra( $v );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		return wp_kses_post( (string) $value ); // Never raw HTML here, whoever saves it.
	}

	/**
	 * HTML allowed in messages; full HTML only for users who may post it anyway.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function rich_text( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		return current_user_can( 'unfiltered_html' ) ? $value : wp_kses_post( $value );
	}

	/**
	 * Strip line breaks so values can never inject e-mail headers.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function single_line( $value ) {
		return is_scalar( $value ) ? trim( preg_replace( '/[\r\n\t]+/', ' ', wp_strip_all_tags( (string) $value ) ) ) : '';
	}

	public static function css_classes( $value ) {
		return is_scalar( $value ) ? implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $value ) ) ) ) : '';
	}
}
