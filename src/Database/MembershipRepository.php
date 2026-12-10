<?php
/**
 * Repository for User Memberships & Activity Log.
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

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kmbkmb_memberships';
	}

	private function activity_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kmbkmb_activity_log';
	}

	public function find( int $id ): ?object {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id )
		);

		return $row ? $this->hydrate( $row ) : null;
	}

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
	 * Query memberships for admin listing with search, filters, and pagination.
	 *
	 * @param array<string, mixed> $args Optional filters: status, plan_id, gateway, search, limit, offset.
	 * @return array<int, object>
	 */
	public function query( array $args = array() ): array {
		global $wpdb;
		$table   = $this->table();
		$users   = $wpdb->users;
		$status  = ! empty( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		$plan_id = ! empty( $args['plan_id'] ) ? (int) $args['plan_id'] : 0;
		$gateway = ! empty( $args['gateway'] ) ? sanitize_key( (string) $args['gateway'] ) : '';
		$search  = ! empty( $args['search'] ) ? trim( sanitize_text_field( (string) $args['search'] ) ) : '';
		$limit   = max( 1, (int) ( $args['limit'] ?? 50 ) );
		$offset  = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$like    = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.* FROM %i AS m
				LEFT JOIN %i AS u ON u.ID = m.user_id
				WHERE ( %s = '' OR m.status = %s )
					AND ( %d = 0 OR m.plan_id = %d )
					AND ( %s = '' OR m.gateway = %s )
					AND ( %s = '' OR u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s )
				ORDER BY m.id DESC LIMIT %d OFFSET %d",
				$table,
				$users,
				$status,
				$status,
				$plan_id,
				$plan_id,
				$gateway,
				$gateway,
				$search,
				$like,
				$like,
				$like,
				$limit,
				$offset
			)
		);

		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Count filtered memberships (for pagination).
	 *
	 * @param array<string, mixed> $args Optional filters: status, plan_id, gateway, search.
	 */
	public function count_filtered( array $args = array() ): int {
		global $wpdb;
		$table   = $this->table();
		$users   = $wpdb->users;
		$status  = ! empty( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		$plan_id = ! empty( $args['plan_id'] ) ? (int) $args['plan_id'] : 0;
		$gateway = ! empty( $args['gateway'] ) ? sanitize_key( (string) $args['gateway'] ) : '';
		$search  = ! empty( $args['search'] ) ? trim( sanitize_text_field( (string) $args['search'] ) ) : '';
		$like    = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i AS m
				LEFT JOIN %i AS u ON u.ID = m.user_id
				WHERE ( %s = '' OR m.status = %s )
					AND ( %d = 0 OR m.plan_id = %d )
					AND ( %s = '' OR m.gateway = %s )
					AND ( %s = '' OR u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s )",
				$table,
				$users,
				$status,
				$status,
				$plan_id,
				$plan_id,
				$gateway,
				$gateway,
				$search,
				$like,
				$like,
				$like
			)
		);
	}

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
	 * Count memberships canceled since a given UTC datetime string (for churn reporting).
	 */
	public function count_canceled_since( string $since_mysql ): int {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status = 'canceled' AND canceled_at IS NOT NULL AND canceled_at >= %s",
				$table,
				$since_mysql
			)
		);
	}

	/**
	 * Active member counts grouped by plan_id.
	 *
	 * @return array<int, int>
	 */
	public function active_counts_by_plan(): array {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT plan_id, COUNT(*) AS cnt FROM %i WHERE status IN ('active','trialing') GROUP BY plan_id",
				$table
			)
		);
		$map = array();
		foreach ( (array) $rows as $r ) {
			$map[ (int) $r->plan_id ] = (int) $r->cnt;
		}
		return $map;
	}

	/**
	 * Find active memberships expiring within a UTC datetime window (for reminder emails).
	 *
	 * @return array<int, object>
	 */
	public function find_expiring_between( string $start_mysql, string $end_mysql ): array {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status IN ('active','trialing') AND expires_at IS NOT NULL AND expires_at >= %s AND expires_at <= %s",
				$table,
				$start_mysql,
				$end_mysql
			)
		);
		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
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
			'cancel_at_period_end'    => ! empty( $data['cancel_at_period_end'] ) ? 1 : 0,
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

		// Auto-compute expires_at for expiring one-time plans when activated immediately.
		if ( in_array( $status, self::ACCESS_STATUSES, true ) && empty( $insert['expires_at'] ) ) {
			$insert['expires_at'] = $this->compute_plan_default_expiry( $insert['plan_id'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table.
		$result = $wpdb->insert( $this->table(), $insert );
		if ( false === $result ) {
			return new \WP_Error( 'kmbkmb_db_error', __( 'Could not create membership record.', 'kmbk-member-engine' ) );
		}

		$membership_id = (int) $wpdb->insert_id;

		if ( in_array( $status, self::ACCESS_STATUSES, true ) ) {
			$this->sync_user_role( $insert['user_id'], $insert['plan_id'], true );
			$this->log_activity( $insert['user_id'], $membership_id, 'membership_activated', sprintf( 'Membership #%d activated on plan #%d (%s)', $membership_id, $insert['plan_id'], $insert['gateway'] ) );
			do_action( 'kmbk_member_engine_membership_activated', $membership_id, $insert['user_id'], $insert['plan_id'] );
		} else {
			$this->log_activity( $insert['user_id'], $membership_id, 'membership_created', sprintf( 'Membership #%d created (%s)', $membership_id, $status ) );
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
			'cancel_at_period_end',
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

		if ( $result && isset( $update['plan_id'] ) && (int) $update['plan_id'] !== $existing->plan_id ) {
			$this->sync_user_role( $existing->user_id, $existing->plan_id, false );
			$new_status_check = (string) ( $update['status'] ?? $existing->status );
			if ( in_array( $new_status_check, self::ACCESS_STATUSES, true ) ) {
				$this->sync_user_role( $existing->user_id, (int) $update['plan_id'], true );
			}
			$this->log_activity( $existing->user_id, $id, 'plan_switched', sprintf( 'Switched from plan #%d to plan #%d', $existing->plan_id, (int) $update['plan_id'] ) );
			do_action( 'kmbk_member_engine_plan_switched', $id, $existing->user_id, $existing->plan_id, (int) $update['plan_id'] );
		}

		if ( $result && isset( $update['status'] ) && $update['status'] !== $existing->status ) {
			$new_status = (string) $update['status'];
			$plan_id    = (int) ( $update['plan_id'] ?? $existing->plan_id );

			if ( in_array( $new_status, self::ACCESS_STATUSES, true ) ) {
				$this->sync_user_role( $existing->user_id, $plan_id, true );
				$this->log_activity( $existing->user_id, $id, 'membership_activated', sprintf( 'Membership #%d status changed %s → %s', $id, $existing->status, $new_status ) );
				do_action( 'kmbk_member_engine_membership_activated', $id, $existing->user_id, $plan_id );
			} elseif ( 'canceled' === $new_status ) {
				$this->sync_user_role( $existing->user_id, $plan_id, false );
				$this->log_activity( $existing->user_id, $id, 'membership_canceled', sprintf( 'Membership #%d canceled', $id ) );
				do_action( 'kmbk_member_engine_membership_canceled', $id, $existing->user_id, $plan_id );
			} elseif ( 'expired' === $new_status ) {
				$this->sync_user_role( $existing->user_id, $plan_id, false );
				$this->log_activity( $existing->user_id, $id, 'membership_expired', sprintf( 'Membership #%d expired', $id ) );
				do_action( 'kmbk_member_engine_membership_expired', $id, $existing->user_id, $plan_id );
			} elseif ( 'past_due' === $new_status ) {
				$this->log_activity( $existing->user_id, $id, 'membership_past_due', sprintf( 'Membership #%d marked past due', $id ) );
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

		$default_expiry = ( empty( $extra['expires_at'] ) && empty( $existing->expires_at ) )
			? $this->compute_plan_default_expiry( $existing->plan_id )
			: ( $extra['expires_at'] ?? $existing->expires_at );

		$data = array_merge(
			array(
				'status'               => 'active',
				'cancel_at_period_end' => 0,
				'started_at'           => $existing->started_at ?: current_time( 'mysql', true ),
				'expires_at'           => $default_expiry,
			),
			$extra
		);

		return $this->update( $id, $data );
	}

	/**
	 * Schedule cancellation at period end so the member keeps paid access until expires_at.
	 */
	public function schedule_cancel( int $id ): bool {
		$existing = $this->find( $id );
		if ( ! $existing ) {
			return false;
		}
		$ok = $this->update(
			$id,
			array(
				'cancel_at_period_end' => 1,
				'canceled_at'          => current_time( 'mysql', true ),
			)
		);
		if ( $ok ) {
			$this->log_activity( $existing->user_id, $id, 'cancel_scheduled', sprintf( 'Membership #%d scheduled to cancel at period end', $id ) );
			do_action( 'kmbk_member_engine_membership_canceled', $id, $existing->user_id, $existing->plan_id );
		}
		return $ok;
	}

	/**
	 * Resume a membership previously scheduled to cancel at period end.
	 */
	public function resume( int $id ): bool {
		$existing = $this->find( $id );
		if ( ! $existing ) {
			return false;
		}
		$ok = $this->update(
			$id,
			array(
				'cancel_at_period_end' => 0,
				'canceled_at'          => null,
			)
		);
		if ( $ok ) {
			$this->log_activity( $existing->user_id, $id, 'membership_resumed', sprintf( 'Membership #%d resumed before period end', $id ) );
		}
		return $ok;
	}

	public function cancel( int $id ): bool {
		return $this->update(
			$id,
			array(
				'status'               => 'canceled',
				'cancel_at_period_end' => 0,
				'canceled_at'          => current_time( 'mysql', true ),
			)
		);
	}

	public function delete( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		return false !== $wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );
	}

	public function expire_overdue_memberships(): void {
		global $wpdb;
		$table = $this->table();
		$now   = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$overdue = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, cancel_at_period_end FROM %i WHERE status IN ('active','trialing') AND expires_at IS NOT NULL AND expires_at != '0000-00-00 00:00:00' AND expires_at <= %s",
				$table,
				$now
			)
		);

		if ( ! is_array( $overdue ) ) {
			return;
		}

		foreach ( $overdue as $row ) {
			$new_status = ! empty( $row->cancel_at_period_end ) ? 'canceled' : 'expired';
			$this->update( (int) $row->id, array( 'status' => $new_status, 'cancel_at_period_end' => 0 ) );
		}
	}

	/**
	 * Record an entry in the activity log table.
	 *
	 * @param array<string, mixed> $meta Extra structured metadata.
	 */
	public function log_activity( int $user_id, int $membership_id, string $event_type, string $summary, array $meta = array() ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$this->activity_table(),
			array(
				'user_id'       => $user_id,
				'membership_id' => $membership_id,
				'event_type'    => sanitize_key( $event_type ),
				'summary'       => sanitize_text_field( substr( $summary, 0, 250 ) ),
				'meta'          => wp_json_encode( $meta ),
				'created_at'    => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Retrieve recent activity log entries.
	 *
	 * @return array<int, object>
	 */
	public function get_activity_log( int $limit = 50, int $user_id = 0 ): array {
		global $wpdb;
		$table = $this->activity_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE (%d = 0 OR user_id = %d) ORDER BY id DESC LIMIT %d',
				$table,
				$user_id,
				$user_id,
				max( 1, $limit )
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	private function compute_plan_default_expiry( int $plan_id ): ?string {
		$plan = kmbk_member_engine()->plans->find( $plan_id );
		if ( ! $plan ) {
			return null;
		}
		if ( 'one_time' === $plan->type && ! empty( $plan->duration_days ) && (int) $plan->duration_days > 0 ) {
			return gmdate( 'Y-m-d H:i:s', time() + ( (int) $plan->duration_days * DAY_IN_SECONDS ) );
		}
		return null;
	}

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

	private function hydrate( object $row ): object {
		$row->id                   = (int) $row->id;
		$row->user_id              = (int) $row->user_id;
		$row->plan_id              = (int) $row->plan_id;
		$row->cancel_at_period_end = ! empty( $row->cancel_at_period_end );

		$decoded   = json_decode( (string) $row->meta, true );
		$row->meta = is_array( $decoded ) ? $decoded : array();

		return $row;
	}
}
