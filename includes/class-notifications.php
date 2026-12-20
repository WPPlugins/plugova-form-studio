<?php
/**
 * E-mail notifications sent after a submission.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Notifications {

	/**
	 * Send every enabled notification.
	 *
	 * @param array $form  Form.
	 * @param array $ctx   Submission context.
	 * @param bool  $force Ignore the enabled flag.
	 * @return int Number of e-mails handed to wp_mail successfully.
	 */
	public static function send_all( array $form, array $ctx, $force = false ) {
		$sent = 0;

		foreach ( $form['settings']['notifications'] as $n ) {
			if ( ! $n['enabled'] && ! $force ) {
				continue;
			}
			/**
			 * Filter a notification before it is sent; return false to skip it
			 * (add-ons use this for conditional sending).
			 */
			$n = apply_filters( 'formstudio_notification', $n, $form, $ctx );
			if ( ! $n ) {
				continue;
			}
			if ( self::send( $n, $form, $ctx ) ) {
				++$sent;
			} elseif ( $ctx['entry_id'] ) {
				/* translators: %s: notification name */
				FStudio_Entry_Store::add_note( $ctx['entry_id'], sprintf( __( 'The "%s" email could not be sent. Check your site\'s email setup.', 'plugova-form-studio' ), $n['name'] ), 0 );
			}
		}
		return $sent;
	}

	/**
	 * What send_all() would do, without sending anything (the builder's Test tab).
	 *
	 * @param array $form Form.
	 * @param array $ctx  Submission context.
	 * @return array[] name, to, subject, status: send, off, skipped (conditions) or no_address.
	 */
	public static function describe_all( array $form, array $ctx ) {
		$out = array();
		foreach ( $form['settings']['notifications'] as $n ) {
			$row = array(
				'name'    => $n['name'],
				'to'      => '',
				'subject' => '',
				'status'  => 'send',
			);
			if ( ! $n['enabled'] ) {
				$row['status'] = 'off';
			} else {
				/** This filter is documented in send_all(). */
				$n = apply_filters( 'formstudio_notification', $n, $form, $ctx );
				if ( ! $n ) {
					$row['status'] = 'skipped';
				} else {
					$to             = self::emails( FStudio_Smart_Tags::replace( $n['to'], $ctx, 'email' ) );
					$row['to']      = implode( ', ', $to );
					$row['subject'] = wp_strip_all_tags( FStudio_Smart_Tags::replace( $n['subject'], $ctx, 'email' ) );
					if ( ! $to ) {
						$row['status'] = 'no_address';
					}
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	private static function send( array $n, array $form, array $ctx ) {
		$to = self::emails( FStudio_Smart_Tags::replace( $n['to'], $ctx, 'email' ) );
		if ( ! $to ) {
			return false;
		}

		$html    = 'html' === FStudio_Settings::get( 'email_template' );
		$subject = wp_strip_all_tags( FStudio_Smart_Tags::replace( $n['subject'], $ctx, 'email' ) );
		$body    = FStudio_Smart_Tags::replace( $n['message'], $ctx, $html ? 'html' : 'text' );
		$body    = $html ? self::wrap( wpautop( $body ), $subject ) : wp_strip_all_tags( $body );

		$from_name  = FStudio_Smart_Tags::replace( $n['from_name'] ? $n['from_name'] : FStudio_Settings::get( 'email_from_name' ), $ctx, 'email' );
		$from_email = self::emails( FStudio_Smart_Tags::replace( $n['from_email'] ? $n['from_email'] : FStudio_Settings::get( 'email_from_address' ), $ctx, 'email' ) );
		$from_email = $from_email ? $from_email[0] : get_option( 'admin_email' );

		$headers   = array();
		$headers[] = 'From: ' . self::header_name( $from_name ? $from_name : get_bloginfo( 'name' ) ) . ' <' . $from_email . '>';
		if ( $html ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}
		foreach ( self::emails( FStudio_Smart_Tags::replace( $n['reply_to'], $ctx, 'email' ) ) as $email ) {
			$headers[] = 'Reply-To: ' . $email;
		}
		foreach ( self::emails( FStudio_Smart_Tags::replace( $n['cc'], $ctx, 'email' ) ) as $email ) {
			$headers[] = 'Cc: ' . $email;
		}
		foreach ( self::emails( FStudio_Smart_Tags::replace( $n['bcc'], $ctx, 'email' ) ) as $email ) {
			$headers[] = 'Bcc: ' . $email;
		}

		/**
		 * Files to attach (absolute paths).
		 */
		$attachments = apply_filters( 'formstudio_notification_attachments', array(), $n, $form, $ctx );

		return wp_mail( $to, $subject, $body, $headers, $attachments );
	}

	/**
	 * Split a comma/semicolon separated list and keep valid addresses.
	 *
	 * @param string $list Addresses.
	 * @return string[]
	 */
	public static function emails( $list ) {
		$out = array();
		foreach ( preg_split( '/[,;]+/', (string) $list ) as $email ) {
			$email = sanitize_email( trim( $email ) );
			if ( is_email( $email ) ) {
				$out[] = $email;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function header_name( $name ) {
		return '"' . str_replace( array( '"', "\r", "\n", '<', '>' ), '', wp_specialchars_decode( $name, ENT_QUOTES ) ) . '"';
	}

	/**
	 * Simple, widely compatible HTML e-mail layout.
	 *
	 * @param string $content Body HTML.
	 * @param string $title   Subject.
	 * @return string
	 */
	public static function wrap( $content, $title ) {
		$site = esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . esc_html( $title ) . '</title></head>'
			. '<body style="margin:0;padding:24px 12px;background:#f1f3f5;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1d2327;font-size:15px;line-height:1.55">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#ffffff;border-radius:8px;border:1px solid #e3e5e8">'
			. '<tr><td style="padding:28px 28px 8px">' . $content . '</td></tr>'
			. '<tr><td style="padding:16px 28px 24px;color:#8a9097;font-size:12px">' . sprintf( /* translators: %s: site name */ esc_html__( 'Sent by %s', 'plugova-form-studio' ), $site ) . '</td></tr>'
			. '</table></td></tr></table></body></html>';
		return apply_filters( 'formstudio_email_html', $html, $content, $title );
	}
}
