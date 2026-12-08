<?php
/**
 * Uninstall handler for MemberCraft.
 *
 * Only removes database tables and options if the site administrator
 * explicitly enabled "Delete all data on uninstall" in settings.
 *
 * @package MemberCraft
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$membercraft_settings = get_option( 'membercraft_settings', array() );

if ( empty( $membercraft_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$membercraft_tables = array(
	$wpdb->prefix . 'mc_payments',
	$wpdb->prefix . 'mc_memberships',
	$wpdb->prefix . 'mc_plans',
);

foreach ( $membercraft_tables as $membercraft_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing custom plugin tables during uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $membercraft_table ) );
}

delete_option( 'membercraft_settings' );
delete_option( 'membercraft_gateway_settings' );
delete_option( 'membercraft_style_settings' );
delete_option( 'membercraft_email_settings' );
delete_option( 'membercraft_custom_fields' );
delete_option( 'membercraft_db_version' );
delete_option( 'membercraft_version' );

// Clean up post meta created by the plugin.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk postmeta cleanup during uninstall.
$wpdb->query(
	$wpdb->prepare(
		'DELETE FROM %i WHERE meta_key LIKE %s',
		$wpdb->postmeta,
		'_mc_%'
	)
);
