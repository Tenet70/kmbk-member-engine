<?php
/**
 * Admin Members Management Page (List, Manual Assign, Approve, Cancel).
 *
 * @package MemberCraft\Admin
 */

declare(strict_types=1);

namespace MemberCraft\Admin;

use MemberCraft\Database\MembershipRepository;
use MemberCraft\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MembersPage {

	private PlanRepository $plans;
	private MembershipRepository $memberships;

	public function __construct( PlanRepository $plans, MembershipRepository $memberships ) {
		$this->plans       = $plans;
		$this->memberships = $memberships;
	}

	/**
	 * Handle status changes and manual member assignment.
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Quick approve / cancel / delete links.
		if (
			isset( $_GET['page'], $_GET['mc_member_action'], $_GET['membership_id'], $_GET['_wpnonce'] )
			&& 'membercraft-members' === $_GET['page']
		) {
			$id     = absint( $_GET['membership_id'] );
			$action = sanitize_key( (string) wp_unslash( $_GET['mc_member_action'] ) );

			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'mc_member_' . $action . '_' . $id ) ) {
				if ( 'activate' === $action ) {
					$this->memberships->activate( $id );
				} elseif ( 'cancel' === $action ) {
					$this->memberships->cancel( $id );
				} elseif ( 'delete' === $action ) {
					$this->memberships->delete( $id );
				}
				wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-members', 'mc_msg' => 'updated' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Manual assignment POST.
		if ( ! empty( $_POST['mc_assign_member_nonce'] ) ) {
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mc_assign_member_nonce'] ) ), 'mc_assign_member' ) ) {
				$email   = sanitize_email( (string) wp_unslash( $_POST['user_email'] ?? '' ) );
				$plan_id = absint( $_POST['plan_id'] ?? 0 );
				$status  = sanitize_key( (string) wp_unslash( $_POST['status'] ?? 'active' ) );
				$user    = get_user_by( 'email', $email );

				if ( $user && $plan_id > 0 ) {
					$this->memberships->create(
						array(
							'user_id' => $user->ID,
							'plan_id' => $plan_id,
							'status'  => in_array( $status, array( 'active', 'pending', 'trialing' ), true ) ? $status : 'active',
							'gateway' => 'manual',
						)
					);
					wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-members', 'mc_msg' => 'assigned' ), admin_url( 'admin.php' ) ) );
					exit;
				}
				wp_safe_redirect( add_query_arg( array( 'page' => 'membercraft-members', 'mc_msg' => 'not_found' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}
	}

	public function render(): void {
		$memberships = $this->memberships->query( array( 'limit' => 100 ) );
		$plans       = $this->plans->all();
		$plans_by_id = array();
		foreach ( $plans as $p ) {
			$plans_by_id[ $p->id ] = $p;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = sanitize_key( (string) wp_unslash( $_GET['mc_msg'] ?? '' ) );
		?>
		<div class="wrap mc-admin-wrap">
			<?php AdminMenu::render_brand_header( __( 'Members', 'membercraft' ) ); ?>

			<?php if ( 'updated' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Membership updated.', 'membercraft' ); ?></p></div>
			<?php elseif ( 'assigned' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Membership manually assigned.', 'membercraft' ); ?></p></div>
			<?php elseif ( 'not_found' === $msg ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'No WordPress user found with that email address.', 'membercraft' ); ?></p></div>
			<?php endif; ?>

			<div class="mc-admin-panel" style="margin-bottom:20px;">
				<h2><?php esc_html_e( 'Manually Assign Membership', 'membercraft' ); ?></h2>
				<form method="post" class="mc-inline-form">
					<?php wp_nonce_field( 'mc_assign_member', 'mc_assign_member_nonce' ); ?>
					<input type="email" name="user_email" placeholder="<?php esc_attr_e( 'Existing WP user email', 'membercraft' ); ?>" required />
					<select name="plan_id" required>
						<option value=""><?php esc_html_e( 'Select Plan', 'membercraft' ); ?></option>
						<?php foreach ( $plans as $p ) : ?>
							<option value="<?php echo esc_attr( (string) $p->id ); ?>"><?php echo esc_html( $p->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="status">
						<option value="active"><?php esc_html_e( 'Active', 'membercraft' ); ?></option>
						<option value="pending"><?php esc_html_e( 'Pending', 'membercraft' ); ?></option>
						<option value="trialing"><?php esc_html_e( 'Trialing', 'membercraft' ); ?></option>
					</select>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Assign Member', 'membercraft' ); ?></button>
				</form>
			</div>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Member', 'membercraft' ); ?></th>
						<th><?php esc_html_e( 'Plan', 'membercraft' ); ?></th>
						<th><?php esc_html_e( 'Status', 'membercraft' ); ?></th>
						<th><?php esc_html_e( 'Gateway', 'membercraft' ); ?></th>
						<th><?php esc_html_e( 'Started', 'membercraft' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'membercraft' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $memberships ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No members yet.', 'membercraft' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $memberships as $m ) : ?>
							<?php
							$user = get_userdata( $m->user_id );
							$plan = $plans_by_id[ $m->plan_id ] ?? null;
							?>
							<tr>
								<td>
									<?php if ( $user ) : ?>
										<strong><?php echo esc_html( $user->display_name ); ?></strong><br />
										<small><?php echo esc_html( $user->user_email ); ?></small>
									<?php else : ?>
										<em><?php echo esc_html( 'User #' . $m->user_id ); ?></em>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $plan ? $plan->name : '#' . $m->plan_id ); ?></td>
								<td><span class="mc-status mc-status--<?php echo esc_attr( sanitize_html_class( (string) $m->status ) ); ?>"><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $m->status ) ) ); ?></span></td>
								<td><?php echo esc_html( ucfirst( (string) $m->gateway ) ); ?></td>
								<td><?php echo $m->started_at ? esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $m->started_at ) ) ) : '&mdash;'; ?></td>
								<td>
									<?php if ( 'active' !== $m->status ) : ?>
										<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=membercraft-members&mc_member_action=activate&membership_id=' . $m->id ), 'mc_member_activate_' . $m->id ) ); ?>">
											<?php esc_html_e( 'Activate', 'membercraft' ); ?>
										</a> |
									<?php endif; ?>
									<?php if ( 'canceled' !== $m->status ) : ?>
										<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=membercraft-members&mc_member_action=cancel&membership_id=' . $m->id ), 'mc_member_cancel_' . $m->id ) ); ?>">
											<?php esc_html_e( 'Cancel', 'membercraft' ); ?>
										</a> |
									<?php endif; ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=membercraft-members&mc_member_action=delete&membership_id=' . $m->id ), 'mc_member_delete_' . $m->id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this membership record?', 'membercraft' ) ); ?>');" style="color:#b91c1c;">
										<?php esc_html_e( 'Delete', 'membercraft' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
