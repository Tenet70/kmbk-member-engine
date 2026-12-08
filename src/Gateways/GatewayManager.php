<?php
/**
 * Registry and Manager for Payment Gateways.
 *
 * @package MemberCraft\Gateways
 */

declare(strict_types=1);

namespace MemberCraft\Gateways;

use MemberCraft\Database\MembershipRepository;
use MemberCraft\Database\PaymentRepository;
use MemberCraft\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GatewayManager {

	/**
	 * Registered gateways keyed by gateway ID.
	 *
	 * @var array<string, GatewayInterface>
	 */
	private array $gateways = array();

	public function __construct(
		PlanRepository $plans,
		MembershipRepository $memberships,
		PaymentRepository $payments
	) {
		$defaults = array(
			new FreeGateway( $plans, $memberships, $payments ),
			new StripeGateway( $plans, $memberships, $payments ),
		);

		/**
		 * Allow MemberCraft Pro and third-party extensions to register additional payment gateways
		 * (e.g. PayPal, Square).
		 *
		 * @param GatewayInterface[]   $defaults    Built-in gateway instances.
		 * @param PlanRepository       $plans       Plan repository.
		 * @param MembershipRepository $memberships Membership repository.
		 * @param PaymentRepository    $payments    Payment repository.
		 */
		$registered = (array) apply_filters( 'membercraft_register_gateways', $defaults, $plans, $memberships, $payments );

		foreach ( $registered as $gateway ) {
			if ( $gateway instanceof GatewayInterface ) {
				$this->gateways[ $gateway->get_id() ] = $gateway;
			}
		}
	}

	/**
	 * Return all registered gateways.
	 *
	 * @return array<string, GatewayInterface>
	 */
	public function all(): array {
		return $this->gateways;
	}

	/**
	 * Return a gateway by ID.
	 */
	public function get( string $id ): ?GatewayInterface {
		return $this->gateways[ sanitize_key( $id ) ] ?? null;
	}

	/**
	 * Return enabled and configured paid gateways ready for checkout.
	 *
	 * @return array<string, GatewayInterface>
	 */
	public function get_available_paid_gateways(): array {
		$available = array();
		foreach ( $this->gateways as $id => $gateway ) {
			if ( $gateway->supports_paid() && $gateway->is_enabled() && $gateway->is_configured() ) {
				$available[ $id ] = $gateway;
			}
		}
		return $available;
	}
}
