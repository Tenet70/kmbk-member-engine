<?php
/**
 * Admin Payments Ledger Page (Search, Filters, Pagination, Offline Approval, Printable Invoices & CSV Export).
 *
 * @package KMBKMemberEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Admin;

use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PaymentRepository;
use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentsPage {

	private PlanRepository $plans;
	private MembershipRepository $memberships;
	private PaymentRepository $payments;

	public function __construct( PlanRepository $plans, MembershipRepository $memberships, PaymentRepository $payments ) {
		$this->plans       = $plans;
		$this->memberships = $memberships;
		$this->payments    = $payments;
	}

	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_GET['page'] ) || 'kmbk-member-engine-payments' !== $_GET['page'] ) {
			return;
		}

		// CSV Export.
		if ( ! empty( $_GET['kmbkmb_export_payments'] ) ) {
			check_admin_referer( 'kmbkmb_export_payments' );
			$rows        = $this->payments->query( array( 'limit' => 5000 ) );
			$plans_by_id = array();
			foreach ( $this->plans->all() as $pl ) {
				$plans_by_id[ $pl->id ] = $pl->name;
			}
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="kmbk-payments-' . gmdate( 'Y-m-d' ) . '.csv"' );
			$out = fopen( 'php://output', 'w' );
			if ( $out ) {
				fputcsv( $out, array( 'ID', 'Invoice', 'Email', 'Plan', 'Subtotal', 'Discount', 'Tax', 'Amount', 'Currency', 'Coupon', 'Gateway', 'Transaction ID', 'Status', 'Date' ) );
				foreach ( $rows as $p ) {
					$u = get_userdata( $p->user_id );
					fputcsv(
						$out,
						array(
							$p->id,
							$p->invoice_number,
							$u ? $u->user_email : '',
							$plans_by_id[ $p->plan_id ] ?? '#' . $p->plan_id,
							$p->subtotal,
							$p->discount_amount,
							$p->tax_amount,
							$p->amount,
							$p->currency,
							(string) ( $p->coupon_code ?? '' ),
							$p->gateway,
							$p->gateway_transaction_id,
							$p->status,
							$p->created_at,
						)
					);
				}
				fclose( $out );
			}
			exit;
		}

		// Approve pending offline payment & activate linked membership in 1 click.
		if ( ! empty( $_GET['kmbkmb_approve_payment'] ) ) {
			$pid = absint( $_GET['kmbkmb_approve_payment'] );
			check_admin_referer( 'kmbkmb_approve_payment_' . $pid );
			$payment = $this->payments->find( $pid );
			if ( $payment ) {
				$this->payments->update_status( $pid, 'completed' );
				if ( $payment->membership_id > 0 ) {
					$this->memberships->activate( (int) $payment->membership_id );
				}
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'kmbk-member-engine-payments', 'kmbkmb_msg' => 'approved' ), admin_url( 'admin.php' ) ) );
			exit;
		}
	}

	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = sanitize_text_field( (string) wp_unslash( $_GET['s'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f_gw = sanitize_key( (string) wp_unslash( $_GET['gateway'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f_status = sanitize_key( (string) wp_unslash( $_GET['status'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$per_page = 25;

		$args = array(
			'search'  => $search,
			'gateway' => $f_gw,
			'status'  => $f_status,
			'limit'   => $per_page,
			'offset'  => ( $paged - 1 ) * $per_page,
		);

		$rows        = $this->payments->query( $args );
		$total_rows  = $this->payments->count_filtered( $args );
		$total_pages = max( 1, (int) ceil( $total_rows / $per_page ) );

		$plans_by_id = array();
		foreach ( $this->plans->all() as $p ) {
			$plans_by_id[ $p->id ] = $p;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg        = sanitize_key( (string) wp_unslash( $_GET['kmbkmb_msg'] ?? '' ) );
		$export_url = wp_nonce_url( admin_url( 'admin.php?page=kmbk-member-engine-payments&kmbkmb_export_payments=1' ), 'kmbkmb_export_payments' );
		?>
		<div class="wrap kmbkmb-admin-wrap">
			<?php AdminMenu::render_brand_header( __( 'Payments & Invoices', 'kmbk-member-engine' ) ); ?>

			<?php if ( 'approved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Offline payment marked completed and membership activated!', 'kmbk-member-engine' ); ?></p></div>
			<?php endif; ?>

			<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
				<form method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
					<input type="hidden" name="page" value="kmbk-member-engine-payments" />
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search email, invoice, tx ID, coupon...', 'kmbk-member-engine' ); ?>" />
					<select name="gateway">
						<option value=""><?php esc_html_e( 'All Gateways', 'kmbk-member-engine' ); ?></option>
						<?php foreach ( array( 'stripe', 'paypal', 'square', 'offline', 'free' ) as $gw ) : ?>
							<option value="<?php echo esc_attr( $gw ); ?>" <?php selected( $f_gw, $gw ); ?>><?php echo esc_html( ucfirst( $gw ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="status">
						<option value=""><?php esc_html_e( 'All Statuses', 'kmbk-member-engine' ); ?></option>
						<?php foreach ( array( 'completed', 'pending', 'failed', 'refunded' ) as $st ) : ?>
							<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $f_status, $st ); ?>><?php echo esc_html( ucfirst( $st ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'kmbk-member-engine' ); ?></button>
				</form>
				<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Export CSV', 'kmbk-member-engine' ); ?></a>
			</div>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Invoice', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Member', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Plan', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Gateway', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Status', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Date', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'kmbk-member-engine' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'No payment transactions recorded yet.', 'kmbk-member-engine' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $p ) : ?>
							<?php
							$user    = get_userdata( $p->user_id );
							$plan    = $plans_by_id[ $p->plan_id ] ?? null;
							$inv_url = wp_nonce_url( add_query_arg( 'kmbkmb_invoice', (int) $p->id, home_url( '/' ) ), 'kmbkmb_invoice_' . (int) $p->id );
							?>
							<tr>
								<td><code><?php echo esc_html( (string) $p->invoice_number ); ?></code></td>
								<td><?php echo esc_html( $user ? $user->user_email : 'User #' . $p->user_id ); ?></td>
								<td>
									<?php echo esc_html( $plan ? $plan->name : '#' . $p->plan_id ); ?>
									<?php if ( ! empty( $p->coupon_code ) ) : ?>
										<br /><small style="color:#059669;"><?php echo esc_html( __( 'Coupon: ', 'kmbk-member-engine' ) . $p->coupon_code ); ?></small>
									<?php endif; ?>
								</td>
								<td><strong><?php echo esc_html( kmbk_member_engine()->format_price( (float) $p->amount, (string) $p->currency ) ); ?></strong></td>
								<td><?php echo esc_html( ucfirst( (string) $p->gateway ) ); ?></td>
								<td><span class="kmbkmb-status kmbkmb-status--<?php echo esc_attr( sanitize_html_class( (string) $p->status ) ); ?>"><?php echo esc_html( ucfirst( (string) $p->status ) ); ?></span></td>
								<td><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $p->created_at ) ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( $inv_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Invoice', 'kmbk-member-engine' ); ?></a>
									<?php if ( 'pending' === $p->status ) : ?>
										| <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=kmbk-member-engine-payments&kmbkmb_approve_payment=' . $p->id ), 'kmbkmb_approve_payment_' . $p->id ) ); ?>" style="color:#059669;font-weight:600;"><?php esc_html_e( 'Mark Paid', 'kmbk-member-engine' ); ?></a>
									<?php endif; ?>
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
							<a class="button <?php echo $i === $paged ? 'button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'kmbk-member-engine-payments', 's' => $search, 'gateway' => $f_gw, 'status' => $f_status, 'paged' => $i ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( (string) $i ); ?></a>
						<?php endfor; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
