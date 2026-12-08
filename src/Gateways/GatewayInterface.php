<?php
/**
 * Payment Gateway Interface.
 *
 * Implement this interface (or extend AbstractGateway) to add custom payment
 * gateways via the `kmbk_member_engine_register_gateways` filter.
 *
 * @package KMBKMemberEngine\Gateways
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Gateways;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface GatewayInterface {

	/**
	 * Unique gateway slug (e.g. 'stripe', 'paypal', 'square', 'free').
	 */
	public function get_id(): string;

	/**
	 * Human-readable display label shown on checkout & admin settings.
	 */
	public function get_label(): string;

	/**
	 * Short description shown in admin gateway settings.
	 */
	public function get_description(): string;

	/**
	 * Whether the gateway is enabled by the site admin.
	 */
	public function is_enabled(): bool;

	/**
	 * Whether required API credentials are configured.
	 */
	public function is_configured(): bool;

	/**
	 * Whether this gateway handles paid plans (false for 'free').
	 */
	public function supports_paid(): bool;

	/**
	 * Return admin settings field definitions for this gateway.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_settings_fields(): array;

	/**
	 * Create a hosted checkout session or activate a free membership.
	 *
	 * @param object               $plan          Plan object.
	 * @param \WP_User             $user          WordPress user joining the plan.
	 * @param int                  $membership_id Pending membership record ID.
	 * @param array<string, mixed> $args          Extra URLs (success_url, cancel_url).
	 * @return array<string, mixed>|\WP_Error Array containing 'redirect_url' on success.
	 */
	public function create_checkout_session( object $plan, \WP_User $user, int $membership_id, array $args = array() );

	/**
	 * Process incoming webhook requests from the payment provider.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_webhook( \WP_REST_Request $request );

	/**
	 * Handle optional return URL confirmation (e.g. PayPal order capture).
	 *
	 * @param array<string, mixed> $query_params Query string params.
	 * @return bool|\WP_Error
	 */
	public function handle_return( array $query_params );

	/**
	 * Cancel a recurring subscription at the payment gateway.
	 *
	 * @param object $membership Membership record.
	 * @return bool|\WP_Error
	 */
	public function cancel_subscription( object $membership );

	/**
	 * Optional URL to a hosted customer billing portal (e.g. Stripe Billing Portal).
	 *
	 * @param object $membership Membership record.
	 * @return string|\WP_Error Empty string if unsupported.
	 */
	public function get_portal_url( object $membership );
}
