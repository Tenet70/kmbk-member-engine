<?php
/**
 * Main Plugin Service Container and Bootstrapper.
 *
 * @package KMBKMemberEngine
 */

declare(strict_types=1);

namespace KMBKMemberEngine;

use KMBKMemberEngine\Access\AccessManager;
use KMBKMemberEngine\Access\ContentFilter;
use KMBKMemberEngine\Access\MenuVisibility;
use KMBKMemberEngine\Access\RestrictionMetaBox;
use KMBKMemberEngine\Admin\AdminMenu;
use KMBKMemberEngine\Admin\PagesListIntegration;
use KMBKMemberEngine\Database\AccessRuleRepository;
use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PaymentRepository;
use KMBKMemberEngine\Database\PlanRepository;
use KMBKMemberEngine\Database\Schema;
use KMBKMemberEngine\Emails\EmailManager;
use KMBKMemberEngine\Frontend\Assets;
use KMBKMemberEngine\Frontend\Blocks;
use KMBKMemberEngine\Frontend\CheckoutHandler;
use KMBKMemberEngine\Frontend\Shortcodes;
use KMBKMemberEngine\Gateways\GatewayManager;
use KMBKMemberEngine\Gateways\WebhookController;
use KMBKMemberEngine\Templates\TemplateLoader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	private static ?Plugin $instance = null;
	private bool $booted             = false;

	public PlanRepository $plans;
	public MembershipRepository $memberships;
	public PaymentRepository $payments;
	public AccessRuleRepository $rules;
	public GatewayManager $gateways;
	public AccessManager $access;
	public TemplateLoader $templates;
	public EmailManager $emails;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		load_plugin_textdomain(
			'kmbk-member-engine',
			false,
			dirname( KMBK_MEMBER_ENGINE_BASENAME ) . '/languages'
		);

		if ( get_option( 'kmbk_member_engine_db_version' ) !== KMBK_MEMBER_ENGINE_DB_VERSION ) {
			Schema::create_tables();
			update_option( 'kmbk_member_engine_db_version', KMBK_MEMBER_ENGINE_DB_VERSION );
		}

		$this->maybe_migrate_legacy_meta();

		// Core services.
		$this->plans       = new PlanRepository();
		$this->memberships = new MembershipRepository();
		$this->payments    = new PaymentRepository();
		$this->rules       = new AccessRuleRepository();
		$this->templates   = new TemplateLoader();
		$this->emails      = new EmailManager( $this->plans );
		$this->gateways    = new GatewayManager( $this->plans, $this->memberships, $this->payments );
		$this->access      = new AccessManager( $this->memberships, $this->plans, $this->rules );

		// Register hooks for lifecycle emails & cron expiration.
		$this->emails->register_hooks();
		add_action( 'kmbk_member_engine_daily_expiration_check', array( $this->memberships, 'expire_overdue_memberships' ) );

		// REST API webhooks & gateway return routes.
		( new WebhookController( $this->gateways ) )->register_hooks();

		// Access restriction, menu visibility & meta boxes.
		( new ContentFilter( $this->access, $this->templates, $this->plans ) )->register_hooks();
		( new RestrictionMetaBox( $this->plans ) )->register_hooks();
		( new MenuVisibility( $this->access, $this->plans ) )->register_hooks();

		// Frontend assets, shortcodes, checkout processing, and Gutenberg blocks.
		( new Assets() )->register_hooks();
		( new CheckoutHandler( $this->plans, $this->memberships, $this->payments, $this->gateways, $this->templates ) )->register_hooks();
		( new Shortcodes( $this->plans, $this->memberships, $this->payments, $this->gateways, $this->access, $this->templates ) )->register_hooks();
		( new Blocks( $this->plans, $this->access, $this->templates ) )->register_hooks();

		// Admin interface.
		if ( is_admin() ) {
			( new AdminMenu( $this->plans, $this->memberships, $this->payments, $this->rules, $this->gateways ) )->register_hooks();
			( new PagesListIntegration( $this->plans ) )->register_hooks();
			add_action( 'admin_notices', array( $this, 'maybe_warn_legacy_plugin' ) );
		}

		do_action( 'kmbk_member_engine_loaded', $this );
	}

	/**
	 * One-time safe migration from legacy pre-rename _mc_* postmeta/usermeta keys to _kmbkmb_*.
	 */
	private function maybe_migrate_legacy_meta(): void {
		if ( get_option( 'kmbk_member_engine_legacy_meta_migrated' ) ) {
			return;
		}
		global $wpdb;
		$post_keys = array(
			'_mc_restrict_enabled'  => '_kmbkmb_restrict_enabled',
			'_mc_restrict_mode'     => '_kmbkmb_restrict_mode',
			'_mc_restrict_plans'    => '_kmbkmb_restrict_plans',
			'_mc_restrict_action'   => '_kmbkmb_restrict_action',
			'_mc_restrict_redirect' => '_kmbkmb_restrict_redirect',
			'_mc_restrict_heading'  => '_kmbkmb_restrict_heading',
			'_mc_restrict_message'  => '_kmbkmb_restrict_message',
		);
		foreach ( $post_keys as $old => $new ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => $new ), array( 'meta_key' => $old ) );
		}

		// Migrate custom avatar & signup field usermeta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->usermeta, array( 'meta_key' => '_kmbkmb_avatar_attachment_id' ), array( 'meta_key' => '_mc_avatar_attachment_id' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"UPDATE {$wpdb->usermeta} SET meta_key = REPLACE(meta_key, '_mc_field_', '_kmbkmb_field_') WHERE meta_key LIKE '\\_mc\\_field\\_%'"
		);

		update_option( 'kmbk_member_engine_legacy_meta_migrated', '1', false );
	}

	/**
	 * Warn admins if an older pre-rename plugin copy is still active alongside KMBK Member Engine.
	 */
	public function maybe_warn_legacy_plugin(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$active = (array) get_option( 'active_plugins', array() );
		foreach ( $active as $plugin_file ) {
			if ( false !== stripos( (string) $plugin_file, 'membercraft' ) ) {
				echo '<div class="notice notice-warning"><p>';
				echo wp_kses_post(
					__( '<strong>KMBK Member Engine:</strong> An older pre-rename plugin copy appears to still be active. Your membership restrictions and fields have been migrated automatically — please deactivate and delete the old copy under <strong>Plugins</strong> to avoid duplicate menus.', 'kmbk-member-engine' )
				);
				echo '</p></div>';
				break;
			}
		}
	}

	public function is_pro(): bool {
		return (bool) apply_filters( 'kmbk_member_engine_is_pro_active', false );
	}

	/**
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_setting( string $key, $default = '' ) {
		$settings = get_option( 'kmbk_member_engine_settings', array() );
		return is_array( $settings ) && array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_style_settings(): array {
		$defaults = array(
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
		);

		$saved = get_option( 'kmbk_member_engine_style_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	public function format_price( float $amount, ?string $currency = null ): string {
		if ( $amount <= 0 ) {
			return __( 'Free', 'kmbk-member-engine' );
		}

		$symbol   = (string) $this->get_setting( 'currency_symbol', '$' );
		$position = (string) $this->get_setting( 'currency_position', 'before' );
		$code     = $currency ?: (string) $this->get_setting( 'currency', 'USD' );

		$symbols_map = array(
			'USD' => '$',
			'EUR' => '€',
			'GBP' => '£',
			'CAD' => 'CA$',
			'AUD' => 'A$',
			'JPY' => '¥',
		);

		if ( $currency && isset( $symbols_map[ strtoupper( $currency ) ] ) ) {
			$symbol = $symbols_map[ strtoupper( $currency ) ];
		}

		$decimals  = in_array( strtoupper( $code ), array( 'JPY', 'KRW', 'VND', 'CLP' ), true ) ? 0 : 2;
		$formatted = number_format( $amount, $decimals );
		$output    = ( 'after' === $position ) ? $formatted . $symbol : $symbol . $formatted;

		return (string) apply_filters( 'kmbk_member_engine_format_price', $output, $amount, $code );
	}

	public function format_plan_price( object $plan ): string {
		if ( 'free' === $plan->type || (float) $plan->price <= 0 ) {
			return __( 'Free', 'kmbk-member-engine' );
		}

		$price = $this->format_price( (float) $plan->price, (string) $plan->currency );

		if ( 'one_time' === $plan->type ) {
			$days = (int) ( $plan->duration_days ?? 0 );
			if ( $days > 0 ) {
				return sprintf(
					/* translators: 1: price, 2: days */
					__( '%1$s (%2$d-day pass)', 'kmbk-member-engine' ),
					$price,
					$days
				);
			}
			return sprintf(
				/* translators: %s: formatted price */
				__( '%s one-time', 'kmbk-member-engine' ),
				$price
			);
		}

		$count    = max( 1, (int) $plan->billing_interval_count );
		$interval = (string) $plan->billing_interval;
		$label    = ( 1 === $count )
			? sprintf( '%s / %s', $price, $interval )
			: sprintf( '%s / %d %ss', $price, $count, $interval );

		$setup = (float) ( $plan->setup_fee ?? 0 );
		if ( $setup > 0 ) {
			$label .= sprintf(
				/* translators: %s: setup fee */
				__( ' + %s setup', 'kmbk-member-engine' ),
				$this->format_price( $setup, (string) $plan->currency )
			);
		}

		return $label;
	}

	public function get_checkout_url( ?string $plan_slug = null ): string {
		$page_id = (int) $this->get_setting( 'checkout_page_id', 0 );
		$url     = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		if ( ! $url ) {
			$url = home_url( '/' );
		}
		if ( $plan_slug ) {
			$url = add_query_arg( 'kmbkmb_plan', rawurlencode( $plan_slug ), $url );
		}
		return (string) apply_filters( 'kmbk_member_engine_checkout_url', $url, $plan_slug );
	}

	public function get_pricing_url(): string {
		$page_id = (int) $this->get_setting( 'pricing_page_id', 0 );
		$url     = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		return (string) apply_filters( 'kmbk_member_engine_pricing_url', $url ?: home_url( '/' ) );
	}

	public function get_account_url(): string {
		$page_id = (int) $this->get_setting( 'account_page_id', 0 );
		$url     = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		return (string) apply_filters( 'kmbk_member_engine_account_url', $url ?: home_url( '/' ) );
	}

	public function get_profile_url(): string {
		$page_id = (int) $this->get_setting( 'profile_page_id', 0 );
		if ( $page_id && get_permalink( $page_id ) ) {
			return (string) apply_filters( 'kmbk_member_engine_profile_url', (string) get_permalink( $page_id ) );
		}
		return (string) apply_filters( 'kmbk_member_engine_profile_url', $this->get_account_url() );
	}

	public function get_login_url( string $redirect = '' ): string {
		$page_id = (int) $this->get_setting( 'login_page_id', 0 );
		if ( $page_id && get_permalink( $page_id ) ) {
			$url = get_permalink( $page_id );
			if ( $redirect ) {
				$url = add_query_arg( 'redirect_to', rawurlencode( $redirect ), $url );
			}
			return (string) $url;
		}
		return wp_login_url( $redirect );
	}

	public function get_lost_password_url(): string {
		$page_id = (int) $this->get_setting( 'lost_password_page_id', 0 );
		if ( $page_id && get_permalink( $page_id ) ) {
			return (string) get_permalink( $page_id );
		}
		return wp_lostpassword_url();
	}
}
