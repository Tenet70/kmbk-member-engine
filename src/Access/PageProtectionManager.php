<?php
/**
 * Helper service to attach/detach WordPress pages to Membership Plans in one click.
 *
 * @package KMBKMemberEngine\Access
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Access;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PageProtectionManager {

	/**
	 * Find all pages/posts currently attached to a given plan ID.
	 *
	 * @param int $plan_id Membership plan ID.
	 * @return array<int, \WP_Post>
	 */
	public static function get_posts_for_plan( int $plan_id ): array {
		$query = new \WP_Query(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => 200,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_kmbkmb_restrict_enabled',
						'value' => '1',
					),
				),
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$matched = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$mode     = (string) ( get_post_meta( $post->ID, '_kmbkmb_restrict_mode', true ) ?: 'plans' );
			$plan_ids = get_post_meta( $post->ID, '_kmbkmb_restrict_plans', true );
			$plan_ids = is_array( $plan_ids ) ? array_map( 'absint', $plan_ids ) : array();

			if ( 'plans' === $mode && in_array( $plan_id, $plan_ids, true ) ) {
				$matched[] = $post;
			}
		}

		return $matched;
	}

	/**
	 * Attach an existing page/post to a membership plan so visitors must log in / hold the plan.
	 *
	 * @param int    $post_id WordPress post/page ID.
	 * @param int    $plan_id Membership plan ID (0 = any logged-in user).
	 * @param string $action  Unauthorized action: 'redirect_login', 'paywall', 'teaser', 'redirect'.
	 */
	public static function add_post_to_plan( int $post_id, int $plan_id, string $action = 'redirect_login' ): bool {
		if ( ! get_post( $post_id ) ) {
			return false;
		}

		$allowed_actions = array( 'redirect_login', 'paywall', 'teaser', 'redirect' );
		if ( ! in_array( $action, $allowed_actions, true ) ) {
			$action = 'redirect_login';
		}

		update_post_meta( $post_id, '_kmbkmb_restrict_enabled', 1 );
		update_post_meta( $post_id, '_kmbkmb_restrict_action', $action );

		if ( $plan_id <= 0 ) {
			update_post_meta( $post_id, '_kmbkmb_restrict_mode', 'logged_in' );
			return true;
		}

		update_post_meta( $post_id, '_kmbkmb_restrict_mode', 'plans' );

		$existing = get_post_meta( $post_id, '_kmbkmb_restrict_plans', true );
		$plans    = is_array( $existing ) ? array_map( 'absint', $existing ) : array();

		if ( ! in_array( $plan_id, $plans, true ) ) {
			$plans[] = $plan_id;
		}

		update_post_meta( $post_id, '_kmbkmb_restrict_plans', array_values( array_unique( array_filter( $plans ) ) ) );

		do_action( 'kmbk_member_engine_post_added_to_plan', $post_id, $plan_id, $action );

		return true;
	}

	/**
	 * Remove a plan from a page/post; disables restriction if no plans remain.
	 */
	public static function remove_post_from_plan( int $post_id, int $plan_id ): bool {
		$existing = get_post_meta( $post_id, '_kmbkmb_restrict_plans', true );
		$plans    = is_array( $existing ) ? array_map( 'absint', $existing ) : array();
		$plans    = array_values( array_diff( $plans, array( $plan_id ) ) );

		update_post_meta( $post_id, '_kmbkmb_restrict_plans', $plans );

		if ( empty( $plans ) ) {
			update_post_meta( $post_id, '_kmbkmb_restrict_enabled', 0 );
		}

		do_action( 'kmbk_member_engine_post_removed_from_plan', $post_id, $plan_id );

		return true;
	}

	/**
	 * Unlock / remove all KMBK Member Engine restrictions from a post or page.
	 */
	public static function unlock_post( int $post_id ): bool {
		update_post_meta( $post_id, '_kmbkmb_restrict_enabled', 0 );
		update_post_meta( $post_id, '_kmbkmb_restrict_plans', array() );
		return true;
	}

	/**
	 * Create a brand-new published WordPress Page and lock it to a membership plan.
	 *
	 * @return int|\WP_Error New page ID or WP_Error.
	 */
	public static function create_protected_page_for_plan( string $title, int $plan_id, string $action = 'redirect_login' ) {
		$title = sanitize_text_field( $title );
		if ( '' === $title ) {
			return new \WP_Error( 'kmbkmb_missing_title', __( 'Page title is required.', 'kmbk-member-engine' ) );
		}

		$page_id = wp_insert_post(
			array(
				'post_title'   => $title,
				'post_content' => __( 'Welcome! This page is exclusive to members.', 'kmbk-member-engine' ),
				'post_status'  => 'publish',
				'post_type'    => 'page',
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			return $page_id;
		}

		self::add_post_to_plan( (int) $page_id, $plan_id, $action );

		return (int) $page_id;
	}
}
