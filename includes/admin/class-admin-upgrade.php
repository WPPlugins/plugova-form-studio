<?php
/**
 * "Upgrade to Pro" screen shown in Form Studio Lite.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Admin_Upgrade {

	/**
	 * What Pro adds, for the comparison and the builder's upgrade dialog.
	 *
	 * @return array<string,array{0:string,1:string,2:string}> key => [icon, title, description]
	 */
	public static function features() {
		return array(
			'logic'    => array( 'randomize', __( 'Conditional logic', 'plugova-form-studio' ), __( 'Show or hide fields, send emails and pick thank-you messages based on answers.', 'plugova-form-studio' ) ),
			'steps'    => array( 'image-flip-vertical', __( 'Multi-step forms', 'plugova-form-studio' ), __( 'Split long forms into steps with a progress bar or numbered steps.', 'plugova-form-studio' ) ),
			'uploads'  => array( 'upload', __( 'File uploads', 'plugova-form-studio' ), __( 'Collect CVs, photos and documents, stored safely and attachable to emails.', 'plugova-form-studio' ) ),
			'payments' => array( 'money-alt', __( 'Payments with Stripe', 'plugova-form-studio' ), __( 'Sell products, take donations and show a live total. Cards and 3-D Secure.', 'plugova-form-studio' ) ),
			'fields'   => array( 'location', __( 'Advanced fields', 'plugova-form-studio' ), __( 'Address, date picker, website and star rating fields.', 'plugova-form-studio' ) ),
			'entries'  => array( 'list-view', __( 'Entry tools', 'plugova-form-studio' ), __( 'CSV export, private notes and starring on every entry.', 'plugova-form-studio' ) ),
			'templates' => array( 'layout', __( 'More templates', 'plugova-form-studio' ), __( 'Event registration, order form and job application, ready to go.', 'plugova-form-studio' ) ),
			'support'  => array( 'sos', __( 'Priority support & updates', 'plugova-form-studio' ), __( 'One-click updates in your dashboard and help from the team that built it.', 'plugova-form-studio' ) ),
		);
	}

	public static function page() {
		FStudio_Admin::open( 'formstudio-upgrade', __( 'Form Studio Pro', 'plugova-form-studio' ), __( 'Everything in Lite, plus the features growing sites need.', 'plugova-form-studio' ) );
		?>
		<section class="fs-card fs-hero">
			<div class="fs-hero-text">
				<span class="fs-pro-pill fs-pro-pill-lg">PRO</span>
				<h2><?php esc_html_e( 'Smarter forms that take payments', 'plugova-form-studio' ); ?></h2>
				<p><?php esc_html_e( 'Install the Form Studio Pro add-on next to this plugin and enter your license key. Your existing forms and entries stay exactly as they are.', 'plugova-form-studio' ); ?></p>
				<div class="fs-hero-actions">
					<a class="fs-btn fs-btn-upgrade fs-btn-lg" href="<?php echo esc_url( FStudio_Plugin::upgrade_url( 'upgrade-page' ) ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-star-filled"></span><?php esc_html_e( 'Get Form Studio Pro', 'plugova-form-studio' ); ?></a>
					<span class="fs-muted"><?php esc_html_e( 'Already bought it? Upload the Pro add-on under Plugins → Add New, then add your key in Settings → License.', 'plugova-form-studio' ); ?></span>
				</div>
			</div>
		</section>

		<div class="fs-feature-grid">
			<?php foreach ( self::features() as $f ) : ?>
				<div class="fs-card fs-feature">
					<span class="fs-feature-icon"><span class="dashicons dashicons-<?php echo esc_attr( $f[0] ); ?>"></span></span>
					<h3><?php echo esc_html( $f[1] ); ?></h3>
					<p><?php echo esc_html( $f[2] ); ?></p>
				</div>
			<?php endforeach; ?>
		</div>

		<section class="fs-card fs-card-flush">
			<table class="fs-compare">
				<thead><tr><th></th><th><?php esc_html_e( 'Lite', 'plugova-form-studio' ); ?></th><th><?php esc_html_e( 'Pro', 'plugova-form-studio' ); ?></th></tr></thead>
				<tbody>
					<?php
					$rows = array(
						array( __( 'Unlimited forms and entries', 'plugova-form-studio' ), true, true ),
						array( __( 'Drag-and-drop builder, 13 standard fields', 'plugova-form-studio' ), true, true ),
						array( __( 'Email notifications and confirmations', 'plugova-form-studio' ), true, true ),
						array( __( 'Honeypot, time trap and reCAPTCHA', 'plugova-form-studio' ), true, true ),
						array( __( 'Conditional logic', 'plugova-form-studio' ), false, true ),
						array( __( 'Multi-step forms', 'plugova-form-studio' ), false, true ),
						array( __( 'File uploads', 'plugova-form-studio' ), false, true ),
						array( __( 'Address, date, website, rating fields', 'plugova-form-studio' ), false, true ),
						array( __( 'Stripe payments', 'plugova-form-studio' ), false, true ),
						array( __( 'CSV export, notes, starring', 'plugova-form-studio' ), false, true ),
					);
					foreach ( $rows as $r ) :
						?>
						<tr>
							<td><?php echo esc_html( $r[0] ); ?></td>
							<td><?php echo $r[1] ? '<span class="dashicons dashicons-yes fs-yes"></span>' : '<span class="dashicons dashicons-minus fs-no"></span>'; ?></td>
							<td><span class="dashicons dashicons-yes fs-yes"></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
		<?php
		FStudio_Admin::close();
	}
}
