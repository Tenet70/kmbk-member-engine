<?php
/**
 * Handles Membership Join / Checkout, Coupons & Tax Calculation, Login,
 * Branded Password Reset, Account Cancellation / Resume, Billing Portal & Printable Invoices.
 *
 * @package KMBKMemberEngine\Frontend
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Frontend;

use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PaymentRepository;
use KMBKMemberEngine\Database\PlanRepository;
use KMBKMemberEngine\Gateways\GatewayManager;
use KMBKMemberEngine\Templates\TemplateLoader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CheckoutHandler {

	private PlanRepository $plans;
	private MembershipRepository $memberships;
	private PaymentRepository $payments;
	private GatewayManager $gateways;
	private TemplateLoader $templates;

	/** @var array<int, string> */
	private static array $errors = array();

	/** @var array<int, string> */
	private static array $notices = array();

	public function __construct(
		PlanRepository $plans,
		MembershipRepository $memberships,
		PaymentRepository $payments,
		GatewayManager $gateways,
		TemplateLoader $templates
	) {
		$this->plans       = $plans;
		$this->memberships = $memberships;
		$this->payments    = $payments;
		$this->gateways    = $gateways;
		$this->templates   = $templates;
	}

	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'maybe_render_invoice' ), 3 );
		add_action( 'template_redirect', array( $this, 'process_frontend_forms' ) );
	}

	/** @return array<int, string> */
	public static function get_errors(): array {
		return self::$errors;
	}

	/** @return array<int, string> */
	public static function get_notices(): array {
		return self::$notices;
	}

	/**
	 * Render a clean printable HTML invoice/receipt when ?kmbkmb_invoice={id} is requested.
	 */
	public function maybe_render_invoice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['kmbkmb_invoice'] ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}

		$payment_id = absint( $_GET['kmbkmb_invoice'] );
		$nonce      = sanitize_text_field( (string) wp_unslash( $_GET['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'kmbkmb_invoice_' . $payment_id ) ) {
			wp_die( esc_html__( 'Invalid invoice link.', 'kmbk-member-engine' ), 403 );
		}

		$payment = $this->payments->find( $payment_id );
		if ( ! $payment || ( (int) $payment->user_id !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'Invoice not found.', 'kmbk-member-engine' ), 404 );
		}

		$user = get_userdata( (int) $payment->user_id );
		$plan = $this->plans->find( (int) $payment->plan_id );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->templates->render(
			'invoice-view.php',
			array(
				'payment' => $payment,
				'user'    => $user,
				'plan'    => $plan,
			)
		);
		exit;
	}

	public function process_frontend_forms(): void {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $request_method ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in each action handler.
		$action = isset( $_POST['kmbkmb_action'] ) ? sanitize_key( wp_unslash( $_POST['kmbkmb_action'] ) ) : '';
		if ( '' === $action ) {
			return;
		}

		switch ( $action ) {
			case 'checkout':
				$this->handle_checkout();
				break;

			case 'login':
				$this->handle_login();
				break;

			case 'lost_password':
				$this->handle_lost_password();
				break;

			case 'cancel_membership':
				$this->handle_cancel_membership();
				break;

			case 'resume_membership':
				$this->handle_resume_membership();
				break;

			case 'open_portal':
				$this->handle_open_portal();
				break;
		}
	}

	private function handle_checkout(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_checkout_nonce'] ?? '' ) ), 'kmbkmb_checkout' ) ) {
			self::$errors[] = __( 'Security verification failed. Please refresh and try again.', 'kmbk-member-engine' );
			return;
		}

		// Built-in silent honeypot check against registration spam bots.
		if ( ! empty( $_POST['kmbkmb_hp_company'] ) ) {
			self::$errors[] = __( 'Registration rejected by spam protection.', 'kmbk-member-engine' );
			return;
		}

		$plan_id = absint( $_POST['kmbkmb_plan_id'] ?? 0 );
		$plan    = $plan_id ? $this->plans->find( $plan_id ) : null;

		if ( ! $plan || 'active' !== $plan->status ) {
			self::$errors[] = __( 'The selected membership plan is unavailable.', 'kmbk-member-engine' );
			return;
		}

		// Allow Pro (e.g., Cloudflare Turnstile) to validate checkout submission before creating a user.
		$validation = apply_filters( 'kmbk_member_engine_validate_checkout', true, $plan, $_POST );
		if ( is_wp_error( $validation ) ) {
			self::$errors[] = $validation->get_error_message();
			return;
		}

		// Calculate subtotal, optional Pro coupon discount, setup fee, and configured tax.
		$coupon_code = strtoupper( trim( sanitize_text_field( (string) wp_unslash( $_POST['kmbkmb_coupon_code'] ?? '' ) ) ) );
		$base_price  = (float) $plan->price;
		$setup_fee   = (float) ( $plan->setup_fee ?? 0.0 );
		$tax_rate    = max( 0.0, (float) kmbk_member_engine()->get_setting( 'tax_rate', 0 ) );

		$totals = array(
			'base_price'      => $base_price,
			'setup_fee'       => $setup_fee,
			'subtotal'        => $base_price + $setup_fee,
			'discount_amount' => 0.0,
			'coupon_code'     => '',
			'coupon_error'    => '',
			'final_price'     => $base_price,
			'tax_amount'      => 0.0,
			'final_total'     => $base_price + $setup_fee,
		);

		$totals = (array) apply_filters( 'kmbk_member_engine_calculate_checkout_totals', $totals, $plan, $coupon_code );
		if ( ! empty( $totals['coupon_error'] ) ) {
			self::$errors[] = (string) $totals['coupon_error'];
			return;
		}

		$taxable_amount       = max( 0.0, (float) $totals['final_price'] + (float) $totals['setup_fee'] );
		$totals['tax_amount'] = $tax_rate > 0 ? round( $taxable_amount * ( $tax_rate / 100 ), 2 ) : 0.0;
		$totals['final_total'] = round( $taxable_amount + (float) $totals['tax_amount'], 2 );

		// 1. Resolve or register the WordPress user.
		$user = is_user_logged_in() ? wp_get_current_user() : $this->register_or_authenticate_user();
		if ( is_wp_error( $user ) ) {
			self::$errors[] = $user->get_error_message();
			return;
		}

		// 2. Save custom registration fields.
		$this->save_custom_fields( $user->ID );

		// 3. Determine payment gateway (100% off coupon turns paid checkout into Free instant activation).
		$is_free = ( 'free' === $plan->type || (float) $totals['final_total'] <= 0 );
		if ( $is_free ) {
			$gateway_id = 'free';
		} else {
			$gateway_id = sanitize_key( (string) wp_unslash( $_POST['kmbkmb_gateway'] ?? '' ) );
		}

		$gateway = $this->gateways->get( $gateway_id );
		if ( ! $gateway || ! $gateway->is_enabled() || ! $gateway->is_configured() ) {
			self::$errors[] = __( 'Please select a valid payment method.', 'kmbk-member-engine' );
			return;
		}

		// 4. Create pending membership record.
		$membership_id = $this->memberships->create(
			array(
				'user_id' => $user->ID,
				'plan_id' => $plan->id,
				'status'  => 'pending',
				'gateway' => $gateway_id,
				'meta'    => array(
					'coupon_code'     => (string) $totals['coupon_code'],
					'discount_amount' => (float) $totals['discount_amount'],
				),
			)
		);

		if ( is_wp_error( $membership_id ) ) {
			self::$errors[] = $membership_id->get_error_message();
			return;
		}

		// Record coupon redemption if applicable.
		if ( ! empty( $totals['coupon_code'] ) ) {
			do_action( 'kmbk_member_engine_coupon_redeemed', (string) $totals['coupon_code'], $membership_id, $user->ID );
		}

		// 5. Hand off to selected gateway.
		$session = $gateway->create_checkout_session(
			$plan,
			$user,
			$membership_id,
			array_merge(
				$totals,
				array(
					'cancel_url' => kmbk_member_engine()->get_checkout_url( $plan->slug ),
				)
			)
		);

		if ( is_wp_error( $session ) ) {
			$this->memberships->delete( $membership_id );
			self::$errors[] = $session->get_error_message();
			return;
		}

		if ( ! empty( $session['redirect_url'] ) ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			wp_redirect( esc_url_raw( (string) $session['redirect_url'] ) );
			exit;
		}

		self::$notices[] = __( 'Your membership is ready!', 'kmbk-member-engine' );
	}

	/**
	 * @return \WP_User|\WP_Error
	 */
	private function register_or_authenticate_user() {
		$email    = sanitize_email( (string) wp_unslash( $_POST['kmbkmb_email'] ?? '' ) );
		$name     = sanitize_text_field( (string) wp_unslash( $_POST['kmbkmb_name'] ?? '' ) );
		$password = (string) wp_unslash( $_POST['kmbkmb_password'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'kmbkmb_invalid_email', __( 'Please enter a valid email address.', 'kmbk-member-engine' ) );
		}

		if ( strlen( $password ) < 8 ) {
			return new \WP_Error( 'kmbkmb_weak_password', __( 'Password must be at least 8 characters long.', 'kmbk-member-engine' ) );
		}

		if ( email_exists( $email ) ) {
			return new \WP_Error( 'kmbkmb_email_exists', __( 'An account with that email already exists. Please log in first.', 'kmbk-member-engine' ) );
		}

		$username = sanitize_user( current( explode( '@', $email ) ), true );
		if ( '' === $username ) {
			$username = 'member';
		}

		$base_user = $username;
		$suffix    = 1;
		while ( username_exists( $username ) ) {
			$username = $base_user . $suffix;
			++$suffix;
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_email'   => $email,
				'user_pass'    => $password,
				'display_name' => $name ?: $username,
				'first_name'   => $name,
				'role'         => 'subscriber',
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		do_action( 'kmbk_member_engine_user_registered', (int) $user_id );

		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );

		$user = get_userdata( $user_id );
		return $user instanceof \WP_User ? $user : new \WP_Error( 'kmbkmb_user_error', __( 'Unable to load new user account.', 'kmbk-member-engine' ) );
	}

	private function save_custom_fields( int $user_id ): void {
		$fields = get_option( 'kmbk_member_engine_custom_fields', array() );
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			return;
		}

		foreach ( $fields as $field ) {
			$key = sanitize_key( (string) ( $field['key'] ?? '' ) );
			if ( '' === $key ) {
				continue;
			}

			$post_key = 'kmbkmb_field_' . $key;
			if ( isset( $_POST[ $post_key ] ) ) {
				$value = sanitize_text_field( (string) wp_unslash( $_POST[ $post_key ] ) );
				update_user_meta( $user_id, '_kmbkmb_field_' . $key, $value );
			}
		}
	}

	private function handle_login(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_login_nonce'] ?? '' ) ), 'kmbkmb_login' ) ) {
			self::$errors[] = __( 'Security verification failed. Please try again.', 'kmbk-member-engine' );
			return;
		}

		$login    = sanitize_text_field( (string) wp_unslash( $_POST['kmbkmb_user_login'] ?? '' ) );
		$password = (string) wp_unslash( $_POST['kmbkmb_user_pass'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$remember = ! empty( $_POST['kmbkmb_remember'] );

		$user = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			self::$errors[] = wp_strip_all_tags( $user->get_error_message() );
			return;
		}

		$redirect = esc_url_raw( (string) wp_unslash( $_POST['kmbkmb_redirect_to'] ?? '' ) );
		if ( '' === $redirect ) {
			$redirect = kmbk_member_engine()->get_account_url();
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Handle branded [kmbk_member_engine_lost_password] submission via WordPress native retrieve_password().
	 */
	private function handle_lost_password(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_lostpw_nonce'] ?? '' ) ), 'kmbkmb_lost_password' ) ) {
			self::$errors[] = __( 'Security verification failed. Please try again.', 'kmbk-member-engine' );
			return;
		}

		$user_login = sanitize_text_field( (string) wp_unslash( $_POST['kmbkmb_user_login'] ?? '' ) );
		if ( '' === $user_login ) {
			self::$errors[] = __( 'Please enter your username or email address.', 'kmbk-member-engine' );
			return;
		}

		$result = retrieve_password( $user_login );
		if ( is_wp_error( $result ) ) {
			self::$errors[] = wp_strip_all_tags( $result->get_error_message() );
			return;
		}

		self::$notices[] = __( 'If an account matches that email or username, a password reset link has been sent.', 'kmbk-member-engine' );
	}

	private function handle_cancel_membership(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_account_nonce'] ?? '' ) ), 'kmbkmb_account_action' ) ) {
			self::$errors[] = __( 'Invalid request.', 'kmbk-member-engine' );
			return;
		}

		$membership_id = absint( $_POST['kmbkmb_membership_id'] ?? 0 );
		$membership    = $membership_id ? $this->memberships->find( $membership_id ) : null;

		if ( ! $membership || (int) $membership->user_id !== get_current_user_id() ) {
			self::$errors[] = __( 'Membership not found.', 'kmbk-member-engine' );
			return;
		}

		$gateway = $this->gateways->get( (string) $membership->gateway );
		if ( $gateway ) {
			$result = $gateway->cancel_subscription( $membership );
			if ( is_wp_error( $result ) ) {
				self::$errors[] = $result->get_error_message();
				return;
			}
		} else {
			$this->memberships->cancel( $membership->id );
		}

		$refreshed       = $this->memberships->find( $membership->id );
		self::$notices[] = ( $refreshed && ! empty( $refreshed->cancel_at_period_end ) )
			? __( 'Your subscription is set to cancel at the end of your current billing period. You retain full access until then.', 'kmbk-member-engine' )
			: __( 'Your membership has been canceled.', 'kmbk-member-engine' );
	}

	private function handle_resume_membership(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_account_nonce'] ?? '' ) ), 'kmbkmb_account_action' ) ) {
			self::$errors[] = __( 'Invalid request.', 'kmbk-member-engine' );
			return;
		}

		$membership_id = absint( $_POST['kmbkmb_membership_id'] ?? 0 );
		$membership    = $membership_id ? $this->memberships->find( $membership_id ) : null;

		if ( ! $membership || (int) $membership->user_id !== get_current_user_id() ) {
			self::$errors[] = __( 'Membership not found.', 'kmbk-member-engine' );
			return;
		}

		$gateway = $this->gateways->get( (string) $membership->gateway );
		if ( $gateway && method_exists( $gateway, 'resume_subscription' ) ) {
			$result = $gateway->resume_subscription( $membership );
			if ( is_wp_error( $result ) ) {
				self::$errors[] = $result->get_error_message();
				return;
			}
		} else {
			$this->memberships->resume( $membership->id );
		}

		self::$notices[] = __( 'Your subscription has been resumed!', 'kmbk-member-engine' );
	}

	private function handle_open_portal(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_account_nonce'] ?? '' ) ), 'kmbkmb_account_action' ) ) {
			return;
		}

		$membership_id = absint( $_POST['kmbkmb_membership_id'] ?? 0 );
		$membership    = $membership_id ? $this->memberships->find( $membership_id ) : null;

		if ( ! $membership || (int) $membership->user_id !== get_current_user_id() ) {
			return;
		}

		$gateway = $this->gateways->get( (string) $membership->gateway );
		if ( ! $gateway ) {
			return;
		}

		$portal_url = $gateway->get_portal_url( $membership );
		if ( is_wp_error( $portal_url ) || '' === $portal_url ) {
			self::$errors[] = is_wp_error( $portal_url )
				? $portal_url->get_error_message()
				: __( 'Billing portal is not available for this membership.', 'kmbk-member-engine' );
			return;
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		wp_redirect( esc_url_raw( $portal_url ) );
		exit;
	}
}
