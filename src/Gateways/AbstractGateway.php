<?php
/**
 * Base class providing shared helpers for all KMBK Member Engine gateways.
 *
 * @package KMBKMemberEngine\Gateways
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Gateways;

use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PaymentRepository;
use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class AbstractGateway implements GatewayInterface {

	protected PlanRepository $plans;
	protected MembershipRepository $memberships;
	protected PaymentRepository $payments;

	public function __construct(
		PlanRepository $plans,
		MembershipRepository $memberships,
		PaymentRepository $payments
	) {
		$this->plans       = $plans;
		$this->memberships = $memberships;
		$this->payments    = $payments;
	}

	/**
	 * Retrieve saved settings for this gateway.
	 *
	 * @return array<string, mixed>
	 */
	public function get_settings(): array {
		$all = get_option( 'kmbk_member_engine_gateway_settings', array() );
		$id  = $this->get_id();
		return ( is_array( $all ) && isset( $all[ $id ] ) && is_array( $all[ $id ] ) ) ? $all[ $id ] : array();
	}

	/**
	 * Retrieve a single setting key for this gateway.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	protected function get_option( string $key, $default = '' ) {
		$settings = $this->get_settings();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Whether sandbox/test mode is enabled.
	 */
	public function is_test_mode(): bool {
		return ! empty( $this->get_option( 'test_mode', 1 ) );
	}

	/**
	 * Whether this gateway is enabled in admin settings.
	 */
	public function is_enabled(): bool {
		return ! empty( $this->get_option( 'enabled', 0 ) );
	}

	/**
	 * Default paid support is true.
	 */
	public function supports_paid(): bool {
		return true;
	}

	/**
	 * Public webhook URL for this gateway.
	 */
	public function get_webhook_url(): string {
		return rest_url( 'kmbk-member-engine/v1/webhooks/' . $this->get_id() );
	}

	/**
	 * Public return URL for browser redirects after hosted checkout.
	 *
	 * @param int    $membership_id Membership ID.
	 * @param string $status        'success' or 'cancel'.
	 */
	protected function build_return_url( int $membership_id, string $status = 'success' ): string {
		$base = kmbk_member_engine()->get_account_url();
		return add_query_arg(
			array(
				'kmbkmb_return'     => $status,
				'kmbkmb_gateway'    => $this->get_id(),
				'kmbkmb_membership' => $membership_id,
			),
			$base
		);
	}

	/**
	 * Default no-op return handler.
	 *
	 * @param array<string, mixed> $query_params Query parameters.
	 * @return bool|\WP_Error
	 */
	public function handle_return( array $query_params ) {
		return true;
	}

	/**
	 * Default resume subscription handler (no-op unless gateway supports cancel-at-period-end resume).
	 *
	 * @param object $membership Membership object.
	 * @return bool|\WP_Error
	 */
	public function resume_subscription( object $membership ) {
		$this->memberships->resume( (int) $membership->id );
		return true;
	}

	/**
	 * Default portal URL (empty string if not supported by gateway).
	 *
	 * @param object $membership Membership object.
	 * @return string|\WP_Error
	 */
	public function get_portal_url( object $membership ) {
		return '';
	}

	/**
	 * Helper for performing HTTP requests using the WordPress HTTP API.
	 *
	 * @param string               $url     Endpoint URL.
	 * @param array<string, mixed> $args    wp_remote_request args.
	 * @return array<string, mixed>|\WP_Error Decoded JSON response body or WP_Error.
	 */
	protected function http_request( string $url, array $args = array() ) {
		$defaults = array(
			'timeout' => 25,
		);

		$response = wp_remote_request( $url, wp_parse_args( $args, $defaults ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$json = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$message = $this->extract_error_message( $json, $body, $code );
			return new \WP_Error(
				'kmbkmb_gateway_http_error',
				$message,
				array(
					'status' => $code,
					'body'   => $json ?: $body,
				)
			);
		}

		return is_array( $json ) ? $json : array();
	}

	/**
	 * Extract readable API error message from Stripe/PayPal/Square payloads.
	 *
	 * @param mixed  $json Decoded JSON body.
	 * @param string $raw  Raw response string.
	 * @param int    $code HTTP status code.
	 */
	private function extract_error_message( $json, string $raw, int $code ): string {
		if ( is_array( $json ) ) {
			if ( ! empty( $json['error']['message'] ) ) {
				return (string) $json['error']['message'];
			}
			if ( ! empty( $json['errors'][0]['detail'] ) ) {
				return (string) $json['errors'][0]['detail'];
			}
			if ( ! empty( $json['message'] ) ) {
				return (string) $json['message'];
			}
			if ( ! empty( $json['error_description'] ) ) {
				return (string) $json['error_description'];
			}
		}

		return sprintf(
			/* translators: 1: HTTP code, 2: raw body */
			__( 'Payment gateway returned HTTP %1$d: %2$s', 'kmbk-member-engine' ),
			$code,
			wp_strip_all_tags( substr( $raw, 0, 200 ) )
		);
	}

	/**
	 * Convert a decimal amount to smallest currency unit (cents).
	 */
	protected function to_minor_units( float $amount, string $currency ): int {
		$zero_decimal = array( 'JPY', 'KRW', 'VND', 'CLP' );
		if ( in_array( strtoupper( $currency ), $zero_decimal, true ) ) {
			return (int) round( $amount );
		}
		return (int) round( $amount * 100 );
	}

	/**
	 * Convert gateway smallest currency units back to decimal major units (respecting zero-decimal currencies).
	 */
	protected function from_minor_units( int $minor_amount, string $currency ): float {
		$zero_decimal = array( 'JPY', 'KRW', 'VND', 'CLP' );
		if ( in_array( strtoupper( $currency ), $zero_decimal, true ) ) {
			return (float) $minor_amount;
		}
		return round( $minor_amount / 100, 2 );
	}
}
