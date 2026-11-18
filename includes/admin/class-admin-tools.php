<?php
/**
 * Tools: export forms to JSON and import them on another site.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Admin_Tools {

	public static function page() {
		$forms = FStudio_Form_Store::all();
		FStudio_Admin::open( 'formstudio-tools', __( 'Tools', 'plugova-form-studio' ), __( 'Move forms between sites.', 'plugova-form-studio' ) );
		?>
		<div class="fs-grid-2">
			<section class="fs-card">
				<div class="fs-card-icon"><span class="dashicons dashicons-download"></span></div>
				<h2 class="fs-card-title"><?php esc_html_e( 'Export forms', 'plugova-form-studio' ); ?></h2>
				<p class="fs-muted"><?php esc_html_e( 'Download forms with their settings, emails and confirmations as a file you can import on another site. Entries are not included.', 'plugova-form-studio' ); ?></p>
				<?php if ( $forms ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="fstudio_export_forms">
						<?php wp_nonce_field( 'fstudio_export_forms' ); ?>
						<ul class="fs-check-list">
							<?php foreach ( $forms as $p ) : ?>
								<li><label class="fs-check"><input type="checkbox" name="form_ids[]" value="<?php echo (int) $p->ID; ?>" checked> <?php echo esc_html( $p->post_title ); ?></label></li>
							<?php endforeach; ?>
						</ul>
						<button class="fs-btn fs-btn-primary"><span class="dashicons dashicons-download"></span><?php esc_html_e( 'Download export file', 'plugova-form-studio' ); ?></button>
					</form>
				<?php else : ?>
					<p class="fs-muted"><?php esc_html_e( 'No forms to export yet.', 'plugova-form-studio' ); ?></p>
				<?php endif; ?>
			</section>

			<section class="fs-card">
				<div class="fs-card-icon"><span class="dashicons dashicons-upload"></span></div>
				<h2 class="fs-card-title"><?php esc_html_e( 'Import forms', 'plugova-form-studio' ); ?></h2>
				<p class="fs-muted"><?php esc_html_e( 'Choose a Form Studio export file (.json). Imported forms are added next to your existing ones.', 'plugova-form-studio' ); ?></p>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fstudio_import_forms">
					<?php wp_nonce_field( 'fstudio_import_forms' ); ?>
					<label class="fs-dropzone">
						<span class="dashicons dashicons-media-code"></span>
						<span class="fs-dropzone-text"><?php esc_html_e( 'Choose a .json file', 'plugova-form-studio' ); ?></span>
						<input type="file" name="import" accept=".json,application/json" required>
					</label>
					<button class="fs-btn fs-btn-primary"><?php esc_html_e( 'Import', 'plugova-form-studio' ); ?></button>
				</form>
			</section>
			<?php
			if ( FStudio_CF7::active() ) {
				FStudio_Admin_CF7::import_card();
			}
			?>
		</div>
		<?php
		FStudio_Admin::close();
	}

	public static function export() {
		FStudio_Admin::check_capability();
		check_admin_referer( 'fstudio_export_forms' );
		$ids   = isset( $_POST['form_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['form_ids'] ) ) : array();
		$forms = array();
		foreach ( $ids as $id ) {
			$form = FStudio_Form_Store::get( $id );
			if ( $form ) {
				$forms[] = array(
					'title'    => $form['title'],
					'fields'   => $form['fields'],
					'settings' => $form['settings'],
					'next_id'  => $form['next_id'],
				);
			}
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="formstudio-forms-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode(
			array(
				'formstudio' => FSTUDIO_VERSION,
				'forms'      => $forms,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		exit;
	}

	public static function import() {
		FStudio_Admin::check_capability();
		check_admin_referer( 'fstudio_import_forms' );
		$data = null;
		// Only a .json file that PHP received in this request, up to 5 MB; its temporary path is checked with is_uploaded_file().
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a server path set by PHP, validated by is_uploaded_file().
		$file = isset( $_FILES['import'] ) && is_array( $_FILES['import'] ) ? $_FILES['import'] : array();
		$tmp  = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		// phpcs:enable
		$name = isset( $file['name'] ) && is_string( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		$ok   = '' !== $tmp && is_uploaded_file( $tmp ) && isset( $file['error'] ) && UPLOAD_ERR_OK === (int) $file['error']
			&& 'json' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) && (int) filesize( $tmp ) <= 5 * MB_IN_BYTES;
		$forms = array();
		if ( $ok ) {
			// json_decode() only parses the file; every form in it is sanitised on the next line.
			$data  = json_decode( (string) file_get_contents( $tmp ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary file.
			$forms = self::sanitize_import( $data );
		}
		if ( ! $forms ) {
			wp_safe_redirect( FStudio_Admin::url( 'formstudio-tools', array( 'fs_notice' => 'import_bad' ) ) );
			exit;
		}
		foreach ( $forms as $form ) {
			FStudio_Form_Store::create( $form['title'], $form['data'], true );
		}
		wp_safe_redirect( FStudio_Admin::url( 'formstudio', array( 'fs_notice' => 'imported' ) ) );
		exit;
	}

	/**
	 * The forms of a decoded export file, each with a plain-text title and sanitised by FStudio_Form_Store::sanitize().
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array[] title, data.
	 */
	public static function sanitize_import( $data ) {
		if ( ! is_array( $data ) || empty( $data['formstudio'] ) || empty( $data['forms'] ) || ! is_array( $data['forms'] ) ) {
			return array();
		}
		$out = array();
		foreach ( $data['forms'] as $form ) {
			if ( ! is_array( $form ) ) {
				continue;
			}
			$title = isset( $form['title'] ) && is_scalar( $form['title'] ) ? sanitize_text_field( (string) $form['title'] ) : '';
			$out[] = array(
				'title' => '' !== $title ? $title : __( 'Imported form', 'plugova-form-studio' ),
				'data'  => FStudio_Form_Store::sanitize( $form ),
			);
		}
		return $out;
	}
}
