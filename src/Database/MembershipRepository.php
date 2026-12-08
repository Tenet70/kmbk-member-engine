<?php
/**
 * Repository for User Memberships.
 *
 * @package KMBKMemberEngine\Database
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MembershipRepository {

	/**
	 * Active statuses that grant member access.
	 */
	public const ACCESS_STATUSES = array( 'active', 'trialing' );

	/**
	 * Table name.
	 */
	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kmbkmb_memberships';
	}

	/**
	 * Find a membership by ID.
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
	 * Find a membership by gateway subscription ID.
	 */
	public function find_by_gateway_subscription( string $gateway, string $subscription_id ): ?object {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE gateway = %s AND gateway_subscription_id = %s ORDER BY id DESC LIMIT 1',
				$table,
				sanitize_key( $gateway ),
				sanitize_text_field( $subscription_id )
			)
		);

		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Retrieve memberships for a specific user.
	 *
	 * @param int  $user_id     WordPress user ID.
	 * @param bool $active_only Only return active/trialing memberships.
	 * @return array<int, object>
	 */
	public function get_for_user( int $user_id, bool $active_only = false ): array {
		global $wpdb;
		$table = $this->table();

		if ( $active_only ) {
			$now = current_time( 'mysql', true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE user_id = %d AND status IN ('active','trialing') AND (expires_at IS NULL OR expires_at = '0000-00-00 00:00:00' OR expires_at > %s) ORDER BY id DESC",
					$table,
					$user_id,
					$now
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC',
					$table,
					$user_id
				)
			);
		}

		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Query all memberships for admin listing.
	 *
	 * @param array<string, mixed> $args Optional filters: status, plan_id, gateway, limit, offset.
	 * @return array<int, object>
	 */
	public function query( array $args = array() ): array {
		global $wpdb;
		$table   = $this->table();
		$status  = ! empty( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		$plan_id = ! empty( $args['plan_id'] ) ? (int) $args['plan_id'] : 0;
		$gateway = ! empty( $args['gateway'] ) ? sanitize_key( (string) $args['gateway'] ) : '';
		$limit   = max( 1, (int) ( $args['limit'] ?? 50 ) );
		$offset  = max( 0, (int) ( $args['offset'] ?? 0 ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE ( %s = '' OR status = %s )
					AND ( %d = 0 OR plan_id = %d )
					AND ( %s = '' OR gateway = %s )
				ORDER BY id DESC LIMIT %d OFFSET %d",
				$table,
				$status,
				$status,
				$plan_id,
				$plan_id,
				$gateway,
				$gateway,
				$limit,
				$offset
			)
		);

		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Count memberships by optional status.
	 */
	public function count( string $status = '' ): int {
		global $wpdb;
		$table = $this->table();

		if ( '' !== $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
			return (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, sanitize_key( $status ) )
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	/**
	 * Create a membership record.
	 *
	 * @param array<string, mixed> $data Membership fields.
	 * @return int|\WP_Error Inserted membership ID.
	 */
	public function create( array $data ) {
		global $wpdb;

		$now    = current_time( 'mysql', true );
		$status = sanitize_key( (string) ( $data['status'] ?? 'pending' ) );

		$insert = array(
			'user_id'                 => absint( $data['user_id'] ?? 0 ),
			'plan_id'                 => absint( $data['plan_id'] ?? 0 ),
			'status'                  => $status,
			'gateway'                 => sanitize_key( (string) ( $data['gateway'] ?? 'free' ) ),
			'gateway_customer_id'     => sanitize_text_field( (string) ( $data['gateway_customer_id'] ?? '' ) ),
			'gateway_subscription_id' => sanitize_text_field( (string) ( $data['gateway_subscription_id'] ?? '' ) ),
			'started_at'              => $data['started_at'] ?? ( in_array( $status, self::ACCESS_STATUSES, true ) ? $now : null ),
			'expires_at'              => $data['expires_at'] ?? null,
			'canceled_at'             => $data['canceled_at'] ?? null,
			'meta'                    => wp_json_encode( is_array( $data['meta'] ?? null ) ? $data['meta'] : array() ),
			'created_at'              => $now,
			'updated_at'              => $now,
		);

		if ( ! $insert['user_id'] || ! $insert['plan_id'] ) {
			return new \WP_Error( 'kmbkmb_invalid_membership', __( 'User ID and Plan ID are required.', 'kmbk-member-engine' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table.
		$result = $wpdb->insert( $this->table(), $insert );
		if ( false === $result ) {
			return new \WP_Error( 'kmbkmb_db_error', __( 'Could not create membership record.', 'kmbk-member-engine' ) );
		}

		$membership_id = (int) $wpdb->insert_id;

		if ( in_array( $status, self::ACCESS_STATUSES, true ) ) {
			$this->sync_user_role( $insert['user_id'], $insert['plan_id'], true );
			do_action( 'kmbk_member_engine_membership_activated', $membership_id, $insert['user_id'], $insert['plan_id'] );
		}

		return $membership_id;
	}

	/**
	 * Update membership fields and trigger lifecycle hooks on status transitions.
	 *
	 * @param int                  $id   Membership ID.
	 * @param array<string, mixed> $data Fields to update.
	 */
	public function update( int $id, array $data ): bool {
		global $wpdb;

		$existing = $this->find( $id );
		if ( ! $existing ) {
			return false;
		}

		$update = array(
			'updated_at' => current_time( 'mysql', true ),
		);

		$allowed_scalar = array(
			'plan_id',
			'status',
			'gateway',
			'gateway_customer_id',
			'gateway_subscription_id',
			'started_at',
			'expires_at',
			'canceled_at',
		);

		foreach ( $allowed_scalar as $field ) {
			if ( array_key_exists( $field, $data ) ) {
				$update[ $field ] = $data[ $field ];
			}
		}

		if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
			$merged         = array_replace_recursive( $existing->meta, $data['meta'] );
			$update['meta'] = wp_json_encode( $merged );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$result = false !== $wpdb->update( $this->table(), $update, array( 'id' => $id ) );

		if ( $result && isset( $update['status'] ) && $update['status'] !== $existing->status ) {
			$new_status = (string) $update['status'];
			$plan_id    = (int) ( $update['plan_id'] ?? $existing->plan_id );

			if ( in_array( $new_status, self::ACCESS_STATUSES, true ) ) {
				$this->sync_user_role( $existing->user_id, $plan_id, true );
				do_action( 'kmbk_member_engine_membership_activated', $id, $existing->user_id, $plan_id );
			} elseif ( 'canceled' === $new_status ) {
				$this->sync_user_role( $existing->user_id, $plan_id, false );
				do_action( 'kmbk_member_engine_membership_canceled', $id, $existing->user_id, $plan_id );
			} elseif ( 'expired' === $new_status ) {
				$this->sync_user_role( $existing->user_id, $plan_id, false );
				do_action( 'kmbk_member_engine_membership_expired', $id, $existing->user_id, $plan_id );
			}

			do_action( 'kmbk_member_engine_membership_status_changed', $id, $existing->status, $new_status );
		}

		return $result;
	}

	/**
	 * Activate a membership (helper used by gateways & webhooks).
	 *
	 * @param int                  $id    Membership ID.
	 * @param array<string, mixed> $extra Optional gateway IDs/expires_at.
	 */
	public function activate( int $id, array $extra = array() ): bool {
		$existing = $this->find( $id );
		if ( ! $existing ) {
			return false;
		}

		$data = array_merge(
			array(
				'status'     => 'active',
				'started_at' => $existing->started_at ?: current_time( 'mysql', true ),
			),
			$extra
		);

		return $this->update( $id, $data );
	}

	/**
	 * Cancel a membership record.
	 */
	public function cancel( int $id ): bool {
		return $this->update(
			$id,
			array(
				'status'      => 'canceled',
				'canceled_at' => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Delete a membership record.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		return false !== $wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Cron handler: mark active/trialing memberships past expires_at as expired.
	 */
	public function expire_overdue_memberships(): void {
		global $wpdb;
		$table = $this->table();
		$now   = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$overdue = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE status IN ('active','trialing') AND expires_at IS NOT NULL AND expires_at != '0000-00-00 00:00:00' AND expires_at <= %s",
				$table,
				$now
			)
		);

		if ( ! is_array( $overdue ) ) {
			return;
		}

		foreach ( $overdue as $row ) {
			$this->update( (int) $row->id, array( 'status' => 'expired' ) );
		}
	}

	/**
	 * Add or remove the optional WordPress role configured on a plan.
	 */
	private function sync_user_role( int $user_id, int $plan_id, bool $add ): void {
		$plan = kmbk_member_engine()->plans->find( $plan_id );
		if ( ! $plan || empty( $plan->wp_role ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! $user || user_can( $user, 'manage_options' ) ) {
			return;
		}

		if ( $add ) {
			$user->add_role( $plan->wp_role );
		} else {
			$user->remove_role( $plan->wp_role );
		}
	}

	/**
	 * Hydrate row types and JSON meta.
	 */
	private function hydrate( object $row ): object {
		$row->id      = (int) $row->id;
		$row->user_id = (int) $row->user_id;
		$row->plan_id = (int) $row->plan_id;

		$decoded   = json_decode( (string) $row->meta, true );
		$row->meta = is_array( $decoded ) ? $decoded : array();

		return $row;
	}
}
