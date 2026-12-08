<?php
/**
 * Member Account Dashboard Template.
 *
 * Override by copying to: your-theme/kmbk-member-engine/account-dashboard.php
 *
 * @var \WP_User           $user
 * @var array<int, object> $memberships
 * @var array<int, object> $payments
 * @var array<int, string> $errors
 * @var array<int, string> $notices
 * @var string             $return_status
 *
 * @package KMBKMemberEngine\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="kmbkmb-account-wrap">
	<?php if ( 'success' === $return_status ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--success">
			<?php esc_html_e( 'Thank you! Your membership payment was received and your account is being updated.', 'kmbk-member-engine' ); ?>
		</div>
	<?php elseif ( 'pending' === $return_status ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--info">
			<?php esc_html_e( 'Your registration has been received and is pending administrator approval.', 'kmbk-member-engine' ); ?>
		</div>
	<?php elseif ( 'cancel' === $return_status ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--info">
			<?php esc_html_e( 'Checkout was canceled. You can select a plan anytime.', 'kmbk-member-engine' ); ?>
		</div>
	<?php endif; ?>

	<?php foreach ( $errors as $err ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--error"><?php echo esc_html( $err ); ?></div>
	<?php endforeach; ?>

	<?php foreach ( $notices as $notice ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--success"><?php echo esc_html( $notice ); ?></div>
	<?php endforeach; ?>

	<div class="kmbkmb-card kmbkmb-account-header">
		<div>
			<h2>
				<?php
				printf(
					/* translators: %s: member display name */
					esc_html__( 'Welcome back, %s', 'kmbk-member-engine' ),
					esc_html( $user->display_name )
				);
				?>
			</h2>
			<p class="kmbkmb-muted-note"><?php echo esc_html( $user->user_email ); ?></p>
		</div>
		<div class="kmbkmb-account-actions">
			<?php do_action( 'kmbk_member_engine_account_header_actions', $user ); ?>
			<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>" class="kmbkmb-btn kmbkmb-btn--secondary">
				<?php esc_html_e( 'Log Out', 'kmbk-member-engine' ); ?>
			</a>
		</div>
	</div>

	<div class="kmbkmb-card">
		<h3><?php esc_html_e( 'Your Memberships', 'kmbk-member-engine' ); ?></h3>
		<?php if ( empty( $memberships ) ) : ?>
			<p class="kmbkmb-muted-note"><?php esc_html_e( 'You do not have any memberships yet.', 'kmbk-member-engine' ); ?></p>
			<a href="<?php echo esc_url( kmbk_member_engine()->get_pricing_url() ); ?>" class="kmbkmb-btn kmbkmb-btn--primary">
				<?php esc_html_e( 'Browse Membership Plans', 'kmbk-member-engine' ); ?>
			</a>
		<?php else : ?>
			<div class="kmbkmb-table-responsive">
				<table class="kmbkmb-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Plan', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Status', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Gateway', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Started', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'kmbk-member-engine' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $memberships as $m ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( (string) $m->plan_name ); ?></strong><br />
									<small class="kmbkmb-muted-note"><?php echo esc_html( (string) $m->plan_price ); ?></small>
								</td>
								<td>
									<span class="kmbkmb-status kmbkmb-status--<?php echo esc_attr( sanitize_html_class( (string) $m->status ) ); ?>">
										<?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $m->status ) ) ); ?>
									</span>
								</td>
								<td><?php echo esc_html( ucfirst( (string) $m->gateway ) ); ?></td>
								<td><?php echo $m->started_at ? esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $m->started_at ) ) ) : '&mdash;'; ?></td>
								<td class="kmbkmb-account-actions">
									<?php if ( ! empty( $m->has_portal ) ) : ?>
										<form method="post" style="display:inline;">
											<?php wp_nonce_field( 'kmbkmb_account_action', 'kmbkmb_account_nonce' ); ?>
											<input type="hidden" name="kmbkmb_action" value="open_portal" />
											<input type="hidden" name="kmbkmb_membership_id" value="<?php echo esc_attr( (string) $m->id ); ?>" />
											<button type="submit" class="kmbkmb-btn kmbkmb-btn--secondary kmbkmb-btn--sm">
												<?php esc_html_e( 'Manage Billing', 'kmbk-member-engine' ); ?>
											</button>
										</form>
									<?php endif; ?>

									<?php if ( in_array( $m->status, array( 'active', 'trialing', 'past_due' ), true ) ) : ?>
										<form method="post" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( 'Are you sure you want to cancel this membership?', 'kmbk-member-engine' ) ); ?>');">
											<?php wp_nonce_field( 'kmbkmb_account_action', 'kmbkmb_account_nonce' ); ?>
											<input type="hidden" name="kmbkmb_action" value="cancel_membership" />
											<input type="hidden" name="kmbkmb_membership_id" value="<?php echo esc_attr( (string) $m->id ); ?>" />
											<button type="submit" class="kmbkmb-btn kmbkmb-btn--danger kmbkmb-btn--sm">
												<?php esc_html_e( 'Cancel', 'kmbk-member-engine' ); ?>
											</button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $payments ) ) : ?>
		<div class="kmbkmb-card">
			<h3><?php esc_html_e( 'Payment History', 'kmbk-member-engine' ); ?></h3>
			<div class="kmbkmb-table-responsive">
				<table class="kmbkmb-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Amount', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Method', 'kmbk-member-engine' ); ?></th>
							<th><?php esc_html_e( 'Status', 'kmbk-member-engine' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $payments as $p ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $p->created_at ) ) ); ?></td>
								<td><?php echo esc_html( kmbk_member_engine()->format_price( (float) $p->amount, (string) $p->currency ) ); ?></td>
								<td><?php echo esc_html( ucfirst( (string) $p->gateway ) ); ?></td>
								<td>
									<span class="kmbkmb-status kmbkmb-status--<?php echo esc_attr( sanitize_html_class( (string) $p->status ) ); ?>">
										<?php echo esc_html( ucfirst( (string) $p->status ) ); ?>
									</span>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
	<?php endif; ?>
</div>
