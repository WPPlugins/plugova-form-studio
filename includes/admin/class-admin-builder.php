<?php
/**
 * Drag-and-drop form builder screen (the UI itself is assets/js/builder.js).
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Admin_Builder {

	private static function form_id() {
		return isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which form the builder opens.
	}

	public static function enqueue() {
		$form = FStudio_Form_Store::get( self::form_id() );
		if ( ! $form ) {
			return;
		}

		add_filter(
			'admin_body_class',
			static function ( $classes ) {
				return $classes . ' fs-builder-screen';
			}
		);

		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'fstudio-builder', FSTUDIO_URL . 'assets/css/builder.css', array(), FSTUDIO_VERSION );
		wp_enqueue_script( 'fstudio-builder', FSTUDIO_URL . 'assets/js/builder.js', array( 'jquery', 'jquery-ui-sortable', 'jquery-ui-draggable' ), FSTUDIO_VERSION, true );
		FStudio_Countries::register_assets();
		wp_enqueue_style( 'fstudio-intl-tel-input' ); // Flags in the phone and country previews.
		$countries = array();
		foreach ( FStudio_Countries::all() as $code => $name ) {
			$countries[ $code ] = array( $name, FStudio_Countries::dial( $code ) );
		}

		$types = array();
		foreach ( formstudio()->fields->all() as $type => $obj ) {
			$types[ $type ] = $obj->to_builder();
		}

		$pages = array();
		foreach ( get_pages( array( 'number' => 300, 'sort_column' => 'post_title' ) ) as $p ) {
			$pages[ $p->ID ] = array(
				'id'    => $p->ID,
				'title' => $p->post_title ? $p->post_title : '#' . $p->ID,
			);
		}
		// A page a confirmation already uses is listed even past the first 300, so it shows as chosen.
		foreach ( ( $form && ! empty( $form['settings']['confirmations'] ) ) ? (array) $form['settings']['confirmations'] : array() as $c ) {
			$p = ! empty( $c['page_id'] ) ? get_post( (int) $c['page_id'] ) : null;
			if ( $p && 'page' === $p->post_type && ! isset( $pages[ $p->ID ] ) ) {
				$pages[ $p->ID ] = array(
					'id'    => $p->ID,
					'title' => $p->post_title ? $p->post_title : '#' . $p->ID,
				);
			}
		}
		$pages = array_values( $pages );

		$data = array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'fstudio_builder' ),
			'formId'      => $form['id'],
			'title'       => $form['title'],
			'form'        => array(
				'fields'   => $form['fields'],
				'settings' => $form['settings'],
				'next_id'  => $form['next_id'],
			),
			'types'       => $types,
			'lockedTypes' => formstudio()->fields->pro_teasers(),
			'isPro'       => FStudio_Plugin::is_pro(),
			'upgradeUrl'  => FStudio_Plugin::upgrade_url( 'builder' ),
			'proFeatures' => FStudio_Admin_Upgrade::features(),
			'groups'      => formstudio()->fields->groups(),
			'smartTags'   => FStudio_Smart_Tags::general(),
			'pages'       => $pages,
			'currency'    => FStudio_Settings::get( 'currency' ),
			'countries'   => $countries,
			'siteCountry' => FStudio_Countries::site_default(),
			'previewUrl'  => home_url( '/?fstudio_preview=' . $form['id'] ),
			'exitUrl'     => FStudio_Admin::url( 'formstudio' ),
			'entriesUrl'  => FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $form['id'] ) ),
			'settingsUrl' => FStudio_Admin::url( 'formstudio-settings' ),
			'services'    => array(
				'recaptcha' => '' !== FStudio_Settings::get( 'recaptcha_site_key' ) && '' !== FStudio_Settings::get( 'recaptcha_secret_key' ),
			),
			'i18n'        => array(
				'save'             => __( 'Save', 'plugova-form-studio' ),
				'saving'           => __( 'Saving…', 'plugova-form-studio' ),
				'saved'            => __( 'Saved', 'plugova-form-studio' ),
				'saveFailed'       => __( 'Could not save. Please try again.', 'plugova-form-studio' ),
				'unsaved'          => __( 'You have unsaved changes. Leave anyway?', 'plugova-form-studio' ),
				'emptyCanvas'      => __( 'Drag fields here, or click a field on the left to add it.', 'plugova-form-studio' ),
				'selectField'      => __( 'Click a field in the form to edit its options.', 'plugova-form-studio' ),
				'general'          => __( 'General', 'plugova-form-studio' ),
				'advanced'         => __( 'Advanced', 'plugova-form-studio' ),
				'logic'            => __( 'Conditional logic', 'plugova-form-studio' ),
				'enableLogic'      => __( 'Use conditional logic', 'plugova-form-studio' ),
				'show'             => __( 'Show', 'plugova-form-studio' ),
				'hide'             => __( 'Hide', 'plugova-form-studio' ),
				'thisField'        => __( 'this field if', 'plugova-form-studio' ),
				'thisNotification' => __( 'Send this email only if', 'plugova-form-studio' ),
				'thisConfirmation' => __( 'Use this confirmation if', 'plugova-form-studio' ),
				'all'              => __( 'all', 'plugova-form-studio' ),
				'any'              => __( 'any', 'plugova-form-studio' ),
				'ofTheseMatch'     => __( 'of these match:', 'plugova-form-studio' ),
				'addRule'          => __( 'Add rule', 'plugova-form-studio' ),
				'noLogicFields'    => __( 'Add a field such as a dropdown or multiple choice first, then build rules on it.', 'plugova-form-studio' ),
				'value'            => __( 'Value', 'plugova-form-studio' ),
				'label'            => __( 'Label', 'plugova-form-studio' ),
				'price'            => __( 'Price', 'plugova-form-studio' ),
				'showValues'       => __( 'Show separate values', 'plugova-form-studio' ),
				'addChoice'        => __( 'Add choice', 'plugova-form-studio' ),
				'bulkAdd'          => __( 'Bulk add', 'plugova-form-studio' ),
				'bulkPrompt'       => __( 'One choice per line:', 'plugova-form-studio' ),
				'duplicate'        => __( 'Duplicate', 'plugova-form-studio' ),
				'delete'           => __( 'Delete', 'plugova-form-studio' ),
				'confirmDelete'    => __( 'Delete this field? Existing entries keep their data.', 'plugova-form-studio' ),
				'fieldId'          => __( 'ID', 'plugova-form-studio' ),
				'hiddenByLogic'    => __( 'Uses conditional logic', 'plugova-form-studio' ),
				'pageBreak'        => __( 'Page break', 'plugova-form-studio' ),
				'insertTag'        => __( 'Insert smart tag', 'plugova-form-studio' ),
				'fields'           => __( 'Fields', 'plugova-form-studio' ),
				'other'            => __( 'Other', 'plugova-form-studio' ),
				'embedTitle'       => __( 'Embed this form', 'plugova-form-studio' ),
				'embedHelp'        => __( 'Paste this shortcode into any page, post or widget — or add the "Form Studio form" block in the block editor.', 'plugova-form-studio' ),
				'copy'             => __( 'Copy', 'plugova-form-studio' ),
				'copied'           => __( 'Copied!', 'plugova-form-studio' ),
				'pageCreating'     => __( 'Creating the page…', 'plugova-form-studio' ),
				'pageCreated'      => __( 'A draft page with this form is ready.', 'plugova-form-studio' ),
				'pageOpen'         => __( 'Open it in the editor', 'plugova-form-studio' ),
				'pageFailed'       => __( 'The page could not be created.', 'plugova-form-studio' ),
				'close'            => __( 'Close', 'plugova-form-studio' ),
				'add'              => __( 'Add', 'plugova-form-studio' ),
				'remove'           => __( 'Remove', 'plugova-form-studio' ),
				'enabled'          => __( 'Enabled', 'plugova-form-studio' ),
				'notifications'    => __( 'Notifications', 'plugova-form-studio' ),
				'confirmations'    => __( 'Confirmations', 'plugova-form-studio' ),
				'spam'             => __( 'Spam protection', 'plugova-form-studio' ),
				'payments'         => __( 'Payments', 'plugova-form-studio' ),
				'addNotification'  => __( 'Add notification', 'plugova-form-studio' ),
				'addConfirmation'  => __( 'Add confirmation', 'plugova-form-studio' ),
				'newNotification'  => __( 'New notification', 'plugova-form-studio' ),
				'newConfirmation'  => __( 'New confirmation', 'plugova-form-studio' ),
				'defaultConfirm'   => __( 'Used when no conditional confirmation matches.', 'plugova-form-studio' ),
				'serviceMissing'   => __( 'Add the keys under Form Studio → Settings first.', 'plugova-form-studio' ),
				'sendTo'           => __( 'Send to', 'plugova-form-studio' ),
				'sendToHelp'       => __( 'Separate several addresses with commas. Use {field:ID} to email the visitor.', 'plugova-form-studio' ),
				'subject'          => __( 'Subject', 'plugova-form-studio' ),
				'fromName'         => __( 'From name', 'plugova-form-studio' ),
				'fromEmail'        => __( 'From email', 'plugova-form-studio' ),
				'replyTo'          => __( 'Reply-to', 'plugova-form-studio' ),
				'message'          => __( 'Message', 'plugova-form-studio' ),
				'messageHelp'      => __( '{all_fields} lists every answer.', 'plugova-form-studio' ),
				'afterSubmit'      => __( 'After submitting', 'plugova-form-studio' ),
				'showMessage'      => __( 'Show a message', 'plugova-form-studio' ),
				'goToPage'         => __( 'Go to a page on this site', 'plugova-form-studio' ),
				'goToUrl'          => __( 'Go to a web address', 'plugova-form-studio' ),
				'page'             => __( 'Page', 'plugova-form-studio' ),
				'webAddress'       => __( 'Web address', 'plugova-form-studio' ),
				'redirectHelp'     => __( 'Smart tags are URL-encoded, e.g. https://example.com/thanks?name={field:1}', 'plugova-form-studio' ),
				'conditionalEmails'        => __( 'Send only when answers match', 'plugova-form-studio' ),
				'conditionalConfirmations' => __( 'Different confirmations per answer', 'plugova-form-studio' ),
				'proTitle'         => __( 'is a Pro feature', 'plugova-form-studio' ),
				'proText'          => __( 'Upgrade to Form Studio Pro to unlock it, plus conditional logic, multi-step forms, file uploads and Stripe payments.', 'plugova-form-studio' ),
				'proCta'           => __( 'Upgrade to Pro', 'plugova-form-studio' ),
				'proLater'         => __( 'Maybe later', 'plugova-form-studio' ),
				'proField'         => __( 'This field needs Form Studio Pro. Its settings are kept; activate Pro to edit or show it.', 'plugova-form-studio' ),
				'none'             => __( '— None —', 'plugova-form-studio' ),
				'select'           => __( '— Select —', 'plugova-form-studio' ),
				'untitled'         => __( 'Untitled form', 'plugova-form-studio' ),
				'testFailed'       => __( 'The test could not start. Please try again, or use Preview.', 'plugova-form-studio' ),
				'testEmpty'        => __( 'Send the form to see what would happen: the entry, the emails and what visitors see next.', 'plugova-form-studio' ),
				'testTitle'        => __( 'What would happen', 'plugova-form-studio' ),
				'testEntry'        => __( 'Saved in Entries', 'plugova-form-studio' ),
				'testNotStored'    => __( 'Saving entries is off for this form, so these answers would not be kept:', 'plugova-form-studio' ),
				'testEmails'       => __( 'Emails', 'plugova-form-studio' ),
				'testNoEmails'     => __( 'No emails are set up for this form.', 'plugova-form-studio' ),
				'testTo'           => __( 'To', 'plugova-form-studio' ),
				'testSubject'      => __( 'Subject', 'plugova-form-studio' ),
				'testOff'          => __( 'Switched off', 'plugova-form-studio' ),
				'testSkipped'      => __( 'Not sent: its conditions do not match these answers', 'plugova-form-studio' ),
				'testNoAddress'    => __( 'Not sent: no valid address in “To”', 'plugova-form-studio' ),
				'testPayment'      => __( 'Payment', 'plugova-form-studio' ),
				/* translators: %s: amount, e.g. $25.00 */
				'testPaymentText'  => __( 'A real visitor would pay %s.', 'plugova-form-studio' ),
				'testAfter'        => __( 'Next', 'plugova-form-studio' ),
				'testRedirect'     => __( 'Visitors go to', 'plugova-form-studio' ),
				'testMessage'      => __( 'Visitors see your confirmation message.', 'plugova-form-studio' ),
				'testNothing'      => __( 'This was a test: nothing was saved, sent or charged.', 'plugova-form-studio' ),
				'testBlank'        => __( '(empty)', 'plugova-form-studio' ),
				'defaultChoice'    => __( 'Selected at first', 'plugova-form-studio' ),
				'cc'               => __( 'CC', 'plugova-form-studio' ),
				'bcc'              => __( 'BCC', 'plugova-form-studio' ),
				'submit'           => __( 'Submit', 'plugova-form-studio' ),
				'next'             => __( 'Next', 'plugova-form-studio' ),
				'previous'         => __( 'Previous', 'plugova-form-studio' ),
				'chooseFile'       => __( 'Choose file', 'plugova-form-studio' ),
				'first'            => __( 'First', 'plugova-form-studio' ),
				'middle'           => __( 'Middle', 'plugova-form-studio' ),
				'last'             => __( 'Last', 'plugova-form-studio' ),
				'confirmEmail'     => __( 'Confirm email', 'plugova-form-studio' ),
				'cardNumber'       => __( 'Card number      MM / YY   CVC', 'plugova-form-studio' ),
				'nameOnCard'       => __( 'Name on card', 'plugova-form-studio' ),
				'textBlock'        => __( 'Text block', 'plugova-form-studio' ),
				'address'          => array(
					__( 'Street address', 'plugova-form-studio' ),
					__( 'Address line 2', 'plugova-form-studio' ),
					__( 'City', 'plugova-form-studio' ),
					__( 'State / Region', 'plugova-form-studio' ),
					__( 'Postal code', 'plugova-form-studio' ),
					__( 'Country', 'plugova-form-studio' ),
				),
			),
			'settingsSchema' => self::settings_schema(),
		);

		/**
		 * Data handed to the builder script (window.fstudioBuilder).
		 *
		 * @param array $data Builder data.
		 * @param array $form Form being edited.
		 */
		$data = apply_filters( 'formstudio_builder_data', $data, $form );

		wp_add_inline_script( 'fstudio-builder', 'window.fstudioBuilder = ' . wp_json_encode( $data ) . ';', 'before' );

		/**
		 * Enqueue builder extensions (depend on the 'fstudio-builder' script).
		 */
		do_action( 'formstudio_builder_enqueue', $form );
	}

	/**
	 * Controls of the form "General" and "Spam protection" settings panels.
	 * Notifications, confirmations and payments have custom UIs in builder.js.
	 */
	private static function settings_schema() {
		return apply_filters( 'formstudio_builder_settings_schema', array(
			'general' => array(
				array( 'key' => 'description', 'type' => 'textarea', 'label' => __( 'Form description', 'plugova-form-studio' ), 'help' => __( 'Shown above the fields when the shortcode has description="true" (always shown in the preview).', 'plugova-form-studio' ) ),
				array( 'key' => 'submit_text', 'type' => 'text', 'label' => __( 'Submit button text', 'plugova-form-studio' ) ),
				array( 'key' => 'processing_text', 'type' => 'text', 'label' => __( 'Button text while sending', 'plugova-form-studio' ) ),
				array( 'key' => 'css_class', 'type' => 'text', 'label' => __( 'Form CSS classes', 'plugova-form-studio' ) ),
				array( 'key' => 'ajax', 'type' => 'checkbox', 'label' => __( 'Submit without reloading the page', 'plugova-form-studio' ) ),
				array( 'key' => 'store_entries', 'type' => 'checkbox', 'label' => __( 'Save entries in WordPress', 'plugova-form-studio' ), 'help' => __( 'Turn off to only send emails. Paid entries are always saved.', 'plugova-form-studio' ) ),
				array( 'key' => 'store_ip', 'type' => 'checkbox', 'label' => __( 'Save the visitor\'s IP address and browser', 'plugova-form-studio' ) ),
				array( 'key' => 'limit_entries', 'type' => 'number', 'label' => __( 'Close the form after this many entries', 'plugova-form-studio' ), 'help' => __( '0 = no limit.', 'plugova-form-studio' ) ),
				array( 'key' => 'limit_message', 'type' => 'textarea', 'label' => __( 'Message when the form is closed', 'plugova-form-studio' ) ),
				array( 'key' => 'require_login', 'type' => 'checkbox', 'label' => __( 'Only logged-in users can submit', 'plugova-form-studio' ) ),
				array( 'key' => 'login_message', 'type' => 'textarea', 'label' => __( 'Message for logged-out visitors', 'plugova-form-studio' ), 'show_if' => array( 'require_login' => true ) ),
			),
			'spam'    => array(
				array( 'key' => 'honeypot', 'type' => 'checkbox', 'label' => __( 'Hidden honeypot field (catches most bots, invisible to people)', 'plugova-form-studio' ) ),
				array( 'key' => 'min_time', 'type' => 'number', 'label' => __( 'Minimum seconds before submitting', 'plugova-form-studio' ), 'help' => __( 'Bots submit instantly. 0 turns this off.', 'plugova-form-studio' ) ),
				array(
					'key'     => 'captcha',
					'type'    => 'select',
					'label'   => __( 'CAPTCHA', 'plugova-form-studio' ),
					'choices' => array(
						'none'         => __( 'None', 'plugova-form-studio' ),
						'recaptcha_v2' => __( 'Google reCAPTCHA v2 (checkbox)', 'plugova-form-studio' ),
						'recaptcha_v3' => __( 'Google reCAPTCHA v3 (invisible)', 'plugova-form-studio' ),
					),
				),
			),
		) );
	}

	public static function page() {
		$form = FStudio_Form_Store::get( self::form_id() );
		if ( ! $form ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Form not found', 'plugova-form-studio' ) . '</h1><p><a href="' . esc_url( FStudio_Admin::url( 'formstudio' ) ) . '">' . esc_html__( 'Back to forms', 'plugova-form-studio' ) . '</a></p></div>';
			return;
		}
		?>
		<div id="fs-builder" class="fs-builder" aria-live="polite">
			<header class="fs-b-top">
				<div class="fs-b-brand"><span class="dashicons dashicons-feedback"></span><span>Form Studio</span></div>
				<label class="screen-reader-text" for="fs-b-title"><?php esc_html_e( 'Form name', 'plugova-form-studio' ); ?></label>
				<input type="text" id="fs-b-title" class="fs-b-title" value="<?php echo esc_attr( $form['title'] ); ?>">
				<nav class="fs-b-tabs" role="tablist">
					<button type="button" role="tab" class="is-active" data-tab="fields"><span class="dashicons dashicons-list-view"></span> <?php esc_html_e( 'Fields', 'plugova-form-studio' ); ?></button>
					<button type="button" role="tab" data-tab="settings"><span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Settings', 'plugova-form-studio' ); ?></button>
					<button type="button" role="tab" data-tab="test"><span class="dashicons dashicons-controls-play"></span> <?php esc_html_e( 'Test', 'plugova-form-studio' ); ?></button>
				</nav>
				<div class="fs-b-actions">
					<span class="fs-b-status" id="fs-b-status"></span>
					<button type="button" class="fs-b-tbtn" id="fs-b-embed"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span><span class="fs-b-tbtn-text"><?php esc_html_e( 'Embed', 'plugova-form-studio' ); ?></span></button>
					<a class="fs-b-tbtn" id="fs-b-preview" href="#" target="_blank"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><span class="fs-b-tbtn-text"><?php esc_html_e( 'Preview', 'plugova-form-studio' ); ?></span></a>
					<button type="button" class="fs-b-tbtn fs-b-tbtn-primary" id="fs-b-save"><?php esc_html_e( 'Save', 'plugova-form-studio' ); ?></button>
					<a class="fs-b-exit" id="fs-b-exit" href="#" title="<?php esc_attr_e( 'Exit builder', 'plugova-form-studio' ); ?>"><span class="dashicons dashicons-no-alt"></span></a>
				</div>
			</header>

			<div class="fs-b-body">
				<section class="fs-b-panel is-active" data-panel="fields">
					<aside class="fs-b-sidebar">
						<div class="fs-b-subtabs">
							<button type="button" class="is-active" data-sub="add"><?php esc_html_e( 'Add fields', 'plugova-form-studio' ); ?></button>
							<button type="button" data-sub="options"><?php esc_html_e( 'Field options', 'plugova-form-studio' ); ?></button>
						</div>
						<div class="fs-b-sub is-active" data-sub-panel="add" id="fs-b-palette"></div>
						<div class="fs-b-sub" data-sub-panel="options" id="fs-b-options"></div>
					</aside>
					<main class="fs-b-canvas-wrap">
						<div class="fs-b-canvas">
							<h2 class="fs-b-form-title" id="fs-b-form-title"></h2>
							<div class="fs-b-fields" id="fs-b-fields"></div>
							<div class="fs-b-submit-preview"><span class="fs-b-btn" id="fs-b-submit-preview"></span></div>
						</div>
					</main>
				</section>

				<section class="fs-b-panel" data-panel="settings">
					<aside class="fs-b-sidebar fs-b-settings-nav" id="fs-b-settings-nav"></aside>
					<main class="fs-b-settings-wrap"><div class="fs-b-settings" id="fs-b-settings"></div></main>
				</section>

				<section class="fs-b-panel" data-panel="test">
					<aside class="fs-b-sidebar fs-b-test-side">
						<div class="fs-b-test-intro">
							<h2><?php esc_html_e( 'Test your form', 'plugova-form-studio' ); ?></h2>
							<p><?php esc_html_e( 'Fill it in and send it, just like a visitor. It uses your latest changes, saved or not.', 'plugova-form-studio' ); ?></p>
							<p class="fs-b-test-safe"><span class="dashicons dashicons-shield" aria-hidden="true"></span><span><?php esc_html_e( 'Nothing is saved, no email is sent and no payment is taken.', 'plugova-form-studio' ); ?></span></p>
							<div class="fs-b-test-tools">
								<div class="fs-b-devices" role="group" aria-label="<?php esc_attr_e( 'Screen size', 'plugova-form-studio' ); ?>">
									<button type="button" class="is-active" data-device="desktop" aria-pressed="true" title="<?php esc_attr_e( 'Computer', 'plugova-form-studio' ); ?>"><span class="dashicons dashicons-desktop" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Computer', 'plugova-form-studio' ); ?></span></button>
									<button type="button" data-device="tablet" aria-pressed="false" title="<?php esc_attr_e( 'Tablet', 'plugova-form-studio' ); ?>"><span class="dashicons dashicons-tablet" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Tablet', 'plugova-form-studio' ); ?></span></button>
									<button type="button" data-device="phone" aria-pressed="false" title="<?php esc_attr_e( 'Phone', 'plugova-form-studio' ); ?>"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Phone', 'plugova-form-studio' ); ?></span></button>
								</div>
								<button type="button" class="fs-b-sbtn" id="fs-b-test-restart"><span class="dashicons dashicons-image-rotate" aria-hidden="true"></span> <?php esc_html_e( 'Start again', 'plugova-form-studio' ); ?></button>
							</div>
						</div>
						<div class="fs-b-test-report" id="fs-b-test-report" aria-live="polite"></div>
					</aside>
					<main class="fs-b-test-wrap">
						<div class="fs-b-test-frame" data-device="desktop">
							<iframe id="fs-b-test-frame" title="<?php esc_attr_e( 'Your form, in test mode', 'plugova-form-studio' ); ?>"></iframe>
							<div class="fs-b-test-loading"><span class="spinner is-active"></span></div>
						</div>
					</main>
				</section>
			</div>

			<div class="fs-b-modal" id="fs-b-embed-modal" hidden>
				<div class="fs-b-modal-box" role="dialog" aria-modal="true" aria-labelledby="fs-b-embed-title">
					<h2 id="fs-b-embed-title"><?php esc_html_e( 'Embed this form', 'plugova-form-studio' ); ?></h2>
					<p><?php esc_html_e( 'Paste this shortcode into any page, post or widget — or add the "Form Studio form" block in the block editor.', 'plugova-form-studio' ); ?></p>
					<div class="fs-b-embed-code"><code id="fs-b-shortcode">[formstudio id="<?php echo (int) $form['id']; ?>"]</code> <button type="button" class="fs-b-sbtn" id="fs-b-copy"><?php esc_html_e( 'Copy', 'plugova-form-studio' ); ?></button></div>
					<p class="fs-b-help"><?php esc_html_e( 'Options: title="true" shows the form name, description="true" shows the description.', 'plugova-form-studio' ); ?></p>
					<?php if ( current_user_can( 'edit_pages' ) ) : ?>
						<div class="fs-b-embed-page">
							<div>
								<strong><?php esc_html_e( 'Or put it on a new page', 'plugova-form-studio' ); ?></strong>
								<span><?php esc_html_e( 'Creates a draft page with this form. Publish it when you are ready.', 'plugova-form-studio' ); ?></span>
							</div>
							<button type="button" class="fs-b-sbtn" id="fs-b-new-page"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><?php esc_html_e( 'Create page', 'plugova-form-studio' ); ?></button>
						</div>
						<p class="fs-b-embed-done" id="fs-b-new-page-done" role="status" hidden></p>
					<?php endif; ?>
					<p><button type="button" class="fs-b-tbtn fs-b-tbtn-primary" data-close><?php esc_html_e( 'Close', 'plugova-form-studio' ); ?></button></p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Embed dialog: a draft page that holds this form, ready to publish.
	 */
	public static function ajax_create_page() {
		check_ajax_referer( 'fstudio_builder', 'nonce' );
		if ( ! current_user_can( FStudio_Plugin::capability() ) || ! current_user_can( 'edit_pages' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to create pages.', 'plugova-form-studio' ) ), 403 );
		}
		$id   = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		$form = FStudio_Form_Store::get( $id );
		if ( ! $form ) {
			wp_send_json_error( array( 'message' => __( 'Form not found.', 'plugova-form-studio' ) ), 404 );
		}
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		// The Form Studio block where pages use the block editor; the shortcode where they don't.
		$blocks  = function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( 'page' );
		$content = $blocks ? '<!-- wp:formstudio/form {"formId":' . $id . '} /-->' : '[formstudio id="' . $id . '"]';
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => '' !== $title ? $title : $form['title'],
				'post_content' => $content,
			),
			true
		);
		if ( is_wp_error( $page_id ) ) {
			wp_send_json_error( array( 'message' => $page_id->get_error_message() ), 500 );
		}
		wp_send_json_success( array( 'edit' => get_edit_post_link( $page_id, 'raw' ) ) );
	}

	public static function ajax_save() {
		check_ajax_referer( 'fstudio_builder', 'nonce' );
		if ( ! current_user_can( FStudio_Plugin::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to edit forms.', 'plugova-form-studio' ) ), 403 );
		}
		$id   = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		$form = FStudio_Form_Store::get( $id );
		if ( ! $form ) {
			wp_send_json_error( array( 'message' => __( 'Form not found.', 'plugova-form-studio' ) ), 404 );
		}
		// The builder sends the form as JSON. json_decode() only parses it, so the result goes straight
		// through FStudio_Form_Store::sanitize(): every field config and setting is cleaned by its type.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised on the next line.
		$decoded = isset( $_POST['data'] ) && is_string( $_POST['data'] ) ? json_decode( wp_unslash( $_POST['data'] ), true ) : null;
		$data    = is_array( $decoded ) ? FStudio_Form_Store::sanitize( $decoded ) : null;
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : $form['title'];
		if ( ! $data ) {
			wp_send_json_error( array( 'message' => __( 'The form data was not valid.', 'plugova-form-studio' ) ), 400 );
		}

		$saved = FStudio_Form_Store::save( $id, '' !== $title ? $title : __( 'Untitled form', 'plugova-form-studio' ), $data, true );
		if ( ! is_array( $saved ) ) {
			/* translators: %s: reason from WordPress */
			wp_send_json_error( array( 'message' => sprintf( __( 'The form could not be saved: %s', 'plugova-form-studio' ), is_wp_error( $saved ) ? $saved->get_error_message() : __( 'unknown error', 'plugova-form-studio' ) ) ), 500 );
		}
		wp_send_json_success(
			array(
				'title' => $saved['title'],
				'form'  => array(
					'fields'   => $saved['fields'],
					'settings' => $saved['settings'],
					'next_id'  => $saved['next_id'],
				),
			)
		);
	}
}
