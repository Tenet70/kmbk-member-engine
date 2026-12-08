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
use KMBKMemberEngine\Access\RestrictionMetaBox;
use KMBKMemberEngine\Admin\AdminMenu;
use KMBKMemberEngine\Admin\PagesListIntegration;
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

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	public PlanRepository $plans;
	public MembershipRepository $memberships;
	public PaymentRepository $payments;
	public GatewayManager $gateways;
	public AccessManager $access;
	public TemplateLoader $templates;
	public EmailManager $emails;

	/**
	 * Return singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Initialize repositories, gateways, access control, frontend, and admin.
	 */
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

		// Ensure schema is up to date after plugin upgrades.
		if ( get_option( 'kmbk_member_engine_db_version' ) !== KMBK_MEMBER_ENGINE_DB_VERSION ) {
			Schema::create_tables();
			update_option( 'kmbk_member_engine_db_version', KMBK_MEMBER_ENGINE_DB_VERSION );
		}

		// Core services.
		$this->plans       = new PlanRepository();
		$this->memberships = new MembershipRepository();
		$this->payments    = new PaymentRepository();
		$this->templates   = new TemplateLoader();
		$this->emails      = new EmailManager( $this->plans );
		$this->gateways    = new GatewayManager( $this->plans, $this->memberships, $this->payments );
		$this->access      = new AccessManager( $this->memberships, $this->plans );

		// Register hooks for lifecycle emails & cron expiration.
		$this->emails->register_hooks();
		add_action( 'kmbk_member_engine_daily_expiration_check', array( $this->memberships, 'expire_overdue_memberships' ) );

		// REST API webhooks & gateway return routes.
		( new WebhookController( $this->gateways ) )->register_hooks();

		// Access restriction & meta boxes.
		( new ContentFilter( $this->access, $this->templates, $this->plans ) )->register_hooks();
		( new RestrictionMetaBox( $this->plans ) )->register_hooks();

		// Frontend assets, shortcodes, checkout processing, and Gutenberg blocks.
		( new Assets() )->register_hooks();
		( new CheckoutHandler( $this->plans, $this->memberships, $this->gateways ) )->register_hooks();
		( new Shortcodes( $this->plans, $this->memberships, $this->payments, $this->gateways, $this->access, $this->templates ) )->register_hooks();
		( new Blocks( $this->plans, $this->access, $this->templates ) )->register_hooks();

		// Admin interface.
		if ( is_admin() ) {
			( new AdminMenu( $this->plans, $this->memberships, $this->payments, $this->gateways ) )->register_hooks();
			( new PagesListIntegration( $this->plans ) )->register_hooks();
		}

		/**
		 * Fires after KMBK Member Engine has fully booted.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'kmbk_member_engine_loaded', $this );
	}

	/**
	 * Whether KMBK Member Engine Pro is installed and actively licensed.
	 */
	public function is_pro(): bool {
		return (bool) apply_filters( 'kmbk_member_engine_is_pro_active', false );
	}

	/**
	 * Retrieve a general setting with default fallback.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_setting( string $key, $default = '' ) {
		$settings = get_option( 'kmbk_member_engine_settings', array() );
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Retrieve style settings merged with defaults.
	 *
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

	/**
	 * Format a monetary amount according to site settings.
	 *
	 * @param float       $amount   Amount value.
	 * @param string|null $currency Optional currency code override.
	 * @return string
	 */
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

		$formatted = number_format( $amount, 2 );
		$output    = ( 'after' === $position ) ? $formatted . $symbol : $symbol . $formatted;

		return (string) apply_filters( 'kmbk_member_engine_format_price', $output, $amount, $code );
	}

	/**
	 * Format a plan billing cycle label (e.g. "$19.00 / month").
	 *
	 * @param object $plan Plan object.
	 * @return string
	 */
	public function format_plan_price( object $plan ): string {
		if ( 'free' === $plan->type || (float) $plan->price <= 0 ) {
			return __( 'Free', 'kmbk-member-engine' );
		}

		$price = $this->format_price( (float) $plan->price, (string) $plan->currency );

		if ( 'one_time' === $plan->type ) {
			return sprintf(
				/* translators: %s: formatted price */
				__( '%s one-time', 'kmbk-member-engine' ),
				$price
			);
		}

		$count    = max( 1, (int) $plan->billing_interval_count );
		$interval = (string) $plan->billing_interval;

		if ( 1 === $count ) {
			return sprintf( '%s / %s', $price, $interval );
		}

		return sprintf( '%s / %d %ss', $price, $count, $interval );
	}

	/**
	 * Get the checkout page URL (optionally with a plan slug).
	 *
	 * @param string|null $plan_slug Optional plan slug.
	 * @return string
	 */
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

	/**
	 * Get the pricing/join page URL.
	 *
	 * @return string
	 */
	public function get_pricing_url(): string {
		$page_id = (int) $this->get_setting( 'pricing_page_id', 0 );
		$url     = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		return (string) apply_filters( 'kmbk_member_engine_pricing_url', $url ?: home_url( '/' ) );
	}

	/**
	 * Get the member account page URL.
	 *
	 * @return string
	 */
	public function get_account_url(): string {
		$page_id = (int) $this->get_setting( 'account_page_id', 0 );
		$url     = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		return (string) apply_filters( 'kmbk_member_engine_account_url', $url ?: home_url( '/' ) );
	}

	/**
	 * Get the custom member profile page URL (falls back to Account page).
	 *
	 * @return string
	 */
	public function get_profile_url(): string {
		$page_id = (int) $this->get_setting( 'profile_page_id', 0 );
		if ( $page_id && get_permalink( $page_id ) ) {
			return (string) apply_filters( 'kmbk_member_engine_profile_url', (string) get_permalink( $page_id ) );
		}
		return (string) apply_filters( 'kmbk_member_engine_profile_url', $this->get_account_url() );
	}

	/**
	 * Get the login page URL.
	 *
	 * @param string $redirect Optional redirect URL after login.
	 * @return string
	 */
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
}
