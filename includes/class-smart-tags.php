<?php
/**
 * Smart tags: {field:3}, {all_fields}, {user_email}, {query:utm_source} …
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Smart_Tags {

	/**
	 * Tags offered in the builder's tag picker (field tags are added there).
	 *
	 * @return array<string,string>
	 */
	public static function general() {
		return apply_filters(
			'formstudio_smart_tags',
			array(
				'all_fields'        => __( 'All fields', 'plugova-form-studio' ),
				'form_title'        => __( 'Form title', 'plugova-form-studio' ),
				'entry_id'          => __( 'Entry ID', 'plugova-form-studio' ),
				'entry_url'         => __( 'Link to the entry (admin)', 'plugova-form-studio' ),
				'site_name'         => __( 'Site name', 'plugova-form-studio' ),
				'site_url'          => __( 'Site URL', 'plugova-form-studio' ),
				'admin_email'       => __( 'Site admin email', 'plugova-form-studio' ),
				'date'              => __( 'Date', 'plugova-form-studio' ),
				'page_url'          => __( 'Page URL', 'plugova-form-studio' ),
				'user_ip'           => __( 'Visitor IP', 'plugova-form-studio' ),
				'user_email'        => __( 'Logged-in user email', 'plugova-form-studio' ),
				'user_display_name' => __( 'Logged-in user name', 'plugova-form-studio' ),
			)
		);
	}

	/**
	 * Tags that make sense in default values (rendered before submit).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function replace_defaults( $text ) {
		if ( false === strpos( (string) $text, '{' ) ) {
			return $text;
		}
		return preg_replace_callback(
			'/\{([a-z_]+)(?::([^}]+))?\}/',
			static function ( $m ) {
				$v = self::common_tag( $m[1], isset( $m[2] ) ? $m[2] : '' );
				return null === $v ? $m[0] : $v;
			},
			$text
		);
	}

	/**
	 * Replace tags after a submission.
	 *
	 * @param string $text Text with tags.
	 * @param array  $ctx  form, values (id => value), visible (id => bool), entry_id, payment_total, page_url.
	 * @param string $mode html | text | url | email.
	 * @return string
	 */
	public static function replace( $text, array $ctx, $mode = 'text' ) {
		$text = (string) $text;
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		$ctx += array(
			'values'        => array(),
			'visible'       => array(),
			'entry_id'      => 0,
			'payment_total' => 0,
			'page_url'      => '',
		);

		return preg_replace_callback(
			'/\{([a-z_]+)(?::([^}]+))?\}/',
			static function ( $m ) use ( $ctx, $mode ) {
				$tag = $m[1];
				$arg = isset( $m[2] ) ? $m[2] : '';

				if ( 'all_fields' === $tag ) {
					return self::all_fields( $ctx, 'html' === $mode ? 'html' : 'text' );
				}

				$value = self::entry_tag( $tag, $arg, $ctx, $mode );
				if ( null === $value ) {
					$value = self::common_tag( $tag, $arg, $ctx );
				}
				if ( null === $value ) {
					/**
					 * Value for a tag this plugin does not know; null leaves it untouched.
					 */
					$value = apply_filters( 'formstudio_smart_tag_value', null, $tag, $arg, $ctx, $mode );
				}
				if ( null === $value ) {
					return $m[0];
				}

				switch ( $mode ) {
					case 'html':
						return 'field' === $tag ? $value : nl2br( esc_html( $value ) );
					case 'url':
						return rawurlencode( $value );
					case 'email':
						return str_replace( array( "\r", "\n" ), ' ', $value );
				}
				return $value;
			},
			$text
		);
	}

	/**
	 * @return string|null
	 */
	private static function entry_tag( $tag, $arg, array $ctx, $mode ) {
		$form = $ctx['form'];
		switch ( $tag ) {
			case 'field':
			case 'field_label':
				foreach ( $form['fields'] as $f ) {
					if ( (int) $f['id'] !== (int) $arg ) {
						continue;
					}
					if ( 'field_label' === $tag ) {
						return $f['label'];
					}
					if ( empty( $ctx['visible'][ $f['id'] ] ) || ! isset( $ctx['values'][ $f['id'] ] ) ) {
						return '';
					}
					$obj = formstudio()->fields->get( $f['type'] );
					return 'html' === $mode ? $obj->format_html( $ctx['values'][ $f['id'] ], $f ) : $obj->format_text( $ctx['values'][ $f['id'] ], $f );
				}
				return '';
			case 'form_title':
				return $form['title'];
			case 'form_id':
				return (string) $form['id'];
			case 'entry_id':
				return (string) $ctx['entry_id'];
			case 'entry_url':
				return $ctx['entry_id'] ? admin_url( 'admin.php?page=formstudio-entries&view=entry&entry_id=' . (int) $ctx['entry_id'] ) : '';
			case 'page_url':
				return $ctx['page_url'];
		}
		return null;
	}

	/**
	 * Tags that do not depend on a submission.
	 *
	 * @return string|null
	 */
	private static function common_tag( $tag, $arg, array $ctx = array() ) {
		$user = wp_get_current_user();
		switch ( $tag ) {
			case 'site_name':
				return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			case 'site_url':
				return home_url( '/' );
			case 'admin_email':
				return get_option( 'admin_email' );
			case 'date':
				return date_i18n( get_option( 'date_format' ) );
			case 'user_ip':
				return FStudio_Submission::client_ip();
			case 'user_id':
				return $user->ID ? (string) $user->ID : '';
			case 'user_email':
				return $user->ID ? $user->user_email : '';
			case 'user_display_name':
				return $user->ID ? $user->display_name : '';
			case 'user_first_name':
				return $user->ID ? $user->first_name : '';
			case 'user_last_name':
				return $user->ID ? $user->last_name : '';
			case 'page_title':
				return is_singular() ? get_the_title() : '';
			case 'page_url':
				return isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( home_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) ) : '';
			case 'query':
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only prefill.
				return isset( $_GET[ $arg ] ) && is_scalar( $_GET[ $arg ] ) ? sanitize_text_field( wp_unslash( $_GET[ $arg ] ) ) : '';
		}
		return null;
	}

	/**
	 * Every visible, non-empty field as a table (HTML) or "Label: value" lines.
	 *
	 * @param array  $ctx  Context.
	 * @param string $mode html|text.
	 * @return string
	 */
	public static function all_fields( array $ctx, $mode ) {
		$registry = formstudio()->fields;
		$rows     = array();
		foreach ( $ctx['form']['fields'] as $f ) {
			$obj = $registry->get( $f['type'] );
			if ( ! $obj || ! $obj->has_input || empty( $ctx['visible'][ $f['id'] ] ) || ! isset( $ctx['values'][ $f['id'] ] ) || $obj->is_empty( $ctx['values'][ $f['id'] ] ) ) {
				continue;
			}
			$rows[] = array(
				$f['label'] ? $f['label'] : $obj->name,
				'html' === $mode ? $obj->format_html( $ctx['values'][ $f['id'] ], $f ) : $obj->format_text( $ctx['values'][ $f['id'] ], $f ),
			);
		}
		if ( $ctx['payment_total'] > 0 ) {
			$rows[] = array( __( 'Total', 'plugova-form-studio' ), FStudio_Settings::format_amount( $ctx['payment_total'] ) );
		}

		if ( 'html' !== $mode ) {
			$out = '';
			foreach ( $rows as $r ) {
				$out .= $r[0] . ":\n" . $r[1] . "\n\n";
			}
			return trim( $out );
		}

		$out = '<table class="fs-all-fields" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse">';
		foreach ( $rows as $r ) {
			$out .= '<tr><td style="padding:10px 12px;background:#f6f7f9;border-bottom:1px solid #e3e5e8;font-weight:600;width:35%;vertical-align:top">' . esc_html( $r[0] ) . '</td>';
			$out .= '<td style="padding:10px 12px;border-bottom:1px solid #e3e5e8;vertical-align:top">' . $r[1] . '</td></tr>';
		}
		return $out . '</table>';
	}
}
