<?php
/**
 * Zero-build Native Gutenberg Blocks for KMBK Member Engine.
 *
 * Registers:
 *  - kmbk-member-engine/pricing-table
 *  - kmbk-member-engine/restricted-content (InnerBlocks partial-page paywall!)
 *
 * @package KMBKMemberEngine\Frontend
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Frontend;

use KMBKMemberEngine\Access\AccessManager;
use KMBKMemberEngine\Database\PlanRepository;
use KMBKMemberEngine\Templates\TemplateLoader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blocks {

	private PlanRepository $plans;
	private AccessManager $access;
	private TemplateLoader $templates;

	public function __construct(
		PlanRepository $plans,
		AccessManager $access,
		TemplateLoader $templates
	) {
		$this->plans     = $plans;
		$this->access    = $access;
		$this->templates = $templates;
	}

	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Register editor script and dynamic blocks.
	 */
	public function register_blocks(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'kmbk-member-engine-blocks',
			KMBK_MEMBER_ENGINE_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			KMBK_MEMBER_ENGINE_VERSION,
			true
		);

		$plans_data = array();
		foreach ( $this->plans->all( array( 'status' => 'active' ) ) as $plan ) {
			$plans_data[] = array(
				'id'    => $plan->id,
				'slug'  => $plan->slug,
				'name'  => $plan->name,
				'price' => kmbk_member_engine()->format_plan_price( $plan ),
			);
		}

		wp_localize_script(
			'kmbk-member-engine-blocks',
			'KMBKMemberEngineBlocks',
			array(
				'plans'   => $plans_data,
				'iconUrl' => KMBK_MEMBER_ENGINE_URL . 'assets/images/icon-256x256.png',
			)
		);

		register_block_type(
			'kmbk-member-engine/pricing-table',
			array(
				'editor_script'   => 'kmbk-member-engine-blocks',
				'style'           => 'kmbk-member-engine-frontend',
				'attributes'      => array(
					'columns'    => array(
						'type'    => 'number',
						'default' => 3,
					),
					'buttonText' => array(
						'type'    => 'string',
						'default' => __( 'Join Now', 'kmbk-member-engine' ),
					),
				),
				'render_callback' => array( $this, 'render_pricing_block' ),
			)
		);

		register_block_type(
			'kmbk-member-engine/restricted-content',
			array(
				'editor_script'   => 'kmbk-member-engine-blocks',
				'style'           => 'kmbk-member-engine-frontend',
				'attributes'      => array(
					'planSlugs' => array(
						'type'    => 'string',
						'default' => '',
					),
					'heading'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'message'   => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( $this, 'render_restricted_block' ),
			)
		);
	}

	/**
	 * Render callback for kmbk-member-engine/pricing-table.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render_pricing_block( array $attributes ): string {
		$columns     = max( 1, min( 4, (int) ( $attributes['columns'] ?? 3 ) ) );
		$button_text = sanitize_text_field( (string) ( $attributes['buttonText'] ?? __( 'Join Now', 'kmbk-member-engine' ) ) );

		return do_shortcode(
			sprintf(
				'[kmbk_member_engine_pricing columns="%d" button_text="%s"]',
				$columns,
				esc_attr( $button_text )
			)
		);
	}

	/**
	 * Render callback for kmbk-member-engine/restricted-content InnerBlocks container.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Inner blocks HTML.
	 */
	public function render_restricted_block( array $attributes, string $content ): string {
		$raw_slugs = trim( (string) ( $attributes['planSlugs'] ?? '' ) );
		$plan_list = '' !== $raw_slugs ? array_map( 'trim', explode( ',', $raw_slugs ) ) : array();

		if ( $this->access->user_has_any_plan( get_current_user_id(), $plan_list ) ) {
			return $content;
		}

		$style = kmbk_member_engine()->get_style_settings();

		return $this->templates->render(
			'paywall-box.php',
			array(
				'heading'      => ! empty( $attributes['heading'] ) ? (string) $attributes['heading'] : (string) $style['paywall_heading'],
				'message'      => ! empty( $attributes['message'] ) ? (string) $attributes['message'] : (string) $style['paywall_message'],
				'cta_label'    => (string) $style['paywall_cta_label'],
				'login_label'  => (string) $style['login_prompt_label'],
				'layout'       => (string) $style['paywall_layout'],
				'plans'        => $this->plans->all( array( 'status' => 'active' ) ),
				'pricing_url'  => kmbk_member_engine()->get_pricing_url(),
				'login_url'    => kmbk_member_engine()->get_login_url( (string) get_permalink() ),
				'is_logged_in' => is_user_logged_in(),
				'post_id'      => (int) get_the_ID(),
			)
		);
	}
}
