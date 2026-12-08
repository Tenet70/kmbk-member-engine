<?php
/**
 * Central Access Control Evaluator.
 *
 * @package KMBKMemberEngine\Access
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Access;

use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AccessManager {

	private MembershipRepository $memberships;
	private PlanRepository $plans;

	public function __construct( MembershipRepository $memberships, PlanRepository $plans ) {
		$this->memberships = $memberships;
		$this->plans       = $plans;
	}

	/**
	 * Check whether a post/page has restriction enabled.
	 */
	public function is_post_restricted( int $post_id ): bool {
		return (bool) get_post_meta( $post_id, '_mc_restrict_enabled', true );
	}

	/**
	 * Retrieve restriction configuration for a post/page.
	 *
	 * @return array<string, mixed>
	 */
	public function get_post_restriction( int $post_id ): array {
		$plan_ids = get_post_meta( $post_id, '_mc_restrict_plans', true );
		return array(
			'enabled'      => (bool) get_post_meta( $post_id, '_mc_restrict_enabled', true ),
			'access_mode'  => (string) ( get_post_meta( $post_id, '_mc_restrict_mode', true ) ?: 'plans' ), // 'plans', 'any_member', 'logged_in'
			'plan_ids'     => is_array( $plan_ids ) ? array_map( 'absint', $plan_ids ) : array(),
			'action'       => (string) ( get_post_meta( $post_id, '_mc_restrict_action', true ) ?: 'paywall' ), // 'paywall', 'teaser', 'redirect'
			'redirect_url' => (string) get_post_meta( $post_id, '_mc_restrict_redirect', true ),
			'heading'      => (string) get_post_meta( $post_id, '_mc_restrict_heading', true ),
			'message'      => (string) get_post_meta( $post_id, '_mc_restrict_message', true ),
		);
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

		$rule = $this->get_post_restriction( $post_id );

		if ( 'logged_in' === $rule['access_mode'] ) {
			$has_access = $user_id > 0;
		} elseif ( 'any_member' === $rule['access_mode'] ) {
			$has_access = $user_id > 0 && ! empty( $this->memberships->get_for_user( $user_id, true ) );
		} else {
			$has_access = $this->user_has_any_plan( $user_id, $rule['plan_ids'] );
		}

		return (bool) apply_filters( 'kmbk_member_engine_user_can_access_post', $has_access, $post_id, $user_id, $rule );
	}

	/**
	 * Determine if a user holds an active membership in any of the given plan IDs or slugs.
	 *
	 * @param int                    $user_id          User ID.
	 * @param array<int, int|string> $plans_or_slugs   Plan IDs or slugs. Empty = any active membership.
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

	/**
	 * Check if admins should bypass restrictions.
	 */
	private function should_bypass_for_admin( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		$bypass = ! empty( kmbk_member_engine()->get_setting( 'admin_bypass_restriction', 1 ) );
		return $bypass && user_can( $user_id, 'manage_options' );
	}
}
