<?php
/**
 * Enforces Page/Post/URL Content Restriction, Private Site Mode, and REST/RSS/Excerpt/Comment Locking.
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

	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'maybe_enforce_private_site' ), 2 );
		add_action( 'template_redirect', array( $this, 'maybe_enforce_url_rules' ), 4 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_restricted' ), 10 );

		add_filter( 'the_content', array( $this, 'filter_restricted_content' ), 99 );
		add_filter( 'get_the_excerpt', array( $this, 'filter_restricted_excerpt' ), 99, 2 );
		add_filter( 'the_content_feed', array( $this, 'filter_restricted_feed' ), 99 );
		add_filter( 'the_excerpt_rss', array( $this, 'filter_restricted_feed' ), 99 );
		add_filter( 'comments_open', array( $this, 'filter_restricted_comments_open' ), 99, 2 );
		add_filter( 'comments_array', array( $this, 'filter_restricted_comments_array' ), 99, 2 );

		// Lock restricted posts in WP REST API responses so content cannot be scraped via /wp-json/wp/v2/*.
		add_action( 'init', array( $this, 'register_rest_content_locks' ), 99 );
	}

	/**
	 * Register REST response filters for all public post types.
	 */
	public function register_rest_content_locks(): void {
		$post_types = get_post_types( array( 'public' => true, 'show_in_rest' => true ), 'names' );
		foreach ( $post_types as $pt ) {
			add_filter( "rest_prepare_{$pt}", array( $this, 'filter_rest_post_response' ), 99, 2 );
		}
	}

	/**
	 * Scrub restricted content & excerpts from WP REST API output for unauthorized users.
	 *
	 * @param \WP_REST_Response $response REST response.
	 * @param \WP_Post          $post     Post object.
	 */
	public function filter_rest_post_response( \WP_REST_Response $response, \WP_Post $post ): \WP_REST_Response {
		if ( $this->access->user_can_access_post( (int) $post->ID ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( is_array( $data ) ) {
			$locked_msg = __( 'This content is restricted to active members.', 'kmbk-member-engine' );
			if ( isset( $data['content'] ) && is_array( $data['content'] ) ) {
				$data['content']['rendered']  = '<p>' . esc_html( $locked_msg ) . '</p>';
				$data['content']['protected'] = true;
			}
			if ( isset( $data['excerpt'] ) && is_array( $data['excerpt'] ) ) {
				$data['excerpt']['rendered']  = '<p>' . esc_html( $locked_msg ) . '</p>';
				$data['excerpt']['protected'] = true;
			}
			$response->set_data( $data );
		}
		return $response;
	}

	/**
	 * Optional 1-click Private Site / Members-Only Lock.
	 */
	public function maybe_enforce_private_site(): void {
		if ( is_admin() || is_user_logged_in() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( empty( kmbk_member_engine()->get_setting( 'private_site_mode', 0 ) ) ) {
			return;
		}

		// Whitelist core membership pages so visitors can still log in, reset password, or join.
		$allowed_ids = array_filter(
			array(
				(int) kmbk_member_engine()->get_setting( 'login_page_id', 0 ),
				(int) kmbk_member_engine()->get_setting( 'pricing_page_id', 0 ),
				(int) kmbk_member_engine()->get_setting( 'checkout_page_id', 0 ),
				(int) kmbk_member_engine()->get_setting( 'lost_password_page_id', 0 ),
			)
		);

		$current_id = get_queried_object_id();
		if ( $current_id > 0 && in_array( $current_id, $allowed_ids, true ) ) {
			return;
		}

		$current_url = home_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ) );
		wp_safe_redirect( esc_url_raw( kmbk_member_engine()->get_login_url( $current_url ) ) );
		exit;
	}

	/**
	 * Enforce wildcard URL Pattern bulk access rules.
	 */
	public function maybe_enforce_url_rules(): void {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		$req_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) );
		$rule    = $this->access->find_matching_url_rule( $req_uri );
		if ( ! $rule ) {
			return;
		}

		$rule_arr = array(
			'access_mode'  => (string) $rule->access_mode,
			'plan_ids'     => (array) $rule->plan_ids,
			'action'       => (string) $rule->action,
			'redirect_url' => (string) $rule->redirect_url,
		);

		if ( $this->access->user_matches_rule( $rule_arr ) ) {
			return;
		}

		if ( 'redirect_login' === $rule_arr['action'] && ! is_user_logged_in() ) {
			wp_safe_redirect( esc_url_raw( kmbk_member_engine()->get_login_url( home_url( $req_uri ) ) ) );
			exit;
		}

		$target = ! empty( $rule_arr['redirect_url'] ) ? $rule_arr['redirect_url'] : kmbk_member_engine()->get_pricing_url();
		wp_safe_redirect( esc_url_raw( $target ) );
		exit;
	}

	public function maybe_redirect_restricted(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id || $this->access->user_can_access_post( $post_id ) ) {
			return;
		}

		$rule = $this->access->get_post_restriction( $post_id );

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

	public function filter_restricted_content( string $content ): string {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id = (int) get_the_ID();
		if ( ! $post_id || $this->access->user_can_access_post( $post_id ) ) {
			return $content;
		}

		$rule  = $this->access->get_post_restriction( $post_id );
		$style = kmbk_member_engine()->get_style_settings();

		// Allow Pro Content Drip to supply a custom unlock countdown message.
		$custom_notice = (string) apply_filters( 'kmbk_member_engine_restricted_notice', '', $post_id, get_current_user_id(), $rule );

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
				'heading'      => $rule['heading'] ?: (string) $style['paywall_heading'],
				'message'      => '' !== $custom_notice ? $custom_notice : ( $rule['message'] ?: (string) $style['paywall_message'] ),
				'cta_label'    => (string) $style['paywall_cta_label'],
				'login_label'  => (string) $style['login_prompt_label'],
				'layout'       => (string) $style['paywall_layout'],
				'plans'        => $required_plans,
				'pricing_url'  => kmbk_member_engine()->get_pricing_url(),
				'login_url'    => kmbk_member_engine()->get_login_url( (string) get_permalink( $post_id ) ),
				'is_logged_in' => is_user_logged_in(),
				'post_id'      => $post_id,
			)
		);

		return $teaser . $paywall;
	}

	/**
	 * Prevent restricted post excerpts from leaking in archives and search results.
	 *
	 * @param string        $excerpt Current excerpt.
	 * @param \WP_Post|null $post    Post object.
	 */
	public function filter_restricted_excerpt( string $excerpt, $post = null ): string {
		$post_id = $post instanceof \WP_Post ? (int) $post->ID : (int) get_the_ID();
		if ( ! $post_id || $this->access->user_can_access_post( $post_id ) ) {
			return $excerpt;
		}
		return __( 'Members-only content. Log in or join a membership plan to read.', 'kmbk-member-engine' );
	}

	public function filter_restricted_feed( string $content ): string {
		$post_id = (int) get_the_ID();
		if ( ! $post_id || $this->access->user_can_access_post( $post_id ) ) {
			return $content;
		}
		return '<p>' . esc_html__( 'This content is exclusive to members. Visit the site to log in or join.', 'kmbk-member-engine' ) . '</p>';
	}

	public function filter_restricted_comments_open( bool $open, int $post_id ): bool {
		if ( ! $open ) {
			return false;
		}
		return $this->access->user_can_access_post( $post_id );
	}

	/**
	 * @param array<int, mixed> $comments Existing comments.
	 * @return array<int, mixed>
	 */
	public function filter_restricted_comments_array( array $comments, int $post_id ): array {
		if ( $this->access->user_can_access_post( $post_id ) ) {
			return $comments;
		}
		return array();
	}
}
