<?php
/**
 * Admin Payments Ledger Page.
 *
 * @package KMBKMemberEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Admin;

use KMBKMemberEngine\Database\PaymentRepository;
use KMBKMemberEngine\Database\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentsPage {

	private PlanRepository $plans;
	private PaymentRepository $payments;

	public function __construct( PlanRepository $plans, PaymentRepository $payments ) {
		$this->plans    = $plans;
		$this->payments = $payments;
	}

	public function render(): void {
		$rows        = $this->payments->query( array( 'limit' => 100 ) );
		$plans_by_id = array();
		foreach ( $this->plans->all() as $p ) {
			$plans_by_id[ $p->id ] = $p;
		}
		?>
		<div class="wrap kmbkmb-admin-wrap">
			<?php AdminMenu::render_brand_header( __( 'Payments', 'kmbk-member-engine' ) ); ?>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ID', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Member', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Plan', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Gateway', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Transaction ID', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Status', 'kmbk-member-engine' ); ?></th>
						<th><?php esc_html_e( 'Date', 'kmbk-member-engine' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'No payment transactions recorded yet.', 'kmbk-member-engine' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $p ) : ?>
							<?php
							$user = get_userdata( $p->user_id );
							$plan = $plans_by_id[ $p->plan_id ] ?? null;
							?>
							<tr>
								<td>#<?php echo esc_html( (string) $p->id ); ?></td>
								<td><?php echo esc_html( $user ? $user->user_email : 'User #' . $p->user_id ); ?></td>
								<td><?php echo esc_html( $plan ? $plan->name : '#' . $p->plan_id ); ?></td>
								<td><strong><?php echo esc_html( kmbk_member_engine()->format_price( (float) $p->amount, (string) $p->currency ) ); ?></strong></td>
								<td><?php echo esc_html( ucfirst( (string) $p->gateway ) ); ?></td>
								<td><code><?php echo esc_html( (string) ( $p->gateway_transaction_id ?: '—' ) ); ?></code></td>
								<td><span class="kmbkmb-status kmbkmb-status--<?php echo esc_attr( sanitize_html_class( (string) $p->status ) ); ?>"><?php echo esc_html( ucfirst( (string) $p->status ) ); ?></span></td>
								<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( (string) $p->created_at ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
