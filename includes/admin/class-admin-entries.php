<?php
/**
 * Entries screen, single entry view and entry actions.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Admin_Entries {

	public static function page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which screen to show.
		if ( isset( $_GET['view'] ) && 'entry' === sanitize_key( $_GET['view'] ) ) {
			self::entry_page();
			return;
		}

		$groups = self::form_groups();
		$all    = array();
		foreach ( $groups as $group ) {
			$all += $group['forms'];
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which form's entries to list.
		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		if ( ! $form_id && $all ) {
			$counts  = FStudio_Entry_Store::counts_by_form();
			$form_id = (int) key( $all );
			foreach ( array_keys( $all ) as $id ) {
				if ( ! empty( $counts[ $id ] ) ) {
					$form_id = (int) $id;
					break;
				}
			}
		}
		$form = $form_id ? FStudio_Form_Store::get_for_entries( $form_id ) : null;

		$actions = '';
		if ( $form ) {
			$export = FStudio_Plugin::is_pro() ? '' : '<a class="fs-btn fs-btn-secondary is-locked" href="' . esc_url( FStudio_Admin::url( 'formstudio-upgrade' ) ) . '"><span class="dashicons dashicons-download"></span>' . esc_html__( 'Export CSV', 'plugova-form-studio' ) . FStudio_Admin::pro_badge() . '</a>';
			/**
			 * Buttons at the top right of the entries list (escaped HTML).
			 */
			$actions  = apply_filters( 'formstudio_entries_page_actions', $export, $form );
			$edit_url = ! empty( $form['edit_url'] ) ? $form['edit_url'] : FStudio_Admin::url( 'formstudio-builder', array( 'form_id' => $form['id'] ) );
			$actions .= '<a class="fs-btn fs-btn-secondary" href="' . esc_url( $edit_url ) . '"><span class="dashicons dashicons-edit"></span>' . esc_html__( 'Edit form', 'plugova-form-studio' ) . '</a>';
		}

		FStudio_Admin::open( 'formstudio-entries', __( 'Entries', 'plugova-form-studio' ), __( 'Everything people sent through your forms.', 'plugova-form-studio' ), $actions );

		if ( ! $all ) {
			?>
			<div class="fs-card fs-empty">
				<div class="fs-empty-icon"><span class="dashicons dashicons-list-view"></span></div>
				<h2><?php esc_html_e( 'No forms yet', 'plugova-form-studio' ); ?></h2>
				<p><?php esc_html_e( 'Entries show up here once you have a form and people start filling it in.', 'plugova-form-studio' ); ?></p>
				<a class="fs-btn fs-btn-primary" href="<?php echo esc_url( FStudio_Admin::url( 'formstudio-new' ) ); ?>"><?php esc_html_e( 'Create a form', 'plugova-form-studio' ); ?></a>
			</div>
			<?php
			FStudio_Admin::close();
			return;
		}
		?>
		<form method="get" class="fs-form-picker">
			<input type="hidden" name="page" value="formstudio-entries">
			<label class="fs-label-inline" for="fs-entries-form"><?php esc_html_e( 'Form', 'plugova-form-studio' ); ?></label>
			<select id="fs-entries-form" class="fs-select" name="form_id" onchange="this.form.submit()">
				<?php
				$grouped = count( array_filter( wp_list_pluck( $groups, 'forms' ) ) ) > 1;
				foreach ( $groups as $group ) :
					if ( ! $group['forms'] ) {
						continue;
					}
					if ( $grouped ) {
						echo '<optgroup label="' . esc_attr( $group['label'] ) . '">';
					}
					foreach ( $group['forms'] as $id => $title ) :
						?>
						<option value="<?php echo (int) $id; ?>" <?php selected( $form_id, (int) $id ); ?>><?php echo esc_html( $title ); ?></option>
						<?php
					endforeach;
					if ( $grouped ) {
						echo '</optgroup>';
					}
				endforeach;
				?>
			</select>
			<noscript><button class="fs-btn fs-btn-secondary"><?php esc_html_e( 'Show', 'plugova-form-studio' ); ?></button></noscript>
		</form>
		<?php
		if ( $form ) {
			self::table( new FStudio_Admin_Entries_Table( $form ), 'formstudio-entries', $form['id'] );
		}
		FStudio_Admin::close();
	}

	/**
	 * Forms in the Entries picker: Form Studio forms (newest first), then forms of
	 * other plugins whose submissions are saved here.
	 *
	 * @return array[] Each: label, forms (ID => title).
	 */
	public static function form_groups() {
		$own = array();
		foreach ( FStudio_Form_Store::all( array( 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
			$own[ (int) $p->ID ] = $p->post_title;
		}
		$groups = array(
			'formstudio' => array(
				'label' => __( 'Form Studio', 'plugova-form-studio' ),
				'forms' => $own,
			),
		);
		$cf7 = FStudio_CF7::forms_with_entries();
		if ( $cf7 ) {
			$groups['cf7'] = array(
				'label' => 'Contact Form 7',
				'forms' => $cf7,
			);
		}
		/**
		 * Groups of forms in the Entries form picker.
		 *
		 * @param array[] $groups Each: label, forms (ID => title).
		 */
		return (array) apply_filters( 'formstudio_entries_form_groups', $groups );
	}

	/**
	 * Views, search box and the table, in one card.
	 *
	 * @param FStudio_Admin_Entries_Table $table   Table.
	 * @param string                      $page    Admin page slug.
	 * @param int                         $form_id Form ID (0 for all forms).
	 */
	public static function table( FStudio_Admin_Entries_Table $table, $page, $form_id ) {
		$table->prepare_items();
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search box value.
		?>
		<div class="fs-card fs-card-flush">
			<div class="fs-toolbar">
				<?php $table->views(); ?>
				<form method="get" class="fs-search">
					<input type="hidden" name="page" value="<?php echo esc_attr( $page ); ?>">
					<?php if ( $form_id ) : ?>
						<input type="hidden" name="form_id" value="<?php echo (int) $form_id; ?>">
					<?php endif; ?>
					<span class="dashicons dashicons-search"></span>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search entries…', 'plugova-form-studio' ); ?>" aria-label="<?php esc_attr_e( 'Search entries', 'plugova-form-studio' ); ?>">
				</form>
			</div>
			<form method="post">
				<input type="hidden" name="fstudio_bulk" value="1">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Bulk actions post back to the list screen itself.
	 */
	public static function maybe_bulk() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below.
		if ( empty( $_POST['fstudio_bulk'] ) || empty( $_POST['entry_ids'] ) ) {
			return;
		}
		if ( ! current_user_can( FStudio_Plugin::capability() ) ) {
			return;
		}
		check_admin_referer( 'bulk-entries' );

		$do  = isset( $_POST['action'] ) ? sanitize_key( $_POST['action'] ) : '';
		$do  = ( '' === $do || '-1' === $do ) && isset( $_POST['action2'] ) ? sanitize_key( $_POST['action2'] ) : $do;
		$ids = array_map( 'absint', (array) wp_unslash( $_POST['entry_ids'] ) );

		$notice = self::apply( $do, $ids );
		wp_safe_redirect( add_query_arg( 'fs_notice', $notice, wp_get_referer() ? wp_get_referer() : FStudio_Admin::url( 'formstudio-entries' ) ) );
		exit;
	}

	/**
	 * Single entry actions (links or forms with a nonce).
	 */
	public static function handle_action() {
		$id = isset( $_REQUEST['entry_id'] ) ? absint( $_REQUEST['entry_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Needed to name the nonce; check_admin_referer() runs next.
		FStudio_Admin::check_capability();
		check_admin_referer( 'fstudio_entry_' . $id );
		$do    = isset( $_REQUEST['do'] ) ? sanitize_key( $_REQUEST['do'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified by check_admin_referer() above.
		$entry = FStudio_Entry_Store::get( $id );
		if ( ! $entry ) {
			wp_safe_redirect( FStudio_Admin::url( 'formstudio-entries' ) );
			exit;
		}

		$back = wp_get_referer() ? remove_query_arg( 'fs_notice', wp_get_referer() ) : FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $entry['form_id'] ) );

		if ( 'resend' === $do ) {
			$form = FStudio_Form_Store::get( $entry['form_id'] ); // Form Studio forms only: other plugins send their own emails.
			if ( $form ) {
				FStudio_Notifications::send_all( $form, self::context( $form, $entry ) );
			}
			$notice = 'resent';
		} else {
			$notice = self::apply( $do, array( $id ) );
			if ( 'delete' === $do ) {
				$back = FStudio_Admin::url(
					'formstudio-entries',
					array(
						'form_id' => $entry['form_id'],
						'status'  => 'trash',
					)
				);
			}
		}

		wp_safe_redirect( add_query_arg( 'fs_notice', $notice, $back ) );
		exit;
	}

	/**
	 * Apply an action to entries.
	 *
	 * @param string $do  Action.
	 * @param int[]  $ids Entry IDs.
	 * @return string Notice key.
	 */
	public static function apply( $do, array $ids ) {
		$map = array(
			'read'    => array( 'is_read' => 1 ),
			'unread'  => array( 'is_read' => 0 ),
			'trash'   => array( 'status' => 'trash' ),
			'restore' => array( 'status' => 'active' ),
		);
		if ( 'delete' === $do ) {
			FStudio_Entry_Store::delete( $ids );
			return 'deleted';
		}
		if ( isset( $map[ $do ] ) ) {
			foreach ( $ids as $id ) {
				FStudio_Entry_Store::update( $id, $map[ $do ] );
			}
			return 'updated';
		}
		/**
		 * Handle an entry action added by an add-on; return a notice key.
		 *
		 * @param string $notice Notice key ('' when not handled).
		 * @param string $do     Action.
		 * @param int[]  $ids    Entry IDs.
		 */
		return (string) apply_filters( 'formstudio_entry_action', '', $do, $ids );
	}

	/**
	 * Rebuild a submission context from a stored entry.
	 */
	public static function context( array $form, array $entry ) {
		$visible = array();
		foreach ( $form['fields'] as $f ) {
			$visible[ $f['id'] ] = array_key_exists( $f['id'], $entry['values'] );
		}
		return array(
			'form'          => $form,
			'values'        => $entry['values'],
			'visible'       => $visible,
			'entry_id'      => (int) $entry['id'],
			'payment_total' => (float) $entry['payment_total'],
			'page_url'      => (string) $entry['source_url'],
		);
	}

	public static function payment_badge( $status ) {
		$labels = array(
			'completed'          => __( 'Paid', 'plugova-form-studio' ),
			'refunded'           => __( 'Refunded', 'plugova-form-studio' ),
			'partially_refunded' => __( 'Partly refunded', 'plugova-form-studio' ),
			'disputed'           => __( 'Disputed', 'plugova-form-studio' ),
			'failed'             => __( 'Failed', 'plugova-form-studio' ),
			'pending'            => __( 'Awaiting payment', 'plugova-form-studio' ),
			'cancelled'          => __( 'Cancelled', 'plugova-form-studio' ),
		);
		$label = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
		return '<span class="fs-badge fs-badge-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Transaction ID, linked to the payment provider when an add-on knows how.
	 *
	 * @param array $entry Entry row.
	 * @return string Escaped HTML.
	 */
	public static function transaction_html( array $entry ) {
		if ( empty( $entry['transaction_id'] ) ) {
			return '<span class="fs-muted">—</span>';
		}
		$url  = apply_filters( 'formstudio_transaction_url', '', $entry );
		$code = '<code>' . esc_html( $entry['transaction_id'] ) . '</code>';
		return $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $code . '</a>' : $code;
	}

	/* ---------------------------------------------------------------------
	 * Single entry
	 * ------------------------------------------------------------------ */

	private static function entry_page() {
		if ( ! current_user_can( FStudio_Plugin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to view entries.', 'plugova-form-studio' ), 403 );
		}
		// Which entry to show; viewing changes nothing unless the nonce below is valid.
		$id    = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which entry to show; changes need the nonce below.
		$entry = FStudio_Entry_Store::get( $id );
		if ( ! $entry ) {
			FStudio_Admin::open( 'formstudio-entries', __( 'Entry not found', 'plugova-form-studio' ) );
			FStudio_Admin::close();
			return;
		}
		// Links from the entries list carry a nonce and mark the entry read. Any other visit (a link in
		// a notification email, a bookmark) only shows it; "Mark read" is then a button with its own nonce.
		$from_list = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'fstudio_view_entry_' . $id );
		if ( $from_list && ! $entry['is_read'] ) {
			FStudio_Entry_Store::update( $id, array( 'is_read' => 1 ) );
			$entry['is_read'] = 1;
		}

		$form     = FStudio_Form_Store::get_for_entries( $entry['form_id'] );
		$registry = formstudio()->fields;
		$ts       = strtotime( $entry['created_at'] . ' UTC' );
		$user     = $entry['user_id'] ? get_userdata( $entry['user_id'] ) : null;
		$payment  = FStudio_Entry_Store::get_meta_single( $id, 'payment' );
		$act      = static function ( $do ) use ( $entry ) {
			return FStudio_Admin_Entries_Table::action_url( $entry, $do );
		};

		/* translators: %d: entry ID */
		$title = sprintf( __( 'Entry #%d', 'plugova-form-studio' ), $id );
		$back  = '<a class="fs-btn fs-btn-secondary" href="' . esc_url( FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $entry['form_id'] ) ) ) . '"><span class="dashicons dashicons-arrow-left-alt"></span>' . esc_html__( 'All entries', 'plugova-form-studio' ) . '</a>';
		FStudio_Admin::open( 'formstudio-entries', $title, $form ? $form['title'] : __( 'Deleted form', 'plugova-form-studio' ), $back );
		?>
		<div class="fs-entry-grid">
			<div class="fs-entry-main">
				<section class="fs-card">
					<h2 class="fs-card-title"><?php esc_html_e( 'Submitted values', 'plugova-form-studio' ); ?></h2>
					<?php if ( ! $form ) : ?>
						<p class="fs-muted"><?php esc_html_e( 'The form for this entry was deleted, so the values cannot be labelled.', 'plugova-form-studio' ); ?></p>
					<?php else : ?>
						<dl class="fs-values">
							<?php
							foreach ( $form['fields'] as $f ) :
								$obj = $registry->get( $f['type'] );
								if ( ! $obj || ! $obj->has_input || ! array_key_exists( $f['id'], $entry['values'] ) ) {
									continue;
								}
								$value = $entry['values'][ $f['id'] ];
								$html  = $obj->is_empty( $value ) ? '' : $obj->format_html( $value, $f );
								?>
								<div class="fs-value-row">
									<dt><?php echo esc_html( $f['label'] ? $f['label'] : $obj->name ); ?></dt>
									<dd><?php echo '' !== $html ? wp_kses_post( $html ) : '<span class="fs-muted">' . esc_html__( 'Empty', 'plugova-form-studio' ) . '</span>'; ?></dd>
								</div>
							<?php endforeach; ?>
						</dl>
					<?php endif; ?>
				</section>
				<?php
				/**
				 * Extra cards under the values (e.g. notes).
				 */
				do_action( 'formstudio_entry_main_after', $entry, $form );
				?>
			</div>

			<aside class="fs-entry-side">
				<section class="fs-card">
					<h2 class="fs-card-title"><?php esc_html_e( 'Details', 'plugova-form-studio' ); ?></h2>
					<ul class="fs-meta">
						<li><span><?php esc_html_e( 'Submitted', 'plugova-form-studio' ); ?></span> <?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) ); ?></li>
						<li><span><?php esc_html_e( 'User', 'plugova-form-studio' ); ?></span> <?php echo $user ? '<a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html( $user->display_name ) . '</a>' : esc_html__( 'Guest', 'plugova-form-studio' ); ?></li>
						<?php if ( $entry['ip_address'] ) : ?>
							<li><span><?php esc_html_e( 'IP address', 'plugova-form-studio' ); ?></span> <?php echo esc_html( $entry['ip_address'] ); ?></li>
						<?php endif; ?>
						<?php if ( $entry['source_url'] ) : ?>
							<li><span><?php esc_html_e( 'Page', 'plugova-form-studio' ); ?></span> <a href="<?php echo esc_url( $entry['source_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( $entry['source_url'], PHP_URL_PATH ) ? wp_parse_url( $entry['source_url'], PHP_URL_PATH ) : '/' ); ?></a></li>
						<?php endif; ?>
						<?php if ( $entry['user_agent'] ) : ?>
							<li class="fs-ua"><span><?php esc_html_e( 'Browser', 'plugova-form-studio' ); ?></span> <?php echo esc_html( $entry['user_agent'] ); ?></li>
						<?php endif; ?>
					</ul>
					<div class="fs-entry-actions">
						<?php
						$buttons = array();
						if ( 'trash' === $entry['status'] ) {
							$buttons['restore'] = '<a class="fs-btn fs-btn-secondary" href="' . esc_url( $act( 'restore' ) ) . '">' . esc_html__( 'Restore', 'plugova-form-studio' ) . '</a>';
							$buttons['delete']  = '<a class="fs-btn fs-btn-danger" href="' . esc_url( $act( 'delete' ) ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this entry and its files for good?', 'plugova-form-studio' ) ) . '\')">' . esc_html__( 'Delete permanently', 'plugova-form-studio' ) . '</a>';
						} else {
							$buttons['unread'] = $entry['is_read']
								? '<a class="fs-btn fs-btn-secondary" href="' . esc_url( $act( 'unread' ) ) . '"><span class="dashicons dashicons-hidden"></span>' . esc_html__( 'Mark unread', 'plugova-form-studio' ) . '</a>'
								: '<a class="fs-btn fs-btn-secondary" href="' . esc_url( $act( 'read' ) ) . '"><span class="dashicons dashicons-visibility"></span>' . esc_html__( 'Mark read', 'plugova-form-studio' ) . '</a>';
							if ( $form && empty( $form['external'] ) ) {
								$buttons['resend'] ='<a class="fs-btn fs-btn-secondary" href="' . esc_url( $act( 'resend' ) ) . '" onclick="return confirm(\'' . esc_js( __( 'Send this entry\'s notification emails again?', 'plugova-form-studio' ) ) . '\')"><span class="dashicons dashicons-email-alt"></span>' . esc_html__( 'Resend emails', 'plugova-form-studio' ) . '</a>';
							}
							$buttons['trash'] = '<a class="fs-btn fs-btn-ghost-danger" href="' . esc_url( $act( 'trash' ) ) . '"><span class="dashicons dashicons-trash"></span>' . esc_html__( 'Trash', 'plugova-form-studio' ) . '</a>';
						}
						/**
						 * Buttons in the entry details card (escaped HTML), keyed by action.
						 */
						echo implode( '', apply_filters( 'formstudio_entry_buttons', $buttons, $entry, $form ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Buttons are built from escaped parts above (wp_kses_post would strip their confirm() handlers); the filter documents that add-ons return escaped HTML.
						?>
					</div>
				</section>

				<?php if ( $entry['payment_status'] ) : ?>
					<section class="fs-card">
						<h2 class="fs-card-title"><?php esc_html_e( 'Payment', 'plugova-form-studio' ); ?></h2>
						<ul class="fs-meta">
							<li><span><?php esc_html_e( 'Status', 'plugova-form-studio' ); ?></span> <?php echo wp_kses_post( self::payment_badge( $entry['payment_status'] ) ); ?></li>
							<li><span><?php esc_html_e( 'Amount', 'plugova-form-studio' ); ?></span> <strong><?php echo esc_html( FStudio_Settings::format_amount( $entry['payment_total'], $entry['currency'] ) ); ?></strong></li>
							<?php if ( ! empty( $payment['card'] ) ) : ?>
								<li><span><?php esc_html_e( 'Card', 'plugova-form-studio' ); ?></span> <?php echo esc_html( $payment['card'] ); ?></li>
							<?php endif; ?>
							<?php if ( ! empty( $payment['gateway'] ) ) : ?>
								<li><span><?php esc_html_e( 'Gateway', 'plugova-form-studio' ); ?></span> <?php echo esc_html( 'paypal' === $payment['gateway'] ? 'PayPal' : ucfirst( $payment['gateway'] ) ); ?><?php echo ! empty( $payment['mode'] ) && 'test' === $payment['mode'] ? ' <span class="fs-badge">' . esc_html__( 'test mode', 'plugova-form-studio' ) . '</span>' : ''; ?></li>
							<?php endif; ?>
							<li><span><?php esc_html_e( 'Transaction', 'plugova-form-studio' ); ?></span> <?php echo wp_kses_post( self::transaction_html( $entry ) ); ?></li>
						</ul>
					</section>
				<?php endif; ?>
				<?php do_action( 'formstudio_entry_side_after', $entry, $form ); ?>
			</aside>
		</div>
		<?php
		FStudio_Admin::close();
	}
}
