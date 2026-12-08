<?php
/**
 * Free Membership Gateway (instant activation or optional manual approval).
 *
 * @package KMBKMemberEngine\Gateways
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Gateways;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FreeGateway extends AbstractGateway {

	public function get_id(): string {
		return 'free';
	}

	public function get_label(): string {
		return __( 'Free Membership', 'kmbk-member-engine' );
	}

	public function get_description(): string {
		return __( 'Allows visitors to join free membership tiers with instant access or manual admin approval.', 'kmbk-member-engine' );
	}

	public function supports_paid(): bool {
		return false;
	}

	public function is_configured(): bool {
		return true;
	}

	public function is_enabled(): bool {
		return ! empty( $this->get_option( 'enabled', 1 ) );
	}

	public function get_settings_fields(): array {
		return array(
			'enabled'          => array(
				'label'   => __( 'Enable Free Memberships', 'kmbk-member-engine' ),
				'type'    => 'checkbox',
				'default' => 1,
			),
			'require_approval' => array(
				'label'       => __( 'Require Admin Approval', 'kmbk-member-engine' ),
				'type'        => 'checkbox',
				'default'     => 0,
				'description' => __( 'If checked, new free signups start in "Pending" status until approved in WP Admin.', 'kmbk-member-engine' ),
			),
		);
	}

	public function create_checkout_session( object $plan, \WP_User $user, int $membership_id, array $args = array() ) {
		$require_approval = ! empty( $this->get_option( 'require_approval', 0 ) );

		if ( $require_approval ) {
			$this->memberships->update(
				$membership_id,
				array(
					'status'  => 'pending',
					'gateway' => 'free',
				)
			);
		} else {
			$this->memberships->activate(
				$membership_id,
				array(
					'gateway' => 'free',
				)
			);
		}

		$redirect = ! empty( $plan->redirect_url )
			? (string) $plan->redirect_url
			: (string) ( $args['success_url'] ?? $this->build_return_url( $membership_id, $require_approval ? 'pending' : 'success' ) );

		return array(
			'redirect_url' => $redirect,
		);
	}

	public function handle_webhook( \WP_REST_Request $request ) {
		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}

	public function cancel_subscription( object $membership ) {
		$this->memberships->cancel( $membership->id );
		return true;
	}
}
