<?php
/**
 * Admin menus, the shared screen layout and form actions.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'admin_title', array( $this, 'admin_title' ), 10, 2 );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FSTUDIO_FILE ), array( $this, 'plugin_links' ) );

		add_action( 'admin_init', array( 'FStudio_Admin_Entries', 'maybe_bulk' ) );
		add_action( 'admin_post_fstudio_new_form', array( $this, 'new_form' ) );
		add_action( 'admin_post_fstudio_form_action', array( $this, 'form_action' ) );
		add_action( 'admin_post_fstudio_entry_action', array( 'FStudio_Admin_Entries', 'handle_action' ) );
		add_action( 'admin_post_fstudio_save_settings', array( 'FStudio_Admin_Settings', 'save' ) );
		add_action( 'admin_post_fstudio_export_forms', array( 'FStudio_Admin_Tools', 'export' ) );
		add_action( 'admin_post_fstudio_import_forms', array( 'FStudio_Admin_Tools', 'import' ) );
		add_action( 'wp_ajax_fstudio_save_form', array( 'FStudio_Admin_Builder', 'ajax_save' ) );
		add_action( 'wp_ajax_fstudio_create_page', array( 'FStudio_Admin_Builder', 'ajax_create_page' ) );
	}

	public function menu() {
		$cap = FStudio_Plugin::capability();

		add_menu_page( __( 'Form Studio', 'plugova-form-studio' ), __( 'Form Studio', 'plugova-form-studio' ), $cap, 'formstudio', array( $this, 'forms_page' ), 'dashicons-feedback', 58 );
		add_submenu_page( 'formstudio', __( 'All Forms', 'plugova-form-studio' ), __( 'All Forms', 'plugova-form-studio' ), $cap, 'formstudio', array( $this, 'forms_page' ) );
		add_submenu_page( 'formstudio', __( 'Add New Form', 'plugova-form-studio' ), __( 'Add New', 'plugova-form-studio' ), $cap, 'formstudio-new', array( $this, 'new_page' ) );

		// Only for people who see the menu: this runs on every admin page.
		$unread = current_user_can( $cap ) ? FStudio_Entry_Store::unread_count() : 0;
		$badge  = $unread ? ' <span class="awaiting-mod">' . (int) $unread . '</span>' : '';
		add_submenu_page( 'formstudio', __( 'Entries', 'plugova-form-studio' ), __( 'Entries', 'plugova-form-studio' ) . $badge, $cap, 'formstudio-entries', array( 'FStudio_Admin_Entries', 'page' ) );

		/**
		 * Add-ons register their own screens here (between Entries and Settings).
		 */
		do_action( 'formstudio_admin_menu', $cap );

		add_submenu_page( 'formstudio', __( 'Settings', 'plugova-form-studio' ), __( 'Settings', 'plugova-form-studio' ), $cap, 'formstudio-settings', array( 'FStudio_Admin_Settings', 'page' ) );
		add_submenu_page( 'formstudio', __( 'Tools', 'plugova-form-studio' ), __( 'Tools', 'plugova-form-studio' ), $cap, 'formstudio-tools', array( 'FStudio_Admin_Tools', 'page' ) );
		if ( ! FStudio_Plugin::is_pro() ) {
			add_submenu_page( 'formstudio', __( 'Upgrade to Pro', 'plugova-form-studio' ), '<span class="fs-menu-upgrade">' . esc_html__( 'Upgrade to Pro', 'plugova-form-studio' ) . '</span>', $cap, 'formstudio-upgrade', array( 'FStudio_Admin_Upgrade', 'page' ) );
		}

		// Registered without a parent so it has a URL but no menu item.
		add_submenu_page( '', __( 'Form Builder', 'plugova-form-studio' ), '', $cap, 'formstudio-builder', array( 'FStudio_Admin_Builder', 'page' ) );
	}

	private static function current_page() {
		return isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which admin screen this is.
	}

	public function admin_title( $title, $original ) {
		if ( 'formstudio-builder' === self::current_page() ) {
			return __( 'Form Builder', 'plugova-form-studio' ) . ' ‹ ' . get_bloginfo( 'name' );
		}
		return $title;
	}

	public function body_class( $classes ) {
		$page = self::current_page();
		if ( 0 === strpos( $page, 'formstudio' ) && 'formstudio-builder' !== $page ) {
			$classes .= ' fs-admin-screen';
		}
		return $classes;
	}

	public function plugin_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'formstudio-settings' ) ) . '">' . esc_html__( 'Settings', 'plugova-form-studio' ) . '</a>' );
		if ( ! FStudio_Plugin::is_pro() ) {
			$links[] = '<a href="' . esc_url( FStudio_Plugin::upgrade_url( 'plugins-list' ) ) . '" target="_blank" style="color:#1a7f37;font-weight:600">' . esc_html__( 'Get Pro', 'plugova-form-studio' ) . '</a>';
		}
		return $links;
	}

	public function assets( $hook ) {
		$page = self::current_page();
		if ( 0 !== strpos( $page, 'formstudio' ) ) {
			return;
		}
		wp_enqueue_style( 'fstudio-admin', FSTUDIO_URL . 'assets/css/admin.css', array( 'dashicons' ), FSTUDIO_VERSION );
		wp_enqueue_script( 'fstudio-admin', FSTUDIO_URL . 'assets/js/admin.js', array( 'jquery' ), FSTUDIO_VERSION, true );
		wp_localize_script(
			'fstudio-admin',
			'fstudioAdmin',
			array(
				'copied' => __( 'Copied!', 'plugova-form-studio' ),
			)
		);

		if ( 'formstudio-builder' === $page ) {
			FStudio_Admin_Builder::enqueue();
		}
	}

	public static function url( $page, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	public static function check( $action ) {
		self::check_capability();
		check_admin_referer( $action );
	}

	/**
	 * Stop unless the user may manage forms. Handlers call check_admin_referer() themselves next.
	 */
	public static function check_capability() {
		if ( ! current_user_can( FStudio_Plugin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'plugova-form-studio' ), 403 );
		}
	}

	/* ---------------------------------------------------------------------
	 * Shared layout
	 * ------------------------------------------------------------------ */

	/**
	 * Top navigation items: page slug => label.
	 */
	private static function nav() {
		return apply_filters(
			'formstudio_admin_nav',
			array(
				'formstudio'          => __( 'Forms', 'plugova-form-studio' ),
				'formstudio-entries'  => __( 'Entries', 'plugova-form-studio' ),
				'formstudio-settings' => __( 'Settings', 'plugova-form-studio' ),
				'formstudio-tools'    => __( 'Tools', 'plugova-form-studio' ),
			)
		);
	}

	/**
	 * Open a Form Studio screen: app bar, page title and action buttons.
	 *
	 * @param string $active   Nav item to highlight.
	 * @param string $title    Page title.
	 * @param string $subtitle One line under the title.
	 * @param string $actions  Escaped HTML for the buttons on the right.
	 */
	public static function open( $active, $title, $subtitle = '', $actions = '' ) {
		$pro = FStudio_Plugin::is_pro();
		?>
		<div class="fs-app">
			<header class="fs-appbar">
				<a class="fs-brand" href="<?php echo esc_url( self::url( 'formstudio' ) ); ?>">
					<span class="fs-brand-mark"><span class="dashicons dashicons-feedback"></span></span>
					<span class="fs-brand-name">Form Studio</span>
					<span class="fs-brand-tier<?php echo $pro ? ' is-pro' : ''; ?>"><?php echo $pro ? esc_html__( 'PRO', 'plugova-form-studio' ) : esc_html__( 'LITE', 'plugova-form-studio' ); ?></span>
				</a>
				<nav class="fs-nav" aria-label="<?php esc_attr_e( 'Form Studio', 'plugova-form-studio' ); ?>">
					<?php foreach ( self::nav() as $slug => $label ) : ?>
						<a href="<?php echo esc_url( self::url( $slug ) ); ?>" class="<?php echo $slug === $active ? 'is-active' : ''; ?>"<?php echo $slug === $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
				<div class="fs-appbar-end">
					<?php if ( ! $pro ) : ?>
						<a class="fs-btn fs-btn-upgrade" href="<?php echo esc_url( self::url( 'formstudio-upgrade' ) ); ?>"><span class="dashicons dashicons-star-filled"></span><?php esc_html_e( 'Upgrade to Pro', 'plugova-form-studio' ); ?></a>
					<?php endif; ?>
				</div>
			</header>
			<hr class="wp-header-end">
			<main class="fs-main">
				<div class="fs-pagehead">
					<div>
						<h1 class="fs-pagehead-title"><?php echo esc_html( $title ); ?></h1>
						<?php if ( $subtitle ) : ?>
							<p class="fs-pagehead-sub"><?php echo esc_html( $subtitle ); ?></p>
						<?php endif; ?>
					</div>
					<?php if ( $actions ) : ?>
						<div class="fs-pagehead-actions"><?php echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller. ?></div>
					<?php endif; ?>
				</div>
				<?php self::notices(); ?>
		<?php
	}

	public static function close() {
		echo '</main></div>';
	}

	/**
	 * A small "PRO" pill for locked features.
	 */
	public static function pro_badge() {
		return '<span class="fs-pro-pill">PRO</span>';
	}

	/**
	 * Print a notice passed through ?fs_notice=.
	 */
	public static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which notice to show after a redirect.
		$key      = isset( $_GET['fs_notice'] ) ? sanitize_key( $_GET['fs_notice'] ) : '';
		$messages = apply_filters(
			'formstudio_admin_notices',
			array(
				'trashed'    => array( 'success', __( 'Form moved to the trash.', 'plugova-form-studio' ) ),
				'duplicated' => array( 'success', __( 'Form duplicated.', 'plugova-form-studio' ) ),
				'saved'      => array( 'success', __( 'Settings saved.', 'plugova-form-studio' ) ),
				'updated'    => array( 'success', __( 'Entries updated.', 'plugova-form-studio' ) ),
				'deleted'    => array( 'success', __( 'Entries deleted permanently.', 'plugova-form-studio' ) ),
				'resent'     => array( 'success', __( 'Notifications sent again.', 'plugova-form-studio' ) ),
				'imported'   => array( 'success', __( 'Forms imported.', 'plugova-form-studio' ) ),
				'import_bad' => array( 'error', __( 'That file is not a Form Studio export.', 'plugova-form-studio' ) ),
				'locked'     => array( 'info', __( 'That template is part of Form Studio Pro.', 'plugova-form-studio' ) ),
			)
		);
		if ( isset( $messages[ $key ] ) ) {
			self::alert( $messages[ $key ][0], $messages[ $key ][1] );
		}
		/**
		 * Print extra notices at the top of Form Studio screens.
		 */
		do_action( 'formstudio_admin_notices_print' );
	}

	/**
	 * @param string $type    success|error|info|warning.
	 * @param string $message Plain text.
	 */
	public static function alert( $type, $message ) {
		$icons = array(
			'success' => 'yes-alt',
			'error'   => 'warning',
			'warning' => 'warning',
			'info'    => 'info-outline',
		);
		printf(
			'<div class="fs-alert fs-alert-%1$s" role="status"><span class="dashicons dashicons-%2$s"></span><span>%3$s</span></div>',
			esc_attr( $type ),
			esc_attr( isset( $icons[ $type ] ) ? $icons[ $type ] : 'info-outline' ),
			esc_html( $message )
		);
	}

	/* ---------------------------------------------------------------------
	 * All forms
	 * ------------------------------------------------------------------ */

	public function forms_page() {
		$table = new FStudio_Admin_Forms_Table();
		$table->prepare_items();
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search box value.

		self::open(
			'formstudio',
			__( 'Forms', 'plugova-form-studio' ),
			__( 'Build forms, then add them to any page with the shortcode or the Form Studio block.', 'plugova-form-studio' ),
			'<a class="fs-btn fs-btn-primary" href="' . esc_url( self::url( 'formstudio-new' ) ) . '"><span class="dashicons dashicons-plus-alt2"></span>' . esc_html__( 'Add New', 'plugova-form-studio' ) . '</a>'
		);

		if ( ! $table->has_items() && '' === $search ) {
			?>
			<div class="fs-card fs-empty">
				<div class="fs-empty-icon"><span class="dashicons dashicons-feedback"></span></div>
				<h2><?php esc_html_e( 'Create your first form', 'plugova-form-studio' ); ?></h2>
				<p><?php esc_html_e( 'Pick a template or start blank, drag in the fields you need, then paste the shortcode or add the Form Studio block to any page.', 'plugova-form-studio' ); ?></p>
				<a class="fs-btn fs-btn-primary fs-btn-lg" href="<?php echo esc_url( self::url( 'formstudio-new' ) ); ?>"><?php esc_html_e( 'Create a form', 'plugova-form-studio' ); ?></a>
			</div>
			<?php
		} else {
			?>
			<div class="fs-card fs-card-flush">
				<div class="fs-toolbar">
					<span class="fs-toolbar-count">
						<?php
						/* translators: %s: number of forms */
						echo esc_html( sprintf( _n( '%s form', '%s forms', $table->total_items(), 'plugova-form-studio' ), number_format_i18n( $table->total_items() ) ) );
						?>
					</span>
					<form method="get" class="fs-search">
						<input type="hidden" name="page" value="formstudio">
						<span class="dashicons dashicons-search"></span>
						<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search forms…', 'plugova-form-studio' ); ?>" aria-label="<?php esc_attr_e( 'Search forms', 'plugova-form-studio' ); ?>">
					</form>
				</div>
				<?php $table->display(); ?>
			</div>
			<?php
		}
		self::close();
	}

	public function form_action() {
		$id = isset( $_REQUEST['form_id'] ) ? absint( $_REQUEST['form_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Needed to name the nonce; check_admin_referer() runs next.
		self::check_capability();
		check_admin_referer( 'fstudio_form_' . $id );
		$do     = isset( $_REQUEST['do'] ) ? sanitize_key( $_REQUEST['do'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified by check_admin_referer() above.
		$notice = '';
		if ( 'duplicate' === $do ) {
			FStudio_Form_Store::duplicate( $id );
			$notice = 'duplicated';
		} elseif ( 'trash' === $do ) {
			FStudio_Form_Store::trash( $id );
			$notice = 'trashed';
		}
		wp_safe_redirect( self::url( 'formstudio', array( 'fs_notice' => $notice ) ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Add new (template picker)
	 * ------------------------------------------------------------------ */

	public function new_page() {
		self::open( 'formstudio', __( 'Create a form', 'plugova-form-studio' ), __( 'Name your form and pick a starting point. You can change everything later.', 'plugova-form-studio' ) );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fs-new-form">
			<input type="hidden" name="action" value="fstudio_new_form">
			<?php wp_nonce_field( 'fstudio_new_form' ); ?>
			<div class="fs-card fs-new-name">
				<label class="fs-label" for="fs-new-title"><?php esc_html_e( 'Form name', 'plugova-form-studio' ); ?></label>
				<input type="text" id="fs-new-title" name="title" class="fs-input fs-input-lg" placeholder="<?php esc_attr_e( 'e.g. Contact us', 'plugova-form-studio' ); ?>">
			</div>
			<h2 class="fs-section-title"><?php esc_html_e( 'Templates', 'plugova-form-studio' ); ?></h2>
			<div class="fs-templates">
				<?php
				foreach ( FStudio_Templates::all() as $key => $t ) :
					$locked = ! empty( $t['locked'] );
					?>
					<?php if ( $locked ) : ?>
						<a class="fs-template is-locked" href="<?php echo esc_url( self::url( 'formstudio-upgrade' ) ); ?>">
					<?php else : ?>
						<button type="submit" name="template" value="<?php echo esc_attr( $key ); ?>" class="fs-template">
					<?php endif; ?>
						<span class="fs-template-icon"><span class="dashicons dashicons-<?php echo esc_attr( $t['icon'] ); ?>"></span></span>
						<span class="fs-template-name"><?php echo esc_html( $t['name'] ); ?> <?php echo $locked ? wp_kses_post( self::pro_badge() ) : ''; ?></span>
						<span class="fs-template-desc"><?php echo esc_html( $t['description'] ); ?></span>
						<span class="fs-template-cta"><?php echo $locked ? esc_html__( 'Unlock with Pro', 'plugova-form-studio' ) : esc_html__( 'Use template', 'plugova-form-studio' ); ?> →</span>
					<?php echo $locked ? '</a>' : '</button>'; ?>
				<?php endforeach; ?>
			</div>
		</form>
		<?php
		self::close();
	}

	public function new_form() {
		self::check_capability();
		check_admin_referer( 'fstudio_new_form' );
		$key      = isset( $_POST['template'] ) ? sanitize_key( $_POST['template'] ) : 'blank';
		$template = FStudio_Templates::build( $key );
		if ( ! $template ) {
			wp_safe_redirect( self::url( 'formstudio-new', array( 'fs_notice' => 'locked' ) ) );
			exit;
		}
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';

		$id = FStudio_Form_Store::create( '' !== $title ? $title : $template['title'], $template['data'] );
		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}
		wp_safe_redirect( self::url( 'formstudio-builder', array( 'form_id' => $id ) ) );
		exit;
	}
}
