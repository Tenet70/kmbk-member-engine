<?php
/**
 * Stripe Payment Gateway (Checkout Sessions + Instant Return Verification + Billing Portal + Webhooks).
 *
 * Security-hardened in v1.1.0:
 *  - Rejects unsigned webhooks when webhook_secret is missing.
 *  - Verifies Checkout Session immediately on return URL (no stuck Pending state).
 *  - Supports Cancel at Period End + Resume Subscription.
 *  - Respects zero-decimal currencies, Setup Fees, Coupons/Promo codes, and Automatic Tax.
 *
 * @package KMBKMemberEngine\Gateways
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Gateways;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StripeGateway extends AbstractGateway {

	private const API_BASE = 'https://api.stripe.com/v1';

	public function get_id(): string {
		return 'stripe';
	}

	public function get_label(): string {
		return __( 'Stripe (Card, Apple Pay, Google Pay)', 'kmbk-member-engine' );
	}

	public function get_description(): string {
		return __( 'Accept one-time and recurring memberships via Stripe Checkout with Customer Billing Portal, Cancel-at-Period-End, and Automatic Tax.', 'kmbk-member-engine' );
	}

	public function is_configured(): bool {
		return '' !== $this->get_secret_key();
	}

	public function get_settings_fields(): array {
		return array(
			'enabled'                 => array(
				'label'   => __( 'Enable Stripe', 'kmbk-member-engine' ),
				'type'    => 'checkbox',
				'default' => 0,
			),
			'test_mode'               => array(
				'label'   => __( 'Test Mode', 'kmbk-member-engine' ),
				'type'    => 'checkbox',
				'default' => 1,
			),
			'test_publishable_key'    => array(
				'label'       => __( 'Test Publishable Key', 'kmbk-member-engine' ),
				'type'        => 'text',
				'placeholder' => 'pk_test_...',
			),
			'test_secret_key'         => array(
				'label'       => __( 'Test Secret Key', 'kmbk-member-engine' ),
				'type'        => 'password',
				'placeholder' => 'sk_test_...',
			),
			'live_publishable_key'    => array(
				'label'       => __( 'Live Publishable Key', 'kmbk-member-engine' ),
				'type'        => 'text',
				'placeholder' => 'pk_live_...',
			),
			'live_secret_key'         => array(
				'label'       => __( 'Live Secret Key', 'kmbk-member-engine' ),
				'type'        => 'password',
				'placeholder' => 'sk_live_...',
			),
			'webhook_secret'          => array(
				'label'       => __( 'Webhook Signing Secret (Required for Webhooks)', 'kmbk-member-engine' ),
				'type'        => 'password',
				'placeholder' => 'whsec_...',
				'description' => sprintf(
					/* translators: %s: webhook URL */
					__( 'Required to securely verify Stripe webhooks. Add this endpoint in Stripe Dashboard → Developers → Webhooks: %s', 'kmbk-member-engine' ),
					'<code>' . esc_html( $this->get_webhook_url() ) . '</code>'
				),
			),
			'automatic_tax'           => array(
				'label'       => __( 'Stripe Automatic Tax', 'kmbk-member-engine' ),
				'type'        => 'checkbox',
				'default'     => 0,
				'description' => __( 'Let Stripe automatically calculate VAT / GST / Sales Tax at Checkout.', 'kmbk-member-engine' ),
			),
			'allow_promotion_codes'   => array(
				'label'       => __( 'Allow Stripe Promotion Codes', 'kmbk-member-engine' ),
				'type'        => 'checkbox',
				'default'     => 1,
				'description' => __( 'Show Stripe’s native promo code field on Checkout in addition to KMBK Member Engine coupons.', 'kmbk-member-engine' ),
			),
			'cancel_at_period_end'    => array(
				'label'       => __( 'Cancel Subscriptions at Period End', 'kmbk-member-engine' ),
				'type'        => 'checkbox',
				'default'     => 1,
				'description' => __( 'When members cancel, keep their paid access active until the end of their current billing cycle (recommended).', 'kmbk-member-engine' ),
			),
		);
	}

	/**
	 * Create a Stripe Checkout Session for a one-time or recurring plan.
	 */
	public function create_checkout_session( object $plan, \WP_User $user, int $membership_id, array $args = array() ) {
		if ( ! $this->is_configured() ) {
			return new \WP_Error( 'kmbkmb_stripe_unconfigured', __( 'Stripe is not configured yet.', 'kmbk-member-engine' ) );
		}

		$is_recurring    = ( 'recurring' === $plan->type );
		$currency        = strtolower( (string) $plan->currency );
		$effective_price = isset( $args['final_price'] ) ? max( 0.0, (float) $args['final_price'] ) : (float) $plan->price;
		$setup_fee       = isset( $args['setup_fee'] ) ? max( 0.0, (float) $args['setup_fee'] ) : (float) ( $plan->setup_fee ?? 0.0 );
		$tax_amount      = isset( $args['tax_amount'] ) ? max( 0.0, (float) $args['tax_amount'] ) : 0.0;
		$coupon_code     = (string) ( $args['coupon_code'] ?? '' );
		$unit_amount     = $this->to_minor_units( $effective_price, (string) $plan->currency );

		$success_url = ! empty( $plan->redirect_url )
			? add_query_arg(
				array(
					'kmbkmb_return'     => 'success',
					'kmbkmb_gateway'    => 'stripe',
					'kmbkmb_membership' => $membership_id,
					'session_id'        => '{CHECKOUT_SESSION_ID}',
				),
				(string) $plan->redirect_url
			)
			: add_query_arg( 'session_id', '{CHECKOUT_SESSION_ID}', $this->build_return_url( $membership_id, 'success' ) );

		$cancel_url = (string) ( $args['cancel_url'] ?? $this->build_return_url( $membership_id, 'cancel' ) );

		$body = array(
			'mode'                    => $is_recurring ? 'subscription' : 'payment',
			'success_url'             => $success_url,
			'cancel_url'              => $cancel_url,
			'customer_email'          => $user->user_email,
			'client_reference_id'     => (string) $membership_id,
			'metadata[membership_id]' => (string) $membership_id,
			'metadata[plan_id]'       => (string) $plan->id,
			'metadata[user_id]'       => (string) $user->ID,
			'metadata[coupon_code]'   => $coupon_code,
			'metadata[discount]'      => number_format( (float) ( $args['discount_amount'] ?? 0 ), 2, '.', '' ),
			'metadata[tax]'           => number_format( $tax_amount, 2, '.', '' ),
		);

		$line_idx        = 0;
		$stripe_price_id = (string) ( $plan->gateway_meta['stripe']['price_id'] ?? '' );

		// Only use raw Stripe Price ID override when no KMBK coupon discounted the price.
		if ( '' !== $stripe_price_id && '' === $coupon_code ) {
			$body[ "line_items[{$line_idx}][price]" ]    = $stripe_price_id;
			$body[ "line_items[{$line_idx}][quantity]" ] = '1';
		} else {
			$body[ "line_items[{$line_idx}][quantity]" ]                               = '1';
			$body[ "line_items[{$line_idx}][price_data][currency]" ]                   = $currency;
			$body[ "line_items[{$line_idx}][price_data][unit_amount]" ]                = (string) $unit_amount;
			$body[ "line_items[{$line_idx}][price_data][product_data][name]" ]         = $plan->name;
			if ( ! empty( $plan->description ) ) {
				$body[ "line_items[{$line_idx}][price_data][product_data][description]" ] = wp_strip_all_tags( (string) $plan->description );
			}
			if ( $is_recurring ) {
				$body[ "line_items[{$line_idx}][price_data][recurring][interval]" ]       = $plan->billing_interval;
				$body[ "line_items[{$line_idx}][price_data][recurring][interval_count]" ] = (string) $plan->billing_interval_count;
			}
		}
		++$line_idx;

		// Optional one-time Setup / Initiation Fee.
		if ( $setup_fee > 0 ) {
			$body[ "line_items[{$line_idx}][quantity]" ]                       = '1';
			$body[ "line_items[{$line_idx}][price_data][currency]" ]           = $currency;
			$body[ "line_items[{$line_idx}][price_data][unit_amount]" ]        = (string) $this->to_minor_units( $setup_fee, (string) $plan->currency );
			$body[ "line_items[{$line_idx}][price_data][product_data][name]" ] = __( 'One-Time Setup Fee', 'kmbk-member-engine' );
			++$line_idx;
		}

		// Optional configured Tax line item (when Stripe Automatic Tax is off).
		if ( ! empty( $this->get_option( 'automatic_tax', 0 ) ) ) {
			$body['automatic_tax[enabled]'] = 'true';
		} elseif ( $tax_amount > 0 ) {
			$body[ "line_items[{$line_idx}][quantity]" ]                       = '1';
			$body[ "line_items[{$line_idx}][price_data][currency]" ]           = $currency;
			$body[ "line_items[{$line_idx}][price_data][unit_amount]" ]        = (string) $this->to_minor_units( $tax_amount, (string) $plan->currency );
			$body[ "line_items[{$line_idx}][price_data][product_data][name]" ] = __( 'Tax', 'kmbk-member-engine' );
		}

		if ( '' === $coupon_code && ! empty( $this->get_option( 'allow_promotion_codes', 1 ) ) ) {
			$body['allow_promotion_codes'] = 'true';
		}

		if ( $is_recurring ) {
			$body['subscription_data[metadata][membership_id]'] = (string) $membership_id;
			$body['subscription_data[metadata][plan_id]']       = (string) $plan->id;
			$body['subscription_data[metadata][user_id]']       = (string) $user->ID;

			if ( (int) $plan->trial_days > 0 ) {
				$body['subscription_data[trial_period_days]'] = (string) $plan->trial_days;
			}
		}

		$response = $this->stripe_request( 'POST', '/checkout/sessions', $body );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $response['url'] ) ) {
			return new \WP_Error( 'kmbkmb_stripe_no_url', __( 'Stripe did not return a checkout URL.', 'kmbk-member-engine' ) );
		}

		$this->memberships->update(
			$membership_id,
			array(
				'gateway' => 'stripe',
				'meta'    => array(
					'stripe_session_id' => (string) ( $response['id'] ?? '' ),
					'coupon_code'       => $coupon_code,
				),
			)
		);

		return array(
			'redirect_url' => (string) $response['url'],
			'session_id'   => (string) ( $response['id'] ?? '' ),
		);
	}

	/**
	 * Immediately verify Stripe Checkout Session on browser return so paying members never wait on slow webhooks.
	 */
	public function handle_return( array $query_params ) {
		$membership_id = absint( $query_params['kmbkmb_membership'] ?? 0 );
		$session_id    = sanitize_text_field( (string) ( $query_params['session_id'] ?? '' ) );
		if ( ! $membership_id || '' === $session_id || ! $this->is_configured() ) {
			return false;
		}

		$membership = $this->memberships->find( $membership_id );
		if ( ! $membership || 'active' === $membership->status ) {
			return true;
		}

		$session = $this->stripe_request( 'GET', '/checkout/sessions/' . rawurlencode( $session_id ) );
		if ( is_wp_error( $session ) ) {
			return false;
		}

		$ref_id = absint( $session['metadata']['membership_id'] ?? $session['client_reference_id'] ?? 0 );
		if ( $ref_id !== $membership_id ) {
			return false;
		}

		$this->process_checkout_completed( $session );
		return true;
	}

	/**
	 * Verify and process Stripe Webhook events (strictly requires configured webhook_secret).
	 */
	public function handle_webhook( \WP_REST_Request $request ) {
		$payload   = $request->get_body();
		$sig_hdr   = (string) $request->get_header( 'stripe-signature' );
		$wh_secret = trim( (string) $this->get_option( 'webhook_secret', '' ) );

		if ( '' === $wh_secret ) {
			return new \WP_Error(
				'kmbkmb_stripe_no_secret',
				__( 'Stripe webhook signing secret is not configured. Rejecting unverified webhook.', 'kmbk-member-engine' ),
				array( 'status' => 401 )
			);
		}

		if ( ! $this->verify_signature( $payload, $sig_hdr, $wh_secret ) ) {
			return new \WP_Error( 'kmbkmb_stripe_bad_sig', __( 'Invalid Stripe webhook signature.', 'kmbk-member-engine' ), array( 'status' => 400 ) );
		}

		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || empty( $event['type'] ) ) {
			return new \WP_Error( 'kmbkmb_stripe_bad_payload', __( 'Malformed Stripe event payload.', 'kmbk-member-engine' ), array( 'status' => 400 ) );
		}

		$type   = (string) $event['type'];
		$object = is_array( $event['data']['object'] ?? null ) ? $event['data']['object'] : array();

		switch ( $type ) {
			case 'checkout.session.completed':
				$this->process_checkout_completed( $object );
				break;

			case 'invoice.payment_succeeded':
				$this->process_invoice_paid( $object );
				break;

			case 'invoice.payment_failed':
				$this->process_invoice_failed( $object );
				break;

			case 'customer.subscription.updated':
				$this->process_subscription_updated( $object );
				break;

			case 'customer.subscription.deleted':
				$this->process_subscription_deleted( $object );
				break;
		}

		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}

	/**
	 * Cancel a Stripe subscription (defaults to Cancel at Period End when enabled in settings).
	 */
	public function cancel_subscription( object $membership ) {
		if ( empty( $membership->gateway_subscription_id ) ) {
			$this->memberships->cancel( $membership->id );
			return true;
		}

		$at_period_end = ! empty( $this->get_option( 'cancel_at_period_end', 1 ) );

		if ( $at_period_end ) {
			$result = $this->stripe_request(
				'POST',
				'/subscriptions/' . rawurlencode( (string) $membership->gateway_subscription_id ),
				array( 'cancel_at_period_end' => 'true' )
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$period_end = ! empty( $result['current_period_end'] ) ? gmdate( 'Y-m-d H:i:s', (int) $result['current_period_end'] ) : $membership->expires_at;
			$this->memberships->update( $membership->id, array( 'expires_at' => $period_end ) );
			$this->memberships->schedule_cancel( $membership->id );
			return true;
		}

		$result = $this->stripe_request(
			'DELETE',
			'/subscriptions/' . rawurlencode( (string) $membership->gateway_subscription_id )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->memberships->cancel( $membership->id );
		return true;
	}

	/**
	 * Resume a Stripe subscription previously set to cancel at period end.
	 */
	public function resume_subscription( object $membership ) {
		if ( empty( $membership->gateway_subscription_id ) ) {
			$this->memberships->resume( (int) $membership->id );
			return true;
		}

		$result = $this->stripe_request(
			'POST',
			'/subscriptions/' . rawurlencode( (string) $membership->gateway_subscription_id ),
			array( 'cancel_at_period_end' => 'false' )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->memberships->resume( (int) $membership->id );
		return true;
	}

	/**
	 * Generate a Stripe Customer Billing Portal link for self-service management.
	 */
	public function get_portal_url( object $membership ) {
		if ( empty( $membership->gateway_customer_id ) || ! $this->is_configured() ) {
			return '';
		}

		$response = $this->stripe_request(
			'POST',
			'/billing_portal/sessions',
			array(
				'customer'   => (string) $membership->gateway_customer_id,
				'return_url' => kmbk_member_engine()->get_account_url(),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return (string) ( $response['url'] ?? '' );
	}

	/**
	 * @param array<string, mixed> $session Stripe Checkout Session object.
	 */
	private function process_checkout_completed( array $session ): void {
		$membership_id = absint( $session['metadata']['membership_id'] ?? $session['client_reference_id'] ?? 0 );
		if ( ! $membership_id ) {
			return;
		}

		$membership = $this->memberships->find( $membership_id );
		if ( ! $membership ) {
			return;
		}

		$customer_id     = (string) ( $session['customer'] ?? '' );
		$subscription_id = (string) ( $session['subscription'] ?? '' );
		$payment_status  = (string) ( $session['payment_status'] ?? '' );
		$is_paid         = ( 'paid' === $payment_status || 'no_payment_required' === $payment_status );

		if ( $is_paid ) {
			$this->memberships->activate(
				$membership_id,
				array(
					'gateway_customer_id'     => $customer_id,
					'gateway_subscription_id' => $subscription_id,
				)
			);
		} else {
			$this->memberships->update(
				$membership_id,
				array(
					'status'                  => 'pending',
					'gateway_customer_id'     => $customer_id,
					'gateway_subscription_id' => $subscription_id,
				)
			);
		}

		$currency     = strtoupper( (string) ( $session['currency'] ?? 'USD' ) );
		$amount_total = isset( $session['amount_total'] ) ? $this->from_minor_units( (int) $session['amount_total'], $currency ) : 0.0;
		$tx_id        = (string) ( $session['payment_intent'] ?? $session['id'] ?? '' );

		if ( $amount_total > 0 && '' !== $tx_id ) {
			$this->payments->record(
				array(
					'user_id'                => $membership->user_id,
					'membership_id'          => $membership_id,
					'plan_id'                => $membership->plan_id,
					'gateway'                => 'stripe',
					'gateway_transaction_id' => $tx_id,
					'amount'                 => $amount_total,
					'discount_amount'        => (float) ( $session['metadata']['discount'] ?? 0 ),
					'tax_amount'             => (float) ( $session['metadata']['tax'] ?? 0 ),
					'coupon_code'            => (string) ( $session['metadata']['coupon_code'] ?? '' ),
					'currency'               => $currency,
					'status'                 => 'completed',
				)
			);
		}
	}

	/**
	 * @param array<string, mixed> $invoice Stripe Invoice object.
	 */
	private function process_invoice_paid( array $invoice ): void {
		$sub_id = (string) ( $invoice['subscription'] ?? '' );
		if ( '' === $sub_id ) {
			return;
		}

		$membership = $this->memberships->find_by_gateway_subscription( 'stripe', $sub_id );
		if ( ! $membership ) {
			return;
		}

		$period_end = $invoice['lines']['data'][0]['period']['end'] ?? null;
		$expires_at = $period_end ? gmdate( 'Y-m-d H:i:s', (int) $period_end ) : null;

		$this->memberships->activate(
			$membership->id,
			array(
				'expires_at' => $expires_at,
			)
		);

		$currency    = strtoupper( (string) ( $invoice['currency'] ?? 'USD' ) );
		$amount_paid = isset( $invoice['amount_paid'] ) ? $this->from_minor_units( (int) $invoice['amount_paid'], $currency ) : 0.0;
		$tx_id       = (string) ( $invoice['payment_intent'] ?? $invoice['id'] ?? '' );

		if ( $amount_paid > 0 && '' !== $tx_id ) {
			$this->payments->record(
				array(
					'user_id'                => $membership->user_id,
					'membership_id'          => $membership->id,
					'plan_id'                => $membership->plan_id,
					'gateway'                => 'stripe',
					'gateway_transaction_id' => $tx_id,
					'amount'                 => $amount_paid,
					'currency'               => $currency,
					'status'                 => 'completed',
				)
			);
		}
	}

	/**
	 * @param array<string, mixed> $invoice Stripe Invoice object.
	 */
	private function process_invoice_failed( array $invoice ): void {
		$sub_id = (string) ( $invoice['subscription'] ?? '' );
		if ( '' === $sub_id ) {
			return;
		}

		$membership = $this->memberships->find_by_gateway_subscription( 'stripe', $sub_id );
		if ( $membership ) {
			$this->memberships->update( $membership->id, array( 'status' => 'past_due' ) );
			do_action( 'kmbk_member_engine_payment_failed', $membership->id, $membership->user_id, $membership->plan_id, $invoice );
		}
	}

	/**
	 * @param array<string, mixed> $sub Stripe Subscription object.
	 */
	private function process_subscription_updated( array $sub ): void {
		$sub_id = (string) ( $sub['id'] ?? '' );
		if ( '' === $sub_id ) {
			return;
		}

		$membership = $this->memberships->find_by_gateway_subscription( 'stripe', $sub_id );
		if ( ! $membership ) {
			return;
		}

		$status_map = array(
			'active'             => 'active',
			'trialing'           => 'trialing',
			'past_due'           => 'past_due',
			'canceled'           => 'canceled',
			'unpaid'             => 'past_due',
			'incomplete_expired' => 'expired',
		);

		$stripe_status = (string) ( $sub['status'] ?? '' );
		$mapped        = $status_map[ $stripe_status ] ?? $membership->status;
		$period_end    = ! empty( $sub['current_period_end'] ) ? gmdate( 'Y-m-d H:i:s', (int) $sub['current_period_end'] ) : $membership->expires_at;

		$this->memberships->update(
			$membership->id,
			array(
				'status'               => $mapped,
				'expires_at'           => $period_end,
				'cancel_at_period_end' => ! empty( $sub['cancel_at_period_end'] ) ? 1 : 0,
			)
		);
	}

	/**
	 * @param array<string, mixed> $sub Stripe Subscription object.
	 */
	private function process_subscription_deleted( array $sub ): void {
		$sub_id = (string) ( $sub['id'] ?? '' );
		if ( '' === $sub_id ) {
			return;
		}

		$membership = $this->memberships->find_by_gateway_subscription( 'stripe', $sub_id );
		if ( $membership ) {
			$this->memberships->cancel( $membership->id );
		}
	}

	private function verify_signature( string $payload, string $sig_header, string $secret ): bool {
		if ( '' === $sig_header ) {
			return false;
		}

		$timestamp  = 0;
		$signatures = array();

		foreach ( explode( ',', $sig_header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$timestamp = (int) $kv[1];
			} elseif ( 'v1' === $kv[0] ) {
				$signatures[] = $kv[1];
			}
		}

		if ( ! $timestamp || empty( $signatures ) ) {
			return false;
		}

		if ( abs( time() - $timestamp ) > 300 ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );

		foreach ( $signatures as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $body Form-encoded body parameters.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function stripe_request( string $method, string $path, array $body = array() ) {
		$args = array(
			'method'  => $method,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->get_secret_key(),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
		);

		if ( ! empty( $body ) ) {
			$args['body'] = $body;
		}

		return $this->http_request( self::API_BASE . $path, $args );
	}

	private function get_secret_key(): string {
		$key = $this->is_test_mode() ? 'test_secret_key' : 'live_secret_key';
		return trim( (string) $this->get_option( $key, '' ) );
	}
}
