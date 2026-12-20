<?php
/**
 * "All Forms" list.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class FStudio_Admin_Forms_Table extends WP_List_Table {

	/** @var array<int,int> */
	private $counts = array();

	/** @var array<int,int> */
	private $unread = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'form',
				'plural'   => 'forms',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		return array(
			'title'     => __( 'Name', 'plugova-form-studio' ),
			'shortcode' => __( 'Shortcode', 'plugova-form-studio' ),
			'entries'   => __( 'Entries', 'plugova-form-studio' ),
			'date'      => __( 'Created', 'plugova-form-studio' ),
			'actions'   => '<span class="screen-reader-text">' . esc_html__( 'Actions', 'plugova-form-studio' ) . '</span>',
		);
	}

	protected function get_sortable_columns() {
		return array(
			'title' => array( 'title', false ),
			'date'  => array( 'date', true ),
		);
	}

	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only sorting and search of the list.
		$orderby = isset( $_GET['orderby'] ) && 'date' === sanitize_key( $_GET['orderby'] ) ? 'date' : 'title';
		$order   = isset( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( $_GET['order'] ) ) ? 'DESC' : ( 'date' === $orderby && ! isset( $_GET['order'] ) ? 'DESC' : 'ASC' );
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable

		$per_page = 20;
		$query    = new WP_Query(
			array(
				'post_type'      => FStudio_Form_Store::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => $this->get_pagenum(),
				'orderby'        => $orderby,
				'order'          => $order,
				's'              => $search,
				'search_columns' => array( 'post_title' ), // Not the form data, where "email" matches almost every form.
			)
		);

		$this->items  = $query->posts;
		$this->counts = FStudio_Entry_Store::counts_by_form();
		$this->unread = FStudio_Entry_Store::unread_by_form();
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
		$this->set_pagination_args(
			array(
				'total_items' => $query->found_posts,
				'per_page'    => $per_page,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No forms found.', 'plugova-form-studio' );
	}

	/**
	 * No bulk actions here, so only the bottom bar (pagination) is useful.
	 *
	 * @param string $which top|bottom.
	 */
	protected function display_tablenav( $which ) {
		if ( 'bottom' === $which ) {
			parent::display_tablenav( $which );
		}
	}

	protected function column_title( $post ) {
		$edit   = FStudio_Admin::url( 'formstudio-builder', array( 'form_id' => $post->ID ) );
		$form   = FStudio_Form_Store::get( $post->ID );
		$fields = 0;
		foreach ( $form ? $form['fields'] : array() as $f ) {
			$obj = formstudio()->fields->get( $f['type'] );
			$fields += ( ! $obj || $obj->has_input ) ? 1 : 0;
		}
		$modified = strtotime( $post->post_modified_gmt . ' UTC' );
		$meta     = array(
			/* translators: %s: number of fields */
			sprintf( _n( '%s field', '%s fields', $fields, 'plugova-form-studio' ), number_format_i18n( $fields ) ),
			/* translators: %s: time since the form was saved, e.g. "3 days" */
			sprintf( __( 'Updated %s ago', 'plugova-form-studio' ), human_time_diff( $modified ) ),
		);
		return '<a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $post->post_title ? $post->post_title : __( '(no title)', 'plugova-form-studio' ) ) . '</a>'
			. '<div class="fs-row-meta">' . esc_html( implode( ' · ', $meta ) ) . '</div>';
	}

	/**
	 * Always-visible icon buttons (the usual hover links made rows tall and uneven).
	 *
	 * @param WP_Post $post Form post.
	 * @return string
	 */
	protected function column_actions( $post ) {
		$action  = admin_url( 'admin-post.php?action=fstudio_form_action&form_id=' . $post->ID . '&_wpnonce=' . wp_create_nonce( 'fstudio_form_' . $post->ID ) );
		$buttons = array(
			array( FStudio_Admin::url( 'formstudio-builder', array( 'form_id' => $post->ID ) ), __( 'Edit', 'plugova-form-studio' ), 'edit', '' ),
			array( FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $post->ID ) ), __( 'Entries', 'plugova-form-studio' ), 'list-view', '' ),
			array( home_url( '/?fstudio_preview=' . $post->ID ), __( 'Preview', 'plugova-form-studio' ), 'visibility', ' target="_blank" rel="noopener"' ),
			array( $action . '&do=duplicate', __( 'Duplicate', 'plugova-form-studio' ), 'admin-page', '' ),
			array( $action . '&do=trash', __( 'Move to trash', 'plugova-form-studio' ), 'trash', ' onclick="return confirm(\'' . esc_js( __( 'Move this form to the trash? Its entries are kept.', 'plugova-form-studio' ) ) . '\')"' ),
		);
		$out = '<div class="fs-row-buttons">';
		foreach ( $buttons as $b ) {
			$out .= '<a class="fs-icon-btn' . ( 'trash' === $b[2] ? ' is-danger' : '' ) . '" href="' . esc_url( $b[0] ) . '" title="' . esc_attr( $b[1] ) . '" aria-label="' . esc_attr( $b[1] ) . '"' . $b[3] . '><span class="dashicons dashicons-' . esc_attr( $b[2] ) . '" aria-hidden="true"></span></a>';
		}
		return $out . '</div>';
	}

	protected function column_shortcode( $post ) {
		$code = '[formstudio id="' . $post->ID . '"]';
		return '<button type="button" class="fs-chip fs-copy" title="' . esc_attr__( 'Click to copy', 'plugova-form-studio' ) . '" data-copy="' . esc_attr( $code ) . '"><code>' . esc_html( $code ) . '</code><span class="dashicons dashicons-admin-page"></span></button>';
	}

	protected function column_entries( $post ) {
		$n      = isset( $this->counts[ $post->ID ] ) ? $this->counts[ $post->ID ] : 0;
		$unread = isset( $this->unread[ $post->ID ] ) ? $this->unread[ $post->ID ] : 0;
		$html   = '<a class="fs-count' . ( $n ? '' : ' is-zero' ) . '" href="' . esc_url( FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $post->ID ) ) ) . '">' . esc_html( number_format_i18n( $n ) ) . '</a>';
		if ( $unread ) {
			/* translators: %s: number of unread entries */
			$html .= ' <a class="fs-unread-pill" href="' . esc_url( FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $post->ID, 'status' => 'unread' ) ) ) . '">' . esc_html( sprintf( __( '%s new', 'plugova-form-studio' ), number_format_i18n( $unread ) ) ) . '</a>';
		}
		return $html;
	}

	protected function column_date( $post ) {
		return '<span class="fs-muted">' . esc_html( get_the_date( '', $post ) ) . '</span>';
	}

	/**
	 * Row count for the toolbar.
	 *
	 * @return int
	 */
	public function total_items() {
		return (int) $this->get_pagination_arg( 'total_items' );
	}
}
