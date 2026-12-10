<?php
/**
 * Repository for Membership Plans.
 *
 * @package KMBKMemberEngine\Database
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlanRepository {

	/**
	 * Table name.
	 */
	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kmbkmb_plans';
	}

	/**
	 * Retrieve all plans.
	 *
	 * @param array<string, mixed> $args Filter arguments (status, type).
	 * @return array<int, object>
	 */
	public function all( array $args = array() ): array {
		global $wpdb;

		$table  = $this->table();
		$status = ! empty( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		$type   = ! empty( $args['type'] ) ? sanitize_key( (string) $args['type'] ) : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %s = '' OR type = %s ) ORDER BY sort_order ASC, id ASC",
				$table,
				$status,
				$status,
				$type,
				$type
			)
		);
		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Find a plan by ID.
	 *
	 * @param int $id Plan ID.
	 * @return object|null
	 */
	public function find( int $id ): ?object {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id )
		);

		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Find a plan by slug.
	 *
	 * @param string $slug Plan slug.
	 * @return object|null
	 */
	public function find_by_slug( string $slug ): ?object {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s', $table, sanitize_title( $slug ) )
		);

		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Find multiple plans by IDs.
	 *
	 * @param array<int, int> $ids Plan IDs.
	 * @return array<int, object>
	 */
	public function find_many( array $ids ): array {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$table   = $this->table();
		$id_list = implode( ',', $ids );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE FIND_IN_SET( id, %s ) > 0 ORDER BY sort_order ASC, id ASC',
				$table,
				$id_list
			)
		);

		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Create a new membership plan.
	 *
	 * @param array<string, mixed> $data Plan attributes.
	 * @return int|\WP_Error Inserted plan ID or WP_Error.
	 */
	public function create( array $data ) {
		global $wpdb;

		$prepared = $this->sanitize_plan_data( $data );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$prepared['slug']       = $this->ensure_unique_slug( $prepared['slug'] );
		$prepared['created_at'] = current_time( 'mysql', true );
		$prepared['updated_at'] = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table.
		$result = $wpdb->insert( $this->table(), $prepared );

		if ( false === $result ) {
			return new \WP_Error( 'kmbkmb_db_error', __( 'Could not create membership plan.', 'kmbk-member-engine' ) );
		}

		$plan_id = (int) $wpdb->insert_id;

		do_action( 'kmbk_member_engine_plan_created', $plan_id, $prepared );

		return $plan_id;
	}

	/**
	 * Update an existing membership plan.
	 *
	 * @param int                  $id   Plan ID.
	 * @param array<string, mixed> $data Updated attributes.
	 * @return bool|\WP_Error
	 */
	public function update( int $id, array $data ) {
		global $wpdb;

		$existing = $this->find( $id );
		if ( ! $existing ) {
			return new \WP_Error( 'kmbkmb_not_found', __( 'Membership plan not found.', 'kmbk-member-engine' ) );
		}

		$prepared = $this->sanitize_plan_data( $data, $existing );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		if ( $prepared['slug'] !== $existing->slug ) {
			$prepared['slug'] = $this->ensure_unique_slug( $prepared['slug'], $id );
		}

		$prepared['updated_at'] = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$updated = $wpdb->update(
			$this->table(),
			$prepared,
			array( 'id' => $id )
		);

		if ( false === $updated ) {
			return new \WP_Error( 'kmbkmb_db_error', __( 'Could not update membership plan.', 'kmbk-member-engine' ) );
		}

		do_action( 'kmbk_member_engine_plan_updated', $id, $prepared );

		return true;
	}

	/**
	 * Update gateway-specific metadata on a plan (e.g., cached PayPal/Square plan IDs).
	 *
	 * @param int                  $id   Plan ID.
	 * @param array<string, mixed> $meta Key/value pairs to merge into gateway_meta.
	 */
	public function update_gateway_meta( int $id, array $meta ): bool {
		global $wpdb;

		$plan = $this->find( $id );
		if ( ! $plan ) {
			return false;
		}

		$current = is_array( $plan->gateway_meta ) ? $plan->gateway_meta : array();
		$merged  = array_replace_recursive( $current, $meta );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		return false !== $wpdb->update(
			$this->table(),
			array(
				'gateway_meta' => wp_json_encode( $merged ),
				'updated_at'   => current_time( 'mysql', true ),
			),
			array( 'id' => $id )
		);
	}

	/**
	 * Delete a plan by ID.
	 *
	 * @param int $id Plan ID.
	 */
	public function delete( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$deleted = false !== $wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );

		if ( $deleted ) {
			do_action( 'kmbk_member_engine_plan_deleted', $id );
		}

		return $deleted;
	}

	/**
	 * Hydrate JSON fields on a plan row.
	 *
	 * @param object $row Raw DB row.
	 * @return object
	 */
	private function hydrate( object $row ): object {
		$row->id                     = (int) $row->id;
		$row->price                  = (float) $row->price;
		$row->setup_fee              = isset( $row->setup_fee ) ? (float) $row->setup_fee : 0.0;
		$row->billing_interval_count = max( 1, (int) $row->billing_interval_count );
		$row->duration_days          = isset( $row->duration_days ) ? max( 0, (int) $row->duration_days ) : 0;
		$row->trial_days             = max( 0, (int) $row->trial_days );
		$row->seat_limit             = isset( $row->seat_limit ) ? max( 0, (int) $row->seat_limit ) : 0;
		$row->is_featured            = (bool) $row->is_featured;
		$row->sort_order             = (int) $row->sort_order;

		$decoded_features = json_decode( (string) $row->features, true );
		$row->features    = is_array( $decoded_features ) ? $decoded_features : array();

		$decoded_meta      = json_decode( (string) $row->gateway_meta, true );
		$row->gateway_meta = is_array( $decoded_meta ) ? $decoded_meta : array();

		return $row;
	}

	/**
	 * Sanitize and validate plan fields.
	 *
	 * @param array<string, mixed> $data     Raw input.
	 * @param object|null          $existing Existing plan for defaults.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function sanitize_plan_data( array $data, ?object $existing = null ) {
		$name = isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : ( $existing ? $existing->name : '' );
		if ( '' === $name ) {
			return new \WP_Error( 'kmbkmb_missing_name', __( 'Plan name is required.', 'kmbk-member-engine' ) );
		}

		$raw_slug = ! empty( $data['slug'] ) ? (string) $data['slug'] : $name;
		$slug     = sanitize_title( $raw_slug );

		$allowed_types = array( 'free', 'one_time', 'recurring' );
		$type          = isset( $data['type'] ) ? sanitize_key( (string) $data['type'] ) : ( $existing ? $existing->type : 'free' );
		if ( ! in_array( $type, $allowed_types, true ) ) {
			$type = 'free';
		}

		$price = isset( $data['price'] ) ? max( 0.0, (float) $data['price'] ) : ( $existing ? (float) $existing->price : 0.0 );
		$setup_fee = isset( $data['setup_fee'] ) ? max( 0.0, (float) $data['setup_fee'] ) : ( $existing ? (float) ( $existing->setup_fee ?? 0.0 ) : 0.0 );
		if ( 'free' === $type ) {
			$price     = 0.0;
			$setup_fee = 0.0;
		}

		$allowed_intervals = array( 'day', 'week', 'month', 'year' );
		$interval          = isset( $data['billing_interval'] ) ? sanitize_key( (string) $data['billing_interval'] ) : ( $existing ? $existing->billing_interval : 'month' );
		if ( ! in_array( $interval, $allowed_intervals, true ) ) {
			$interval = 'month';
		}

		$features = array();
		if ( isset( $data['features'] ) ) {
			if ( is_string( $data['features'] ) ) {
				$lines    = preg_split( '/\r\n|\r|\n/', $data['features'] );
				$features = array_values( array_filter( array_map( 'sanitize_text_field', is_array( $lines ) ? $lines : array() ) ) );
			} elseif ( is_array( $data['features'] ) ) {
				$features = array_values( array_filter( array_map( 'sanitize_text_field', $data['features'] ) ) );
			}
		} elseif ( $existing ) {
			$features = $existing->features;
		}

		$gateway_meta = $existing ? $existing->gateway_meta : array();
		if ( isset( $data['gateway_meta'] ) && is_array( $data['gateway_meta'] ) ) {
			$gateway_meta = array_replace_recursive( $gateway_meta, $data['gateway_meta'] );
		}

		return array(
			'slug'                   => $slug,
			'name'                   => $name,
			'description'            => isset( $data['description'] ) ? wp_kses_post( (string) $data['description'] ) : ( $existing ? $existing->description : '' ),
			'features'               => wp_json_encode( $features ),
			'badge_text'             => isset( $data['badge_text'] ) ? sanitize_text_field( (string) $data['badge_text'] ) : ( $existing ? (string) $existing->badge_text : '' ),
			'is_featured'            => ! empty( $data['is_featured'] ) ? 1 : 0,
			'type'                   => $type,
			'price'                  => number_format( $price, 2, '.', '' ),
			'setup_fee'              => number_format( $setup_fee, 2, '.', '' ),
			'currency'               => strtoupper( sanitize_text_field( (string) ( $data['currency'] ?? ( $existing ? $existing->currency : kmbk_member_engine()->get_setting( 'currency', 'USD' ) ) ) ) ),
			'billing_interval'       => $interval,
			'billing_interval_count' => max( 1, (int) ( $data['billing_interval_count'] ?? ( $existing ? $existing->billing_interval_count : 1 ) ) ),
			'duration_days'          => max( 0, (int) ( $data['duration_days'] ?? ( $existing ? ( $existing->duration_days ?? 0 ) : 0 ) ) ),
			'trial_days'             => max( 0, (int) ( $data['trial_days'] ?? ( $existing ? $existing->trial_days : 0 ) ) ),
			'seat_limit'             => max( 0, (int) ( $data['seat_limit'] ?? ( $existing ? ( $existing->seat_limit ?? 0 ) : 0 ) ) ),
			'wp_role'                => isset( $data['wp_role'] ) ? sanitize_key( (string) $data['wp_role'] ) : ( $existing ? $existing->wp_role : '' ),
			'redirect_url'           => isset( $data['redirect_url'] ) ? esc_url_raw( (string) $data['redirect_url'] ) : ( $existing ? $existing->redirect_url : '' ),
			'status'                 => ( isset( $data['status'] ) && 'inactive' === $data['status'] ) ? 'inactive' : 'active',
			'sort_order'             => (int) ( $data['sort_order'] ?? ( $existing ? $existing->sort_order : 0 ) ),
			'gateway_meta'           => wp_json_encode( $gateway_meta ),
		);
	}

	/**
	 * Guarantee unique plan slug.
	 *
	 * @param string $slug       Candidate slug.
	 * @param int    $exclude_id Optional plan ID to ignore.
	 */
	private function ensure_unique_slug( string $slug, int $exclude_id = 0 ): string {
		global $wpdb;
		$table     = $this->table();
		$base      = $slug ?: 'plan';
		$candidate = $base;
		$counter   = 2;

		while ( true ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
			$existing_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE slug = %s AND id != %d',
					$table,
					$candidate,
					$exclude_id
				)
			);

			if ( 0 === $existing_id ) {
				return $candidate;
			}

			$candidate = $base . '-' . $counter;
			++$counter;
		}
	}
}
