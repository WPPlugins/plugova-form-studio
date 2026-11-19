<?php
/**
 * Keeps the list of available field types.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Field_Registry {

	/** @var array<string,FStudio_Field> */
	private $types = array();

	/** @var bool */
	private $registered = false;

	public function register() {
		if ( $this->registered ) {
			return;
		}
		$this->registered = true;

		$core = array(
			'FStudio_Field_Text',
			'FStudio_Field_Textarea',
			'FStudio_Field_Email',
			'FStudio_Field_Name',
			'FStudio_Field_Phone',
			'FStudio_Field_Country',
			'FStudio_Field_Number',
			'FStudio_Field_Select',
			'FStudio_Field_Radio',
			'FStudio_Field_Checkbox',
			'FStudio_Field_Consent',
			'FStudio_Field_Hidden',
			'FStudio_Field_Section',
			'FStudio_Field_Html',
		);
		foreach ( $core as $class ) {
			$this->add( new $class() );
		}

		/**
		 * Register custom field types.
		 *
		 * @param FStudio_Field_Registry $registry Call $registry->add( new My_Field() ).
		 */
		do_action( 'formstudio_register_fields', $this );
	}

	public function add( FStudio_Field $field ) {
		$this->types[ $field->type ] = $field;
	}

	/**
	 * @param string $type Type name.
	 * @return FStudio_Field|null
	 */
	public function get( $type ) {
		$this->register();
		return isset( $this->types[ $type ] ) ? $this->types[ $type ] : null;
	}

	/**
	 * @return array<string,FStudio_Field>
	 */
	public function all() {
		$this->register();
		return $this->types;
	}

	public function groups() {
		return array(
			'standard' => __( 'Standard fields', 'plugova-form-studio' ),
			'fancy'    => __( 'Fancy fields', 'plugova-form-studio' ),
			'layout'   => __( 'Layout', 'plugova-form-studio' ),
			'payment'  => __( 'Payment fields', 'plugova-form-studio' ),
		);
	}

	/**
	 * Field types that come with Form Studio Pro, shown greyed out in the
	 * builder palette until Pro is active.
	 *
	 * @return array<string,array{name:string,group:string,icon:string}>
	 */
	public function pro_teasers() {
		$all = array(
			'address'        => array( __( 'Address', 'plugova-form-studio' ), 'fancy', 'location' ),
			'date'           => array( __( 'Date', 'plugova-form-studio' ), 'fancy', 'calendar-alt' ),
			'url'            => array( __( 'Website / URL', 'plugova-form-studio' ), 'fancy', 'admin-links' ),
			'file_upload'    => array( __( 'File Upload', 'plugova-form-studio' ), 'fancy', 'upload' ),
			'rating'         => array( __( 'Rating', 'plugova-form-studio' ), 'fancy', 'star-filled' ),
			'page_break'     => array( __( 'Page Break', 'plugova-form-studio' ), 'layout', 'image-flip-vertical' ),
			'payment_item'   => array( __( 'Single Item', 'plugova-form-studio' ), 'payment', 'products' ),
			'payment_choice' => array( __( 'Items with Prices', 'plugova-form-studio' ), 'payment', 'cart' ),
			'payment_total'  => array( __( 'Total', 'plugova-form-studio' ), 'payment', 'money-alt' ),
			'stripe_card'    => array( __( 'Credit Card (Stripe)', 'plugova-form-studio' ), 'payment', 'id-alt' ),
		);
		$out = array();
		foreach ( $all as $type => $info ) {
			if ( ! $this->get( $type ) ) {
				$out[ $type ] = array(
					'name'  => $info[0],
					'group' => $info[1],
					'icon'  => $info[2],
				);
			}
		}
		return $out;
	}
}
