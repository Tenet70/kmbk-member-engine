<?php
/**
 * Customizable Transactional Email Manager.
 *
 * @package KMBKMemberEngine\Emails
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Emails;

use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EmailManager {

	private PlanRepository $plans;

	public function __construct( PlanRepository $plans ) {
		$this->plans = $plans;
	}

	/**
	 * Subscribe to membership and payment lifecycle hooks.
	 */
	public function register_hooks(): void {
		add_action( 'kmbk_member_engine_membership_activated', array( $this, 'send_welcome_email' ), 10, 3 );
		add_action( 'kmbk_member_engine_membership_canceled', array( $this, 'send_cancel_email' ), 10, 3 );
		add_action( 'kmbk_member_engine_payment_completed', array( $this, 'send_receipt_email' ), 10, 2 );
	}

	/**
	 * Send welcome email when a membership becomes active.
	 */
	public function send_welcome_email( int $membership_id, int $user_id, int $plan_id ): void {
		$settings = $this->get_settings();
		if ( empty( $settings['enable_welcome_email'] ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		$plan = $this->plans->find( $plan_id );
		if ( ! $user || ! $plan ) {
			return;
		}

		$tokens  = $this->build_tokens( $user, $plan );
		$subject = $this->replace_tokens( (string) ( $settings['welcome_subject'] ?? '' ), $tokens );
		$body    = $this->replace_tokens( (string) ( $settings['welcome_body'] ?? '' ), $tokens );

		$this->dispatch( $user->user_email, $subject, $body );
	}

	/**
	 * Send payment receipt email.
	 *
	 * @param int                  $payment_id Payment ID.
	 * @param array<string, mixed> $payment    Payment data.
	 */
	public function send_receipt_email( int $payment_id, array $payment ): void {
		$settings = $this->get_settings();
		if ( empty( $settings['enable_receipt_email'] ) ) {
			return;
		}

		if ( (float) ( $payment['amount'] ?? 0 ) <= 0 ) {
			return;
		}

		$user = get_userdata( (int) ( $payment['user_id'] ?? 0 ) );
		$plan = $this->plans->find( (int) ( $payment['plan_id'] ?? 0 ) );
		if ( ! $user || ! $plan ) {
			return;
		}

		$tokens = $this->build_tokens(
			$user,
			$plan,
			array(
				'{amount}'         => kmbk_member_engine()->format_price( (float) $payment['amount'], (string) ( $payment['currency'] ?? 'USD' ) ),
				'{transaction_id}' => (string) ( $payment['gateway_transaction_id'] ?: '#' . $payment_id ),
			)
		);

		$subject = $this->replace_tokens( (string) ( $settings['receipt_subject'] ?? '' ), $tokens );
		$body    = $this->replace_tokens( (string) ( $settings['receipt_body'] ?? '' ), $tokens );

		$this->dispatch( $user->user_email, $subject, $body );
	}

	/**
	 * Send cancellation confirmation email.
	 */
	public function send_cancel_email( int $membership_id, int $user_id, int $plan_id ): void {
		$settings = $this->get_settings();
		if ( empty( $settings['enable_cancel_email'] ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		$plan = $this->plans->find( $plan_id );
		if ( ! $user || ! $plan ) {
			return;
		}

		$tokens  = $this->build_tokens( $user, $plan );
		$subject = $this->replace_tokens( (string) ( $settings['cancel_subject'] ?? '' ), $tokens );
		$body    = $this->replace_tokens( (string) ( $settings['cancel_body'] ?? '' ), $tokens );

		$this->dispatch( $user->user_email, $subject, $body );
	}

	/**
	 * Retrieve email settings.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings(): array {
		$settings = get_option( 'kmbk_member_engine_email_settings', array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Build standard merge tag map.
	 *
	 * @param \WP_User             $user  WordPress user.
	 * @param object               $plan  Plan object.
	 * @param array<string,string> $extra Extra tags.
	 * @return array<string, string>
	 */
	private function build_tokens( \WP_User $user, object $plan, array $extra = array() ): array {
		return array_merge(
			array(
				'{site_name}'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'{site_url}'    => home_url( '/' ),
				'{user_name}'   => $user->display_name ?: $user->user_login,
				'{user_email}'  => $user->user_email,
				'{plan_name}'   => $plan->name,
				'{account_url}' => kmbk_member_engine()->get_account_url(),
				'{pricing_url}' => kmbk_member_engine()->get_pricing_url(),
			),
			$extra
		);
	}

	/**
	 * Replace merge tokens.
	 *
	 * @param string                $text   Template text.
	 * @param array<string, string> $tokens Token map.
	 */
	private function replace_tokens( string $text, array $tokens ): string {
		return strtr( $text, $tokens );
	}

	/**
	 * Send email via wp_mail with configured From headers.
	 */
	private function dispatch( string $to, string $subject, string $body ): void {
		if ( '' === $subject || '' === $body || ! is_email( $to ) ) {
			return;
		}

		$settings   = $this->get_settings();
		$from_name  = sanitize_text_field( (string) ( $settings['from_name'] ?? get_bloginfo( 'name' ) ) );
		$from_email = sanitize_email( (string) ( $settings['from_email'] ?? get_option( 'admin_email' ) ) );

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( $from_email ) {
			$headers[] = sprintf( 'From: %s <%s>', $from_name, $from_email );
		}

		$headers = (array) apply_filters( 'kmbk_member_engine_email_headers', $headers, $to, $subject );
		wp_mail( $to, $subject, $body, $headers );
	}
}
