<?php
/**
 * Admin CRUD Page for Membership Plans (Free, One-Time, Recurring).
 *
 * @package MemberCraft\Admin
 */

declare(strict_types=1);

namespace MemberCraft\Admin;

use MemberCraft\Access\PageProtectionManager;
use MemberCraft\Database\PlanRepository;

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
			&& 'membercraft-plans' === $_GET['page']
			&& 'delete' === $_GET['action']
		) {
			$plan_id = absint( $_GET['plan_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mc_delete_plan_' . $plan_id ) ) {
				$this->plans->delete( $plan_id );
				wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-plans', 'mc_msg' => 'deleted' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Remove protected page from plan via GET.
		if (
			isset( $_GET['page'], $_GET['action'], $_GET['plan_id'], $_GET['post_id'], $_GET['_wpnonce'] )
			&& 'membercraft-plans' === $_GET['page']
			&& 'remove_page' === $_GET['action']
		) {
			$plan_id = absint( $_GET['plan_id'] );
			$post_id = absint( $_GET['post_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mc_remove_page_' . $plan_id . '_' . $post_id ) ) {
				PageProtectionManager::remove_post_from_plan( $post_id, $plan_id );
				wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-plans', 'action' => 'edit', 'plan_id' => $plan_id, 'mc_msg' => 'page_removed' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Add an existing page to a plan via POST.
		if ( ! empty( $_POST['mc_add_page_nonce'] ) ) {
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mc_add_page_nonce'] ) ), 'mc_add_page_to_plan' ) ) {
				$plan_id = absint( $_POST['plan_id'] ?? 0 );
				$post_id = absint( $_POST['post_id'] ?? 0 );
				$action  = sanitize_key( (string) wp_unslash( $_POST['restrict_action'] ?? 'redirect_login' ) );

				if ( $plan_id > 0 && $post_id > 0 ) {
					PageProtectionManager::add_post_to_plan( $post_id, $plan_id, $action );
				}

				wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-plans', 'action' => 'edit', 'plan_id' => $plan_id, 'mc_msg' => 'page_added' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Create & lock a brand-new page for this plan via POST.
		if ( ! empty( $_POST['mc_create_page_nonce'] ) ) {
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mc_create_page_nonce'] ) ), 'mc_create_page_for_plan' ) ) {
				$plan_id = absint( $_POST['plan_id'] ?? 0 );
				$title   = sanitize_text_field( (string) wp_unslash( $_POST['new_page_title'] ?? '' ) );
				$action  = sanitize_key( (string) wp_unslash( $_POST['restrict_action'] ?? 'redirect_login' ) );

				if ( $plan_id > 0 && '' !== $title ) {
					PageProtectionManager::create_protected_page_for_plan( $title, $plan_id, $action );
				}

				wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-plans', 'action' => 'edit', 'plan_id' => $plan_id, 'mc_msg' => 'page_created' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Save plan via POST.
		if ( empty( $_POST['mc_save_plan_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mc_save_plan_nonce'] ) ), 'mc_save_plan' ) ) {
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
			'currency'               => strtoupper( sanitize_text_field( (string) wp_unslash( $_POST['currency'] ?? membercraft()->get_setting( 'currency', 'USD' ) ) ) ),
			'billing_interval'       => sanitize_key( (string) wp_unslash( $_POST['billing_interval'] ?? 'month' ) ),
			'billing_interval_count' => absint( $_POST['billing_interval_count'] ?? 1 ),
			'trial_days'             => absint( $_POST['trial_days'] ?? 0 ),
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

		wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-plans', 'mc_msg' => $msg ), admin_url( 'admin.php' ) ) );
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
		$msg = sanitize_key( (string) wp_unslash( $_GET['mc_msg'] ?? '' ) );
		?>
		<div class="wrap mc-admin-wrap">
			<?php AdminMenu::render_brand_header( __( 'Membership Plans', 'membercraft' ) ); ?>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-plans&action=new' ) ); ?>" class="button button-primary">
					+ <?php esc_html_e( 'Add New Plan', 'membercraft' ); ?>
				</a>
			</p>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Membership plan saved.', 'membercraft' ); ?></p></div>
			<?php elseif ( 'deleted' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Membership plan deleted.', 'membercraft' ); ?></p></div>
			<?php elseif ( 'error' === $msg ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not save plan. Ensure Plan Name is filled in.', 'membercraft' ); ?></p></div>
			<?php endif; ?>

			<?php if ( empty( $plans ) ) : ?>
				<div class="mc-admin-panel">
					<p><?php esc_html_e( 'No membership plans created yet. Create a free or paid plan to get started!', 'membercraft' ); ?></p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-plans&action=new' ) ); ?>" class="button button-primary">
						<?php esc_html_e( 'Create First Plan', 'membercraft' ); ?>
					</a>
				</div>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Plan Name', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Slug / Shortcode', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Type', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Price', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Protected Pages', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Status', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'membercraft' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $plans as $plan ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $plan->name ); ?></strong>
									<?php if ( ! empty( $plan->is_featured ) ) : ?>
										<span class="mc-badge"><?php esc_html_e( 'Featured', 'membercraft' ); ?></span>
									<?php endif; ?>
								</td>
								<td><code>[membercraft_checkout plan="<?php echo esc_attr( $plan->slug ); ?>"]</code></td>
								<td><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $plan->type ) ) ); ?></td>
								<td><?php echo esc_html( membercraft()->format_plan_price( $plan ) ); ?></td>
								<td>
									<?php $protected_count = count( PageProtectionManager::get_posts_for_plan( $plan->id ) ); ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-plans&action=edit&plan_id=' . $plan->id . '#mc-plan-pages' ) ); ?>">
										<?php
										printf(
											/* translators: %d: number of protected pages */
											esc_html( _n( '%d page', '%d pages', $protected_count, 'membercraft' ) ),
											$protected_count
										);
										?>
									</a>
								</td>
								<td><?php echo esc_html( ucfirst( (string) $plan->status ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-plans&action=edit&plan_id=' . $plan->id ) ); ?>">
										<?php esc_html_e( 'Edit', 'membercraft' ); ?>
									</a>
									|
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=membercraft-plans&action=delete&plan_id=' . $plan->id ), 'mc_delete_plan_' . $plan->id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this membership plan?', 'membercraft' ) ); ?>');" style="color:#b91c1c;">
										<?php esc_html_e( 'Delete', 'membercraft' ); ?>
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
		<div class="wrap mc-admin-wrap">
			<?php AdminMenu::render_brand_header( $plan ? __( 'Edit Membership Plan', 'membercraft' ) : __( 'Add New Membership Plan', 'membercraft' ) ); ?>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-plans' ) ); ?>">&larr; <?php esc_html_e( 'Back to Plans', 'membercraft' ); ?></a></p>

			<form method="post" class="mc-admin-panel">
				<?php wp_nonce_field( 'mc_save_plan', 'mc_save_plan_nonce' ); ?>
				<input type="hidden" name="plan_id" value="<?php echo esc_attr( (string) ( $plan ? $plan->id : 0 ) ); ?>" />

				<table class="form-table">
					<tr>
						<th><label for="mc_plan_name"><?php esc_html_e( 'Plan Name', 'membercraft' ); ?> *</label></th>
						<td><input type="text" id="mc_plan_name" name="name" class="regular-text" value="<?php echo esc_attr( $plan ? $plan->name : '' ); ?>" required /></td>
					</tr>
					<tr>
						<th><label for="mc_plan_slug"><?php esc_html_e( 'Slug', 'membercraft' ); ?></label></th>
						<td>
							<input type="text" id="mc_plan_slug" name="slug" class="regular-text" value="<?php echo esc_attr( $plan ? $plan->slug : '' ); ?>" placeholder="<?php esc_attr_e( 'auto-generated-from-name', 'membercraft' ); ?>" />
							<p class="description"><?php esc_html_e( 'Used in shortcodes like [membercraft_checkout plan="pro"] and URLs.', 'membercraft' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="mc_plan_type"><?php esc_html_e( 'Plan Type', 'membercraft' ); ?></label></th>
						<td>
							<?php $supports_recurring = (bool) apply_filters( 'membercraft_supports_recurring', false ); ?>
							<select id="mc_plan_type" name="type" class="mc-plan-type-toggle">
								<option value="free" <?php selected( $type, 'free' ); ?>><?php esc_html_e( 'Free Membership', 'membercraft' ); ?></option>
								<option value="one_time" <?php selected( $type, 'one_time' ); ?>><?php esc_html_e( 'Paid — One-Time Payment', 'membercraft' ); ?></option>
								<?php if ( $supports_recurring ) : ?>
									<option value="recurring" <?php selected( $type, 'recurring' ); ?>><?php esc_html_e( 'Paid — Recurring Subscription', 'membercraft' ); ?></option>
								<?php endif; ?>
							</select>
							<?php if ( ! $supports_recurring ) : ?>
								<p class="description"><?php esc_html_e( 'Need recurring subscriptions, free trials, PayPal, or Square? Install MemberCraft Pro.', 'membercraft' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr class="mc-paid-only">
						<th><label for="mc_plan_price"><?php esc_html_e( 'Price & Currency', 'membercraft' ); ?></label></th>
						<td>
							<input type="number" id="mc_plan_price" name="price" step="0.01" min="0" value="<?php echo esc_attr( $plan ? number_format( (float) $plan->price, 2, '.', '' ) : '19.00' ); ?>" style="width:120px;" />
							<input type="text" name="currency" value="<?php echo esc_attr( $plan ? $plan->currency : (string) membercraft()->get_setting( 'currency', 'USD' ) ); ?>" style="width:80px;text-transform:uppercase;" maxlength="3" />
						</td>
					</tr>
					<tr class="mc-recurring-only">
						<th><label for="mc_plan_interval"><?php esc_html_e( 'Billing Cycle', 'membercraft' ); ?></label></th>
						<td>
							<?php esc_html_e( 'Every', 'membercraft' ); ?>
							<input type="number" name="billing_interval_count" min="1" value="<?php echo esc_attr( (string) ( $plan ? $plan->billing_interval_count : 1 ) ); ?>" style="width:70px;" />
							<select id="mc_plan_interval" name="billing_interval">
								<option value="day" <?php selected( $plan ? $plan->billing_interval : 'month', 'day' ); ?>><?php esc_html_e( 'Day(s)', 'membercraft' ); ?></option>
								<option value="week" <?php selected( $plan ? $plan->billing_interval : 'month', 'week' ); ?>><?php esc_html_e( 'Week(s)', 'membercraft' ); ?></option>
								<option value="month" <?php selected( $plan ? $plan->billing_interval : 'month', 'month' ); ?>><?php esc_html_e( 'Month(s)', 'membercraft' ); ?></option>
								<option value="year" <?php selected( $plan ? $plan->billing_interval : 'month', 'year' ); ?>><?php esc_html_e( 'Year(s)', 'membercraft' ); ?></option>
							</select>
						</td>
					</tr>
					<tr class="mc-recurring-only">
						<th><label for="mc_trial_days"><?php esc_html_e( 'Free Trial Days', 'membercraft' ); ?></label></th>
						<td>
							<input type="number" id="mc_trial_days" name="trial_days" min="0" value="<?php echo esc_attr( (string) ( $plan ? $plan->trial_days : 0 ) ); ?>" style="width:90px;" />
							<p class="description"><?php esc_html_e( 'Optional trial period (0 = charge immediately). Supported on Stripe & PayPal subscriptions.', 'membercraft' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="mc_plan_desc"><?php esc_html_e( 'Description', 'membercraft' ); ?></label></th>
						<td><textarea id="mc_plan_desc" name="description" rows="3" class="large-text"><?php echo esc_textarea( $plan ? (string) $plan->description : '' ); ?></textarea></td>
					</tr>
					<tr>
						<th><label for="mc_plan_features"><?php esc_html_e( 'Feature Bullet Points', 'membercraft' ); ?></label></th>
						<td>
							<textarea id="mc_plan_features" name="features" rows="5" class="large-text" placeholder="<?php esc_attr_e( "Access to all member articles\nDownloadable templates\nPrivate community access", 'membercraft' ); ?>"><?php echo esc_textarea( $plan ? implode( "\n", $plan->features ) : '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Enter one feature per line to display on the pricing table.', 'membercraft' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="mc_badge_text"><?php esc_html_e( 'Badge & Highlight', 'membercraft' ); ?></label></th>
						<td>
							<input type="text" id="mc_badge_text" name="badge_text" class="regular-text" value="<?php echo esc_attr( $plan ? (string) $plan->badge_text : '' ); ?>" placeholder="<?php esc_attr_e( 'Most Popular', 'membercraft' ); ?>" /><br />
							<label style="margin-top:6px;display:inline-block;">
								<input type="checkbox" name="is_featured" value="1" <?php checked( $plan && $plan->is_featured ); ?> />
								<?php esc_html_e( 'Highlight this card on pricing tables', 'membercraft' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="mc_wp_role"><?php esc_html_e( 'Assign WordPress Role (Optional)', 'membercraft' ); ?></label></th>
						<td>
							<select id="mc_wp_role" name="wp_role">
								<option value=""><?php esc_html_e( '— Keep default role —', 'membercraft' ); ?></option>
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
						<th><label for="mc_redirect_url"><?php esc_html_e( 'After-Join Redirect URL (Optional)', 'membercraft' ); ?></label></th>
						<td>
							<input type="url" id="mc_redirect_url" name="redirect_url" class="regular-text" value="<?php echo esc_attr( $plan ? (string) $plan->redirect_url : '' ); ?>" placeholder="https://..." />
							<p class="description"><?php esc_html_e( 'Defaults to the Member Account page if left blank.', 'membercraft' ); ?></p>
						</td>
					</tr>
					<tr class="mc-paid-only">
						<th><label for="mc_stripe_price_id"><?php esc_html_e( 'Stripe Price ID Override (Optional)', 'membercraft' ); ?></label></th>
						<td>
							<input type="text" id="mc_stripe_price_id" name="stripe_price_id" class="regular-text" value="<?php echo esc_attr( $plan ? (string) ( $plan->gateway_meta['stripe']['price_id'] ?? '' ) : '' ); ?>" placeholder="price_..." />
							<p class="description"><?php esc_html_e( 'Leave empty to let MemberCraft create dynamic pricing automatically at checkout.', 'membercraft' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="mc_sort_order"><?php esc_html_e( 'Display Order & Status', 'membercraft' ); ?></label></th>
						<td>
							<input type="number" id="mc_sort_order" name="sort_order" value="<?php echo esc_attr( (string) ( $plan ? $plan->sort_order : 0 ) ); ?>" style="width:80px;" />
							<select name="status">
								<option value="active" <?php selected( $plan ? $plan->status : 'active', 'active' ); ?>><?php esc_html_e( 'Active', 'membercraft' ); ?></option>
								<option value="inactive" <?php selected( $plan ? $plan->status : 'active', 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'membercraft' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<?php submit_button( $plan ? __( 'Update Plan', 'membercraft' ) : __( 'Create Plan', 'membercraft' ) ); ?>
			</form>

			<?php if ( $plan ) : ?>
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$page_msg        = sanitize_key( (string) wp_unslash( $_GET['mc_msg'] ?? '' ) );
				$protected_posts = PageProtectionManager::get_posts_for_plan( $plan->id );
				$protected_ids   = array_map( static fn( \WP_Post $p ): int => $p->ID, $protected_posts );
				$all_pages       = get_pages( array( 'post_status' => array( 'publish', 'draft', 'private' ) ) );
				?>
				<div id="mc-plan-pages" class="mc-admin-panel" style="margin-top:24px;">
					<h2><?php esc_html_e( 'Protected Pages in This Membership', 'membercraft' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Add existing WordPress pages (or create new ones) to this plan so visitors must log in and hold this membership to view them.', 'membercraft' ); ?></p>

					<?php if ( 'page_added' === $page_msg ) : ?>
						<div class="notice notice-success inline"><p><?php esc_html_e( 'Page added to this membership plan.', 'membercraft' ); ?></p></div>
					<?php elseif ( 'page_created' === $page_msg ) : ?>
						<div class="notice notice-success inline"><p><?php esc_html_e( 'New protected page created and locked to this membership!', 'membercraft' ); ?></p></div>
					<?php elseif ( 'page_removed' === $page_msg ) : ?>
						<div class="notice notice-success inline"><p><?php esc_html_e( 'Page removed from this membership plan.', 'membercraft' ); ?></p></div>
					<?php endif; ?>

					<div class="mc-admin-grid-2" style="margin:16px 0;">
						<form method="post" class="mc-inline-form" style="padding:14px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;">
							<?php wp_nonce_field( 'mc_add_page_to_plan', 'mc_add_page_nonce' ); ?>
							<input type="hidden" name="plan_id" value="<?php echo esc_attr( (string) $plan->id ); ?>" />
							<strong style="width:100%;display:block;"><?php esc_html_e( 'Add Existing Page', 'membercraft' ); ?></strong>
							<select name="post_id" required style="min-width:200px;">
								<option value=""><?php esc_html_e( '— Choose a Page —', 'membercraft' ); ?></option>
								<?php foreach ( $all_pages as $wp_page ) : ?>
									<?php if ( in_array( $wp_page->ID, $protected_ids, true ) ) { continue; } ?>
									<option value="<?php echo esc_attr( (string) $wp_page->ID ); ?>">
										<?php echo esc_html( $wp_page->post_title ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<select name="restrict_action">
								<option value="redirect_login"><?php esc_html_e( 'Must Log In (Redirect to Login)', 'membercraft' ); ?></option>
								<option value="paywall"><?php esc_html_e( 'Show Join / Paywall Box', 'membercraft' ); ?></option>
								<option value="teaser"><?php esc_html_e( 'Show Teaser + Paywall', 'membercraft' ); ?></option>
							</select>
							<button type="submit" class="button button-primary">+ <?php esc_html_e( 'Add Page to Membership', 'membercraft' ); ?></button>
						</form>

						<form method="post" class="mc-inline-form" style="padding:14px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;">
							<?php wp_nonce_field( 'mc_create_page_for_plan', 'mc_create_page_nonce' ); ?>
							<input type="hidden" name="plan_id" value="<?php echo esc_attr( (string) $plan->id ); ?>" />
							<strong style="width:100%;display:block;"><?php esc_html_e( 'Or Create a New Members-Only Page', 'membercraft' ); ?></strong>
							<input type="text" name="new_page_title" placeholder="<?php esc_attr_e( 'e.g. Members Lounge', 'membercraft' ); ?>" required style="min-width:200px;" />
							<select name="restrict_action">
								<option value="redirect_login"><?php esc_html_e( 'Must Log In (Redirect to Login)', 'membercraft' ); ?></option>
								<option value="paywall"><?php esc_html_e( 'Show Join / Paywall Box', 'membercraft' ); ?></option>
							</select>
							<button type="submit" class="button button-secondary">+ <?php esc_html_e( 'Create & Lock Page', 'membercraft' ); ?></button>
						</form>
					</div>

					<?php if ( empty( $protected_posts ) ) : ?>
						<p class="description"><?php esc_html_e( 'No pages are attached to this membership plan yet.', 'membercraft' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Page / Post', 'membercraft' ); ?></th>
									<th><?php esc_html_e( 'Type', 'membercraft' ); ?></th>
									<th><?php esc_html_e( 'When Not Logged In / Unauthorized', 'membercraft' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'membercraft' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $protected_posts as $p ) : ?>
									<?php $p_action = (string) ( get_post_meta( $p->ID, '_mc_restrict_action', true ) ?: 'paywall' ); ?>
									<tr>
										<td><strong><?php echo esc_html( $p->post_title ); ?></strong></td>
										<td><?php echo esc_html( ucfirst( $p->post_type ) ); ?></td>
										<td><?php echo esc_html( ucfirst( str_replace( '_', ' ', $p_action ) ) ); ?></td>
										<td>
											<a href="<?php echo esc_url( (string) get_edit_post_link( $p->ID ) ); ?>"><?php esc_html_e( 'Edit Page', 'membercraft' ); ?></a> |
											<a href="<?php echo esc_url( (string) get_permalink( $p->ID ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'membercraft' ); ?></a> |
											<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=membercraft-plans&action=remove_page&plan_id=' . $plan->id . '&post_id=' . $p->ID ), 'mc_remove_page_' . $plan->id . '_' . $p->ID ) ); ?>" style="color:#b91c1c;">
												<?php esc_html_e( 'Remove', 'membercraft' ); ?>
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
