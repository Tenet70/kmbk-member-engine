<?php
/**
 * Per-Page / Per-Post Membership Restriction Meta Box.
 *
 * Allows site owners to restrict any Page, Post, or public Custom Post Type
 * and customize its join/paywall behavior right from the editor.
 *
 * @package MemberCraft\Access
 */

declare(strict_types=1);

namespace MemberCraft\Access;

use MemberCraft\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RestrictionMetaBox {

	private PlanRepository $plans;

	public function __construct( PlanRepository $plans ) {
		$this->plans = $plans;
	}

	public function register_hooks(): void {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
	}

	/**
	 * Register meta box on all public post types.
	 */
	public function register_meta_box(): void {
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'membercraft_restriction',
				__( 'MemberCraft — Content Access & Join Gate', 'membercraft' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render meta box UI.
	 */
	public function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'membercraft_save_restriction', 'membercraft_restriction_nonce' );

		$enabled      = (bool) get_post_meta( $post->ID, '_mc_restrict_enabled', true );
		$mode         = (string) ( get_post_meta( $post->ID, '_mc_restrict_mode', true ) ?: 'plans' );
		$selected_ids = get_post_meta( $post->ID, '_mc_restrict_plans', true );
		$selected_ids = is_array( $selected_ids ) ? array_map( 'absint', $selected_ids ) : array();
		$action       = (string) ( get_post_meta( $post->ID, '_mc_restrict_action', true ) ?: 'paywall' );
		$redirect     = (string) get_post_meta( $post->ID, '_mc_restrict_redirect', true );
		$heading      = (string) get_post_meta( $post->ID, '_mc_restrict_heading', true );
		$message      = (string) get_post_meta( $post->ID, '_mc_restrict_message', true );

		$all_plans = $this->plans->all( array( 'status' => 'active' ) );
		?>
		<div class="mc-metabox">
			<p>
				<label>
					<input type="checkbox" name="mc_restrict_enabled" value="1" <?php checked( $enabled ); ?> />
					<strong><?php esc_html_e( 'Restrict this content to members', 'membercraft' ); ?></strong>
				</label>
			</p>

			<p>
				<label for="mc_restrict_mode"><strong><?php esc_html_e( 'Who can view?', 'membercraft' ); ?></strong></label><br />
				<select id="mc_restrict_mode" name="mc_restrict_mode" style="width:100%;">
					<option value="plans" <?php selected( $mode, 'plans' ); ?>><?php esc_html_e( 'Specific Membership Plans', 'membercraft' ); ?></option>
					<option value="any_member" <?php selected( $mode, 'any_member' ); ?>><?php esc_html_e( 'Any Active Member', 'membercraft' ); ?></option>
					<option value="logged_in" <?php selected( $mode, 'logged_in' ); ?>><?php esc_html_e( 'Any Logged-In User', 'membercraft' ); ?></option>
				</select>
			</p>

			<div class="mc-metabox-plans" style="margin-bottom:12px;">
				<strong><?php esc_html_e( 'Allowed Plans:', 'membercraft' ); ?></strong>
				<?php if ( empty( $all_plans ) ) : ?>
					<p class="description"><?php esc_html_e( 'No active plans yet. Create one under MemberCraft → Plans.', 'membercraft' ); ?></p>
				<?php else : ?>
					<div style="margin-top:6px;">
						<?php foreach ( $all_plans as $plan ) : ?>
							<label style="display:block;margin-bottom:4px;">
								<input type="checkbox" name="mc_restrict_plans[]" value="<?php echo esc_attr( (string) $plan->id ); ?>" <?php checked( in_array( $plan->id, $selected_ids, true ) ); ?> />
								<?php echo esc_html( $plan->name . ' (' . membercraft()->format_plan_price( $plan ) . ')' ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<p>
				<label for="mc_restrict_action"><strong><?php esc_html_e( 'When unauthorized:', 'membercraft' ); ?></strong></label><br />
				<select id="mc_restrict_action" name="mc_restrict_action" style="width:100%;">
					<option value="paywall" <?php selected( $action, 'paywall' ); ?>><?php esc_html_e( 'Show Join / Paywall Box', 'membercraft' ); ?></option>
					<option value="redirect_login" <?php selected( $action, 'redirect_login' ); ?>><?php esc_html_e( 'Require Login (Redirect to Login Page)', 'membercraft' ); ?></option>
					<option value="teaser" <?php selected( $action, 'teaser' ); ?>><?php esc_html_e( 'Show Teaser + Join Box', 'membercraft' ); ?></option>
					<option value="redirect" <?php selected( $action, 'redirect' ); ?>><?php esc_html_e( 'Redirect to Pricing/Custom URL', 'membercraft' ); ?></option>
				</select>
			</p>

			<p>
				<label for="mc_restrict_redirect"><?php esc_html_e( 'Custom Redirect URL (optional):', 'membercraft' ); ?></label><br />
				<input type="url" id="mc_restrict_redirect" name="mc_restrict_redirect" value="<?php echo esc_attr( $redirect ); ?>" placeholder="https://..." style="width:100%;" />
			</p>

			<p>
				<label for="mc_restrict_heading"><?php esc_html_e( 'Custom Paywall Heading (optional):', 'membercraft' ); ?></label><br />
				<input type="text" id="mc_restrict_heading" name="mc_restrict_heading" value="<?php echo esc_attr( $heading ); ?>" style="width:100%;" />
			</p>

			<p>
				<label for="mc_restrict_message"><?php esc_html_e( 'Custom Paywall Message (optional):', 'membercraft' ); ?></label><br />
				<textarea id="mc_restrict_message" name="mc_restrict_message" rows="3" style="width:100%;"><?php echo esc_textarea( $message ); ?></textarea>
			</p>
		</div>
		<?php
	}

	/**
	 * Persist meta box settings.
	 */
	public function save_meta_box( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['membercraft_restriction_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['membercraft_restriction_nonce'] ) ), 'membercraft_save_restriction' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$enabled = ! empty( $_POST['mc_restrict_enabled'] ) ? 1 : 0;
		update_post_meta( $post_id, '_mc_restrict_enabled', $enabled );

		$mode = sanitize_key( (string) wp_unslash( $_POST['mc_restrict_mode'] ?? 'plans' ) );
		if ( ! in_array( $mode, array( 'plans', 'any_member', 'logged_in' ), true ) ) {
			$mode = 'plans';
		}
		update_post_meta( $post_id, '_mc_restrict_mode', $mode );

		$raw_plans = isset( $_POST['mc_restrict_plans'] ) && is_array( $_POST['mc_restrict_plans'] )
			? array_map( 'absint', wp_unslash( $_POST['mc_restrict_plans'] ) )
			: array();
		update_post_meta( $post_id, '_mc_restrict_plans', array_values( array_filter( $raw_plans ) ) );

		$action = sanitize_key( (string) wp_unslash( $_POST['mc_restrict_action'] ?? 'paywall' ) );
		if ( ! in_array( $action, array( 'paywall', 'redirect_login', 'teaser', 'redirect' ), true ) ) {
			$action = 'paywall';
		}
		update_post_meta( $post_id, '_mc_restrict_action', $action );

		$redirect = esc_url_raw( (string) wp_unslash( $_POST['mc_restrict_redirect'] ?? '' ) );
		update_post_meta( $post_id, '_mc_restrict_redirect', $redirect );

		$heading = sanitize_text_field( (string) wp_unslash( $_POST['mc_restrict_heading'] ?? '' ) );
		update_post_meta( $post_id, '_mc_restrict_heading', $heading );

		$message = wp_kses_post( (string) wp_unslash( $_POST['mc_restrict_message'] ?? '' ) );
		update_post_meta( $post_id, '_mc_restrict_message', $message );
	}
}
