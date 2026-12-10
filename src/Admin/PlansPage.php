<?php
/**
 * Admin CRUD Page for Membership Plans (Free, One-Time, Recurring).
 *
 * @package KMBKMemberEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Admin;

use KMBKMemberEngine\Access\PageProtectionManager;
use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlansPage {

	private PlanRepository $plans;

	public function __construct( PlanRepository $plans ) {
		$this->plans = $plans;
	}

	/**
	 * Handle create/update/delete POST actions.
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Delete action via GET with nonce.
		if (
			isset( $_GET['page'], $_GET['action'], $_GET['plan_id'], $_GET['_wpnonce'] )
			&& 'kmbk-member-engine-plans' === $_GET['page']
			&& 'delete' === $_GET['action']
		) {
			$plan_id = absint( $_GET['plan_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'kmbkmb_delete_plan_' . $plan_id ) ) {
				$this->plans->delete( $plan_id );
				wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-plans', 'kmbkmb_msg' => 'deleted' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Remove protected page from plan via GET.
		if (
			isset( $_GET['page'], $_GET['action'], $_GET['plan_id'], $_GET['post_id'], $_GET['_wpnonce'] )
			&& 'kmbk-member-engine-plans' === $_GET['page']
			&& 'remove_page' === $_GET['action']
		) {
			$plan_id = absint( $_GET['plan_id'] );
			$post_id = absint( $_GET['post_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'kmbkmb_remove_page_' . $plan_id . '_' . $post_id ) ) {
				PageProtectionManager::remove_post_from_plan( $post_id, $plan_id );
				wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-plans', 'action' => 'edit', 'plan_id' => $plan_id, 'kmbkmb_msg' => 'page_removed' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Add an existing page to a plan via POST.
		if ( ! empty( $_POST['kmbkmb_add_page_nonce'] ) ) {
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_add_page_nonce'] ) ), 'kmbkmb_add_page_to_plan' ) ) {
				$plan_id = absint( $_POST['plan_id'] ?? 0 );
				$post_id = absint( $_POST['post_id'] ?? 0 );
				$action  = sanitize_key( (string) wp_unslash( $_POST['restrict_action'] ?? 'redirect_login' ) );

				if ( $plan_id > 0 && $post_id > 0 ) {
					PageProtectionManager::add_post_to_plan( $post_id, $plan_id, $action );
				}

				wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-plans', 'action' => 'edit', 'plan_id' => $plan_id, 'kmbkmb_msg' => 'page_added' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Create & lock a brand-new page for this plan via POST.
		if ( ! empty( $_POST['kmbkmb_create_page_nonce'] ) ) {
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_create_page_nonce'] ) ), 'kmbkmb_create_page_for_plan' ) ) {
				$plan_id = absint( $_POST['plan_id'] ?? 0 );
				$title   = sanitize_text_field( (string) wp_unslash( $_POST['new_page_title'] ?? '' ) );
				$action  = sanitize_key( (string) wp_unslash( $_POST['restrict_action'] ?? 'redirect_login' ) );

				if ( $plan_id > 0 && '' !== $title ) {
					PageProtectionManager::create_protected_page_for_plan( $title, $plan_id, $action );
				}

				wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-plans', 'action' => 'edit', 'plan_id' => $plan_id, 'kmbkmb_msg' => 'page_created' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Save plan via POST.
		if ( empty( $_POST['kmbkmb_save_plan_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_save_plan_nonce'] ) ), 'kmbkmb_save_plan' ) ) {
			return;
		}

		$plan_id = absint( $_POST['plan_id'] ?? 0 );
		$data    = array(
			'name'                   => sanitize_text_field( (string) wp_unslash( $_POST['name'] ?? '' ) ),
			'slug'                   => sanitize_title( (string) wp_unslash( $_POST['slug'] ?? '' ) ),
			'description'            => wp_kses_post( (string) wp_unslash( $_POST['description'] ?? '' ) ),
			'features'               => (string) wp_unslash( $_POST['features'] ?? '' ), // Sanitized line-by-line in repo.
			'badge_text'             => sanitize_text_field( (string) wp_unslash( $_POST['badge_text'] ?? '' ) ),
			'is_featured'            => ! empty( $_POST['is_featured'] ) ? 1 : 0,
			'type'                   => sanitize_key( (string) wp_unslash( $_POST['type'] ?? 'free' ) ),
			'price'                  => (float) ( $_POST['price'] ?? 0 ),
			'setup_fee'              => (float) ( $_POST['setup_fee'] ?? 0 ),
			'currency'               => strtoupper( sanitize_text_field( (string) wp_unslash( $_POST['currency'] ?? kmbk_member_engine()->get_setting( 'currency', 'USD' ) ) ) ),
			'billing_interval'       => sanitize_key( (string) wp_unslash( $_POST['billing_interval'] ?? 'month' ) ),
			'billing_interval_count' => absint( $_POST['billing_interval_count'] ?? 1 ),
			'duration_days'          => absint( $_POST['duration_days'] ?? 0 ),
			'trial_days'             => absint( $_POST['trial_days'] ?? 0 ),
			'seat_limit'             => absint( $_POST['seat_limit'] ?? 0 ),
			'wp_role'                => sanitize_key( (string) wp_unslash( $_POST['wp_role'] ?? '' ) ),
			'redirect_url'           => esc_url_raw( (string) wp_unslash( $_POST['redirect_url'] ?? '' ) ),
			'status'                 => sanitize_key( (string) wp_unslash( $_POST['status'] ?? 'active' ) ),
			'sort_order'             => (int) ( $_POST['sort_order'] ?? 0 ),
			'gateway_meta'           => array(
				'stripe' => array(
					'price_id' => sanitize_text_field( (string) wp_unslash( $_POST['stripe_price_id'] ?? '' ) ),
				),
			),
		);

		$result = $plan_id > 0 ? $this->plans->update( $plan_id, $data ) : $this->plans->create( $data );
		$msg    = is_wp_error( $result ) ? 'error' : 'saved';

		wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-plans', 'kmbkmb_msg' => $msg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render plans list or add/edit form.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = sanitize_key( (string) wp_unslash( $_GET['action'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$plan_id = absint( $_GET['plan_id'] ?? 0 );

		if ( 'new' === $action || ( 'edit' === $action && $plan_id > 0 ) ) {
			$this->render_form( $plan_id > 0 ? $this->plans->find( $plan_id ) : null );
			return;
		}

		$plans = $this->plans->all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = sanitize_key( (string) wp_unslash( $_GET['kmbkmb_msg'] ?? '' ) );
		?>
		<div class="wrap kmbkmb-admin-wrap">
			<?php AdminMenu::render_brand_header( __( 'Membership Plans', 'kmbk-member-engine' ) ); ?>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-plans&action=new' ) ); ?>" class="button button-primary">
					+ <?php esc_html_e( 'Add New Plan', 'kmbk-member-engine' ); ?>
				</a>
			</p>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Membership plan saved.', 'kmbk-member-engine' ); ?></p></div>
			<?php elseif ( 'deleted' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Membership plan deleted.', 'kmbk-member-engine' ); ?></p></div>
			<?php elseif ( 'error' === $msg ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not save plan. Ensure Plan Name is filled in.', 'kmbk-member-engine' ); ?></p></div>
			<?php endif; ?>

			<?php if ( empty( $plans ) ) : ?>
				<div class="kmbkmb-admin-panel">
					<p><?php esc_html_e( 'No membership plans created yet. Create a free or paid plan to get started!', 'kmbk-member-engine' ); ?></p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-plans&action=new' ) ); ?>" class="button button-primary">
						<?php esc_html_e( 'Create First Plan', 'kmbk-member-engine' ); ?>
					</a>
				</div>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Plan Name', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Slug / Shortcode', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Type', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Price', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Protected Pages', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Status', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'kmbk-member-engine' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $plans as $plan ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $plan->name ); ?></strong>
									<?php if ( ! empty( $plan->is_featured ) ) : ?>
										<span class="kmbkmb-badge"><?php esc_html_e( 'Featured', 'kmbk-member-engine' ); ?></span>
									<?php endif; ?>
								</td>
								<td><code>[kmbk_member_engine_checkout plan="<?php echo esc_attr( $plan->slug ); ?>"]</code></td>
								<td><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $plan->type ) ) ); ?></td>
								<td><?php echo esc_html( kmbk_member_engine()->format_plan_price( $plan ) ); ?></td>
								<td>
									<?php $protected_count = count( PageProtectionManager::get_posts_for_plan( $plan->id ) ); ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-plans&action=edit&plan_id=' . $plan->id . '#kmbkmb-plan-pages' ) ); ?>">
										<?php
										printf(
											/* translators: %d: number of protected pages */
											esc_html( _n( '%d page', '%d pages', $protected_count, 'kmbk-member-engine' ) ),
											$protected_count
										);
										?>
									</a>
								</td>
								<td><?php echo esc_html( ucfirst( (string) $plan->status ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-plans&action=edit&plan_id=' . $plan->id ) ); ?>">
										<?php esc_html_e( 'Edit', 'kmbk-member-engine' ); ?>
									</a>
									|
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=kmbk-member-engine-plans&action=delete&plan_id=' . $plan->id ), 'kmbkmb_delete_plan_' . $plan->id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this membership plan?', 'kmbk-member-engine' ) ); ?>');" style="color:#b91c1c;">
										<?php esc_html_e( 'Delete', 'kmbk-member-engine' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Add / Edit Plan form.
	 */
	private function render_form( ?object $plan ): void {
		$roles = wp_roles()->get_names();
		$type  = $plan ? (string) $plan->type : 'free';
		?>
		<div class="wrap kmbkmb-admin-wrap">
			<?php AdminMenu::render_brand_header( $plan ? __( 'Edit Membership Plan', 'kmbk-member-engine' ) : __( 'Add New Membership Plan', 'kmbk-member-engine' ) ); ?>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-plans' ) ); ?>">&larr; <?php esc_html_e( 'Back to Plans', 'kmbk-member-engine' ); ?></a></p>

			<form method="post" class="kmbkmb-admin-panel">
				<?php wp_nonce_field( 'kmbkmb_save_plan', 'kmbkmb_save_plan_nonce' ); ?>
				<input type="hidden" name="plan_id" value="<?php echo esc_attr( (string) ( $plan ? $plan->id : 0 ) ); ?>" />

				<table class="form-table">
					<tr>
						<th><label for="kmbkmb_plan_name"><?php esc_html_e( 'Plan Name', 'kmbk-member-engine' ); ?> *</label></th>
						<td><input type="text" id="kmbkmb_plan_name" name="name" class="regular-text" value="<?php echo esc_attr( $plan ? $plan->name : '' ); ?>" required /></td>
					</tr>
					<tr>
						<th><label for="kmbkmb_plan_slug"><?php esc_html_e( 'Slug', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<input type="text" id="kmbkmb_plan_slug" name="slug" class="regular-text" value="<?php echo esc_attr( $plan ? $plan->slug : '' ); ?>" placeholder="<?php esc_attr_e( 'auto-generated-from-name', 'kmbk-member-engine' ); ?>" />
							<p class="description"><?php esc_html_e( 'Used in shortcodes like [kmbk_member_engine_checkout plan="pro"] and URLs.', 'kmbk-member-engine' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="kmbkmb_plan_type"><?php esc_html_e( 'Plan Type', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<?php $supports_recurring = (bool) apply_filters( 'kmbk_member_engine_supports_recurring', false ); ?>
							<select id="kmbkmb_plan_type" name="type" class="kmbkmb-plan-type-toggle">
								<option value="free" <?php selected( $type, 'free' ); ?>><?php esc_html_e( 'Free Membership', 'kmbk-member-engine' ); ?></option>
								<option value="one_time" <?php selected( $type, 'one_time' ); ?>><?php esc_html_e( 'Paid — One-Time Payment', 'kmbk-member-engine' ); ?></option>
								<?php if ( $supports_recurring ) : ?>
									<option value="recurring" <?php selected( $type, 'recurring' ); ?>><?php esc_html_e( 'Paid — Recurring Subscription', 'kmbk-member-engine' ); ?></option>
								<?php endif; ?>
							</select>
							<?php if ( ! $supports_recurring ) : ?>
								<p class="description"><?php esc_html_e( 'Need recurring subscriptions, free trials, PayPal, or Square? Install KMBK Member Engine Pro.', 'kmbk-member-engine' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr class="kmbkmb-paid-only">
						<th><label for="kmbkmb_plan_price"><?php esc_html_e( 'Price & Currency', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<input type="number" id="kmbkmb_plan_price" name="price" step="0.01" min="0" value="<?php echo esc_attr( $plan ? number_format( (float) $plan->price, 2, '.', '' ) : '19.00' ); ?>" style="width:120px;" />
							<input type="text" name="currency" value="<?php echo esc_attr( $plan ? $plan->currency : (string) kmbk_member_engine()->get_setting( 'currency', 'USD' ) ); ?>" style="width:80px;text-transform:uppercase;" maxlength="3" />
						</td>
					</tr>
					<tr class="kmbkmb-paid-only">
						<th><label for="kmbkmb_setup_fee"><?php esc_html_e( 'One-Time Setup / Initiation Fee', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<input type="number" id="kmbkmb_setup_fee" name="setup_fee" step="0.01" min="0" value="<?php echo esc_attr( $plan ? number_format( (float) ( $plan->setup_fee ?? 0 ), 2, '.', '' ) : '0.00' ); ?>" style="width:120px;" />
							<span class="description"><?php esc_html_e( 'Optional one-time fee charged on signup (0.00 = none).', 'kmbk-member-engine' ); ?></span>
						</td>
					</tr>
					<tr>
						<th><label for="kmbkmb_duration_days"><?php esc_html_e( 'One-Time Pass Duration (Days)', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<input type="number" id="kmbkmb_duration_days" name="duration_days" min="0" value="<?php echo esc_attr( (string) ( $plan ? ( $plan->duration_days ?? 0 ) : 0 ) ); ?>" style="width:90px;" />
							<span class="description"><?php esc_html_e( 'For One-Time plans: 0 = lifetime access; e.g. 365 = 1-year expiring pass.', 'kmbk-member-engine' ); ?></span>
						</td>
					</tr>
					<?php if ( kmbk_member_engine()->is_pro() ) : ?>
						<tr>
							<th><label for="kmbkmb_seat_limit"><?php esc_html_e( 'Team / Group Seat Limit (Pro)', 'kmbk-member-engine' ); ?></label></th>
							<td>
								<input type="number" id="kmbkmb_seat_limit" name="seat_limit" min="0" value="<?php echo esc_attr( (string) ( $plan ? ( $plan->seat_limit ?? 0 ) : 0 ) ); ?>" style="width:90px;" />
								<span class="description"><?php esc_html_e( '0 = individual plan; e.g. 5 = owner can invite up to 5 team members via invite link.', 'kmbk-member-engine' ); ?></span>
							</td>
						</tr>
					<?php endif; ?>
					<tr class="kmbkmb-recurring-only">
						<th><label for="kmbkmb_plan_interval"><?php esc_html_e( 'Billing Cycle', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<?php esc_html_e( 'Every', 'kmbk-member-engine' ); ?>
							<input type="number" name="billing_interval_count" min="1" value="<?php echo esc_attr( (string) ( $plan ? $plan->billing_interval_count : 1 ) ); ?>" style="width:70px;" />
							<select id="kmbkmb_plan_interval" name="billing_interval">
								<option value="day" <?php selected( $plan ? $plan->billing_interval : 'month', 'day' ); ?>><?php esc_html_e( 'Day(s)', 'kmbk-member-engine' ); ?></option>
								<option value="week" <?php selected( $plan ? $plan->billing_interval : 'month', 'week' ); ?>><?php esc_html_e( 'Week(s)', 'kmbk-member-engine' ); ?></option>
								<option value="month" <?php selected( $plan ? $plan->billing_interval : 'month', 'month' ); ?>><?php esc_html_e( 'Month(s)', 'kmbk-member-engine' ); ?></option>
								<option value="year" <?php selected( $plan ? $plan->billing_interval : 'month', 'year' ); ?>><?php esc_html_e( 'Year(s)', 'kmbk-member-engine' ); ?></option>
							</select>
						</td>
					</tr>
					<tr class="kmbkmb-recurring-only">
						<th><label for="kmbkmb_trial_days"><?php esc_html_e( 'Free Trial Days', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<input type="number" id="kmbkmb_trial_days" name="trial_days" min="0" value="<?php echo esc_attr( (string) ( $plan ? $plan->trial_days : 0 ) ); ?>" style="width:90px;" />
							<p class="description"><?php esc_html_e( 'Optional trial period (0 = charge immediately). Supported on Stripe & PayPal subscriptions.', 'kmbk-member-engine' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="kmbkmb_plan_desc"><?php esc_html_e( 'Description', 'kmbk-member-engine' ); ?></label></th>
						<td><textarea id="kmbkmb_plan_desc" name="description" rows="3" class="large-text"><?php echo esc_textarea( $plan ? (string) $plan->description : '' ); ?></textarea></td>
					</tr>
					<tr>
						<th><label for="kmbkmb_plan_features"><?php esc_html_e( 'Feature Bullet Points', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<textarea id="kmbkmb_plan_features" name="features" rows="5" class="large-text" placeholder="<?php esc_attr_e( "Access to all member articles\nDownloadable templates\nPrivate community access", 'kmbk-member-engine' ); ?>"><?php echo esc_textarea( $plan ? implode( "\n", $plan->features ) : '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Enter one feature per line to display on the pricing table.', 'kmbk-member-engine' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="kmbkmb_badge_text"><?php esc_html_e( 'Badge & Highlight', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<input type="text" id="kmbkmb_badge_text" name="badge_text" class="regular-text" value="<?php echo esc_attr( $plan ? (string) $plan->badge_text : '' ); ?>" placeholder="<?php esc_attr_e( 'Most Popular', 'kmbk-member-engine' ); ?>" /><br />
							<label style="margin-top:6px;display:inline-block;">
								<input type="checkbox" name="is_featured" value="1" <?php checked( $plan && $plan->is_featured ); ?> />
								<?php esc_html_e( 'Highlight this card on pricing tables', 'kmbk-member-engine' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="kmbkmb_wp_role"><?php esc_html_e( 'Assign WordPress Role (Optional)', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<select id="kmbkmb_wp_role" name="wp_role">
								<option value=""><?php esc_html_e( '— Keep default role —', 'kmbk-member-engine' ); ?></option>
								<?php foreach ( $roles as $role_key => $role_label ) : ?>
									<?php if ( 'administrator' === $role_key ) { continue; } ?>
									<option value="<?php echo esc_attr( $role_key ); ?>" <?php selected( $plan ? $plan->wp_role : '', $role_key ); ?>>
										<?php echo esc_html( $role_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="kmbkmb_redirect_url"><?php esc_html_e( 'After-Join Redirect URL (Optional)', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<input type="url" id="kmbkmb_redirect_url" name="redirect_url" class="regular-text" value="<?php echo esc_attr( $plan ? (string) $plan->redirect_url : '' ); ?>" placeholder="https://..." />
							<p class="description"><?php esc_html_e( 'Defaults to the Member Account page if left blank.', 'kmbk-member-engine' ); ?></p>
						</td>
					</tr>
					<tr class="kmbkmb-paid-only">
						<th><label for="kmbkmb_stripe_price_id"><?php esc_html_e( 'Stripe Price ID Override (Optional)', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<input type="text" id="kmbkmb_stripe_price_id" name="stripe_price_id" class="regular-text" value="<?php echo esc_attr( $plan ? (string) ( $plan->gateway_meta['stripe']['price_id'] ?? '' ) : '' ); ?>" placeholder="price_..." />
							<p class="description"><?php esc_html_e( 'Leave empty to let KMBK Member Engine create dynamic pricing automatically at checkout.', 'kmbk-member-engine' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="kmbkmb_sort_order"><?php esc_html_e( 'Display Order & Status', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<input type="number" id="kmbkmb_sort_order" name="sort_order" value="<?php echo esc_attr( (string) ( $plan ? $plan->sort_order : 0 ) ); ?>" style="width:80px;" />
							<select name="status">
								<option value="active" <?php selected( $plan ? $plan->status : 'active', 'active' ); ?>><?php esc_html_e( 'Active', 'kmbk-member-engine' ); ?></option>
								<option value="inactive" <?php selected( $plan ? $plan->status : 'active', 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'kmbk-member-engine' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<?php submit_button( $plan ? __( 'Update Plan', 'kmbk-member-engine' ) : __( 'Create Plan', 'kmbk-member-engine' ) ); ?>
			</form>

			<?php if ( $plan ) : ?>
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$page_msg        = sanitize_key( (string) wp_unslash( $_GET['kmbkmb_msg'] ?? '' ) );
				$protected_posts = PageProtectionManager::get_posts_for_plan( $plan->id );
				$protected_ids   = array_map( static fn( \WP_Post $p ): int => $p->ID, $protected_posts );
				$all_pages       = get_pages( array( 'post_status' => array( 'publish', 'draft', 'private' ) ) );
				?>
				<div id="kmbkmb-plan-pages" class="kmbkmb-admin-panel" style="margin-top:24px;">
					<h2><?php esc_html_e( 'Protected Pages in This Membership', 'kmbk-member-engine' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Add existing WordPress pages (or create new ones) to this plan so visitors must log in and hold this membership to view them.', 'kmbk-member-engine' ); ?></p>

					<?php if ( 'page_added' === $page_msg ) : ?>
						<div class="notice notice-success inline"><p><?php esc_html_e( 'Page added to this membership plan.', 'kmbk-member-engine' ); ?></p></div>
					<?php elseif ( 'page_created' === $page_msg ) : ?>
						<div class="notice notice-success inline"><p><?php esc_html_e( 'New protected page created and locked to this membership!', 'kmbk-member-engine' ); ?></p></div>
					<?php elseif ( 'page_removed' === $page_msg ) : ?>
						<div class="notice notice-success inline"><p><?php esc_html_e( 'Page removed from this membership plan.', 'kmbk-member-engine' ); ?></p></div>
					<?php endif; ?>

					<div class="kmbkmb-admin-grid-2" style="margin:16px 0;">
						<form method="post" class="kmbkmb-inline-form" style="padding:14px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;">
							<?php wp_nonce_field( 'kmbkmb_add_page_to_plan', 'kmbkmb_add_page_nonce' ); ?>
							<input type="hidden" name="plan_id" value="<?php echo esc_attr( (string) $plan->id ); ?>" />
							<strong style="width:100%;display:block;"><?php esc_html_e( 'Add Existing Page', 'kmbk-member-engine' ); ?></strong>
							<select name="post_id" required style="min-width:200px;">
								<option value=""><?php esc_html_e( '— Choose a Page —', 'kmbk-member-engine' ); ?></option>
								<?php foreach ( $all_pages as $wp_page ) : ?>
									<?php if ( in_array( $wp_page->ID, $protected_ids, true ) ) { continue; } ?>
									<option value="<?php echo esc_attr( (string) $wp_page->ID ); ?>">
										<?php echo esc_html( $wp_page->post_title ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<select name="restrict_action">
								<option value="redirect_login"><?php esc_html_e( 'Must Log In (Redirect to Login)', 'kmbk-member-engine' ); ?></option>
								<option value="paywall"><?php esc_html_e( 'Show Join / Paywall Box', 'kmbk-member-engine' ); ?></option>
								<option value="teaser"><?php esc_html_e( 'Show Teaser + Paywall', 'kmbk-member-engine' ); ?></option>
							</select>
							<button type="submit" class="button button-primary">+ <?php esc_html_e( 'Add Page to Membership', 'kmbk-member-engine' ); ?></button>
						</form>

						<form method="post" class="kmbkmb-inline-form" style="padding:14px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;">
							<?php wp_nonce_field( 'kmbkmb_create_page_for_plan', 'kmbkmb_create_page_nonce' ); ?>
							<input type="hidden" name="plan_id" value="<?php echo esc_attr( (string) $plan->id ); ?>" />
							<strong style="width:100%;display:block;"><?php esc_html_e( 'Or Create a New Members-Only Page', 'kmbk-member-engine' ); ?></strong>
							<input type="text" name="new_page_title" placeholder="<?php esc_attr_e( 'e.g. Members Lounge', 'kmbk-member-engine' ); ?>" required style="min-width:200px;" />
							<select name="restrict_action">
								<option value="redirect_login"><?php esc_html_e( 'Must Log In (Redirect to Login)', 'kmbk-member-engine' ); ?></option>
								<option value="paywall"><?php esc_html_e( 'Show Join / Paywall Box', 'kmbk-member-engine' ); ?></option>
							</select>
							<button type="submit" class="button button-secondary">+ <?php esc_html_e( 'Create & Lock Page', 'kmbk-member-engine' ); ?></button>
						</form>
					</div>

					<?php if ( empty( $protected_posts ) ) : ?>
						<p class="description"><?php esc_html_e( 'No pages are attached to this membership plan yet.', 'kmbk-member-engine' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Page / Post', 'kmbk-member-engine' ); ?></th>
									<th><?php esc_html_e( 'Type', 'kmbk-member-engine' ); ?></th>
									<th><?php esc_html_e( 'When Not Logged In / Unauthorized', 'kmbk-member-engine' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'kmbk-member-engine' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $protected_posts as $p ) : ?>
									<?php $p_action = (string) ( get_post_meta( $p->ID, '_kmbkmb_restrict_action', true ) ?: 'paywall' ); ?>
									<tr>
										<td><strong><?php echo esc_html( $p->post_title ); ?></strong></td>
										<td><?php echo esc_html( ucfirst( $p->post_type ) ); ?></td>
										<td><?php echo esc_html( ucfirst( str_replace( '_', ' ', $p_action ) ) ); ?></td>
										<td>
											<a href="<?php echo esc_url( (string) get_edit_post_link( $p->ID ) ); ?>"><?php esc_html_e( 'Edit Page', 'kmbk-member-engine' ); ?></a> |
											<a href="<?php echo esc_url( (string) get_permalink( $p->ID ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'kmbk-member-engine' ); ?></a> |
											<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=kmbk-member-engine-plans&action=remove_page&plan_id=' . $plan->id . '&post_id=' . $p->ID ), 'kmbkmb_remove_page_' . $plan->id . '_' . $p->ID ) ); ?>" style="color:#b91c1c;">
												<?php esc_html_e( 'Remove', 'kmbk-member-engine' ); ?>
											</a>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
