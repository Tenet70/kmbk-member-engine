<?php
/**
 * Per-Page / Per-Post Membership Restriction Meta Box.
 *
 * Allows site owners to restrict any Page, Post, or public Custom Post Type
 * and customize its join/paywall behavior right from the editor.
 *
 * @package KMBKMemberEngine\Access
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Access;

use KMBKMemberEngine\Database\PlanRepository;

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
				'kmbk_member_engine_restriction',
				__( 'KMBK Member Engine — Content Access & Join Gate', 'kmbk-member-engine' ),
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
		wp_nonce_field( 'kmbk_member_engine_save_restriction', 'kmbk_member_engine_restriction_nonce' );

		$enabled      = (bool) get_post_meta( $post->ID, '_kmbkmb_restrict_enabled', true );
		$mode         = (string) ( get_post_meta( $post->ID, '_kmbkmb_restrict_mode', true ) ?: 'plans' );
		$selected_ids = get_post_meta( $post->ID, '_kmbkmb_restrict_plans', true );
		$selected_ids = is_array( $selected_ids ) ? array_map( 'absint', $selected_ids ) : array();
		$action       = (string) ( get_post_meta( $post->ID, '_kmbkmb_restrict_action', true ) ?: 'paywall' );
		$redirect     = (string) get_post_meta( $post->ID, '_kmbkmb_restrict_redirect', true );
		$heading      = (string) get_post_meta( $post->ID, '_kmbkmb_restrict_heading', true );
		$message      = (string) get_post_meta( $post->ID, '_kmbkmb_restrict_message', true );
		$drip_days    = absint( get_post_meta( $post->ID, '_kmbkmb_drip_days', true ) );

		$all_plans = $this->plans->all( array( 'status' => 'active' ) );
		?>
		<div class="kmbkmb-metabox">
			<p>
				<label>
					<input type="checkbox" name="kmbkmb_restrict_enabled" value="1" <?php checked( $enabled ); ?> />
					<strong><?php esc_html_e( 'Restrict this content to members', 'kmbk-member-engine' ); ?></strong>
				</label>
			</p>

			<p>
				<label for="kmbkmb_restrict_mode"><strong><?php esc_html_e( 'Who can view?', 'kmbk-member-engine' ); ?></strong></label><br />
				<select id="kmbkmb_restrict_mode" name="kmbkmb_restrict_mode" style="width:100%;">
					<option value="plans" <?php selected( $mode, 'plans' ); ?>><?php esc_html_e( 'Specific Membership Plans', 'kmbk-member-engine' ); ?></option>
					<option value="any_member" <?php selected( $mode, 'any_member' ); ?>><?php esc_html_e( 'Any Active Member', 'kmbk-member-engine' ); ?></option>
					<option value="logged_in" <?php selected( $mode, 'logged_in' ); ?>><?php esc_html_e( 'Any Logged-In User', 'kmbk-member-engine' ); ?></option>
				</select>
			</p>

			<div class="kmbkmb-metabox-plans" style="margin-bottom:12px;">
				<strong><?php esc_html_e( 'Allowed Plans:', 'kmbk-member-engine' ); ?></strong>
				<?php if ( empty( $all_plans ) ) : ?>
					<p class="description"><?php esc_html_e( 'No active plans yet. Create one under KMBK Member Engine → Plans.', 'kmbk-member-engine' ); ?></p>
				<?php else : ?>
					<div style="margin-top:6px;">
						<?php foreach ( $all_plans as $plan ) : ?>
							<label style="display:block;margin-bottom:4px;">
								<input type="checkbox" name="kmbkmb_restrict_plans[]" value="<?php echo esc_attr( (string) $plan->id ); ?>" <?php checked( in_array( $plan->id, $selected_ids, true ) ); ?> />
								<?php echo esc_html( $plan->name . ' (' . kmbk_member_engine()->format_plan_price( $plan ) . ')' ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<p>
				<label for="kmbkmb_restrict_action"><strong><?php esc_html_e( 'When unauthorized:', 'kmbk-member-engine' ); ?></strong></label><br />
				<select id="kmbkmb_restrict_action" name="kmbkmb_restrict_action" style="width:100%;">
					<option value="paywall" <?php selected( $action, 'paywall' ); ?>><?php esc_html_e( 'Show Join / Paywall Box', 'kmbk-member-engine' ); ?></option>
					<option value="redirect_login" <?php selected( $action, 'redirect_login' ); ?>><?php esc_html_e( 'Require Login (Redirect to Login Page)', 'kmbk-member-engine' ); ?></option>
					<option value="teaser" <?php selected( $action, 'teaser' ); ?>><?php esc_html_e( 'Show Teaser + Join Box', 'kmbk-member-engine' ); ?></option>
					<option value="redirect" <?php selected( $action, 'redirect' ); ?>><?php esc_html_e( 'Redirect to Pricing/Custom URL', 'kmbk-member-engine' ); ?></option>
				</select>
			</p>

			<p>
				<label for="kmbkmb_restrict_redirect"><?php esc_html_e( 'Custom Redirect URL (optional):', 'kmbk-member-engine' ); ?></label><br />
				<input type="url" id="kmbkmb_restrict_redirect" name="kmbkmb_restrict_redirect" value="<?php echo esc_attr( $redirect ); ?>" placeholder="https://..." style="width:100%;" />
			</p>

			<p>
				<label for="kmbkmb_restrict_heading"><?php esc_html_e( 'Custom Paywall Heading (optional):', 'kmbk-member-engine' ); ?></label><br />
				<input type="text" id="kmbkmb_restrict_heading" name="kmbkmb_restrict_heading" value="<?php echo esc_attr( $heading ); ?>" style="width:100%;" />
			</p>

			<p>
				<label for="kmbkmb_restrict_message"><?php esc_html_e( 'Custom Paywall Message (optional):', 'kmbk-member-engine' ); ?></label><br />
				<textarea id="kmbkmb_restrict_message" name="kmbkmb_restrict_message" rows="3" style="width:100%;"><?php echo esc_textarea( $message ); ?></textarea>
			</p>

			<?php if ( kmbk_member_engine()->is_pro() ) : ?>
				<p>
					<label for="kmbkmb_drip_days"><strong><?php esc_html_e( 'Content Drip Delay (Days, Pro):', 'kmbk-member-engine' ); ?></strong></label><br />
					<input type="number" id="kmbkmb_drip_days" name="kmbkmb_drip_days" min="0" value="<?php echo esc_attr( (string) $drip_days ); ?>" style="width:100%;" />
					<span class="description"><?php esc_html_e( '0 = unlock immediately upon joining; e.g. 7 = unlock 7 days after member joins.', 'kmbk-member-engine' ); ?></span>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Persist meta box settings.
	 */
	public function save_meta_box( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['kmbk_member_engine_restriction_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbk_member_engine_restriction_nonce'] ) ), 'kmbk_member_engine_save_restriction' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$enabled = ! empty( $_POST['kmbkmb_restrict_enabled'] ) ? 1 : 0;
		update_post_meta( $post_id, '_kmbkmb_restrict_enabled', $enabled );

		$mode = sanitize_key( (string) wp_unslash( $_POST['kmbkmb_restrict_mode'] ?? 'plans' ) );
		if ( ! in_array( $mode, array( 'plans', 'any_member', 'logged_in' ), true ) ) {
			$mode = 'plans';
		}
		update_post_meta( $post_id, '_kmbkmb_restrict_mode', $mode );

		$raw_plans = isset( $_POST['kmbkmb_restrict_plans'] ) && is_array( $_POST['kmbkmb_restrict_plans'] )
			? array_map( 'absint', wp_unslash( $_POST['kmbkmb_restrict_plans'] ) )
			: array();
		update_post_meta( $post_id, '_kmbkmb_restrict_plans', array_values( array_filter( $raw_plans ) ) );

		$action = sanitize_key( (string) wp_unslash( $_POST['kmbkmb_restrict_action'] ?? 'paywall' ) );
		if ( ! in_array( $action, array( 'paywall', 'redirect_login', 'teaser', 'redirect' ), true ) ) {
			$action = 'paywall';
		}
		update_post_meta( $post_id, '_kmbkmb_restrict_action', $action );

		$redirect = esc_url_raw( (string) wp_unslash( $_POST['kmbkmb_restrict_redirect'] ?? '' ) );
		update_post_meta( $post_id, '_kmbkmb_restrict_redirect', $redirect );

		$heading = sanitize_text_field( (string) wp_unslash( $_POST['kmbkmb_restrict_heading'] ?? '' ) );
		update_post_meta( $post_id, '_kmbkmb_restrict_heading', $heading );

		$message = wp_kses_post( (string) wp_unslash( $_POST['kmbkmb_restrict_message'] ?? '' ) );
		update_post_meta( $post_id, '_kmbkmb_restrict_message', $message );

		if ( isset( $_POST['kmbkmb_drip_days'] ) ) {
			update_post_meta( $post_id, '_kmbkmb_drip_days', absint( $_POST['kmbkmb_drip_days'] ) );
		}
	}
}
