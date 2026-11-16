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
			)
		);

		$this->items  = $query->posts;
		$this->counts = FStudio_Entry_Store::counts_by_form();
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
		$edit    = FStudio_Admin::url( 'formstudio-builder', array( 'form_id' => $post->ID ) );
		$nonce   = wp_create_nonce( 'fstudio_form_' . $post->ID );
		$action  = admin_url( 'admin-post.php?action=fstudio_form_action&form_id=' . $post->ID . '&_wpnonce=' . $nonce );
		$actions = array(
			'edit'      => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'plugova-form-studio' ) . '</a>',
			'entries'   => '<a href="' . esc_url( FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $post->ID ) ) ) . '">' . esc_html__( 'Entries', 'plugova-form-studio' ) . '</a>',
			'preview'   => '<a href="' . esc_url( home_url( '/?fstudio_preview=' . $post->ID ) ) . '" target="_blank">' . esc_html__( 'Preview', 'plugova-form-studio' ) . '</a>',
			'duplicate' => '<a href="' . esc_url( $action . '&do=duplicate' ) . '">' . esc_html__( 'Duplicate', 'plugova-form-studio' ) . '</a>',
			'trash'     => '<a class="submitdelete" href="' . esc_url( $action . '&do=trash' ) . '" onclick="return confirm(\'' . esc_js( __( 'Move this form to the trash? Its entries are kept.', 'plugova-form-studio' ) ) . '\')">' . esc_html__( 'Trash', 'plugova-form-studio' ) . '</a>',
		);
		return '<strong><a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $post->post_title ? $post->post_title : __( '(no title)', 'plugova-form-studio' ) ) . '</a></strong>' . $this->row_actions( $actions );
	}

	protected function column_shortcode( $post ) {
		$code = '[formstudio id="' . $post->ID . '"]';
		return '<button type="button" class="fs-chip fs-copy" title="' . esc_attr__( 'Click to copy', 'plugova-form-studio' ) . '" data-copy="' . esc_attr( $code ) . '"><code>' . esc_html( $code ) . '</code><span class="dashicons dashicons-admin-page"></span></button>';
	}

	protected function column_entries( $post ) {
		$n = isset( $this->counts[ $post->ID ] ) ? $this->counts[ $post->ID ] : 0;
		return '<a class="fs-count' . ( $n ? '' : ' is-zero' ) . '" href="' . esc_url( FStudio_Admin::url( 'formstudio-entries', array( 'form_id' => $post->ID ) ) ) . '">' . esc_html( number_format_i18n( $n ) ) . '</a>';
	}

	protected function column_date( $post ) {
		return esc_html( get_the_date( '', $post ) );
	}
}
