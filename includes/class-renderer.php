<?php
/**
 * Front-end output: [formstudio id="…"] shortcode, the block, previews and
 * the form markup itself.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Renderer {

	/** @var array<int,int> How many times each form was rendered on this page (unique IDs). */
	private $instances = array();

	public function hooks() {
		add_shortcode( 'formstudio', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		// Before the query runs: sites that redirect their home page (to a language, a city or a
		// "coming soon" page) would otherwise drop ?fstudio_preview and show that page instead.
		add_action( 'wp_loaded', array( $this, 'maybe_preview' ), 20 );
	}

	public function register_assets() {
		wp_register_style( 'fstudio-front', FSTUDIO_URL . 'assets/css/frontend.css', array(), FSTUDIO_VERSION );
		wp_register_script( 'fstudio-front', FSTUDIO_URL . 'assets/js/frontend.js', array(), FSTUDIO_VERSION, true );
		FStudio_Countries::register_assets(); // Phone picker and country list; fields enqueue them when used.
		wp_localize_script(
			'fstudio-front',
			'fstudioFront',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'currency' => FStudio_Settings::get( 'currency' ),
				'locale'   => str_replace( '_', '-', determine_locale() ),
				'i18n'     => array(
					'required'   => __( 'This field is required.', 'plugova-form-studio' ),
					'email'      => __( 'Please enter a valid email address.', 'plugova-form-studio' ),
					'emailMatch' => __( 'The two email addresses do not match.', 'plugova-form-studio' ),
					'number'     => __( 'Please enter a number.', 'plugova-form-studio' ),
					'min'        => __( 'Please enter {0} or more.', 'plugova-form-studio' ),
					'max'        => __( 'Please enter {0} or less.', 'plugova-form-studio' ),
					'maxChoices' => __( 'Please pick no more than {0}.', 'plugova-form-studio' ),
					'fixErrors'  => __( 'Please correct the highlighted fields.', 'plugova-form-studio' ),
					'network'    => __( 'Something went wrong. Please check your connection and try again.', 'plugova-form-studio' ),
				),
			)
		);

		// Load the stylesheet in <head> when we can tell the page has a form.
		if ( is_singular() && FStudio_Settings::get( 'load_css' ) ) {
			$post = get_post();
			if ( $post && ( has_shortcode( $post->post_content, 'formstudio' ) || has_block( 'formstudio/form', $post ) ) ) {
				wp_enqueue_style( 'fstudio-front' );
			}
		}
	}

	public function register_block() {
		wp_register_script(
			'fstudio-block',
			FSTUDIO_URL . 'assets/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
			FSTUDIO_VERSION,
			true
		);
		wp_set_script_translations( 'fstudio-block', 'plugova-form-studio' );
		register_block_type(
			'formstudio/form',
			array(
				'api_version'     => 3,
				'title'           => __( 'Form Studio form', 'plugova-form-studio' ),
				'category'        => 'widgets',
				'icon'            => 'feedback',
				'editor_script'   => 'fstudio-block',
				'attributes'      => array(
					'formId'    => array(
						'type'    => 'number',
						'default' => 0,
					),
					'showTitle' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'render_callback' => function ( $attrs ) {
					if ( empty( $attrs['formId'] ) ) {
						return '';
					}
					return $this->render( $attrs['formId'], array( 'title' => ! empty( $attrs['showTitle'] ) ) );
				},
			)
		);

		add_action(
			'enqueue_block_editor_assets',
			static function () {
				$forms = array();
				foreach ( FStudio_Form_Store::all() as $p ) {
					$forms[] = array(
						'id'    => $p->ID,
						'title' => $p->post_title,
					);
				}
				wp_add_inline_script( 'fstudio-block', 'window.fstudioBlockForms = ' . wp_json_encode( $forms ) . ';', 'before' );
			}
		);
	}

	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'          => 0,
				'title'       => 'false',
				'description' => 'false',
			),
			$atts,
			'formstudio'
		);
		return $this->render(
			absint( $atts['id'] ),
			array(
				'title'       => filter_var( $atts['title'], FILTER_VALIDATE_BOOLEAN ),
				'description' => filter_var( $atts['description'], FILTER_VALIDATE_BOOLEAN ),
			)
		);
	}

	/**
	 * Admin-only preview at /?fstudio_preview=ID.
	 */
	public function maybe_preview() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, capability checked.
		$id = isset( $_GET['fstudio_preview'] ) ? absint( $_GET['fstudio_preview'] ) : 0;
		// Only for pages of the site (not wp-login.php, wp-cron.php or xmlrpc.php).
		if ( ! $id || is_admin() || ( isset( $GLOBALS['pagenow'] ) && 'index.php' !== $GLOBALS['pagenow'] ) || ! current_user_can( FStudio_Plugin::capability() ) ) {
			return;
		}
		// The builder's Test tab: the form with its unsaved changes; submissions are only checked.
		$test = FStudio_Test_Mode::activate_from_query( $id );
		$form = FStudio_Form_Store::get( $id );
		if ( ! $form ) {
			return; // WordPress carries on, and handles a posted form on 'wp' as usual.
		}
		// A form without AJAX posts back to this page; 'wp', where that is normally handled, does not run here.
		formstudio()->submission->maybe_handle_post();
		nocache_headers(); // The page holds this admin's nonces.
		wp_enqueue_style( 'fstudio-front' );
		if ( $test ) {
			wp_enqueue_script( 'fstudio-test-frame', FSTUDIO_URL . 'assets/js/test-frame.js', array( 'fstudio-front' ), FSTUDIO_VERSION, true );
			$admin = wp_parse_url( admin_url() );
			wp_localize_script(
				'fstudio-test-frame',
				'fstudioTest',
				array( 'origin' => $admin['scheme'] . '://' . $admin['host'] . ( isset( $admin['port'] ) ? ':' . $admin['port'] : '' ) )
			);
		}
		show_admin_bar( false );
		remove_action( 'wp_head', '_wp_render_title_tag', 1 ); // This page prints its own title.
		$html = $this->render( $id, array( 'title' => true, 'description' => true ) );
		?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: form title */ __( 'Preview: %s', 'plugova-form-studio' ), $form['title'] ) ); ?></title>
		<?php wp_head(); ?>
</head>
<body <?php body_class( $test ? array( 'fstudio-preview', 'fstudio-test' ) : 'fstudio-preview' ); ?>>
<?php if ( ! $test ) : ?>
<div class="fstudio-preview-bar"><?php esc_html_e( 'Form preview — only you can see this page.', 'plugova-form-studio' ); ?></div>
<?php endif; ?>
<main class="fstudio-preview-main"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts. ?></main>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Build the form HTML.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $args    title, description (bool).
	 * @return string
	 */
	public function render( $form_id, array $args = array() ) {
		$form = FStudio_Form_Store::get( $form_id );
		if ( ! $form ) {
			return current_user_can( FStudio_Plugin::capability() ) ? '<p class="fs-admin-notice">' . esc_html__( 'Form Studio: this form does not exist or was deleted.', 'plugova-form-studio' ) . '</p>' : '';
		}
		$form = apply_filters( 'formstudio_form_before_render', $form );
		$s    = $form['settings'];
		$args = wp_parse_args(
			$args,
			array(
				'title'       => false,
				'description' => false,
			)
		);

		$this->enqueue( $form );

		$wrap_open  = '<div class="fs-container' . ( $s['css_class'] ? ' ' . esc_attr( $s['css_class'] ) : '' ) . '" id="fs-container-' . $form['id'] . '">';
		$wrap_close = '</div>';

		if ( $s['require_login'] && ! is_user_logged_in() ) {
			return $wrap_open . '<div class="fs-notice">' . wp_kses_post( wpautop( $s['login_message'] ) ) . '</div>' . $wrap_close;
		}
		if ( $s['limit_entries'] && FStudio_Entry_Store::count_for_form( $form['id'] ) >= $s['limit_entries'] ) {
			return $wrap_open . '<div class="fs-notice">' . wp_kses_post( wpautop( $s['limit_message'] ) ) . '</div>' . $wrap_close;
		}

		$state = formstudio()->submission->result_for( $form['id'] );
		if ( $state && ! empty( $state['success'] ) ) {
			return $wrap_open . '<div class="fs-confirmation" role="status">' . $state['confirmation_html'] . '</div>' . $wrap_close;
		}

		$this->instances[ $form['id'] ] = isset( $this->instances[ $form['id'] ] ) ? $this->instances[ $form['id'] ] + 1 : 1;
		$uid      = $form['id'] . ( $this->instances[ $form['id'] ] > 1 ? '_' . $this->instances[ $form['id'] ] : '' );
		$values   = $state ? $state['values'] : null;
		$errors   = $state ? $state['errors'] : array();
		$registry = formstudio()->fields;
		$visible  = FStudio_Submission::visibility( $form, null !== $values ? $values : $this->initial_values( $form ) );

		/**
		 * Split the fields into pages (steps). Each page: title, fields,
		 * next_text ('' on the last page) and prev_text ('' on the first).
		 *
		 * @param array $pages One page with every field.
		 * @param array $form  Form.
		 */
		$pages = apply_filters(
			'formstudio_form_pages',
			array(
				array(
					'title'     => '',
					'fields'    => $form['fields'],
					'next_text' => '',
					'prev_text' => '',
				),
			),
			$form
		);

		$config = apply_filters(
			'formstudio_js_config',
			array(
				'uid'     => $uid,
				'ajax'    => (bool) $s['ajax'],
				'pages'   => count( $pages ),
				'captcha' => array(
					'type'    => $s['captcha'],
					'siteKey' => 'recaptcha_v3' === $s['captcha'] ? FStudio_Settings::get( 'recaptcha_site_key' ) : '',
				),
			),
			$form
		);

		$html  = $wrap_open;
		$html .= '<form class="fs-form" id="fs-form-' . esc_attr( $uid ) . '" method="post" enctype="multipart/form-data" novalidate data-form-id="' . (int) $form['id'] . '" data-config="' . esc_attr( wp_json_encode( $config ) ) . '">';

		if ( $args['title'] ) {
			$html .= '<h2 class="fs-title">' . esc_html( $form['title'] ) . '</h2>';
		}
		if ( $args['description'] && '' !== $s['description'] ) {
			$html .= '<div class="fs-form-description">' . wp_kses_post( wpautop( $s['description'] ) ) . '</div>';
		}

		$form_error = $state && ! empty( $state['form_error'] ) ? $state['form_error'] : ( $errors ? __( 'Please correct the highlighted fields.', 'plugova-form-studio' ) : '' );
		$html      .= '<div class="fs-form-error" role="alert"' . ( $form_error ? '' : ' hidden' ) . '>' . esc_html( $form_error ) . '</div>';

		$html .= apply_filters( 'formstudio_pages_header', '', $pages, $form );

		$last = count( $pages ) - 1;
		foreach ( array_values( $pages ) as $i => $page ) {
			$html .= '<div class="fs-page' . ( 0 === $i ? ' fs-page-active' : '' ) . '" data-page="' . ( $i + 1 ) . '">';
			$html .= '<div class="fs-fields">';
			foreach ( $page['fields'] as $f ) {
				$obj = $registry->get( $f['type'] );
				if ( $obj ) {
					$html .= $this->render_field( $form, $obj, $f, $uid, $values, $errors, ! empty( $visible[ $f['id'] ] ) );
				}
			}
			$html .= '</div><div class="fs-nav">';
			if ( $i > 0 && '' !== $page['prev_text'] ) {
				$html .= '<button type="button" class="fs-btn fs-btn-secondary fs-prev">' . esc_html( $page['prev_text'] ) . '</button>';
			}
			if ( $i < $last ) {
				$html .= '<button type="button" class="fs-btn fs-next">' . esc_html( $page['next_text'] ? $page['next_text'] : __( 'Next', 'plugova-form-studio' ) ) . '</button>';
			} else {
				$html .= $this->captcha( $form );
				$html .= '<button type="submit" class="fs-btn fs-submit" data-processing="' . esc_attr( $s['processing_text'] ) . '">' . esc_html( $s['submit_text'] ) . '</button>';
			}
			$html .= '</div></div>';
		}

		$html .= $this->hidden_inputs( $form );
		$html .= '</form>' . $wrap_close;

		return $html;
	}

	/**
	 * @param array         $form    Form.
	 * @param FStudio_Field $obj     Type.
	 * @param array         $f       Field config.
	 * @param string        $uid     Form instance ID.
	 * @param array|null    $values  Posted values after a failed submit.
	 * @param array         $errors  field_id => message.
	 * @param bool          $visible Initial visibility.
	 * @return string
	 */
	private function render_field( array $form, FStudio_Field $obj, array $f, $uid, $values, array $errors, $visible ) {
		$input_id = 'fs-' . $uid . '-' . $f['id'];
		$error    = isset( $errors[ $f['id'] ] ) ? $errors[ $f['id'] ] : '';
		$classes  = array( 'fs-field', 'fs-field-' . $f['type'] );
		if ( ! empty( $f['required'] ) && $obj->has_input ) {
			$classes[] = 'fs-required';
		}
		if ( $error ) {
			$classes[] = 'fs-has-error';
		}
		if ( 'hidden' === $f['type'] ) {
			$classes[] = 'fs-hidden-field';
		}
		if ( ! empty( $f['css_class'] ) ) {
			$classes[] = $f['css_class'];
		}

		/**
		 * Attributes of the field wrapper <div>.
		 */
		$attrs = apply_filters(
			'formstudio_field_attributes',
			array(
				'class'         => implode( ' ', $classes ),
				'id'            => $input_id . '-wrap',
				'data-field-id' => $f['id'],
				'data-type'     => $f['type'],
				'hidden'        => ! $visible,
			),
			$f,
			$form
		);

		$html = '<div' . FStudio_Field::attr_string( $attrs ) . '>';

		if ( 'section' === $f['type'] ) {
			$html .= '<h3 class="fs-section-title">' . esc_html( $f['label'] ) . '</h3>';
			if ( '' !== $f['description'] ) {
				$html .= '<div class="fs-description">' . wp_kses_post( $f['description'] ) . '</div>';
			}
			return $html . '</div>';
		}

		if ( $obj->shows_label() && '' !== $f['label'] ) {
			$for   = $obj->label_for( $f, $input_id );
			$tag   = $for ? 'label' : 'span';
			$label = esc_html( $f['label'] );
			if ( ! empty( $f['required'] ) ) {
				$label .= ' <span class="fs-req" aria-hidden="true">*</span>';
			}
			$html .= '<' . $tag . ' class="fs-label' . ( ! empty( $f['hide_label'] ) ? ' screen-reader-text' : '' ) . '" id="' . esc_attr( $input_id ) . '-label"' . ( $for ? ' for="' . esc_attr( $for ) . '"' : '' ) . '>' . $label . '</' . $tag . '>';
		}

		$html .= $obj->render_input(
			$f,
			array(
				'form'     => $form,
				'value'    => null !== $values && array_key_exists( $f['id'], $values ) ? $values[ $f['id'] ] : null,
				'input_id' => $input_id,
				'name'     => 'fstudio[fields][' . $f['id'] . ']',
			)
		);

		if ( '' !== $f['description'] && 'html' !== $f['type'] ) {
			$html .= '<div class="fs-description" id="' . esc_attr( $input_id ) . '-desc">' . wp_kses_post( $f['description'] ) . '</div>';
		}
		if ( $obj->has_input ) {
			$html .= '<div class="fs-error" role="alert"' . ( $error ? '' : ' hidden' ) . '>' . esc_html( $error ) . '</div>';
		}

		return $html . '</div>';
	}

	private function hidden_inputs( array $form ) {
		$s    = $form['settings'];
		$html = '<input type="hidden" name="fstudio[form_id]" value="' . (int) $form['id'] . '">';
		$html .= '<input type="hidden" name="fstudio[token]" value="' . esc_attr( FStudio_Submission::make_token( $form['id'] ) ) . '">';
		$html .= '<input type="hidden" name="fstudio[page_url]" value="' . esc_attr( fstudio_current_url() ) . '">';
		// Verified before anything else on every submission. A cached page may hold an expired one;
		// the form script then gets a fresh one (see FStudio_Submission::ajax()).
		$html .= '<input type="hidden" name="fstudio_nonce" value="' . esc_attr( wp_create_nonce( FStudio_Submission::NONCE ) ) . '">';
		if ( $s['honeypot'] ) {
			$html .= '<div class="fs-hp" aria-hidden="true"><label for="fs-hp-' . (int) $form['id'] . '">' . esc_html__( 'Leave this field empty', 'plugova-form-studio' ) . '</label><input type="text" id="fs-hp-' . (int) $form['id'] . '" name="fstudio[hp]" value="" tabindex="-1" autocomplete="off"></div>';
		}
		if ( 'recaptcha_v3' === $s['captcha'] ) {
			$html .= '<input type="hidden" name="fstudio[captcha]" value="">';
		}
		return apply_filters( 'formstudio_hidden_inputs', $html, $form );
	}

	private function captcha( array $form ) {
		$type = $form['settings']['captcha'];
		if ( 'recaptcha_v2' === $type && FStudio_Settings::get( 'recaptcha_site_key' ) ) {
			return '<div class="fs-captcha"><div class="g-recaptcha" data-sitekey="' . esc_attr( FStudio_Settings::get( 'recaptcha_site_key' ) ) . '"></div></div>';
		}
		return '';
	}

	private function enqueue( array $form ) {
		if ( ! wp_script_is( 'fstudio-front', 'registered' ) ) {
			$this->register_assets();
		}
		if ( FStudio_Settings::get( 'load_css' ) ) {
			wp_enqueue_style( 'fstudio-front' );
		}
		wp_enqueue_script( 'fstudio-front' );

		$s = $form['settings'];
		if ( 'recaptcha_v2' === $s['captcha'] && FStudio_Settings::get( 'recaptcha_site_key' ) ) {
			wp_enqueue_script( 'google-recaptcha', 'https://www.google.com/recaptcha/api.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's reCAPTCHA script (documented service), loaded as Google publishes it.
		}
		if ( 'recaptcha_v3' === $s['captcha'] && FStudio_Settings::get( 'recaptcha_site_key' ) ) {
			wp_enqueue_script( 'google-recaptcha-v3', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( FStudio_Settings::get( 'recaptcha_site_key' ) ), array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's reCAPTCHA script (documented service), loaded as Google publishes it.
		}

		/**
		 * Enqueue extra scripts/styles for a form being rendered.
		 */
		do_action( 'formstudio_enqueue_form', $form );
	}

	/**
	 * Default values, used to decide which fields start visible.
	 *
	 * @param array $form Form.
	 * @return array
	 */
	private function initial_values( array $form ) {
		$out = array();
		foreach ( $form['fields'] as $f ) {
			if ( ! empty( $f['choices'] ) ) {
				$picked = array();
				foreach ( $f['choices'] as $c ) {
					if ( ! empty( $c['default'] ) ) {
						$picked[] = $c['value'];
					}
				}
				$multi           = 'checkbox' === $f['type'] || ( isset( $f['display'] ) && 'checkbox' === $f['display'] );
				$out[ $f['id'] ] = $multi ? $picked : ( $picked ? $picked[0] : '' );
			} elseif ( isset( $f['default'] ) && '' !== $f['default'] ) {
				$out[ $f['id'] ] = FStudio_Smart_Tags::replace_defaults( $f['default'] );
			}
		}
		return $out;
	}
}
