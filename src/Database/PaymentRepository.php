<?php
/**
 * Repository for Payment Transactions.
 *
 * @package KMBKMemberEngine\Database
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentRepository {

	/**
	 * Table name.
	 */
	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kmbkmb_payments';
	}

	/**
	 * Record a payment transaction (idempotent by gateway + gateway_transaction_id).
	 *
	 * @param array<string, mixed> $data Payment data.
	 * @return int Payment ID.
	 */
	public function record( array $data ): int {
		global $wpdb;

		$gateway        = sanitize_key( (string) ( $data['gateway'] ?? 'free' ) );
		$transaction_id = sanitize_text_field( (string) ( $data['gateway_transaction_id'] ?? '' ) );

		if ( '' !== $transaction_id ) {
			$existing = $this->find_by_transaction_id( $gateway, $transaction_id );
			if ( $existing ) {
				if ( isset( $data['status'] ) && $data['status'] !== $existing->status ) {
					$this->update_status( $existing->id, sanitize_key( (string) $data['status'] ) );
				}
				return $existing->id;
			}
		}

		$insert = array(
			'user_id'                => absint( $data['user_id'] ?? 0 ),
			'membership_id'          => absint( $data['membership_id'] ?? 0 ),
			'plan_id'                => absint( $data['plan_id'] ?? 0 ),
			'gateway'                => $gateway,
			'gateway_transaction_id' => $transaction_id,
			'amount'                 => number_format( (float) ( $data['amount'] ?? 0 ), 2, '.', '' ),
			'currency'               => strtoupper( sanitize_text_field( (string) ( $data['currency'] ?? kmbk_member_engine()->get_setting( 'currency', 'USD' ) ) ) ),
			'status'                 => sanitize_key( (string) ( $data['status'] ?? 'completed' ) ),
			'meta'                   => wp_json_encode( is_array( $data['meta'] ?? null ) ? $data['meta'] : array() ),
			'created_at'             => current_time( 'mysql', true ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table.
		$wpdb->insert( $this->table(), $insert );
		$payment_id = (int) $wpdb->insert_id;

		if ( 'completed' === $insert['status'] ) {
			do_action( 'kmbk_member_engine_payment_completed', $payment_id, $insert );
		}

		return $payment_id;
	}

	/**
	 * Find a payment by gateway + external transaction ID.
	 */
	public function find_by_transaction_id( string $gateway, string $transaction_id ): ?object {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE gateway = %s AND gateway_transaction_id = %s LIMIT 1',
				$table,
				sanitize_key( $gateway ),
				sanitize_text_field( $transaction_id )
			)
		);

		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Update payment status.
	 */
	public function update_status( int $id, string $status ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		return false !== $wpdb->update(
			$this->table(),
			array( 'status' => sanitize_key( $status ) ),
			array( 'id' => $id )
		);
	}

	/**
	 * Retrieve payments for a user.
	 *
	 * @return array<int, object>
	 */
	public function get_for_user( int $user_id ): array {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 50',
				$table,
				$user_id
			)
		);

		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Query payments for admin ledger.
	 *
	 * @param array<string, mixed> $args Optional filters.
	 * @return array<int, object>
	 */
	public function query( array $args = array() ): array {
		global $wpdb;
		$table   = $this->table();
		$gateway = ! empty( $args['gateway'] ) ? sanitize_key( (string) $args['gateway'] ) : '';
		$status  = ! empty( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		$limit   = max( 1, (int) ( $args['limit'] ?? 50 ) );
		$offset  = max( 0, (int) ( $args['offset'] ?? 0 ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE ( %s = '' OR gateway = %s )
					AND ( %s = '' OR status = %s )
				ORDER BY id DESC LIMIT %d OFFSET %d",
				$table,
				$gateway,
				$gateway,
				$status,
				$status,
				$limit,
				$offset
			)
		);

		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Sum total completed revenue.
	 */
	public function total_revenue(): float {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$total = $wpdb->get_var(
			$wpdb->prepare( 'SELECT SUM(amount) FROM %i WHERE status = %s', $table, 'completed' )
		);

		return (float) ( $total ?: 0.0 );
	}

	/**
	 * Hydrate payment row.
	 */
	private function hydrate( object $row ): object {
		$row->id            = (int) $row->id;
		$row->user_id       = (int) $row->user_id;
		$row->membership_id = (int) $row->membership_id;
		$row->plan_id       = (int) $row->plan_id;
		$row->amount        = (float) $row->amount;

		$decoded   = json_decode( (string) $row->meta, true );
		$row->meta = is_array( $decoded ) ? $decoded : array();

		return $row;
	}
}
