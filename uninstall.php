<?php
/**
 * Uninstall handler for KMBK Member Engine.
 *
 * Only removes database tables and options if the site administrator
 * explicitly enabled "Delete all data on uninstall" in settings.
 *
 * @package KMBKMemberEngine
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$kmbk_member_engine_settings = get_option( 'kmbk_member_engine_settings', array() );

if ( empty( $kmbk_member_engine_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$kmbk_member_engine_tables = array(
	$wpdb->prefix . 'kmbkmb_activity_log',
	$wpdb->prefix . 'kmbkmb_access_rules',
	$wpdb->prefix . 'kmbkmb_payments',
	$wpdb->prefix . 'kmbkmb_memberships',
	$wpdb->prefix . 'kmbkmb_plans',
);

foreach ( $kmbk_member_engine_tables as $kmbk_member_engine_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $kmbk_member_engine_table ) );
}

delete_option( 'kmbk_member_engine_settings' );
delete_option( 'kmbk_member_engine_gateway_settings' );
delete_option( 'kmbk_member_engine_style_settings' );
delete_option( 'kmbk_member_engine_email_settings' );
delete_option( 'kmbk_member_engine_custom_fields' );
delete_option( 'kmbk_member_engine_db_version' );
delete_option( 'kmbk_member_engine_version' );
delete_option( 'kmbk_member_engine_legacy_meta_migrated' );

// Clean up post meta & user meta created by the plugin.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, '_kmbkmb_%' ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, '_kmbkmb_%' ) );
