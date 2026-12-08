<?php
/**
 * Member Account Dashboard Template.
 *
 * Override by copying to: your-theme/membercraft/account-dashboard.php
 *
 * @var \WP_User           $user
 * @var array<int, object> $memberships
 * @var array<int, object> $payments
 * @var array<int, string> $errors
 * @var array<int, string> $notices
 * @var string             $return_status
 *
 * @package MemberCraft\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="mc-account-wrap">
	<?php if ( 'success' === $return_status ) : ?>
		<div class="mc-alert mc-alert--success">
			<?php esc_html_e( 'Thank you! Your membership payment was received and your account is being updated.', 'membercraft' ); ?>
		</div>
	<?php elseif ( 'pending' === $return_status ) : ?>
		<div class="mc-alert mc-alert--info">
			<?php esc_html_e( 'Your registration has been received and is pending administrator approval.', 'membercraft' ); ?>
		</div>
	<?php elseif ( 'cancel' === $return_status ) : ?>
		<div class="mc-alert mc-alert--info">
			<?php esc_html_e( 'Checkout was canceled. You can select a plan anytime.', 'membercraft' ); ?>
		</div>
	<?php endif; ?>

	<?php foreach ( $errors as $err ) : ?>
		<div class="mc-alert mc-alert--error"><?php echo esc_html( $err ); ?></div>
	<?php endforeach; ?>

	<?php foreach ( $notices as $notice ) : ?>
		<div class="mc-alert mc-alert--success"><?php echo esc_html( $notice ); ?></div>
	<?php endforeach; ?>

	<div class="mc-card mc-account-header">
		<div>
			<h2>
				<?php
				printf(
					/* translators: %s: member display name */
					esc_html__( 'Welcome back, %s', 'membercraft' ),
					esc_html( $user->display_name )
				);
				?>
			</h2>
			<p class="mc-muted-note"><?php echo esc_html( $user->user_email ); ?></p>
		</div>
		<div class="mc-account-actions">
			<?php do_action( 'membercraft_account_header_actions', $user ); ?>
			<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>" class="mc-btn mc-btn--secondary">
				<?php esc_html_e( 'Log Out', 'membercraft' ); ?>
			</a>
		</div>
	</div>

	<div class="mc-card">
		<h3><?php esc_html_e( 'Your Memberships', 'membercraft' ); ?></h3>
		<?php if ( empty( $memberships ) ) : ?>
			<p class="mc-muted-note"><?php esc_html_e( 'You do not have any memberships yet.', 'membercraft' ); ?></p>
			<a href="<?php echo esc_url( membercraft()->get_pricing_url() ); ?>" class="mc-btn mc-btn--primary">
				<?php esc_html_e( 'Browse Membership Plans', 'membercraft' ); ?>
			</a>
		<?php else : ?>
			<div class="mc-table-responsive">
				<table class="mc-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Plan', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Status', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Gateway', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Started', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'membercraft' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $memberships as $m ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( (string) $m->plan_name ); ?></strong><br />
									<small class="mc-muted-note"><?php echo esc_html( (string) $m->plan_price ); ?></small>
								</td>
								<td>
									<span class="mc-status mc-status--<?php echo esc_attr( sanitize_html_class( (string) $m->status ) ); ?>">
										<?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $m->status ) ) ); ?>
									</span>
								</td>
								<td><?php echo esc_html( ucfirst( (string) $m->gateway ) ); ?></td>
								<td><?php echo $m->started_at ? esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $m->started_at ) ) ) : '&mdash;'; ?></td>
								<td class="mc-account-actions">
									<?php if ( ! empty( $m->has_portal ) ) : ?>
										<form method="post" style="display:inline;">
											<?php wp_nonce_field( 'mc_account_action', 'mc_account_nonce' ); ?>
											<input type="hidden" name="mc_action" value="open_portal" />
											<input type="hidden" name="mc_membership_id" value="<?php echo esc_attr( (string) $m->id ); ?>" />
											<button type="submit" class="mc-btn mc-btn--secondary mc-btn--sm">
												<?php esc_html_e( 'Manage Billing', 'membercraft' ); ?>
											</button>
										</form>
									<?php endif; ?>

									<?php if ( in_array( $m->status, array( 'active', 'trialing', 'past_due' ), true ) ) : ?>
										<form method="post" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( 'Are you sure you want to cancel this membership?', 'membercraft' ) ); ?>');">
											<?php wp_nonce_field( 'mc_account_action', 'mc_account_nonce' ); ?>
											<input type="hidden" name="mc_action" value="cancel_membership" />
											<input type="hidden" name="mc_membership_id" value="<?php echo esc_attr( (string) $m->id ); ?>" />
											<button type="submit" class="mc-btn mc-btn--danger mc-btn--sm">
												<?php esc_html_e( 'Cancel', 'membercraft' ); ?>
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
		<div class="mc-card">
			<h3><?php esc_html_e( 'Payment History', 'membercraft' ); ?></h3>
			<div class="mc-table-responsive">
				<table class="mc-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Amount', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Method', 'membercraft' ); ?></th>
							<th><?php esc_html_e( 'Status', 'membercraft' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $payments as $p ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $p->created_at ) ) ); ?></td>
								<td><?php echo esc_html( membercraft()->format_price( (float) $p->amount, (string) $p->currency ) ); ?></td>
								<td><?php echo esc_html( ucfirst( (string) $p->gateway ) ); ?></td>
								<td>
									<span class="mc-status mc-status--<?php echo esc_attr( sanitize_html_class( (string) $p->status ) ); ?>">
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
