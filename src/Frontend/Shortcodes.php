<?php
/**
 * Shortcodes for Pricing/Join Tables, Direct Checkout, Account, Login, and Inline Gating.
 *
 * Available shortcodes:
 *   [membercraft_pricing]       / [membercraft_join]
 *   [membercraft_checkout]
 *   [membercraft_account]
 *   [membercraft_login]
 *   [membercraft_restrict]
 *
 * @package MemberCraft\Frontend
 */

declare(strict_types=1);

namespace MemberCraft\Frontend;

use MemberCraft\Access\AccessManager;
use MemberCraft\Database\MembershipRepository;
use MemberCraft\Database\PaymentRepository;
use MemberCraft\Database\PlanRepository;
use MemberCraft\Gateways\GatewayManager;
use MemberCraft\Templates\TemplateLoader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Shortcodes {

	private PlanRepository $plans;
	private MembershipRepository $memberships;
	private PaymentRepository $payments;
	private GatewayManager $gateways;
	private AccessManager $access;
	private TemplateLoader $templates;

	public function __construct(
		PlanRepository $plans,
		MembershipRepository $memberships,
		PaymentRepository $payments,
		GatewayManager $gateways,
		AccessManager $access,
		TemplateLoader $templates
	) {
		$this->plans       = $plans;
		$this->memberships = $memberships;
		$this->payments    = $payments;
		$this->gateways    = $gateways;
		$this->access      = $access;
		$this->templates   = $templates;
	}

	public function register_hooks(): void {
		add_shortcode( 'membercraft_pricing', array( $this, 'render_pricing' ) );
		add_shortcode( 'membercraft_join', array( $this, 'render_pricing' ) );
		add_shortcode( 'membercraft_checkout', array( $this, 'render_checkout' ) );
		add_shortcode( 'membercraft_account', array( $this, 'render_account' ) );
		add_shortcode( 'membercraft_login', array( $this, 'render_login' ) );
		add_shortcode( 'membercraft_restrict', array( $this, 'render_restrict' ) );
	}

	/**
	 * Render responsive pricing & membership join table.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function render_pricing( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'plans'       => '', // Optional comma-separated slugs or IDs.
				'columns'     => '3',
				'button_text' => __( 'Join Now', 'membercraft' ),
			),
			is_array( $atts ) ? $atts : array(),
			'membercraft_pricing'
		);

		$all_plans = $this->plans->all( array( 'status' => 'active' ) );

		if ( '' !== trim( (string) $atts['plans'] ) ) {
			$wanted    = array_map( 'trim', explode( ',', (string) $atts['plans'] ) );
			$all_plans = array_values(
				array_filter(
					$all_plans,
					static function ( object $plan ) use ( $wanted ): bool {
						return in_array( (string) $plan->id, $wanted, true ) || in_array( $plan->slug, $wanted, true );
					}
				)
			);
		}

		$user_plan_ids = array();
		if ( is_user_logged_in() ) {
			foreach ( $this->memberships->get_for_user( get_current_user_id(), true ) as $m ) {
				$user_plan_ids[] = (int) $m->plan_id;
			}
		}

		return $this->templates->render(
			'pricing-table.php',
			array(
				'plans'         => $all_plans,
				'columns'       => max( 1, min( 4, (int) $atts['columns'] ) ),
				'button_text'   => sanitize_text_field( (string) $atts['button_text'] ),
				'user_plan_ids' => $user_plan_ids,
			)
		);
	}

	/**
	 * Render direct checkout / join form for a specific plan (or URL ?mc_plan=slug).
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function render_checkout( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'plan' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'membercraft_checkout'
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$requested = (string) ( $atts['plan'] ?: sanitize_title( (string) wp_unslash( $_GET['mc_plan'] ?? '' ) ) );

		$plan = null;
		if ( '' !== $requested ) {
			$plan = is_numeric( $requested )
				? $this->plans->find( (int) $requested )
				: $this->plans->find_by_slug( $requested );
		} else {
			$active = $this->plans->all( array( 'status' => 'active' ) );
			$plan   = $active[0] ?? null;
		}

		$custom_fields = get_option( 'membercraft_custom_fields', array() );

		return $this->templates->render(
			'checkout-form.php',
			array(
				'plan'          => $plan,
				'all_plans'     => $this->plans->all( array( 'status' => 'active' ) ),
				'paid_gateways' => $this->gateways->get_available_paid_gateways(),
				'custom_fields' => is_array( $custom_fields ) ? $custom_fields : array(),
				'errors'        => CheckoutHandler::get_errors(),
				'notices'       => CheckoutHandler::get_notices(),
				'is_logged_in'  => is_user_logged_in(),
				'current_user'  => wp_get_current_user(),
			)
		);
	}

	/**
	 * Render member account & subscription management dashboard.
	 */
	public function render_account(): string {
		if ( ! is_user_logged_in() ) {
			return $this->render_login(
				array(
					'redirect' => membercraft()->get_account_url(),
				)
			);
		}

		$user        = wp_get_current_user();
		$memberships = $this->memberships->get_for_user( $user->ID, false );
		$payments    = $this->payments->get_for_user( $user->ID );

		$enriched = array();
		foreach ( $memberships as $m ) {
			$plan           = $this->plans->find( $m->plan_id );
			$gateway        = $this->gateways->get( (string) $m->gateway );
			$m->plan_name   = $plan ? $plan->name : __( 'Deleted Plan', 'membercraft' );
			$m->plan_price  = $plan ? membercraft()->format_plan_price( $plan ) : '';
			$m->has_portal  = ( 'stripe' === $m->gateway && ! empty( $m->gateway_customer_id ) && $gateway && $gateway->is_configured() );
			$enriched[]     = $m;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$return_status = sanitize_key( (string) wp_unslash( $_GET['mc_return'] ?? '' ) );

		return $this->templates->render(
			'account-dashboard.php',
			array(
				'user'          => $user,
				'memberships'   => $enriched,
				'payments'      => $payments,
				'errors'        => CheckoutHandler::get_errors(),
				'notices'       => CheckoutHandler::get_notices(),
				'return_status' => $return_status,
			)
		);
	}

	/**
	 * Render branded login form.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function render_login( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'redirect' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'membercraft_login'
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$redirect = (string) ( $atts['redirect'] ?: esc_url_raw( (string) wp_unslash( $_GET['redirect_to'] ?? '' ) ) );

		return $this->templates->render(
			'login-form.php',
			array(
				'is_logged_in' => is_user_logged_in(),
				'current_user' => wp_get_current_user(),
				'redirect'     => $redirect ?: membercraft()->get_account_url(),
				'pricing_url'  => membercraft()->get_pricing_url(),
				'errors'       => CheckoutHandler::get_errors(),
			)
		);
	}

	/**
	 * Inline content restriction shortcode:
	 *   [membercraft_restrict plans="pro,vip" message="Upgrade to view."]Secret![/membercraft_restrict]
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes.
	 * @param string|null                 $content Enclosed content.
	 */
	public function render_restrict( $atts = array(), ?string $content = null ): string {
		$atts = shortcode_atts(
			array(
				'plans'   => '',
				'heading' => '',
				'message' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'membercraft_restrict'
		);

		$plan_list = '' !== trim( (string) $atts['plans'] )
			? array_map( 'trim', explode( ',', (string) $atts['plans'] ) )
			: array();

		if ( $this->access->user_has_any_plan( get_current_user_id(), $plan_list ) ) {
			return do_shortcode( (string) $content );
		}

		$style = membercraft()->get_style_settings();

		return $this->templates->render(
			'paywall-box.php',
			array(
				'heading'      => $atts['heading'] ?: (string) $style['paywall_heading'],
				'message'      => $atts['message'] ?: (string) $style['paywall_message'],
				'cta_label'    => (string) $style['paywall_cta_label'],
				'login_label'  => (string) $style['login_prompt_label'],
				'layout'       => (string) $style['paywall_layout'],
				'plans'        => $this->plans->all( array( 'status' => 'active' ) ),
				'pricing_url'  => membercraft()->get_pricing_url(),
				'login_url'    => membercraft()->get_login_url( (string) get_permalink() ),
				'is_logged_in' => is_user_logged_in(),
				'post_id'      => (int) get_the_ID(),
			)
		);
	}
}
