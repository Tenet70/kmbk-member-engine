<?php
/**
 * Repository for Payment Transactions, Invoices & Revenue Analytics.
 *
 * @package KMBKMemberEngine\Database
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentRepository {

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

		$amount          = (float) ( $data['amount'] ?? 0 );
		$discount_amount = max( 0.0, (float) ( $data['discount_amount'] ?? 0 ) );
		$tax_amount      = max( 0.0, (float) ( $data['tax_amount'] ?? 0 ) );
		$subtotal        = isset( $data['subtotal'] ) ? (float) $data['subtotal'] : max( 0.0, $amount + $discount_amount - $tax_amount );

		$insert = array(
			'invoice_number'         => '',
			'user_id'                => absint( $data['user_id'] ?? 0 ),
			'membership_id'          => absint( $data['membership_id'] ?? 0 ),
			'plan_id'                => absint( $data['plan_id'] ?? 0 ),
			'gateway'                => $gateway,
			'gateway_transaction_id' => $transaction_id,
			'subtotal'               => number_format( $subtotal, 2, '.', '' ),
			'discount_amount'        => number_format( $discount_amount, 2, '.', '' ),
			'tax_amount'             => number_format( $tax_amount, 2, '.', '' ),
			'amount'                 => number_format( $amount, 2, '.', '' ),
			'coupon_code'            => strtoupper( sanitize_text_field( (string) ( $data['coupon_code'] ?? '' ) ) ),
			'currency'               => strtoupper( sanitize_text_field( (string) ( $data['currency'] ?? kmbk_member_engine()->get_setting( 'currency', 'USD' ) ) ) ),
			'status'                 => sanitize_key( (string) ( $data['status'] ?? 'completed' ) ),
			'meta'                   => wp_json_encode( is_array( $data['meta'] ?? null ) ? $data['meta'] : array() ),
			'created_at'             => current_time( 'mysql', true ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table.
		$wpdb->insert( $this->table(), $insert );
		$payment_id = (int) $wpdb->insert_id;

		if ( $payment_id > 0 ) {
			$inv_num = sprintf( 'INV-%s-%05d', gmdate( 'Y' ), $payment_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $this->table(), array( 'invoice_number' => $inv_num ), array( 'id' => $payment_id ) );
			$insert['invoice_number'] = $inv_num;
		}

		if ( 'completed' === $insert['status'] ) {
			kmbk_member_engine()->memberships->log_activity(
				(int) $insert['user_id'],
				(int) $insert['membership_id'],
				'payment_completed',
				sprintf( 'Payment %s completed (%s %s via %s)', $insert['invoice_number'] ?: '#' . $payment_id, $insert['amount'], $insert['currency'], $gateway )
			);
			do_action( 'kmbk_member_engine_payment_completed', $payment_id, $insert );
		}

		return $payment_id;
	}

	public function find( int $id ): ?object {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ) );
		return $row ? $this->hydrate( $row ) : null;
	}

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

	public function update_status( int $id, string $status ): bool {
		global $wpdb;
		$clean = sanitize_key( $status );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$ok = false !== $wpdb->update(
			$this->table(),
			array( 'status' => $clean ),
			array( 'id' => $id )
		);
		if ( $ok && 'completed' === $clean ) {
			$row = $this->find( $id );
			if ( $row ) {
				do_action( 'kmbk_member_engine_payment_completed', $id, (array) $row );
			}
		}
		return $ok;
	}

	/**
	 * @return array<int, object>
	 */
	public function get_for_user( int $user_id ): array {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 100',
				$table,
				$user_id
			)
		);

		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Query payments for admin ledger with search, filters, and pagination.
	 *
	 * @param array<string, mixed> $args Optional filters.
	 * @return array<int, object>
	 */
	public function query( array $args = array() ): array {
		global $wpdb;
		$table   = $this->table();
		$users   = $wpdb->users;
		$gateway = ! empty( $args['gateway'] ) ? sanitize_key( (string) $args['gateway'] ) : '';
		$status  = ! empty( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		$search  = ! empty( $args['search'] ) ? trim( sanitize_text_field( (string) $args['search'] ) ) : '';
		$limit   = max( 1, (int) ( $args['limit'] ?? 50 ) );
		$offset  = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$like    = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.* FROM %i AS p
				LEFT JOIN %i AS u ON u.ID = p.user_id
				WHERE ( %s = '' OR p.gateway = %s )
					AND ( %s = '' OR p.status = %s )
					AND ( %s = '' OR u.user_email LIKE %s OR p.gateway_transaction_id LIKE %s OR p.invoice_number LIKE %s OR p.coupon_code LIKE %s )
				ORDER BY p.id DESC LIMIT %d OFFSET %d",
				$table,
				$users,
				$gateway,
				$gateway,
				$status,
				$status,
				$search,
				$like,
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
	 * @param array<string, mixed> $args Optional filters.
	 */
	public function count_filtered( array $args = array() ): int {
		global $wpdb;
		$table   = $this->table();
		$users   = $wpdb->users;
		$gateway = ! empty( $args['gateway'] ) ? sanitize_key( (string) $args['gateway'] ) : '';
		$status  = ! empty( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : '';
		$search  = ! empty( $args['search'] ) ? trim( sanitize_text_field( (string) $args['search'] ) ) : '';
		$like    = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i AS p
				LEFT JOIN %i AS u ON u.ID = p.user_id
				WHERE ( %s = '' OR p.gateway = %s )
					AND ( %s = '' OR p.status = %s )
					AND ( %s = '' OR u.user_email LIKE %s OR p.gateway_transaction_id LIKE %s OR p.invoice_number LIKE %s OR p.coupon_code LIKE %s )",
				$table,
				$users,
				$gateway,
				$gateway,
				$status,
				$status,
				$search,
				$like,
				$like,
				$like,
				$like
			)
		);
	}

	public function total_revenue(): float {
		global $wpdb;
		$table = $this->table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$total = $wpdb->get_var(
			$wpdb->prepare( 'SELECT SUM(amount) FROM %i WHERE status = %s', $table, 'completed' )
		);

		return (float) ( $total ?: 0.0 );
	}

	public function revenue_since( string $since_mysql ): float {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = $wpdb->get_var(
			$wpdb->prepare( 'SELECT SUM(amount) FROM %i WHERE status = %s AND created_at >= %s', $table, 'completed', $since_mysql )
		);
		return (float) ( $total ?: 0.0 );
	}

	/**
	 * Estimate Monthly Recurring Revenue (MRR) from active recurring memberships.
	 */
	public function calculate_mrr(): float {
		global $wpdb;
		$m_table = $wpdb->prefix . 'kmbkmb_memberships';
		$p_table = $wpdb->prefix . 'kmbkmb_plans';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.price, p.billing_interval, p.billing_interval_count
				FROM %i AS m
				INNER JOIN %i AS p ON p.id = m.plan_id
				WHERE m.status IN ('active','trialing') AND p.type = 'recurring' AND p.price > 0",
				$m_table,
				$p_table
			)
		);

		$mrr = 0.0;
		foreach ( (array) $rows as $r ) {
			$price = (float) $r->price;
			$cnt   = max( 1, (int) $r->billing_interval_count );
			switch ( (string) $r->billing_interval ) {
				case 'day':
					$mrr += ( $price / $cnt ) * 30.0;
					break;
				case 'week':
					$mrr += ( $price / $cnt ) * 4.3333;
					break;
				case 'year':
					$mrr += ( $price / $cnt ) / 12.0;
					break;
				default:
					$mrr += $price / $cnt;
					break;
			}
		}
		return round( $mrr, 2 );
	}

	/**
	 * Monthly revenue totals for the last N months (for Dashboard chart).
	 *
	 * @return array<int, array{label: string, total: float}>
	 */
	public function monthly_revenue_series( int $months = 6 ): array {
		global $wpdb;
		$table  = $this->table();
		$series = array();
		for ( $i = $months - 1; $i >= 0; $i-- ) {
			$ts    = strtotime( "-{$i} months", time() );
			$start = gmdate( 'Y-m-01 00:00:00', $ts );
			$end   = gmdate( 'Y-m-t 23:59:59', $ts );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$sum = (float) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT SUM(amount) FROM %i WHERE status = %s AND created_at >= %s AND created_at <= %s',
					$table,
					'completed',
					$start,
					$end
				)
			);
			$series[] = array(
				'label' => gmdate( 'M Y', $ts ),
				'total' => round( $sum, 2 ),
			);
		}
		return $series;
	}

	private function hydrate( object $row ): object {
		$row->id              = (int) $row->id;
		$row->user_id         = (int) $row->user_id;
		$row->membership_id   = (int) $row->membership_id;
		$row->plan_id         = (int) $row->plan_id;
		$row->subtotal        = isset( $row->subtotal ) ? (float) $row->subtotal : (float) $row->amount;
		$row->discount_amount = isset( $row->discount_amount ) ? (float) $row->discount_amount : 0.0;
		$row->tax_amount      = isset( $row->tax_amount ) ? (float) $row->tax_amount : 0.0;
		$row->amount          = (float) $row->amount;
		$row->invoice_number  = ! empty( $row->invoice_number ) ? (string) $row->invoice_number : sprintf( 'INV-%d', $row->id );

		$decoded   = json_decode( (string) $row->meta, true );
		$row->meta = is_array( $decoded ) ? $decoded : array();

		return $row;
	}
}
