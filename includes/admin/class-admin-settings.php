<?php
/**
 * Settings screen, drawn from FStudio_Settings::schema().
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Admin_Settings {

	/**
	 * Tabs that are part of Pro, shown locked in the menu until Pro is active.
	 */
	private static function pro_teasers() {
		return array(
			'payments' => array( __( 'Payments', 'plugova-form-studio' ), 'money-alt' ),
			'uploads'  => array( __( 'File uploads', 'plugova-form-studio' ), 'upload' ),
		);
	}

	public static function page() {
		$schema = FStudio_Settings::schema();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which settings tab to show.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
		if ( ! isset( $schema[ $tab ] ) ) {
			$tab = 'general';
		}
		$section = $schema[ $tab ];
		$values  = FStudio_Settings::all();

		FStudio_Admin::open( 'formstudio-settings', __( 'Settings', 'plugova-form-studio' ), __( 'Site-wide options for every form.', 'plugova-form-studio' ) );
		?>
		<div class="fs-settings-layout">
			<nav class="fs-card fs-side-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'plugova-form-studio' ); ?>">
				<?php foreach ( $schema as $key => $s ) : ?>
					<a href="<?php echo esc_url( FStudio_Admin::url( 'formstudio-settings', array( 'tab' => $key ) ) ); ?>" class="<?php echo $key === $tab ? 'is-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>>
						<span class="dashicons dashicons-<?php echo esc_attr( isset( $s['icon'] ) ? $s['icon'] : 'admin-generic' ); ?>"></span><?php echo esc_html( $s['title'] ); ?>
					</a>
				<?php endforeach; ?>
				<?php foreach ( self::pro_teasers() as $key => $t ) : ?>
					<?php if ( ! isset( $schema[ $key ] ) ) : ?>
						<a href="<?php echo esc_url( FStudio_Admin::url( 'formstudio-upgrade' ) ); ?>" class="is-locked"><span class="dashicons dashicons-<?php echo esc_attr( $t[1] ); ?>"></span><?php echo esc_html( $t[0] ); ?><?php echo wp_kses_post( FStudio_Admin::pro_badge() ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			</nav>

			<div class="fs-card fs-settings-panel">
				<div class="fs-panel-head">
					<h2><?php echo esc_html( $section['title'] ); ?></h2>
					<?php if ( ! empty( $section['description'] ) ) : ?>
						<p><?php echo esc_html( $section['description'] ); ?></p>
					<?php endif; ?>
				</div>

				<?php
				if ( ! empty( $section['render'] ) && is_callable( $section['render'] ) ) {
					call_user_func( $section['render'] );
				}
				if ( ! empty( $section['fields'] ) ) :
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fs-settings-form">
						<input type="hidden" name="action" value="fstudio_save_settings">
						<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
						<?php wp_nonce_field( 'fstudio_save_settings' ); ?>
						<div class="fs-fields-stack">
							<?php
							foreach ( $section['fields'] as $f ) {
								self::field( $f, $values );
							}
							?>
						</div>
						<div class="fs-form-footer">
							<button type="submit" class="fs-btn fs-btn-primary"><?php esc_html_e( 'Save changes', 'plugova-form-studio' ); ?></button>
						</div>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
		FStudio_Admin::close();
	}

	/**
	 * One settings control.
	 *
	 * @param array $f      Field definition.
	 * @param array $values Current settings.
	 */
	public static function field( array $f, array $values ) {
		$type = $f['type'];
		if ( 'heading' === $type ) {
			echo '<div class="fs-field-heading"><h3>' . esc_html( $f['label'] ) . '</h3>';
			if ( ! empty( $f['help'] ) ) {
				echo '<p>' . esc_html( $f['help'] );
				if ( ! empty( $f['link'] ) ) {
					echo ' <a href="' . esc_url( $f['link'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get keys', 'plugova-form-studio' ) . ' ↗</a>';
				}
				echo '</p>';
			}
			echo '</div>';
			return;
		}

		$key   = $f['key'];
		$id    = 'fs-set-' . $key;
		$value = isset( $f['value'] ) ? $f['value'] : ( isset( $values[ $key ] ) ? $values[ $key ] : '' );
		$help  = ! empty( $f['help'] ) ? '<p class="fs-help">' . esc_html( $f['help'] ) . '</p>' : '';

		if ( 'toggle' === $type ) {
			printf(
				'<div class="fs-field-row fs-field-toggle"><div class="fs-toggle-text"><label class="fs-label" for="%1$s">%2$s</label>%3$s</div><label class="fs-switch%6$s"><input type="checkbox" id="%1$s" name="settings[%4$s]" value="1"%5$s><span aria-hidden="true"></span></label></div>',
				esc_attr( $id ),
				esc_html( $f['label'] ),
				wp_kses_post( $help ),
				esc_attr( $key ),
				checked( $value, '1', false ),
				! empty( $f['danger'] ) ? ' is-danger' : ''
			);
			return;
		}

		echo '<div class="fs-field-row"><label class="fs-label" for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . '</label>';
		switch ( $type ) {
			case 'select':
				echo '<select class="fs-select" id="' . esc_attr( $id ) . '" name="settings[' . esc_attr( $key ) . ']">';
				foreach ( $f['choices'] as $v => $text ) {
					echo '<option value="' . esc_attr( $v ) . '"' . selected( $value, $v, false ) . '>' . esc_html( $text ) . '</option>';
				}
				echo '</select>';
				break;
			case 'copy':
				echo '<div class="fs-copy-field"><code id="' . esc_attr( $id ) . '">' . esc_html( $value ) . '</code><button type="button" class="fs-btn fs-btn-secondary fs-btn-sm fs-copy" data-copy="' . esc_attr( $value ) . '"><span class="dashicons dashicons-admin-page"></span>' . esc_html__( 'Copy', 'plugova-form-studio' ) . '</button></div>';
				break;
			default:
				$attrs = array(
					'type'         => in_array( $type, array( 'password', 'number' ), true ) ? $type : 'text',
					'id'           => $id,
					'name'         => 'settings[' . $key . ']',
					'value'        => $value,
					'class'        => 'fs-input',
					'autocomplete' => 'off',
					'placeholder'  => isset( $f['placeholder'] ) ? $f['placeholder'] : null,
					'step'         => isset( $f['step'] ) ? $f['step'] : null,
					'min'          => isset( $f['min'] ) ? $f['min'] : null,
					'max'          => isset( $f['max'] ) ? $f['max'] : null,
				);
				echo '<input' . FStudio_Field::attr_string( $attrs ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attr_string escapes.
		}
		echo wp_kses_post( $help ) . '</div>';
	}

	public static function save() {
		FStudio_Admin::check_capability();
		check_admin_referer( 'fstudio_save_settings' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( $_POST['tab'] ) : 'general';
		// All settings are single-line values; FStudio_Settings::update() then validates each one by its type (choice, number, email…).
		$values = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) : array();
		FStudio_Settings::update( $tab, $values );

		/**
		 * After a settings tab was saved; return extra query args for the redirect
		 * (e.g. the result of a connection test).
		 */
		$args = apply_filters(
			'formstudio_settings_saved',
			array(
				'tab'       => $tab,
				'fs_notice' => 'saved',
			),
			$tab
		);
		wp_safe_redirect( FStudio_Admin::url( 'formstudio-settings', $args ) );
		exit;
	}
}
