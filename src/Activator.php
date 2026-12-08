<?php
/**
 * Plugin activation and deactivation routines.
 *
 * @package KMBKMemberEngine
 */

declare(strict_types=1);

namespace KMBKMemberEngine;

use KMBKMemberEngine\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Activator {

	/**
	 * Run on plugin activation.
	 */
	public static function activate(): void {
		Schema::create_tables();
		self::seed_default_options();
		self::schedule_cron();

		update_option( 'kmbk_member_engine_version', KMBK_MEMBER_ENGINE_VERSION );
		update_option( 'kmbk_member_engine_db_version', KMBK_MEMBER_ENGINE_DB_VERSION );

		flush_rewrite_rules();
	}

	/**
	 * Run on plugin deactivation.
	 */
	public static function deactivate(): void {
		$timestamp = wp_next_scheduled( 'kmbk_member_engine_daily_expiration_check' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'kmbk_member_engine_daily_expiration_check' );
		}

		flush_rewrite_rules();
	}

	/**
	 * Seed default customizable settings if not already present.
	 */
	private static function seed_default_options(): void {
		if ( false === get_option( 'kmbk_member_engine_settings' ) ) {
			add_option(
				'kmbk_member_engine_settings',
				array(
					'currency'                 => 'USD',
					'currency_symbol'          => '$',
					'currency_position'        => 'before',
					'pricing_page_id'            => 0,
					'checkout_page_id'           => 0,
					'account_page_id'            => 0,
					'profile_page_id'            => 0,
					'login_page_id'              => 0,
					'replace_wp_profile'         => 1,
					'hide_admin_bar_for_members' => 1,
					'block_wp_admin_for_members' => 0,
					'admin_bypass_restriction'   => 1,
					'default_teaser_words'     => 40,
					'delete_data_on_uninstall' => 0,
				)
			);
		}

		if ( false === get_option( 'kmbk_member_engine_style_settings' ) ) {
			add_option(
				'kmbk_member_engine_style_settings',
				array(
					'primary_color'      => '#4f46e5',
					'primary_hover'      => '#4338ca',
					'accent_color'       => '#10b981',
					'surface_color'      => '#ffffff',
					'border_color'       => '#e5e7eb',
					'text_color'         => '#111827',
					'muted_text_color'   => '#6b7280',
					'border_radius'      => '12',
					'button_style'       => 'solid',
					'paywall_layout'     => 'card',
					'paywall_heading'    => __( 'Members-Only Content', 'kmbk-member-engine' ),
					'paywall_message'    => __( 'Join a membership plan to unlock full access to this page and all exclusive member benefits.', 'kmbk-member-engine' ),
					'paywall_cta_label'  => __( 'View Membership Plans', 'kmbk-member-engine' ),
					'login_prompt_label' => __( 'Already a member? Log in', 'kmbk-member-engine' ),
					'custom_css'         => '',
				)
			);
		}

		if ( false === get_option( 'kmbk_member_engine_gateway_settings' ) ) {
			add_option(
				'kmbk_member_engine_gateway_settings',
				array(
					'free'   => array(
						'enabled'          => 1,
						'require_approval' => 0,
					),
					'stripe' => array(
						'enabled'              => 0,
						'test_mode'            => 1,
						'test_publishable_key' => '',
						'test_secret_key'      => '',
						'live_publishable_key' => '',
						'live_secret_key'      => '',
						'webhook_secret'       => '',
					),
					'paypal' => array(
						'enabled'             => 0,
						'test_mode'           => 1,
						'sandbox_client_id'   => '',
						'sandbox_secret'      => '',
						'live_client_id'      => '',
						'live_secret'         => '',
						'webhook_id'          => '',
					),
					'square' => array(
						'enabled'                => 0,
						'test_mode'              => 1,
						'sandbox_access_token'   => '',
						'sandbox_location_id'    => '',
						'live_access_token'      => '',
						'live_location_id'       => '',
						'webhook_signature_key'  => '',
					),
				)
			);
		}

		if ( false === get_option( 'kmbk_member_engine_email_settings' ) ) {
			add_option(
				'kmbk_member_engine_email_settings',
				array(
					'from_name'                => get_bloginfo( 'name' ),
					'from_email'               => get_option( 'admin_email' ),
					'enable_welcome_email'     => 1,
					'welcome_subject'          => __( 'Welcome to {site_name} — Your {plan_name} membership is active!', 'kmbk-member-engine' ),
					'welcome_body'             => __( "Hi {user_name},\n\nThank you for joining {plan_name} on {site_name}!\n\nYou can manage your membership anytime here:\n{account_url}\n\nBest,\n{site_name}", 'kmbk-member-engine' ),
					'enable_receipt_email'     => 1,
					'receipt_subject'          => __( 'Payment Receipt — {plan_name} ({amount})', 'kmbk-member-engine' ),
					'receipt_body'             => __( "Hi {user_name},\n\nWe received your payment of {amount} for {plan_name}.\n\nTransaction ID: {transaction_id}\nManage Account: {account_url}\n\nThank you!", 'kmbk-member-engine' ),
					'enable_cancel_email'      => 1,
					'cancel_subject'           => __( 'Your {plan_name} membership has been canceled', 'kmbk-member-engine' ),
					'cancel_body'              => __( "Hi {user_name},\n\nYour {plan_name} membership on {site_name} has been canceled. You can rejoin anytime from our membership page.\n\nBest,\n{site_name}", 'kmbk-member-engine' ),
				)
			);
		}

		if ( false === get_option( 'kmbk_member_engine_custom_fields' ) ) {
			add_option( 'kmbk_member_engine_custom_fields', array() );
		}
	}

	/**
	 * Schedule daily cron job to expire memberships whose expiration date has passed.
	 */
	private static function schedule_cron(): void {
		if ( ! wp_next_scheduled( 'kmbk_member_engine_daily_expiration_check' ) ) {
			wp_schedule_event( time(), 'daily', 'kmbk_member_engine_daily_expiration_check' );
		}
	}
}
