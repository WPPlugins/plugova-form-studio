<?php
/**
 * Contact Form 7 screens: the "Form Studio" panel in Contact Form 7's form
 * editor, and copying Contact Form 7 forms into Form Studio (Tools).
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Admin_CF7 {

	public static function init() {
		add_filter( 'wpcf7_editor_panels', array( __CLASS__, 'editor_panels' ) );
		add_action( 'wpcf7_save_contact_form', array( __CLASS__, 'save' ), 10, 1 );
		add_action( 'admin_post_fstudio_import_cf7', array( __CLASS__, 'import' ) );
		add_filter( 'formstudio_admin_notices', array( __CLASS__, 'notices' ) );
	}

	/* ---------------------------------------------------------------------
	 * Editor panel
	 * ------------------------------------------------------------------ */

	public static function editor_panels( $panels ) {
		$panels                       = (array) $panels;
		$panels['fstudio-cf7-panel'] = array(
			'title'    => __( 'Form Studio', 'plugova-form-studio' ),
			'callback' => array( __CLASS__, 'panel' ),
		);
		return $panels;
	}

	/**
	 * @param WPCF7_ContactForm $cf Contact form being edited.
	 */
	public static function panel( $cf ) {
		$s         = FStudio_CF7::settings( $cf );
		$recaptcha = FStudio_CF7::recaptcha_available();
		$count     = $cf->id() > 0 ? FStudio_Entry_Store::count_for_form( (int) $cf->id() ) : 0;
		?>
		<h2><?php esc_html_e( 'Form Studio', 'plugova-form-studio' ); ?></h2>
		<fieldset>
			<legend><?php esc_html_e( 'Save submissions, block spam and redirect after sending. These settings only affect this form.', 'plugova-form-studio' ); ?></legend>
			<input type="hidden" name="fstudio_cf7[panel]" value="1">
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Entries', 'plugova-form-studio' ); ?></th>
						<td>
							<label><input type="checkbox" name="fstudio_cf7[save]" value="1" <?php checked( $s['save'] ); ?>> <?php esc_html_e( 'Save every submission in Form Studio → Entries', 'plugova-form-studio' ); ?></label>
							<p class="description"><?php esc_html_e( 'Keeps a copy even when an email does not arrive. Fields marked do-not-store are left out.', 'plugova-form-studio' ); ?>
							<?php if ( $count && current_user_can( FStudio_Plugin::capability() ) ) : ?>
								<a href="<?php echo esc_url( FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => (int) $cf->id() ) ) ); ?>">
									<?php
									/* translators: %s: number of saved entries */
									echo esc_html( sprintf( _n( 'View %s entry', 'View %s entries', $count, 'plugova-form-studio' ), number_format_i18n( $count ) ) );
									?>
								</a>
							<?php endif; ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Spam protection', 'plugova-form-studio' ); ?></th>
						<td>
							<label><input type="checkbox" name="fstudio_cf7[spam]" value="1" <?php checked( $s['spam'] ); ?>> <?php esc_html_e( 'Block bots with a hidden honeypot field and a time trap', 'plugova-form-studio' ); ?></label>
							<p class="description"><?php esc_html_e( 'Invisible to visitors and works on cached pages. Messages sent faster than a person can type are treated as spam.', 'plugova-form-studio' ); ?></p>
							<p>
								<label for="fstudio-cf7-min-time"><?php esc_html_e( 'Minimum seconds before sending', 'plugova-form-studio' ); ?></label>
								<input type="number" id="fstudio-cf7-min-time" class="small-text" name="fstudio_cf7[min_time]" min="0" max="60" value="<?php echo (int) $s['min_time']; ?>">
							</p>
							<p>
								<label><input type="checkbox" name="fstudio_cf7[recaptcha]" value="1" <?php checked( $s['recaptcha'] && $recaptcha ); ?> <?php disabled( ! $recaptcha ); ?>> <?php esc_html_e( 'Show a Google reCAPTCHA v2 checkbox above the submit button', 'plugova-form-studio' ); ?></label>
							</p>
							<p class="description">
								<?php
								if ( FStudio_CF7::cf7_recaptcha_on() ) {
									esc_html_e( 'Not available while Contact Form 7\'s own reCAPTCHA (v3) is set up under Contact → Integration.', 'plugova-form-studio' );
								} elseif ( ! $recaptcha ) {
									esc_html_e( 'Add your reCAPTCHA v2 keys in Form Studio → Settings → Spam protection first.', 'plugova-form-studio' );
								} else {
									esc_html_e( 'Uses the reCAPTCHA keys in Form Studio → Settings → Spam protection. They must be v2 Checkbox keys.', 'plugova-form-studio' );
								}
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fstudio-cf7-redirect"><?php esc_html_e( 'Redirect after sending', 'plugova-form-studio' ); ?></label></th>
						<td>
							<input type="url" id="fstudio-cf7-redirect" class="large-text code" name="fstudio_cf7[redirect]" value="<?php echo esc_attr( $s['redirect'] ); ?>" placeholder="https://">
							<p class="description"><?php esc_html_e( 'Send visitors to this page (for example a thank-you page) once their message is sent. Leave empty to show Contact Form 7\'s message.', 'plugova-form-studio' ); ?></p>
						</td>
					</tr>
					<?php self::payment_rows( $cf, $s ); ?>
				</tbody>
			</table>
		</fieldset>
		<?php
	}

	/**
	 * Payment settings in the panel.
	 *
	 * @param WPCF7_ContactForm $cf Contact form.
	 * @param array             $s  Its Form Studio settings.
	 */
	private static function payment_rows( $cf, array $s ) {
		$ready  = FStudio_Payments::available_methods();
		$fields = $cf->id() > 0 ? FStudio_CF7::tags( $cf ) : array();
		$site   = FStudio_Settings::get( 'currency' );
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Payment', 'plugova-form-studio' ); ?></th>
			<td>
				<input type="hidden" name="fstudio_cf7[pay_methods][]" value="">
				<label><input type="checkbox" name="fstudio_cf7[pay]" value="1" <?php checked( $s['pay'] ); ?>> <?php esc_html_e( 'Take a payment after the form is sent', 'plugova-form-studio' ); ?></label>
				<p class="description"><?php esc_html_e( 'Visitors go to Stripe\'s or PayPal\'s secure payment page, and the entry shows when it is paid. Card details never reach this site.', 'plugova-form-studio' ); ?></p>
				<?php if ( ! $ready ) : ?>
					<p class="description"><strong><?php esc_html_e( 'First add your Stripe or PayPal keys in Form Studio → Settings → Payments.', 'plugova-form-studio' ); ?></strong>
					<?php if ( current_user_can( FStudio_Plugin::capability() ) ) : ?>
						<a href="<?php echo esc_url( FStudio_Admin::url( 'formstudio-settings', array( 'tab' => 'payments' ) ) ); ?>"><?php esc_html_e( 'Open Payments settings', 'plugova-form-studio' ); ?></a>
					<?php endif; ?>
					</p>
				<?php endif; ?>
				<p>
					<label for="fstudio-cf7-pay-amount"><?php esc_html_e( 'Amount', 'plugova-form-studio' ); ?></label>
					<input type="number" id="fstudio-cf7-pay-amount" class="small-text" style="width:7em" name="fstudio_cf7[pay_amount]" min="0" step="0.01" value="<?php echo esc_attr( $s['pay_amount'] > 0 ? (string) $s['pay_amount'] : '' ); ?>">
					<select name="fstudio_cf7[pay_currency]" aria-label="<?php esc_attr_e( 'Currency', 'plugova-form-studio' ); ?>">
						<option value="">
							<?php
							/* translators: %s: currency code, e.g. USD */
							echo esc_html( sprintf( __( 'Site currency (%s)', 'plugova-form-studio' ), $site ) );
							?>
						</option>
						<?php foreach ( FStudio_Settings::currencies() as $code => $name ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['pay_currency'], $code ); ?>><?php echo esc_html( $code . ' — ' . $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="fstudio-cf7-pay-field"><?php esc_html_e( 'Plus the amount in field', 'plugova-form-studio' ); ?></label>
					<select id="fstudio-cf7-pay-field" name="fstudio_cf7[pay_field]">
						<option value=""><?php esc_html_e( '— None —', 'plugova-form-studio' ); ?></option>
						<?php
						foreach ( $fields as $name => $info ) :
							// Only fields whose answer is checked can set the price (see FStudio_CF7::price_choices()).
							$can_price = in_array( $info['cf7_type'], FStudio_CF7::PRICE_TYPES, true );
							if ( ! $can_price && $s['pay_field'] !== $name ) {
								continue;
							}
							/* translators: %s: field name and label */
							$label = $can_price ? '[' . $name . '] ' . $info['label'] : sprintf( __( '%s (cannot set the price)', 'plugova-form-studio' ), '[' . $name . '] ' . $info['label'] );
							?>
							<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $s['pay_field'], $name ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p class="description"><?php esc_html_e( 'For prices people choose, use a drop-down such as [select plan "Basic|19" "Pro|49"]: visitors see the name, and the number after | is charged. Radio buttons and checkboxes work the same way, and a number field charges what the visitor types (set its min: and max:). Save the form after adding a field to see it here.', 'plugova-form-studio' ); ?></p>
				<p>
					<label for="fstudio-cf7-pay-item"><?php esc_html_e( 'What they pay for', 'plugova-form-studio' ); ?></label>
					<input type="text" id="fstudio-cf7-pay-item" class="regular-text" name="fstudio_cf7[pay_item]" value="<?php echo esc_attr( $s['pay_item'] ); ?>" placeholder="<?php echo esc_attr( $cf->title() ); ?>">
				</p>
				<p class="description"><?php esc_html_e( 'Shown on the payment page. Mail-tags work, e.g. "Booking for [your-name]".', 'plugova-form-studio' ); ?></p>
				<p>
					<?php esc_html_e( 'Pay with:', 'plugova-form-studio' ); ?>
					<?php foreach ( array( 'stripe' => __( 'Card (Stripe)', 'plugova-form-studio' ), 'paypal' => 'PayPal' ) as $key => $label ) : ?>
						<label style="margin-left:10px"><input type="checkbox" name="fstudio_cf7[pay_methods][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $s['pay_methods'], true ) ); ?>> <?php echo esc_html( $label ); ?><?php echo isset( $ready[ $key ] ) ? '' : ' <em>(' . esc_html__( 'no keys yet', 'plugova-form-studio' ) . ')</em>'; ?></label>
					<?php endforeach; ?>
				</p>
				<p>
					<label for="fstudio-cf7-pay-return"><?php esc_html_e( 'After paying, send visitors to', 'plugova-form-studio' ); ?></label>
					<input type="url" id="fstudio-cf7-pay-return" class="large-text code" name="fstudio_cf7[pay_return]" value="<?php echo esc_attr( $s['pay_return'] ); ?>" placeholder="https://">
				</p>
				<p class="description"><?php esc_html_e( 'A page on this site. Leave empty to show a short "Payment received" page.', 'plugova-form-studio' ); ?></p>
				<p><label><input type="checkbox" name="fstudio_cf7[pay_notify]" value="1" <?php checked( $s['pay_notify'] ); ?>> <?php esc_html_e( 'Email the site admin when a payment is received', 'plugova-form-studio' ); ?></label></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Stores the panel's settings when Contact Form 7 saves the form from its editor.
	 *
	 * @param WPCF7_ContactForm $cf Contact form (saved right after this action).
	 */
	public static function save( $cf ) {
		// Only saves from the editor screen, with Contact Form 7's own nonce for this form.
		if ( empty( $_POST['fstudio_cf7'] ) || ! is_array( $_POST['fstudio_cf7'] ) || empty( $_POST['_wpnonce'] ) || ! isset( $_POST['post_ID'] ) ) {
			return;
		}
		$posted_id = intval( wp_unslash( $_POST['post_ID'] ) ); // -1 while a new form is saved for the first time.
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'wpcf7-save-contact-form_' . $posted_id ) ) {
			return;
		}
		if ( $posted_id > 0 && $posted_id !== (int) $cf->id() ) {
			return;
		}
		if ( ! current_user_can( 'wpcf7_edit_contact_form', $posted_id > 0 ? $posted_id : 0 ) && ! current_user_can( 'wpcf7_edit_contact_forms' ) ) {
			return;
		}
		$raw = map_deep( wp_unslash( $_POST['fstudio_cf7'] ), 'sanitize_text_field' );
		$cf->set_properties( array( FStudio_CF7::PROP => FStudio_CF7::sanitize_settings( (array) $raw ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Copy Contact Form 7 forms into Form Studio
	 * ------------------------------------------------------------------ */

	/**
	 * Card on the Tools screen.
	 */
	public static function import_card() {
		$forms = WPCF7_ContactForm::find(
			array(
				'orderby' => 'title',
				'order'   => 'ASC',
			)
		);
		?>
		<section class="fs-card">
			<div class="fs-card-icon"><span class="dashicons dashicons-migrate"></span></div>
			<h2 class="fs-card-title"><?php esc_html_e( 'Copy forms from Contact Form 7', 'plugova-form-studio' ); ?></h2>
			<p class="fs-muted"><?php esc_html_e( 'Creates a Form Studio form with the same fields, emails and success message, ready for the drag and drop builder. Your Contact Form 7 forms are not changed.', 'plugova-form-studio' ); ?></p>
			<?php if ( $forms ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fstudio_import_cf7">
					<?php wp_nonce_field( 'fstudio_import_cf7' ); ?>
					<ul class="fs-check-list">
						<?php foreach ( $forms as $cf ) : ?>
							<li><label class="fs-check"><input type="checkbox" name="cf7_ids[]" value="<?php echo (int) $cf->id(); ?>"> <?php echo esc_html( $cf->title() ); ?></label></li>
						<?php endforeach; ?>
					</ul>
					<button class="fs-btn fs-btn-primary"><span class="dashicons dashicons-migrate"></span><?php esc_html_e( 'Copy into Form Studio', 'plugova-form-studio' ); ?></button>
				</form>
			<?php else : ?>
				<p class="fs-muted"><?php esc_html_e( 'There are no Contact Form 7 forms on this site.', 'plugova-form-studio' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	public static function import() {
		FStudio_Admin::check_capability();
		check_admin_referer( 'fstudio_import_cf7' );
		$ids    = isset( $_POST['cf7_ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['cf7_ids'] ) ) ) : array();
		$copied = 0;
		foreach ( $ids as $id ) {
			$cf = WPCF7_ContactForm::get_instance( $id );
			if ( ! $cf ) {
				continue;
			}
			$form = self::convert( $cf );
			if ( ! is_wp_error( FStudio_Form_Store::create( $form['title'], $form['data'] ) ) ) {
				++$copied;
			}
		}
		$notice = $copied ? 'cf7_imported' : 'cf7_none';
		wp_safe_redirect( FStudio_Admin::url( $copied ? 'formstudio' : 'formstudio-tools', array( 'fs_notice' => $notice ) ) );
		exit;
	}

	public static function notices( $messages ) {
		$messages['cf7_imported'] = array( 'success', __( 'Copied from Contact Form 7. Open each form in the builder to check it before you use it: CAPTCHA and quiz fields are not copied.', 'plugova-form-studio' ) );
		$messages['cf7_none']     = array( 'warning', __( 'Choose at least one Contact Form 7 form to copy.', 'plugova-form-studio' ) );
		return $messages;
	}

	/**
	 * A Contact Form 7 form as Form Studio form data (sanitised later by FStudio_Form_Store::save()).
	 *
	 * @param WPCF7_ContactForm $cf Contact form.
	 * @return array title, data.
	 */
	public static function convert( $cf ) {
		$registry = formstudio()->fields;
		$template = (string) $cf->prop( 'form' );
		$fields   = array();
		$map      = array();
		$id       = 0;
		$submit   = '';

		foreach ( (array) $cf->scan_form_tags() as $tag ) {
			$base = (string) $tag->basetype;
			$name = (string) $tag->name;
			if ( 'submit' === $base ) {
				if ( '' === $submit && ! empty( $tag->labels[0] ) ) {
					$submit = (string) $tag->labels[0];
				}
				continue;
			}
			$type = self::import_type( $tag );
			$obj  = $type ? $registry->get( $type ) : null;
			if ( '' === $name || ! $obj || isset( $map[ $name ] ) ) {
				continue;
			}
			$values = array_values( array_filter( array_map( 'strval', (array) $tag->values ), 'strlen' ) );
			$labels = array_values( array_filter( array_map( 'strval', (array) $tag->labels ), 'strlen' ) );
			$field  = array_merge(
				$obj->defaults(),
				array(
					'id'       => ++$id,
					'type'     => $type,
					'label'    => FStudio_CF7::label( $template, $tag ),
					'required' => $tag->is_required(),
				)
			);
			switch ( $type ) {
				case 'select':
				case 'radio':
				case 'checkbox':
					$field['choices'] = FStudio_Templates::choices( $labels );
					break;
				case 'phone':
				case 'country':
					if ( 'phone' === $type && 'fs_phone' === $base ) {
						$field['format'] = 'picker';
					}
					if ( in_array( $base, array( 'fs_phone', 'fs_country' ), true ) ) {
						$field['default_country'] = FStudio_CF7_Fields::default_code( $tag );
						if ( 'country' === $type && $values ) {
							$field['placeholder'] = $values[0];
						}
					} elseif ( $values ) {
						$key           = $tag->has_option( 'placeholder' ) || $tag->has_option( 'watermark' ) ? 'placeholder' : 'default';
						$field[ $key ] = $values[0];
					}
					break;
				case 'consent':
					$text              = trim( wp_strip_all_tags( (string) $tag->content ) );
					$field['text']     = '' !== $text ? $text : $field['label'];
					$field['required'] = ! $tag->has_option( 'optional' );
					break;
				default:
					if ( $values ) {
						$key           = $tag->has_option( 'placeholder' ) || $tag->has_option( 'watermark' ) ? 'placeholder' : 'default';
						$field[ $key ] = $values[0];
					}
			}
			$fields[]     = $field;
			$map[ $name ] = $id;
		}

		$settings                = FStudio_Form_Store::default_settings();
		$own                     = FStudio_CF7::settings( $cf );
		$settings['honeypot']    = $own['spam'];
		$settings['min_time']    = $own['min_time'];
		$settings['captcha']     = $own['recaptcha'] && FStudio_CF7::recaptcha_available() ? 'recaptcha_v2' : 'none';
		$settings['submit_text'] = '' !== $submit ? $submit : $settings['submit_text'];

		$notifications = array();
		$mail          = $cf->prop( 'mail' );
		if ( is_array( $mail ) && ! empty( $mail['recipient'] ) ) {
			$notifications[] = self::notification( $mail, __( 'Admin notification', 'plugova-form-studio' ), $map );
		}
		$mail_2 = $cf->prop( 'mail_2' );
		if ( is_array( $mail_2 ) && ! empty( $mail_2['active'] ) && ! empty( $mail_2['recipient'] ) ) {
			$notifications[] = self::notification( $mail_2, __( 'Reply to the sender', 'plugova-form-studio' ), $map );
		}
		$settings['notifications'] = $notifications ? $notifications : array( FStudio_Form_Store::default_notification() );

		$confirmation = FStudio_Form_Store::default_confirmation();
		$message      = (string) $cf->message( 'mail_sent_ok', false );
		if ( '' !== $message ) {
			$confirmation['message'] = $message;
		}
		if ( '' !== $own['redirect'] ) {
			$confirmation['type']     = 'redirect';
			$confirmation['redirect'] = $own['redirect'];
		}
		$settings['confirmations'] = array( $confirmation );

		return array(
			'title' => $cf->title(),
			'data'  => array(
				'fields'   => $fields,
				'settings' => $settings,
				'next_id'  => $id + 1,
			),
		);
	}

	/**
	 * Form Studio field type for a Contact Form 7 form-tag, or '' to leave it out.
	 *
	 * @param WPCF7_FormTag $tag Form-tag.
	 * @return string
	 */
	private static function import_type( $tag ) {
		$registry = formstudio()->fields;
		switch ( $tag->basetype ) {
			case 'text':
				return 'text';
			case 'email':
				return 'email';
			case 'url':
				return $registry->get( 'url' ) ? 'url' : 'text';
			case 'tel':
				return 'phone';
			case 'number':
			case 'range':
				return 'number';
			case 'date':
				return $registry->get( 'date' ) ? 'date' : 'text';
			case 'textarea':
				return 'textarea';
			case 'select':
				return $tag->has_option( 'multiple' ) ? 'checkbox' : 'select';
			case 'checkbox':
				return $tag->has_option( 'exclusive' ) ? 'radio' : 'checkbox';
			case 'radio':
				return 'radio';
			case 'acceptance':
				return 'consent';
			case 'hidden':
				return 'hidden';
			case 'file':
				return $registry->get( 'file_upload' ) ? 'file_upload' : '';
			case 'fs_phone':
				return 'phone';
			case 'fs_country':
				return 'country';
			default:
				return ''; // quiz, CAPTCHA, reCAPTCHA, Turnstile, Stripe, ...
		}
	}

	/**
	 * A Contact Form 7 mail as a Form Studio notification.
	 *
	 * @param array  $mail Mail property.
	 * @param string $name Notification name.
	 * @param array  $map  Field name => Form Studio field ID.
	 * @return array
	 */
	private static function notification( array $mail, $name, array $map ) {
		$tags   = static function ( $text ) use ( $map ) {
			return self::mail_tags( (string) $text, $map );
		};
		$sender = isset( $mail['sender'] ) ? (string) $mail['sender'] : '';
		$from   = array( '', trim( $sender ) );
		if ( preg_match( '/^(.*)<([^>]+)>\s*$/', $sender, $m ) ) {
			$from = array( trim( $m[1] ), trim( $m[2] ) );
		}
		$reply_to = '';
		if ( isset( $mail['additional_headers'] ) && preg_match( '/^\s*Reply-To:\s*(.+)$/mi', (string) $mail['additional_headers'], $m ) ) {
			$reply_to = trim( $m[1] );
		}
		$out = FStudio_Form_Store::default_notification();
		return array_merge(
			$out,
			array(
				'name'       => $name,
				'to'         => $tags( isset( $mail['recipient'] ) ? $mail['recipient'] : $out['to'] ),
				'subject'    => $tags( isset( $mail['subject'] ) ? $mail['subject'] : $out['subject'] ),
				'from_name'  => '' !== $from[0] ? $tags( $from[0] ) : $out['from_name'],
				'from_email' => '' !== $from[1] ? $tags( $from[1] ) : $out['from_email'],
				'reply_to'   => $tags( $reply_to ),
				'message'    => $tags( isset( $mail['body'] ) ? $mail['body'] : $out['message'] ),
			)
		);
	}

	/**
	 * Contact Form 7 mail-tags as Form Studio smart tags: [your-name] → {field:1},
	 * [_site_title] → {site_name}. Unknown special tags are dropped.
	 *
	 * @param string $text Text with mail-tags.
	 * @param array  $map  Field name => Form Studio field ID.
	 * @return string
	 */
	public static function mail_tags( $text, array $map ) {
		$special = array(
			'_site_title'        => '{site_name}',
			'_site_url'          => '{site_url}',
			'_site_admin_email'  => '{admin_email}',
			'_url'               => '{page_url}',
			'_post_url'          => '{page_url}',
			'_post_title'        => '{page_title}',
			'_remote_ip'         => '{user_ip}',
			'_date'              => '{date}',
			'_user_email'        => '{user_email}',
			'_user_display_name' => '{user_display_name}',
			'_serial_number'     => '{entry_id}',
		);
		return (string) preg_replace_callback(
			'/\[\s*(?:_raw_|_format_)?([A-Za-z_][0-9A-Za-z:._-]*)\s*\]/',
			static function ( $m ) use ( $map, $special ) {
				if ( isset( $map[ $m[1] ] ) ) {
					return '{field:' . (int) $map[ $m[1] ] . '}';
				}
				if ( isset( $special[ $m[1] ] ) ) {
					return $special[ $m[1] ];
				}
				return '_' === $m[1][0] ? '' : $m[0];
			},
			$text
		);
	}
}
