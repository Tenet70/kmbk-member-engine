<?php
/**
 * Handles Membership Join / Checkout, Login, Account Cancellation & Portal Actions.
 *
 * @package KMBKMemberEngine\Frontend
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Frontend;

use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PlanRepository;
use KMBKMemberEngine\Gateways\GatewayManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CheckoutHandler {

	private PlanRepository $plans;
	private MembershipRepository $memberships;
	private GatewayManager $gateways;

	/**
	 * Error messages stored for rendering on the current request.
	 *
	 * @var array<int, string>
	 */
	private static array $errors = array();

	/**
	 * Success notices stored for rendering on the current request.
	 *
	 * @var array<int, string>
	 */
	private static array $notices = array();

	public function __construct(
		PlanRepository $plans,
		MembershipRepository $memberships,
		GatewayManager $gateways
	) {
		$this->plans       = $plans;
		$this->memberships = $memberships;
		$this->gateways    = $gateways;
	}

	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'process_frontend_forms' ) );
	}

	/**
	 * Return request error messages.
	 *
	 * @return array<int, string>
	 */
	public static function get_errors(): array {
		return self::$errors;
	}

	/**
	 * Return request success messages.
	 *
	 * @return array<int, string>
	 */
	public static function get_notices(): array {
		return self::$notices;
	}

	/**
	 * Dispatch frontend POST form actions.
	 */
	public function process_frontend_forms(): void {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $request_method ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified inside each action handler.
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

			case 'cancel_membership':
				$this->handle_cancel_membership();
				break;

			case 'open_portal':
				$this->handle_open_portal();
				break;
		}
	}

	/**
	 * Process Join / Checkout submission (supports logged-out registration + free/Stripe/PayPal/Square).
	 */
	private function handle_checkout(): void {
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_checkout_nonce'] ?? '' ) ), 'kmbkmb_checkout' ) ) {
			self::$errors[] = __( 'Security verification failed. Please refresh and try again.', 'kmbk-member-engine' );
			return;
		}

		$plan_id = absint( $_POST['kmbkmb_plan_id'] ?? 0 );
		$plan    = $plan_id ? $this->plans->find( $plan_id ) : null;

		if ( ! $plan || 'active' !== $plan->status ) {
			self::$errors[] = __( 'The selected membership plan is unavailable.', 'kmbk-member-engine' );
			return;
		}

		// 1. Resolve or register the WordPress user.
		$user = is_user_logged_in() ? wp_get_current_user() : $this->register_or_authenticate_user();
		if ( is_wp_error( $user ) ) {
			self::$errors[] = $user->get_error_message();
			return;
		}

		// 2. Save custom registration fields (configured in Admin → Settings → Custom Fields).
		$this->save_custom_fields( $user->ID );

		// 3. Determine payment gateway.
		$is_free = ( 'free' === $plan->type || (float) $plan->price <= 0 );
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
			)
		);

		if ( is_wp_error( $membership_id ) ) {
			self::$errors[] = $membership_id->get_error_message();
			return;
		}

		// 5. Hand off to selected gateway.
		$session = $gateway->create_checkout_session(
			$plan,
			$user,
			$membership_id,
			array(
				'cancel_url' => kmbk_member_engine()->get_checkout_url( $plan->slug ),
			)
		);

		if ( is_wp_error( $session ) ) {
			$this->memberships->delete( $membership_id );
			self::$errors[] = $session->get_error_message();
			return;
		}

		if ( ! empty( $session['redirect_url'] ) ) {
			// External redirect needed for Stripe/PayPal/Square hosted checkout pages.
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			wp_redirect( esc_url_raw( (string) $session['redirect_url'] ) );
			exit;
		}

		self::$notices[] = __( 'Your membership is ready!', 'kmbk-member-engine' );
	}

	/**
	 * Register a new WordPress user during checkout.
	 *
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

		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );

		$user = get_userdata( $user_id );
		return $user instanceof \WP_User ? $user : new \WP_Error( 'kmbkmb_user_error', __( 'Unable to load new user account.', 'kmbk-member-engine' ) );
	}

	/**
	 * Persist admin-configured custom signup fields to user meta.
	 */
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
				update_user_meta( $user_id, '_mc_field_' . $key, $value );
			}
		}
	}

	/**
	 * Handle branded [kmbk_member_engine_login] form submission.
	 */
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
	 * Handle member self-service cancellation from [kmbk_member_engine_account].
	 */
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

		self::$notices[] = __( 'Your membership has been canceled.', 'kmbk-member-engine' );
	}

	/**
	 * Redirect member to hosted billing portal (e.g. Stripe Billing Portal).
	 */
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
