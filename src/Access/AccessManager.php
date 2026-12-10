<?php
/**
 * Central Access Control Evaluator (Per-Post Meta + Bulk Category/Tag/CPT/URL Rules).
 *
 * @package KMBKMemberEngine\Access
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Access;

use KMBKMemberEngine\Database\AccessRuleRepository;
use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AccessManager {

	private MembershipRepository $memberships;
	private PlanRepository $plans;
	private ?AccessRuleRepository $rules;

	public function __construct( MembershipRepository $memberships, PlanRepository $plans, ?AccessRuleRepository $rules = null ) {
		$this->memberships = $memberships;
		$this->plans       = $plans;
		$this->rules       = $rules;
	}

	/**
	 * Check whether a post/page has restriction enabled (direct meta OR matching bulk access rule).
	 */
	public function is_post_restricted( int $post_id ): bool {
		if ( (bool) get_post_meta( $post_id, '_kmbkmb_restrict_enabled', true ) ) {
			return true;
		}
		return null !== $this->find_matching_bulk_rule_for_post( $post_id );
	}

	/**
	 * Retrieve effective restriction configuration for a post/page (per-post meta takes priority over bulk rules).
	 *
	 * @return array<string, mixed>
	 */
	public function get_post_restriction( int $post_id ): array {
		$direct_enabled = (bool) get_post_meta( $post_id, '_kmbkmb_restrict_enabled', true );
		if ( $direct_enabled ) {
			$plan_ids = get_post_meta( $post_id, '_kmbkmb_restrict_plans', true );
			return array(
				'enabled'      => true,
				'source'       => 'post',
				'rule_id'      => 0,
				'access_mode'  => (string) ( get_post_meta( $post_id, '_kmbkmb_restrict_mode', true ) ?: 'plans' ),
				'plan_ids'     => is_array( $plan_ids ) ? array_map( 'absint', $plan_ids ) : array(),
				'action'       => (string) ( get_post_meta( $post_id, '_kmbkmb_restrict_action', true ) ?: 'paywall' ),
				'redirect_url' => (string) get_post_meta( $post_id, '_kmbkmb_restrict_redirect', true ),
				'heading'      => (string) get_post_meta( $post_id, '_kmbkmb_restrict_heading', true ),
				'message'      => (string) get_post_meta( $post_id, '_kmbkmb_restrict_message', true ),
				'drip_days'    => absint( get_post_meta( $post_id, '_kmbkmb_drip_days', true ) ),
			);
		}

		$bulk = $this->find_matching_bulk_rule_for_post( $post_id );
		if ( $bulk ) {
			return array(
				'enabled'      => true,
				'source'       => 'rule',
				'rule_id'      => (int) $bulk->id,
				'access_mode'  => (string) $bulk->access_mode,
				'plan_ids'     => is_array( $bulk->plan_ids ) ? $bulk->plan_ids : array(),
				'action'       => (string) $bulk->action,
				'redirect_url' => (string) $bulk->redirect_url,
				'heading'      => '',
				'message'      => '',
				'drip_days'    => (int) $bulk->drip_days,
			);
		}

		return array(
			'enabled'      => false,
			'source'       => 'none',
			'rule_id'      => 0,
			'access_mode'  => 'plans',
			'plan_ids'     => array(),
			'action'       => 'paywall',
			'redirect_url' => '',
			'heading'      => '',
			'message'      => '',
			'drip_days'    => 0,
		);
	}

	/**
	 * Find the first active bulk access rule matching a given post's category, tag, or post type.
	 */
	public function find_matching_bulk_rule_for_post( int $post_id ): ?object {
		if ( ! $this->rules ) {
			return null;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return null;
		}

		foreach ( $this->rules->all( true ) as $rule ) {
			$target = trim( (string) $rule->target_value );
			if ( '' === $target ) {
				continue;
			}
			if ( 'post_type' === $rule->rule_type && $post->post_type === sanitize_key( $target ) ) {
				return $rule;
			}
			if ( 'category' === $rule->rule_type && has_category( $target, $post ) ) {
				return $rule;
			}
			if ( 'tag' === $rule->rule_type && has_tag( $target, $post ) ) {
				return $rule;
			}
		}

		return null;
	}

	/**
	 * Find an active URL pattern rule matching the current request URI path (supports * wildcard).
	 */
	public function find_matching_url_rule( string $request_path ): ?object {
		if ( ! $this->rules ) {
			return null;
		}
		$clean_path = '/' . ltrim( (string) wp_parse_url( $request_path, PHP_URL_PATH ), '/' );

		foreach ( $this->rules->all( true ) as $rule ) {
			if ( 'url_pattern' !== $rule->rule_type ) {
				continue;
			}
			$pattern = '/' . ltrim( trim( (string) $rule->target_value ), '/' );
			if ( '' === $pattern || '/' === $pattern ) {
				continue;
			}
			if ( fnmatch( $pattern, $clean_path, FNM_CASEFOLD ) ) {
				return $rule;
			}
		}

		return null;
	}

	/**
	 * Check if a user satisfies a generic access rule array/object.
	 *
	 * @param array<string, mixed> $rule Rule config.
	 */
	public function user_matches_rule( array $rule, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		if ( $this->should_bypass_for_admin( $user_id ) ) {
			return true;
		}

		$mode = (string) ( $rule['access_mode'] ?? 'plans' );
		if ( 'logged_in' === $mode ) {
			return $user_id > 0;
		}
		if ( 'any_member' === $mode ) {
			return $user_id > 0 && ! empty( $this->memberships->get_for_user( $user_id, true ) );
		}
		return $this->user_has_any_plan( $user_id, (array) ( $rule['plan_ids'] ?? array() ) );
	}

	/**
	 * Determine if a user can access a specific post/page.
	 */
	public function user_can_access_post( int $post_id, ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();

		if ( ! $this->is_post_restricted( $post_id ) ) {
			return true;
		}

		if ( $this->should_bypass_for_admin( $user_id ) ) {
			return true;
		}

		$rule       = $this->get_post_restriction( $post_id );
		$has_access = $this->user_matches_rule( $rule, $user_id );

		return (bool) apply_filters( 'kmbk_member_engine_user_can_access_post', $has_access, $post_id, $user_id, $rule );
	}

	/**
	 * Determine if a user holds an active membership in any of the given plan IDs or slugs.
	 *
	 * @param int                    $user_id        User ID.
	 * @param array<int, int|string> $plans_or_slugs Plan IDs or slugs. Empty = any active membership.
	 */
	public function user_has_any_plan( int $user_id, array $plans_or_slugs = array() ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		if ( $this->should_bypass_for_admin( $user_id ) ) {
			return true;
		}

		$active = $this->memberships->get_for_user( $user_id, true );
		if ( empty( $active ) ) {
			return false;
		}

		if ( empty( $plans_or_slugs ) ) {
			return true;
		}

		$target_ids = array();
		foreach ( $plans_or_slugs as $item ) {
			if ( is_numeric( $item ) ) {
				$target_ids[] = (int) $item;
			} else {
				$plan = $this->plans->find_by_slug( (string) $item );
				if ( $plan ) {
					$target_ids[] = $plan->id;
				}
			}
		}

		$target_ids = array_unique( array_filter( $target_ids ) );
		if ( empty( $target_ids ) ) {
			return false;
		}

		foreach ( $active as $membership ) {
			if ( in_array( (int) $membership->plan_id, $target_ids, true ) ) {
				return true;
			}
		}

		return false;
	}

	private function should_bypass_for_admin( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		$bypass = ! empty( kmbk_member_engine()->get_setting( 'admin_bypass_restriction', 1 ) );
		return $bypass && user_can( $user_id, 'manage_options' );
	}
}
