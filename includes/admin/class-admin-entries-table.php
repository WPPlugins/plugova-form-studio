<?php
/**
 * Entries list (per form) and Payments list (all forms).
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class FStudio_Admin_Entries_Table extends WP_List_Table {

	/** @var array|null */
	private $form;

	/** @var bool */
	private $payments;

	/** @var array Fields shown as columns. */
	private $columns_fields = array();

	/** @var array<int,array> entry_id => values */
	private $values = array();

	/** @var string */
	private $status;

	/** @var array<int,string> form_id => title (payments mode) */
	private $titles = array();

	/**
	 * @param array|null $form     Form (entries mode).
	 * @param bool       $payments Payments mode (all forms).
	 */
	public function __construct( $form, $payments = false ) {
		$this->form     = $form;
		$this->payments = $payments;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$this->status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ( $payments ? 'payments' : 'all' );

		if ( $form ) {
			$registry = formstudio()->fields;
			$skip     = apply_filters( 'formstudio_entries_skip_column_types', array( 'hidden' ) );
			foreach ( $form['fields'] as $f ) {
				$obj = $registry->get( $f['type'] );
				if ( $obj && $obj->has_input && ! in_array( $f['type'], $skip, true ) ) {
					$this->columns_fields[] = $f;
				}
				if ( count( $this->columns_fields ) >= 3 ) {
					break;
				}
			}
		}

		parent::__construct(
			array(
				'singular' => 'entry',
				'plural'   => 'entries',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		$cols = array( 'cb' => '<input type="checkbox">' );
		if ( $this->payments ) {
			$cols['entry']   = __( 'Entry', 'plugova-form-studio' );
			$cols['form']    = __( 'Form', 'plugova-form-studio' );
			$cols['amount']  = __( 'Amount', 'plugova-form-studio' );
			$cols['pstatus'] = __( 'Status', 'plugova-form-studio' );
			$cols['txn']     = __( 'Transaction', 'plugova-form-studio' );
			$cols['date']    = __( 'Date', 'plugova-form-studio' );
			return apply_filters( 'formstudio_entries_columns', $cols, $this->form, true );
		}
		foreach ( $this->columns_fields as $i => $f ) {
			$cols[ 0 === $i ? 'entry' : 'field_' . $f['id'] ] = esc_html( $f['label'] ? $f['label'] : $f['type'] );
		}
		if ( ! $this->columns_fields ) {
			$cols['entry'] = __( 'Entry', 'plugova-form-studio' );
		}
		if ( $this->form && $this->has_payments() ) {
			$cols['amount'] = __( 'Payment', 'plugova-form-studio' );
		}
		$cols['date'] = __( 'Date', 'plugova-form-studio' );

		/**
		 * Entry list columns; add-ons render their own via `formstudio_entries_column`.
		 *
		 * @param array      $cols     Columns.
		 * @param array|null $form     Form (null on the payments list).
		 * @param bool       $payments Whether this is the payments list.
		 */
		return apply_filters( 'formstudio_entries_columns', $cols, $this->form, false );
	}

	private function has_payments() {
		$registry = formstudio()->fields;
		foreach ( $this->form['fields'] as $f ) {
			$obj = $registry->get( $f['type'] );
			if ( $obj && $obj->is_payment ) {
				return true;
			}
		}
		return false;
	}

	protected function get_sortable_columns() {
		return array(
			'date'   => array( 'created_at', true ),
			'amount' => array( 'payment_total', false ),
		);
	}

	protected function get_views() {
		if ( $this->payments ) {
			return array();
		}
		$counts = FStudio_Entry_Store::counts( $this->form['id'] );
		$base   = FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $this->form['id'] ) );
		$views  = apply_filters(
			'formstudio_entries_views',
			array(
				'all'    => array( __( 'All', 'plugova-form-studio' ), $counts['active'] ),
				'unread' => array( __( 'Unread', 'plugova-form-studio' ), $counts['unread'] ),
				'trash'  => array( __( 'Trash', 'plugova-form-studio' ), $counts['trash'] ),
			),
			$counts
		);
		$out    = array();
		foreach ( $views as $key => $v ) {
			if ( 'all' !== $key && ! $v[1] ) {
				continue;
			}
			$out[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( 'all' === $key ? $base : add_query_arg( 'status', $key, $base ) ),
				$this->status === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $v[0] ),
				esc_html( number_format_i18n( $v[1] ) )
			);
		}
		return $out;
	}

	protected function get_bulk_actions() {
		if ( 'trash' === $this->status ) {
			return array(
				'restore' => __( 'Restore', 'plugova-form-studio' ),
				'delete'  => __( 'Delete permanently', 'plugova-form-studio' ),
			);
		}
		return apply_filters(
			'formstudio_entries_bulk_actions',
			array(
				'read'   => __( 'Mark as read', 'plugova-form-studio' ),
				'unread' => __( 'Mark as unread', 'plugova-form-studio' ),
				'trash'  => __( 'Move to trash', 'plugova-form-studio' ),
			)
		);
	}

	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only sorting and search of the list.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : 'id';
		$order   = isset( $_GET['order'] ) ? sanitize_key( $_GET['order'] ) : 'desc';
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable

		$per_page = $this->get_items_per_page( 'fstudio_entries_per_page', 20 );
		$result   = FStudio_Entry_Store::query(
			array(
				'form_id'  => $this->form ? $this->form['id'] : 0,
				'status'   => $this->status,
				'search'   => $search,
				'orderby'  => $orderby,
				'order'    => $order,
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);
		$this->items = $result['rows'];

		if ( $this->form && $this->items ) {
			$this->values = FStudio_Entry_Store::values_for( wp_list_pluck( $this->items, 'id' ), $this->form['id'] );
		}
		if ( $this->payments ) {
			foreach ( array_unique( wp_list_pluck( $this->items, 'form_id' ) ) as $fid ) {
				$this->titles[ $fid ] = get_the_title( $fid );
			}
		}

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'entry' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	public function no_items() {
		if ( $this->payments ) {
			esc_html_e( 'No payments yet.', 'plugova-form-studio' );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// Also on an empty page past the last one (after trashing the only entry on it): there are entries.
		if ( ! $this->form || '' !== $search || 'all' !== $this->status || (int) $this->get_pagination_arg( 'total_items' ) > 0 ) {
			esc_html_e( 'No entries found.', 'plugova-form-studio' );
			return;
		}
		// Nothing sent yet: say what happens next and offer the way to try it.
		$builder = FStudio_Admin::url( 'formstudio-builder', array( 'form_id' => $this->form['id'] ) );
		echo '<div class="fs-entries-empty">';
		echo '<div class="fs-empty-icon"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span></div>';
		echo '<h2>' . esc_html__( 'No entries yet', 'plugova-form-studio' ) . '</h2>';
		echo '<p>' . esc_html__( 'When someone sends this form, their answers show up here and you get an email.', 'plugova-form-studio' ) . '</p>';
		if ( empty( $this->form['external'] ) ) {
			echo '<p class="fs-entries-empty-actions">';
			echo '<a class="fs-btn fs-btn-primary" href="' . esc_url( $builder . '#test' ) . '"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span>' . esc_html__( 'Try the form', 'plugova-form-studio' ) . '</a> ';
			echo '<a class="fs-btn fs-btn-secondary" href="' . esc_url( $builder . '#embed' ) . '"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span>' . esc_html__( 'Add it to a page', 'plugova-form-studio' ) . '</a>';
			echo '</p>';
		}
		echo '</div>';
	}

	public function single_row( $item ) {
		echo ! $item['is_read'] && 'trash' !== $item['status'] ? '<tr class="fs-unread">' : '<tr>';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	protected function column_cb( $item ) {
		return '<input type="checkbox" name="entry_ids[]" value="' . (int) $item['id'] . '">';
	}

	/**
	 * Opening an entry from the list marks it read, so the link carries a nonce for that.
	 */
	private function view_url( $item ) {
		return FStudio_Admin::url(
			'formstudio-entries',
			array(
				'view'     => 'entry',
				'entry_id' => $item['id'],
				'_wpnonce' => wp_create_nonce( 'fstudio_view_entry_' . $item['id'] ),
			)
		);
	}

	public static function action_url( $item, $do ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=fstudio_entry_action&do=' . $do . '&entry_id=' . (int) $item['id'] ), 'fstudio_entry_' . $item['id'] );
	}

	protected function column_entry( $item ) {
		$label = '';
		if ( ! $this->payments && $this->columns_fields ) {
			$label = $this->field_text( $item, $this->columns_fields[0] );
		}
		if ( '' === $label ) {
			/* translators: %d: entry ID */
			$label = sprintf( __( 'Entry #%d', 'plugova-form-studio' ), $item['id'] );
		}

		$actions = array( 'view' => '<a href="' . esc_url( $this->view_url( $item ) ) . '">' . esc_html__( 'View', 'plugova-form-studio' ) . '</a>' );
		if ( 'trash' === $item['status'] ) {
			$actions['restore'] = '<a href="' . esc_url( self::action_url( $item, 'restore' ) ) . '">' . esc_html__( 'Restore', 'plugova-form-studio' ) . '</a>';
			$actions['delete']  = '<a class="submitdelete" href="' . esc_url( self::action_url( $item, 'delete' ) ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this entry and its files for good?', 'plugova-form-studio' ) ) . '\')">' . esc_html__( 'Delete permanently', 'plugova-form-studio' ) . '</a>';
		} else {
			$actions['read']  = $item['is_read']
				? '<a href="' . esc_url( self::action_url( $item, 'unread' ) ) . '">' . esc_html__( 'Mark unread', 'plugova-form-studio' ) . '</a>'
				: '<a href="' . esc_url( self::action_url( $item, 'read' ) ) . '">' . esc_html__( 'Mark read', 'plugova-form-studio' ) . '</a>';
			$actions['trash'] = '<a class="submitdelete" href="' . esc_url( self::action_url( $item, 'trash' ) ) . '">' . esc_html__( 'Trash', 'plugova-form-studio' ) . '</a>';
		}

		return '<a class="row-title" href="' . esc_url( $this->view_url( $item ) ) . '">' . esc_html( wp_html_excerpt( $label, 60, '…' ) ) . '</a>' . $this->row_actions( $actions );
	}

	private function field_text( $item, array $f ) {
		$values = isset( $this->values[ $item['id'] ] ) ? $this->values[ $item['id'] ] : array();
		if ( ! isset( $values[ $f['id'] ] ) ) {
			return '';
		}
		$obj = formstudio()->fields->get( $f['type'] );
		return $obj ? $obj->format_text( $values[ $f['id'] ], $f ) : '';
	}

	protected function column_form( $item ) {
		$title = isset( $this->titles[ $item['form_id'] ] ) ? $this->titles[ $item['form_id'] ] : '';
		return '<a href="' . esc_url( FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $item['form_id'] ) ) ) . '">' . esc_html( $title ? $title : '#' . $item['form_id'] ) . '</a>';
	}

	protected function column_amount( $item ) {
		if ( '' === $item['payment_status'] ) {
			return '<span class="fs-muted">—</span>';
		}
		$html = esc_html( FStudio_Settings::format_amount( $item['payment_total'], $item['currency'] ) );
		if ( ! $this->payments ) {
			$html .= ' ' . FStudio_Admin_Entries::payment_badge( $item['payment_status'] );
		}
		return $html;
	}

	protected function column_pstatus( $item ) {
		return FStudio_Admin_Entries::payment_badge( $item['payment_status'] );
	}

	protected function column_txn( $item ) {
		return FStudio_Admin_Entries::transaction_html( $item );
	}

	protected function column_date( $item ) {
		$ts = strtotime( $item['created_at'] . ' UTC' );
		/* translators: %s: human time difference */
		$ago = sprintf( __( '%s ago', 'plugova-form-studio' ), human_time_diff( $ts ) );
		return '<span title="' . esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) ) . '">' . esc_html( DAY_IN_SECONDS > time() - $ts ? $ago : wp_date( get_option( 'date_format' ), $ts ) ) . '</span>';
	}

	protected function column_default( $item, $column ) {
		if ( 0 === strpos( $column, 'field_' ) ) {
			$id = (int) substr( $column, 6 );
			foreach ( $this->columns_fields as $f ) {
				if ( (int) $f['id'] === $id ) {
					return esc_html( wp_html_excerpt( $this->field_text( $item, $f ), 80, '…' ) );
				}
			}
		}
		/**
		 * Content of a column added through `formstudio_entries_columns` (escaped HTML).
		 */
		return apply_filters( 'formstudio_entries_column', '', $column, $item );
	}
}
