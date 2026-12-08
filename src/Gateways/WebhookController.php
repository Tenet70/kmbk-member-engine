<?php
/**
 * REST API Webhook Controller & Return URL Processor.
 *
 * Exposes:
 *   POST /wp-json/kmbk-member-engine/v1/webhooks/{gateway}
 *
 * @package KMBKMemberEngine\Gateways
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Gateways;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WebhookController {

	private GatewayManager $gateways;

	public function __construct( GatewayManager $gateways ) {
		$this->gateways = $gateways;
	}

	/**
	 * Register REST routes and browser return URL handler.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'template_redirect', array( $this, 'maybe_handle_gateway_return' ), 5 );
	}

	/**
	 * Register REST webhook route.
	 */
	public function register_routes(): void {
		register_rest_route(
			'kmbk-member-engine/v1',
			'/webhooks/(?P<gateway>[a-z0-9_-]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'dispatch_webhook' ),
				'permission_callback' => '__return_true', // Verified per-gateway via cryptographic signatures.
			)
		);
	}

	/**
	 * Dispatch incoming webhook to the target gateway.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dispatch_webhook( \WP_REST_Request $request ) {
		$gateway_id = sanitize_key( (string) $request->get_param( 'gateway' ) );
		$gateway    = $this->gateways->get( $gateway_id );

		if ( ! $gateway ) {
			return new \WP_Error(
				'kmbkmb_unknown_gateway',
				__( 'Unknown payment gateway.', 'kmbk-member-engine' ),
				array( 'status' => 404 )
			);
		}

		return $gateway->handle_webhook( $request );
	}

	/**
	 * Process gateway return URLs (e.g. PayPal order capture on redirect back).
	 */
	public function maybe_handle_gateway_return(): void {
		if ( empty( $_GET['kmbkmb_return'] ) || empty( $_GET['kmbkmb_gateway'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$status     = sanitize_key( (string) wp_unslash( $_GET['kmbkmb_return'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$gateway_id = sanitize_key( (string) wp_unslash( $_GET['kmbkmb_gateway'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'success' !== $status ) {
			return;
		}

		$gateway = $this->gateways->get( $gateway_id );
		if ( ! $gateway ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$params = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );
		$gateway->handle_return( $params );
	}
}
