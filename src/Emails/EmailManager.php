<?php
/**
 * Branded HTML Transactional Email Manager.
 *
 * Handles Welcome, Payment Receipt, Cancellation, Admin New Member Alert,
 * and Cron Expiring-Soon Reminder emails — plus exposes a branded HTML helper for Pro Dunning & Verification.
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

	public function register_hooks(): void {
		add_action( 'kmbk_member_engine_membership_activated', array( $this, 'send_welcome_email' ), 10, 3 );
		add_action( 'kmbk_member_engine_membership_activated', array( $this, 'send_admin_new_member_email' ), 15, 3 );
		add_action( 'kmbk_member_engine_membership_canceled', array( $this, 'send_cancel_email' ), 10, 3 );
		add_action( 'kmbk_member_engine_payment_completed', array( $this, 'send_receipt_email' ), 10, 2 );
		add_action( 'kmbk_member_engine_daily_expiration_check', array( $this, 'send_expiring_reminders' ), 20 );
	}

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

		$this->send_branded_email( $user->user_email, $subject, $body );
	}

	public function send_admin_new_member_email( int $membership_id, int $user_id, int $plan_id ): void {
		$settings = $this->get_settings();
		if ( empty( $settings['enable_admin_email'] ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		$plan = $this->plans->find( $plan_id );
		if ( ! $user || ! $plan ) {
			return;
		}

		$admin_to = sanitize_email( (string) ( $settings['admin_notify_email'] ?? get_option( 'admin_email' ) ) );
		if ( ! is_email( $admin_to ) ) {
			return;
		}

		$subject = sprintf(
			/* translators: 1: site name, 2: plan name */
			__( '[%1$s] New Active Member — %2$s', 'kmbk-member-engine' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$plan->name
		);
		$body = sprintf(
			"A new membership has been activated:\n\nMember: %s (%s)\nPlan: %s (%s)\nMembership ID: #%d\n\nManage members: %s",
			$user->display_name ?: $user->user_login,
			$user->user_email,
			$plan->name,
			kmbk_member_engine()->format_plan_price( $plan ),
			$membership_id,
			admin_url( 'admin.php?page=kmbk-member-engine-members' )
		);

		$this->send_branded_email( $admin_to, $subject, $body );
	}

	/**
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
				'{invoice_number}' => (string) ( $payment['invoice_number'] ?? 'INV-' . $payment_id ),
			)
		);

		$subject = $this->replace_tokens( (string) ( $settings['receipt_subject'] ?? '' ), $tokens );
		$body    = $this->replace_tokens( (string) ( $settings['receipt_body'] ?? '' ), $tokens );

		$this->send_branded_email( $user->user_email, $subject, $body );
	}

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

		$this->send_branded_email( $user->user_email, $subject, $body );
	}

	/**
	 * Daily cron: email members whose memberships expire within the next 3 days (once per cycle).
	 */
	public function send_expiring_reminders(): void {
		$settings = $this->get_settings();
		if ( empty( $settings['enable_expiring_email'] ) ) {
			return;
		}

		$days_before = max( 1, min( 30, absint( $settings['expiring_days_before'] ?? 3 ) ) );
		$now         = gmdate( 'Y-m-d H:i:s' );
		$cutoff      = gmdate( 'Y-m-d H:i:s', time() + ( $days_before * DAY_IN_SECONDS ) );

		$expiring = kmbk_member_engine()->memberships->find_expiring_between( $now, $cutoff );
		foreach ( $expiring as $m ) {
			$already = (string) ( $m->meta['expiry_reminded_for'] ?? '' );
			if ( $already === (string) $m->expires_at ) {
				continue;
			}
			$user = get_userdata( (int) $m->user_id );
			$plan = $this->plans->find( (int) $m->plan_id );
			if ( ! $user || ! $plan ) {
				continue;
			}

			$tokens  = $this->build_tokens(
				$user,
				$plan,
				array(
					'{expires_date}' => wp_date( get_option( 'date_format' ), strtotime( (string) $m->expires_at ) ),
				)
			);
			$subject = $this->replace_tokens(
				(string) ( $settings['expiring_subject'] ?: __( 'Your {plan_name} membership expires soon', 'kmbk-member-engine' ) ),
				$tokens
			);
			$body    = $this->replace_tokens(
				(string) ( $settings['expiring_body'] ?: __( "Hi {user_name},\n\nJust a quick reminder that your {plan_name} membership on {site_name} is scheduled to expire on {expires_date}.\n\nVisit your account anytime to renew or manage billing:\n{account_url}", 'kmbk-member-engine' ) ),
				$tokens
			);

			$this->send_branded_email( $user->user_email, $subject, $body );
			kmbk_member_engine()->memberships->update(
				(int) $m->id,
				array(
					'meta' => array( 'expiry_reminded_for' => (string) $m->expires_at ),
				)
			);
		}
	}

	/**
	 * Public branded HTML email dispatcher reusable by Free & Pro modules.
	 */
	public function send_branded_email( string $to, string $subject, string $plain_body ): void {
		if ( '' === $subject || '' === $plain_body || ! is_email( $to ) ) {
			return;
		}

		$settings   = $this->get_settings();
		$from_name  = sanitize_text_field( (string) ( $settings['from_name'] ?? get_bloginfo( 'name' ) ) );
		$from_email = sanitize_email( (string) ( $settings['from_email'] ?? get_option( 'admin_email' ) ) );
		$style      = kmbk_member_engine()->get_style_settings();
		$primary    = sanitize_hex_color( (string) ( $style['primary_color'] ?? '#4f46e5' ) ) ?: '#4f46e5';
		$site_name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$html_body = nl2br( make_clickable( esc_html( $plain_body ) ) );

		$wrapped = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;color:#1e293b;">'
			. '<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">'
			. '<div style="background:' . esc_attr( $primary ) . ';padding:22px 28px;color:#ffffff;">'
			. '<strong style="font-size:18px;letter-spacing:0.01em;">' . esc_html( $site_name ) . '</strong>'
			. '</div>'
			. '<div style="padding:28px;font-size:15px;line-height:1.65;color:#334155;">' . $html_body . '</div>'
			. '<div style="padding:16px 28px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">'
			. esc_html( $site_name ) . ' &middot; <a href="' . esc_url( home_url( '/' ) ) . '" style="color:' . esc_attr( $primary ) . ';text-decoration:none;">' . esc_html( home_url( '/' ) ) . '</a>'
			. '</div></div></body></html>';

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $from_email ) {
			$headers[] = sprintf( 'From: %s <%s>', $from_name, $from_email );
		}

		$headers = (array) apply_filters( 'kmbk_member_engine_email_headers', $headers, $to, $subject );
		wp_mail( $to, $subject, $wrapped, $headers );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get_settings(): array {
		$settings = get_option( 'kmbk_member_engine_email_settings', array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * @param array<string, string> $extra Extra tags.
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
	 * @param array<string, string> $tokens Token map.
	 */
	private function replace_tokens( string $text, array $tokens ): string {
		return strtr( $text, $tokens );
	}
}
