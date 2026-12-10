<?php
/**
 * Admin Members Management Page (Search, Filters, Pagination, Inline Edit, Manual Assign & CSV Export).
 *
 * @package KMBKMemberEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Admin;

use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PlanRepository;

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

	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// CSV Export.
		if ( isset( $_GET['page'], $_GET['kmbkmb_export_members'] ) && 'kmbk-member-engine-members' === $_GET['page'] ) {
			check_admin_referer( 'kmbkmb_export_members' );
			$rows        = $this->memberships->query( array( 'limit' => 5000 ) );
			$plans_by_id = array();
			foreach ( $this->plans->all() as $pl ) {
				$plans_by_id[ $pl->id ] = $pl->name;
			}
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="kmbk-members-' . gmdate( 'Y-m-d' ) . '.csv"' );
			$out = fopen( 'php://output', 'w' );
			if ( $out ) {
				fputcsv( $out, array( 'ID', 'User ID', 'Name', 'Email', 'Plan', 'Status', 'Gateway', 'Started', 'Expires', 'Cancel At Period End' ) );
				foreach ( $rows as $m ) {
					$u = get_userdata( $m->user_id );
					fputcsv(
						$out,
						array(
							$m->id,
							$m->user_id,
							$u ? $u->display_name : '',
							$u ? $u->user_email : '',
							$plans_by_id[ $m->plan_id ] ?? '#' . $m->plan_id,
							$m->status,
							$m->gateway,
							(string) $m->started_at,
							(string) $m->expires_at,
							$m->cancel_at_period_end ? 'yes' : 'no',
						)
					);
				}
				fclose( $out );
			}
			exit;
		}

		// Quick activate / cancel / delete links.
		if (
			isset( $_GET['page'], $_GET['kmbkmb_member_action'], $_GET['membership_id'], $_GET['_wpnonce'] )
			&& 'kmbk-member-engine-members' === $_GET['page']
		) {
			$id     = absint( $_GET['membership_id'] );
			$action = sanitize_key( (string) wp_unslash( $_GET['kmbkmb_member_action'] ) );

			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'kmbkmb_member_' . $action . '_' . $id ) ) {
				if ( 'activate' === $action ) {
					$this->memberships->activate( $id );
				} elseif ( 'cancel' === $action ) {
					$this->memberships->cancel( $id );
				} elseif ( 'delete' === $action ) {
					$this->memberships->delete( $id );
				}
				wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-members', 'kmbkmb_msg' => 'updated' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Save edited membership (Plan / Status / Expiration Date).
		if ( ! empty( $_POST['kmbkmb_edit_member_nonce'] ) ) {
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_edit_member_nonce'] ) ), 'kmbkmb_edit_member' ) ) {
				$mid        = absint( $_POST['membership_id'] ?? 0 );
				$plan_id    = absint( $_POST['plan_id'] ?? 0 );
				$status     = sanitize_key( (string) wp_unslash( $_POST['status'] ?? 'active' ) );
				$expires_in = trim( sanitize_text_field( (string) wp_unslash( $_POST['expires_at'] ?? '' ) ) );
				$expires_at = '' !== $expires_in ? gmdate( 'Y-m-d H:i:s', strtotime( $expires_in ) ?: time() ) : null;

				if ( $mid > 0 && $plan_id > 0 ) {
					$this->memberships->update(
						$mid,
						array(
							'plan_id'    => $plan_id,
							'status'     => in_array( $status, array( 'active', 'trialing', 'pending', 'past_due', 'canceled', 'expired' ), true ) ? $status : 'active',
							'expires_at' => $expires_at,
						)
					);
				}
				wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-members', 'kmbkmb_msg' => 'updated' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Manual assignment POST.
		if ( ! empty( $_POST['kmbkmb_assign_member_nonce'] ) ) {
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmb_assign_member_nonce'] ) ), 'kmbkmb_assign_member' ) ) {
				$email      = sanitize_email( (string) wp_unslash( $_POST['user_email'] ?? '' ) );
				$plan_id    = absint( $_POST['plan_id'] ?? 0 );
				$status     = sanitize_key( (string) wp_unslash( $_POST['status'] ?? 'active' ) );
				$expires_in = trim( sanitize_text_field( (string) wp_unslash( $_POST['expires_at'] ?? '' ) ) );
				$expires_at = '' !== $expires_in ? gmdate( 'Y-m-d H:i:s', strtotime( $expires_in ) ?: time() ) : null;
				$user       = get_user_by( 'email', $email );

				if ( $user && $plan_id > 0 ) {
					$this->memberships->create(
						array(
							'user_id'    => $user->ID,
							'plan_id'    => $plan_id,
							'status'     => in_array( $status, array( 'active', 'pending', 'trialing' ), true ) ? $status : 'active',
							'gateway'    => 'manual',
							'expires_at' => $expires_at,
						)
					);
					wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-members', 'kmbkmb_msg' => 'assigned' ), admin_url( 'admin.php' ) ) );
					exit;
				}
				wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-members', 'kmbkmb_msg' => 'not_found' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}
	}

	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_id = absint( $_GET['edit_id'] ?? 0 );
		$plans   = $this->plans->all();

		if ( $edit_id > 0 ) {
			$editing = $this->memberships->find( $edit_id );
			if ( $editing ) {
				$this->render_edit_form( $editing, $plans );
				return;
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = sanitize_text_field( (string) wp_unslash( $_GET['s'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f_status = sanitize_key( (string) wp_unslash( $_GET['status'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f_plan = absint( $_GET['plan_id'] ?? 0 );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$per_page = 25;

		$filter_args = array(
			'search'  => $search,
			'status'  => $f_status,
			'plan_id' => $f_plan,
			'limit'   => $per_page,
			'offset'  => ( $paged - 1 ) * $per_page,
		);

		$memberships = $this->memberships->query( $filter_args );
		$total_rows  = $this->memberships->count_filtered( $filter_args );
		$total_pages = max( 1, (int) ceil( $total_rows / $per_page ) );

		$plans_by_id = array();
		foreach ( $plans as $p ) {
			$plans_by_id[ $p->id ] = $p;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg        = sanitize_key( (string) wp_unslash( $_GET['kmbkmb_msg'] ?? '' ) );
		$export_url = wp_nonce_url( admin_url( 'admin.php?page=kmbk-member-engine-members&kmbkmb_export_members=1' ), 'kmbkmb_export_members' );
		?>
		<div class="wrap kmbkmb-admin-wrap">
			<?php AdminMenu::render_brand_header( __( 'Members', 'kmbk-member-engine' ) ); ?>

			<?php if ( 'updated' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Membership updated.', 'kmbk-member-engine' ); ?></p></div>
			<?php elseif ( 'assigned' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Membership manually assigned.', 'kmbk-member-engine' ); ?></p></div>
			<?php elseif ( 'not_found' === $msg ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'No WordPress user found with that email address.', 'kmbk-member-engine' ); ?></p></div>
			<?php endif; ?>

			<div class="kmbkmb-admin-panel" style="margin-bottom:18px;">
				<h2><?php esc_html_e( 'Manually Assign Membership', 'kmbk-member-engine' ); ?></h2>
				<form method="post" class="kmbkmb-inline-form">
					<?php wp_nonce_field( 'kmbkmb_assign_member', 'kmbkmb_assign_member_nonce' ); ?>
					<input type="email" name="user_email" placeholder="<?php esc_attr_e( 'Existing WP user email', 'kmbk-member-engine' ); ?>" required />
					<select name="plan_id" required>
						<option value=""><?php esc_html_e( 'Select Plan', 'kmbk-member-engine' ); ?></option>
						<?php foreach ( $plans as $p ) : ?>
							<option value="<?php echo esc_attr( (string) $p->id ); ?>"><?php echo esc_html( $p->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="status">
						<option value="active"><?php esc_html_e( 'Active', 'kmbk-member-engine' ); ?></option>
						<option value="pending"><?php esc_html_e( 'Pending', 'kmbk-member-engine' ); ?></option>
						<option value="trialing"><?php esc_html_e( 'Trialing', 'kmbk-member-engine' ); ?></option>
					</select>
					<input type="date" name="expires_at" title="<?php esc_attr_e( 'Optional Expiration Date', 'kmbk-member-engine' ); ?>" />
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Assign Member', 'kmbk-member-engine' ); ?></button>
				</form>
			</div>

			<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
				<form method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
					<input type="hidden" name="page" value="kmbk-member-engine-members" />
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search email or name...', 'kmbk-member-engine' ); ?>" />
					<select name="status">
						<option value=""><?php esc_html_e( 'All Statuses', 'kmbk-member-engine' ); ?></option>
						<?php foreach ( array( 'active', 'trialing', 'pending', 'past_due', 'canceled', 'expired' ) as $st ) : ?>
							<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $f_status, $st ); ?>><?php echo esc_html( ucfirst( str_replace( '_', ' ', $st ) ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="plan_id">
						<option value="0"><?php esc_html_e( 'All Plans', 'kmbk-member-engine' ); ?></option>
						<?php foreach ( $plans as $p ) : ?>
							<option value="<?php echo esc_attr( (string) $p->id ); ?>" <?php selected( $f_plan, $p->id ); ?>><?php echo esc_html( $p->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'kmbk-member-engine' ); ?></button>
				</form>
				<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Export CSV', 'kmbk-member-engine' ); ?></a>
			</div>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Member', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Plan', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Status', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Gateway', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Started / Expires', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'kmbk-member-engine' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $memberships ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No matching members found.', 'kmbk-member-engine' ); ?></td></tr>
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
								<td>
									<span class="kmbkmb-status kmbkmb-status--<?php echo esc_attr( sanitize_html_class( (string) $m->status ) ); ?>"><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $m->status ) ) ); ?></span>
									<?php if ( ! empty( $m->cancel_at_period_end ) ) : ?>
										<br /><small style="color:#b45309;"><?php esc_html_e( 'Cancels at period end', 'kmbk-member-engine' ); ?></small>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( ucfirst( (string) $m->gateway ) ); ?></td>
								<td>
									<?php echo $m->started_at ? esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $m->started_at ) ) ) : '&mdash;'; ?>
									<?php if ( ! empty( $m->expires_at ) && '0000-00-00 00:00:00' !== (string) $m->expires_at ) : ?>
										<br /><small style="color:#64748b;"><?php echo esc_html( __( 'Exp: ', 'kmbk-member-engine' ) . wp_date( get_option( 'date_format' ), strtotime( (string) $m->expires_at ) ) ); ?></small>
									<?php endif; ?>
								</td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-members&edit_id=' . $m->id ) ); ?>"><?php esc_html_e( 'Edit', 'kmbk-member-engine' ); ?></a> |
									<?php if ( 'active' !== $m->status ) : ?>
										<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=kmbk-member-engine-members&kmbkmb_member_action=activate&membership_id=' . $m->id ), 'kmbkmb_member_activate_' . $m->id ) ); ?>">
											<?php esc_html_e( 'Activate', 'kmbk-member-engine' ); ?>
										</a> |
									<?php endif; ?>
									<?php if ( 'canceled' !== $m->status ) : ?>
										<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=kmbk-member-engine-members&kmbkmb_member_action=cancel&membership_id=' . $m->id ), 'kmbkmb_member_cancel_' . $m->id ) ); ?>">
											<?php esc_html_e( 'Cancel', 'kmbk-member-engine' ); ?>
										</a> |
									<?php endif; ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=kmbk-member-engine-members&kmbkmb_member_action=delete&membership_id=' . $m->id ), 'kmbkmb_member_delete_' . $m->id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this membership record?', 'kmbk-member-engine' ) ); ?>');" style="color:#b91c1c;">
										<?php esc_html_e( 'Delete', 'kmbk-member-engine' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<span class="displaying-num"><?php echo esc_html( sprintf( '%d items', $total_rows ) ); ?></span>
						<?php for ( $i = 1; $i <= $total_pages; $i++ ) : ?>
							<a class="button <?php echo $i === $paged ? 'button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'kmbk-member-engine-members', 's' => $search, 'status' => $f_status, 'plan_id' => $f_plan, 'paged' => $i ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( (string) $i ); ?></a>
						<?php endfor; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @param array<int, object> $plans Available plans.
	 */
	private function render_edit_form( object $m, array $plans ): void {
		$user     = get_userdata( $m->user_id );
		$exp_val  = ( ! empty( $m->expires_at ) && '0000-00-00 00:00:00' !== (string) $m->expires_at ) ? gmdate( 'Y-m-d', strtotime( (string) $m->expires_at ) ) : '';
		?>
		<div class="wrap kmbkmb-admin-wrap">
			<?php AdminMenu::render_brand_header( __( 'Edit Membership', 'kmbk-member-engine' ) ); ?>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-members' ) ); ?>">&larr; <?php esc_html_e( 'Back to Members', 'kmbk-member-engine' ); ?></a></p>

			<form method="post" class="kmbkmb-admin-panel">
				<?php wp_nonce_field( 'kmbkmb_edit_member', 'kmbkmb_edit_member_nonce' ); ?>
				<input type="hidden" name="membership_id" value="<?php echo esc_attr( (string) $m->id ); ?>" />
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Member', 'kmbk-member-engine' ); ?></th>
						<td><strong><?php echo esc_html( $user ? $user->display_name . ' (' . $user->user_email . ')' : 'User #' . $m->user_id ); ?></strong></td>
					</tr>
					<tr>
						<th><label for="kmbkmb_edit_plan"><?php esc_html_e( 'Membership Plan', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<select id="kmbkmb_edit_plan" name="plan_id">
								<?php foreach ( $plans as $p ) : ?>
									<option value="<?php echo esc_attr( (string) $p->id ); ?>" <?php selected( $m->plan_id, $p->id ); ?>><?php echo esc_html( $p->name ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="kmbkmb_edit_status"><?php esc_html_e( 'Status', 'kmbk-member-engine' ); ?></label></th>
						<td>
							<select id="kmbkmb_edit_status" name="status">
								<?php foreach ( array( 'active', 'trialing', 'pending', 'past_due', 'canceled', 'expired' ) as $st ) : ?>
									<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $m->status, $st ); ?>><?php echo esc_html( ucfirst( str_replace( '_', ' ', $st ) ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="kmbkmb_edit_expires"><?php esc_html_e( 'Expiration Date (Blank = Lifetime / Gateway Controlled)', 'kmbk-member-engine' ); ?></label></th>
						<td><input type="date" id="kmbkmb_edit_expires" name="expires_at" value="<?php echo esc_attr( $exp_val ); ?>" /></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save Membership Changes', 'kmbk-member-engine' ) ); ?>
			</form>
		</div>
		<?php
	}
}
