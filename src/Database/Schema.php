<?php
/**
 * Database schema manager for KMBK Member Engine custom tables.
 *
 * @package KMBKMemberEngine\Database
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Schema {

	/**
	 * Create or update custom tables using dbDelta.
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$plans_table       = $wpdb->prefix . 'kmbkmb_plans';
		$memberships_table = $wpdb->prefix . 'kmbkmb_memberships';
		$payments_table    = $wpdb->prefix . 'kmbkmb_payments';

		$sql_plans = "CREATE TABLE {$plans_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(100) NOT NULL,
			name varchar(190) NOT NULL,
			description text NULL,
			features longtext NULL,
			badge_text varchar(60) NULL,
			is_featured tinyint(1) NOT NULL DEFAULT 0,
			type varchar(20) NOT NULL DEFAULT 'free',
			price decimal(10,2) NOT NULL DEFAULT 0.00,
			currency varchar(10) NOT NULL DEFAULT 'USD',
			billing_interval varchar(20) NOT NULL DEFAULT 'month',
			billing_interval_count int(11) unsigned NOT NULL DEFAULT 1,
			trial_days int(11) unsigned NOT NULL DEFAULT 0,
			wp_role varchar(60) NOT NULL DEFAULT '',
			redirect_url varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			sort_order int(11) NOT NULL DEFAULT 0,
			gateway_meta longtext NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY status (status),
			KEY sort_order (sort_order)
		) {$charset_collate};";

		$sql_memberships = "CREATE TABLE {$memberships_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			plan_id bigint(20) unsigned NOT NULL,
			status varchar(30) NOT NULL DEFAULT 'pending',
			gateway varchar(40) NOT NULL DEFAULT 'free',
			gateway_customer_id varchar(190) NOT NULL DEFAULT '',
			gateway_subscription_id varchar(190) NOT NULL DEFAULT '',
			started_at datetime NULL,
			expires_at datetime NULL,
			canceled_at datetime NULL,
			meta longtext NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY plan_id (plan_id),
			KEY status (status),
			KEY gateway_subscription_id (gateway_subscription_id)
		) {$charset_collate};";

		$sql_payments = "CREATE TABLE {$payments_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			membership_id bigint(20) unsigned NOT NULL DEFAULT 0,
			plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
			gateway varchar(40) NOT NULL DEFAULT 'free',
			gateway_transaction_id varchar(190) NOT NULL DEFAULT '',
			amount decimal(10,2) NOT NULL DEFAULT 0.00,
			currency varchar(10) NOT NULL DEFAULT 'USD',
			status varchar(30) NOT NULL DEFAULT 'pending',
			meta longtext NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY membership_id (membership_id),
			KEY gateway_transaction_id (gateway_transaction_id),
			KEY status (status)
		) {$charset_collate};";

		dbDelta( $sql_plans );
		dbDelta( $sql_memberships );
		dbDelta( $sql_payments );
	}
}
