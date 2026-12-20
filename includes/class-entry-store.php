<?php
/**
 * Entry storage and queries.
 *
 * @package FormStudio
 */

defined( 'ABSPATH' ) || exit;

class FStudio_Entry_Store {

	private static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'fstudio_' . $name;
	}

	/**
	 * Insert an entry with its values.
	 *
	 * @param array $form   Form.
	 * @param array $values field_id => finalised value (visible input fields only).
	 * @param array $data   Entry columns (user_id, ip_address, payment_status …).
	 * @return int Entry ID (0 on failure).
	 */
	public static function create( array $form, array $values, array $data ) {
		global $wpdb;

		$now  = current_time( 'mysql', true );
		$row  = array_merge(
			array(
				'form_id'        => $form['id'],
				'status'         => 'active',
				'user_id'        => get_current_user_id(),
				'ip_address'     => '',
				'user_agent'     => '',
				'source_url'     => '',
				'payment_status' => '',
				'payment_total'  => 0,
				'currency'       => '',
				'transaction_id' => '',
				'created_at'     => $now,
				'updated_at'     => $now,
			),
			array_intersect_key( $data, array_flip( array( 'status', 'user_id', 'ip_address', 'user_agent', 'source_url', 'payment_status', 'payment_total', 'currency', 'transaction_id' ) ) )
		);

		if ( ! $wpdb->insert( self::t( 'entries' ), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
			return 0;
		}
		$entry_id = (int) $wpdb->insert_id;

		$registry = formstudio()->fields;
		foreach ( $form['fields'] as $f ) {
			if ( ! array_key_exists( $f['id'], $values ) ) {
				continue;
			}
			$obj = $registry->get( $f['type'] );
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
				self::t( 'entry_values' ),
				array(
					'entry_id' => $entry_id,
					'form_id'  => $form['id'],
					'field_id' => $f['id'],
					'value'    => $obj->to_storage( $values[ $f['id'] ] ),
				)
			);
		}

		return $entry_id;
	}

	/**
	 * Load one entry with decoded values.
	 *
	 * @param int $id Entry ID.
	 * @return array|null Row plus 'values' (field_id => value).
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::t( 'entries' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
		if ( ! $row ) {
			return null;
		}
		$row['values'] = self::values_for( array( (int) $row['id'] ), (int) $row['form_id'] )[ (int) $row['id'] ] ?? array();
		return $row;
	}

	/**
	 * Values for several entries of one form, decoded per field type.
	 *
	 * @param int[] $entry_ids IDs.
	 * @param int   $form_id   Form ID.
	 * @return array<int,array<int,mixed>>
	 */
	public static function values_for( array $entry_ids, $form_id ) {
		global $wpdb;
		$entry_ids = array_filter( array_map( 'absint', $entry_ids ) );
		if ( ! $entry_ids ) {
			return array();
		}
		$form  = FStudio_Form_Store::get_for_entries( $form_id );
		$types = array();
		foreach ( $form ? $form['fields'] : array() as $f ) {
			$types[ $f['id'] ] = $f['type'];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT entry_id, field_id, value FROM %i WHERE entry_id IN (' . implode( ',', array_fill( 0, count( $entry_ids ), '%d' ) ) . ')', array_merge( array( self::t( 'entry_values' ) ), array_values( $entry_ids ) ) ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$obj = isset( $types[ $r['field_id'] ] ) ? formstudio()->fields->get( $types[ $r['field_id'] ] ) : null;
			$out[ (int) $r['entry_id'] ][ (int) $r['field_id'] ] = $obj ? $obj->from_storage( $r['value'] ) : $r['value'];
		}
		return $out;
	}

	/**
	 * List entries.
	 *
	 * @param array $args form_id, status (active|trash|unread|starred|payments), search, orderby, order, per_page, page.
	 * @return array{rows:array,total:int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'form_id'  => 0,
				'status'   => 'active',
				'search'   => '',
				'orderby'  => 'id',
				'order'    => 'DESC',
				'per_page' => 20,
				'page'     => 1,
			)
		);

		// Every filter is always in the SQL and switched off by its own value (0 or ''),
		// so the query text never changes and all values go through prepare().
		$status   = in_array( $args['status'], array( 'trash', 'unread', 'starred', 'payments' ), true ) ? $args['status'] : 'active';
		$table    = self::t( 'entries' );
		$values   = self::t( 'entry_values' );
		$form_id  = (int) $args['form_id'];
		$state    = 'trash' === $status ? 'trash' : 'active';
		$unread   = 'unread' === $status ? 1 : 0;
		$starred  = 'starred' === $status ? 1 : 0;
		$payments = 'payments' === $status ? 1 : 0;
		$search   = (string) $args['search'];
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$orderby  = in_array( $args['orderby'], array( 'id', 'created_at', 'payment_total' ), true ) ? $args['orderby'] : 'id';
		$limit    = max( 1, (int) $args['per_page'] );
		$offset   = ( max( 1, (int) $args['page'] ) - 1 ) * $limit;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i e WHERE ( %d = 0 OR e.form_id = %d ) AND e.status = %s AND ( %d = 0 OR e.is_read = 0 ) AND ( %d = 0 OR e.is_starred = 1 ) AND ( %d = 0 OR e.payment_status <> %s ) AND ( %s = %s OR e.id = %d OR e.transaction_id = %s OR EXISTS ( SELECT 1 FROM %i v WHERE v.entry_id = e.id AND v.value LIKE %s ) )',
				$table,
				$form_id,
				$form_id,
				$state,
				$unread,
				$starred,
				$payments,
				'',
				$search,
				'',
				absint( $search ),
				$search,
				$values,
				$like
			)
		);
		if ( 'ASC' === strtoupper( $args['order'] ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT e.* FROM %i e WHERE ( %d = 0 OR e.form_id = %d ) AND e.status = %s AND ( %d = 0 OR e.is_read = 0 ) AND ( %d = 0 OR e.is_starred = 1 ) AND ( %d = 0 OR e.payment_status <> %s ) AND ( %s = %s OR e.id = %d OR e.transaction_id = %s OR EXISTS ( SELECT 1 FROM %i v WHERE v.entry_id = e.id AND v.value LIKE %s ) ) ORDER BY e.%i ASC LIMIT %d, %d',
					$table,
					$form_id,
					$form_id,
					$state,
					$unread,
					$starred,
					$payments,
					'',
					$search,
					'',
					absint( $search ),
					$search,
					$values,
					$like,
					$orderby,
					$offset,
					$limit
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT e.* FROM %i e WHERE ( %d = 0 OR e.form_id = %d ) AND e.status = %s AND ( %d = 0 OR e.is_read = 0 ) AND ( %d = 0 OR e.is_starred = 1 ) AND ( %d = 0 OR e.payment_status <> %s ) AND ( %s = %s OR e.id = %d OR e.transaction_id = %s OR EXISTS ( SELECT 1 FROM %i v WHERE v.entry_id = e.id AND v.value LIKE %s ) ) ORDER BY e.%i DESC LIMIT %d, %d',
					$table,
					$form_id,
					$form_id,
					$state,
					$unread,
					$starred,
					$payments,
					'',
					$search,
					'',
					absint( $search ),
					$search,
					$values,
					$like,
					$orderby,
					$offset,
					$limit
				),
				ARRAY_A
			);
		}
		// phpcs:enable

		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Entry counts per status for one form (or all forms).
	 *
	 * @param int $form_id Form ID or 0.
	 * @return array<string,int>
	 */
	public static function counts( $form_id = 0 ) {
		global $wpdb;
		$form_id = (int) $form_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM(status = 'active') AS active, SUM(status = 'active' AND is_read = 0) AS unread, SUM(status = 'active' AND is_starred = 1) AS starred, SUM(status = 'active' AND payment_status <> '') AS payments, SUM(status = 'trash') AS trash FROM %i WHERE ( %d = 0 OR form_id = %d )",
				self::t( 'entries' ),
				$form_id,
				$form_id
			),
			ARRAY_A
		);
		return array_map( 'intval', (array) $row );
	}

	/**
	 * Active entry count per form.
	 *
	 * @return array<int,int>
	 */
	public static function counts_by_form() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT form_id, COUNT(*) AS n FROM %i WHERE status = 'active' GROUP BY form_id", self::t( 'entries' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (int) $r['form_id'] ] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Unread active entry count per form.
	 *
	 * @return array<int,int>
	 */
	public static function unread_by_form() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT form_id, COUNT(*) AS n FROM %i WHERE status = 'active' AND is_read = 0 GROUP BY form_id", self::t( 'entries' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (int) $r['form_id'] ] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Entries waiting for a hosted checkout payment, newest first.
	 *
	 * @param int $max_age Seconds back to look.
	 * @param int $limit   Maximum number of IDs.
	 * @return int[]
	 */
	public static function pending_payment_ids( $max_age, $limit ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - (int) $max_age );
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE payment_status = 'pending' AND status = 'active' AND created_at >= %s ORDER BY id DESC LIMIT %d", self::t( 'entries' ), $since, (int) $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
	}

	public static function count_for_form( $form_id ) {
		global $wpdb;
		// One form only, so the form_status index answers it (this runs when a form with an entry limit is shown or sent).
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE form_id = %d AND status = 'active'", self::t( 'entries' ), absint( $form_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
	}

	/**
	 * Unread entries of all forms, for the menu badge.
	 *
	 * @return int
	 */
	public static function unread_count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'active' AND is_read = 0", self::t( 'entries' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
	}

	public static function update( $id, array $data ) {
		global $wpdb;
		$data = array_intersect_key( $data, array_flip( array( 'status', 'is_read', 'is_starred', 'payment_status', 'payment_total', 'currency', 'transaction_id' ) ) );
		if ( ! $data ) {
			return;
		}
		$data['updated_at'] = current_time( 'mysql', true );
		$wpdb->update( self::t( 'entries' ), $data, array( 'id' => absint( $id ) ) ); // phpcs:ignore WordPress.DB -- The plugin's own entry tables; WordPress has no API for them.
	}

	/**
	 * Mark an entry's payment completed, unless it already is. Done in one query, so when two checks
	 * confirm the same payment at once (the return page and the hourly check), only one of them wins.
	 *
	 * @param int    $id             Entry ID.
	 * @param string $transaction_id Provider's transaction ID.
	 * @return bool Whether this call changed it.
	 */
	public static function complete_payment( $id, $transaction_id ) {
		global $wpdb;
		$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
			$wpdb->prepare(
				"UPDATE %i SET payment_status = 'completed', transaction_id = %s, updated_at = %s WHERE id = %d AND payment_status <> 'completed'",
				self::t( 'entries' ),
				$transaction_id,
				current_time( 'mysql', true ),
				absint( $id )
			)
		);
		return 1 === (int) $changed;
	}

	/**
	 * Find an entry by payment transaction ID.
	 *
	 * @param string $transaction_id ID.
	 * @return int Entry ID or 0.
	 */
	public static function find_by_transaction( $transaction_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE transaction_id = %s LIMIT 1', self::t( 'entries' ), $transaction_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
	}

	/**
	 * Delete entries for good, including their files.
	 *
	 * @param int[] $ids IDs.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$ids = array_values( $ids );
		$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		foreach ( $ids as $id ) {
			$entry = self::get( $id );
			if ( $entry ) {
				/**
				 * Fires before an entry is deleted for good (add-ons remove files here).
				 *
				 * @param array      $entry Entry with values.
				 * @param array|null $form  Its form.
				 */
				do_action( 'formstudio_delete_entry', $entry, FStudio_Form_Store::get_for_entries( $entry['form_id'] ) );
			}
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is a list of %d placeholders.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE entry_id IN ($in)", array_merge( array( self::t( 'entry_values' ) ), $ids ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE entry_id IN ($in)", array_merge( array( self::t( 'entry_meta' ) ), $ids ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($in)", array_merge( array( self::t( 'entries' ) ), $ids ) ) );
		// phpcs:enable
	}

	/* ---------------------------------------------------------------------
	 * Meta (notes, payment details, …)
	 * ------------------------------------------------------------------ */

	public static function add_meta( $entry_id, $key, $value ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
			self::t( 'entry_meta' ),
			array(
				'entry_id'   => absint( $entry_id ),
				'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery -- Our own indexed entry_meta table, not post meta.
				'meta_value' => maybe_serialize( $value ), // phpcs:ignore WordPress.DB.SlowDBQuery -- Our own indexed entry_meta table, not post meta.
			)
		);
	}

	public static function update_meta( $entry_id, $key, $value ) {
		global $wpdb;
		$wpdb->delete( self::t( 'entry_meta' ), array( 'entry_id' => absint( $entry_id ), 'meta_key' => $key ) ); // phpcs:ignore WordPress.DB -- The plugin's own entry tables; WordPress has no API for them.
		self::add_meta( $entry_id, $key, $value );
	}

	/**
	 * @param int    $entry_id Entry.
	 * @param string $key      Key.
	 * @return array List of values (oldest first).
	 */
	public static function get_meta( $entry_id, $key ) {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE entry_id = %d AND meta_key = %s ORDER BY id ASC', self::t( 'entry_meta' ), $entry_id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own entry tables; WordPress has no API for them.
		return array_map( 'maybe_unserialize', $rows );
	}

	public static function get_meta_single( $entry_id, $key ) {
		$all = self::get_meta( $entry_id, $key );
		return $all ? end( $all ) : null;
	}

	public static function add_note( $entry_id, $text, $user_id = null ) {
		self::add_meta(
			$entry_id,
			'note',
			array(
				'user_id' => null === $user_id ? get_current_user_id() : (int) $user_id,
				'text'    => $text,
				'time'    => time(),
			)
		);
	}
}
