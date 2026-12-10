<?php
/**
 * Offline / Manual Payment Gateway (Bank Transfer, Check, or Invoice).
 *
 * Creates a Pending membership and Pending payment record so an administrator
 * can approve access in 1 click once offline funds arrive.
 *
 * @package KMBKMemberEngine\Gateways
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Gateways;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OfflineGateway extends AbstractGateway {

	public function get_id(): string {
		return 'offline';
	}

	public function get_label(): string {
		$custom = trim( (string) $this->get_option( 'label', '' ) );
		return '' !== $custom ? $custom : __( 'Bank Transfer / Check (Manual Approval)', 'kmbk-member-engine' );
	}

	public function get_description(): string {
		return __( 'Accept offline payments (bank transfer, e-Transfer, check, or B2B invoice). Members remain pending until an administrator activates them.', 'kmbk-member-engine' );
	}

	public function is_configured(): bool {
		return true;
	}

	public function get_settings_fields(): array {
		return array(
			'enabled'      => array(
				'label'   => __( 'Enable Offline / Manual Payments', 'kmbk-member-engine' ),
				'type'    => 'checkbox',
				'default' => 0,
			),
			'label'        => array(
				'label'       => __( 'Checkout Method Label', 'kmbk-member-engine' ),
				'type'        => 'text',
				'default'     => __( 'Bank Transfer / Check', 'kmbk-member-engine' ),
				'placeholder' => __( 'Bank Transfer / e-Transfer / Check', 'kmbk-member-engine' ),
			),
			'instructions' => array(
				'label'       => __( 'Payment Instructions Shown After Checkout', 'kmbk-member-engine' ),
				'type'        => 'text',
				'default'     => __( 'Please send payment via bank transfer or check and include your email address as the reference. Your membership will be activated as soon as payment clears.', 'kmbk-member-engine' ),
				'description' => __( 'Displayed on the Member Account screen when a member chooses offline payment.', 'kmbk-member-engine' ),
			),
		);
	}

	public function create_checkout_session( object $plan, \WP_User $user, int $membership_id, array $args = array() ) {
		$amount = isset( $args['final_total'] ) ? (float) $args['final_total'] : ( (float) $plan->price + (float) ( $plan->setup_fee ?? 0 ) );

		$this->memberships->update(
			$membership_id,
			array(
				'status'  => 'pending',
				'gateway' => 'offline',
			)
		);

		$this->payments->record(
			array(
				'user_id'                => $user->ID,
				'membership_id'          => $membership_id,
				'plan_id'                => $plan->id,
				'gateway'                => 'offline',
				'gateway_transaction_id' => 'OFFLINE-' . $membership_id . '-' . time(),
				'subtotal'               => (float) ( $args['subtotal'] ?? $amount ),
				'discount_amount'        => (float) ( $args['discount_amount'] ?? 0 ),
				'tax_amount'             => (float) ( $args['tax_amount'] ?? 0 ),
				'amount'                 => $amount,
				'coupon_code'            => (string) ( $args['coupon_code'] ?? '' ),
				'currency'               => strtoupper( (string) $plan->currency ),
				'status'                 => 'pending',
			)
		);

		$redirect = add_query_arg(
			array(
				'kmbkmb_return'     => 'offline_pending',
				'kmbkmb_membership' => $membership_id,
			),
			kmbk_member_engine()->get_account_url()
		);

		return array( 'redirect_url' => $redirect );
	}

	public function handle_webhook( \WP_REST_Request $request ) {
		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}

	public function cancel_subscription( object $membership ) {
		$this->memberships->cancel( $membership->id );
		return true;
	}
}
