<?php
/**
 * Repository for Bulk Content Access Rules (Categories, Tags, CPTs, URL Patterns & Drip).
 *
 * @package KMBKMemberEngine\Database
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AccessRuleRepository {

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kmbkmb_access_rules';
	}

	/**
	 * @return array<int, object>
	 */
	public function all( bool $active_only = false ): array {
		global $wpdb;
		$table = $this->table();
		if ( $active_only ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'active' ORDER BY id ASC", $table ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', $table ) );
		}
		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * @param array<string, mixed> $data Rule fields.
	 */
	public function create( array $data ): int {
		global $wpdb;
		$allowed_types = array( 'category', 'tag', 'post_type', 'url_pattern' );
		$rule_type     = sanitize_key( (string) ( $data['rule_type'] ?? 'category' ) );
		if ( ! in_array( $rule_type, $allowed_types, true ) ) {
			$rule_type = 'category';
		}

		$plan_ids = array_values( array_filter( array_map( 'absint', is_array( $data['plan_ids'] ?? null ) ? $data['plan_ids'] : array() ) ) );
		$insert   = array(
			'name'         => sanitize_text_field( (string) ( $data['name'] ?? '' ) ),
			'rule_type'    => $rule_type,
			'target_value' => sanitize_text_field( (string) ( $data['target_value'] ?? '' ) ),
			'access_mode'  => in_array( $data['access_mode'] ?? 'plans', array( 'plans', 'any_member', 'logged_in' ), true ) ? (string) $data['access_mode'] : 'plans',
			'plan_ids'     => wp_json_encode( $plan_ids ),
			'action'       => in_array( $data['action'] ?? 'paywall', array( 'paywall', 'redirect_login', 'teaser', 'redirect' ), true ) ? (string) $data['action'] : 'paywall',
			'redirect_url' => esc_url_raw( (string) ( $data['redirect_url'] ?? '' ) ),
			'drip_days'    => max( 0, absint( $data['drip_days'] ?? 0 ) ),
			'status'       => ( 'inactive' === ( $data['status'] ?? 'active' ) ) ? 'inactive' : 'active',
			'created_at'   => current_time( 'mysql', true ),
		);

		if ( '' === $insert['name'] || '' === $insert['target_value'] ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $this->table(), $insert );
		return (int) $wpdb->insert_id;
	}

	public function delete( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );
	}

	private function hydrate( object $row ): object {
		$row->id        = (int) $row->id;
		$row->drip_days = isset( $row->drip_days ) ? max( 0, (int) $row->drip_days ) : 0;
		$decoded        = json_decode( (string) $row->plan_ids, true );
		$row->plan_ids  = is_array( $decoded ) ? array_map( 'absint', $decoded ) : array();
		return $row;
	}
}
