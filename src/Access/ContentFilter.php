<?php
/**
 * Enforces Page/Post Content Restriction & Redirects.
 *
 * @package KMBKMemberEngine\Access
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Access;

use KMBKMemberEngine\Database\PlanRepository;
use KMBKMemberEngine\Templates\TemplateLoader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ContentFilter {

	private AccessManager $access;
	private TemplateLoader $templates;
	private PlanRepository $plans;

	public function __construct( AccessManager $access, TemplateLoader $templates, PlanRepository $plans ) {
		$this->access    = $access;
		$this->templates = $templates;
		$this->plans     = $plans;
	}

	/**
	 * Hook into template_redirect (for redirects) and the_content (for in-place paywalls).
	 */
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect_restricted' ) );
		add_filter( 'the_content', array( $this, 'filter_restricted_content' ), 99 );
	}

	/**
	 * Redirect visitors away from restricted singular pages if action is 'redirect' or 'redirect_login'.
	 */
	public function maybe_redirect_restricted(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id || $this->access->user_can_access_post( $post_id ) ) {
			return;
		}

		$rule = $this->access->get_post_restriction( $post_id );

		// Require Login mode: logged-out visitors must log in first (returning right back here after login).
		// Logged-in visitors without the required plan stay on page to see the upgrade/join paywall box.
		if ( 'redirect_login' === $rule['action'] && ! is_user_logged_in() ) {
			$login_url = kmbk_member_engine()->get_login_url( (string) get_permalink( $post_id ) );
			wp_safe_redirect( esc_url_raw( $login_url ) );
			exit;
		}

		if ( 'redirect' !== $rule['action'] ) {
			return;
		}

		$target = ! empty( $rule['redirect_url'] ) ? $rule['redirect_url'] : kmbk_member_engine()->get_pricing_url();
		$target = add_query_arg( 'kmbkmb_redirect_from', rawurlencode( (string) get_permalink( $post_id ) ), $target );

		wp_safe_redirect( esc_url_raw( $target ) );
		exit;
	}

	/**
	 * Replace restricted content with a customizable paywall or teaser + paywall box.
	 */
	public function filter_restricted_content( string $content ): string {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id = get_the_ID();
		if ( ! $post_id || $this->access->user_can_access_post( (int) $post_id ) ) {
			return $content;
		}

		$rule  = $this->access->get_post_restriction( (int) $post_id );
		$style = kmbk_member_engine()->get_style_settings();

		$required_plans = array();
		if ( 'plans' === $rule['access_mode'] && ! empty( $rule['plan_ids'] ) ) {
			$required_plans = $this->plans->find_many( $rule['plan_ids'] );
		} else {
			$required_plans = $this->plans->all( array( 'status' => 'active' ) );
		}

		$teaser = '';
		if ( 'teaser' === $rule['action'] ) {
			$words  = max( 10, (int) kmbk_member_engine()->get_setting( 'default_teaser_words', 40 ) );
			$teaser = '<div class="kmbkmb-teaser-preview"><p>' . esc_html( wp_trim_words( wp_strip_all_tags( $content ), $words, '...' ) ) . '</p></div>';
		}

		$paywall = $this->templates->render(
			'paywall-box.php',
			array(
				'heading'        => $rule['heading'] ?: (string) $style['paywall_heading'],
				'message'        => $rule['message'] ?: (string) $style['paywall_message'],
				'cta_label'      => (string) $style['paywall_cta_label'],
				'login_label'    => (string) $style['login_prompt_label'],
				'layout'         => (string) $style['paywall_layout'],
				'plans'          => $required_plans,
				'pricing_url'    => kmbk_member_engine()->get_pricing_url(),
				'login_url'      => kmbk_member_engine()->get_login_url( (string) get_permalink( (int) $post_id ) ),
				'is_logged_in'   => is_user_logged_in(),
				'post_id'        => (int) $post_id,
			)
		);

		return $teaser . $paywall;
	}
}
