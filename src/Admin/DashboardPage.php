<?php
/**
 * KMBK Member Engine Admin Dashboard & MRR / Churn Analytics Page.
 *
 * @package KMBKMemberEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMemberEngine\Admin;

use KMBKMemberEngine\Database\MembershipRepository;
use KMBKMemberEngine\Database\PaymentRepository;
use KMBKMemberEngine\Database\PlanRepository;
use KMBKMemberEngine\Gateways\GatewayManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DashboardPage {

	private PlanRepository $plans;
	private MembershipRepository $memberships;
	private PaymentRepository $payments;
	private GatewayManager $gateways;

	public function __construct(
		PlanRepository $plans,
		MembershipRepository $memberships,
		PaymentRepository $payments,
		GatewayManager $gateways
	) {
		$this->plans       = $plans;
		$this->memberships = $memberships;
		$this->payments    = $payments;
		$this->gateways    = $gateways;
	}

	public function render(): void {
		$active_members  = $this->memberships->count( 'active' ) + $this->memberships->count( 'trialing' );
		$pending_members = $this->memberships->count( 'pending' );
		$all_plans       = $this->plans->all( array( 'status' => 'active' ) );
		$total_plans     = count( $all_plans );
		$total_revenue   = $this->payments->total_revenue();
		$since_30d       = gmdate( 'Y-m-d H:i:s', time() - ( 30 * DAY_IN_SECONDS ) );
		$rev_30d         = $this->payments->revenue_since( $since_30d );
		$mrr             = $this->payments->calculate_mrr();
		$churn_30d       = $this->memberships->count_canceled_since( $since_30d );
		$series          = $this->payments->monthly_revenue_series( 6 );
		$counts_by_plan  = $this->memberships->active_counts_by_plan();
		$paid_gateways   = $this->gateways->get_available_paid_gateways();
		$has_pages       = (int) kmbk_member_engine()->get_setting( 'pricing_page_id', 0 ) > 0
			&& (int) kmbk_member_engine()->get_setting( 'checkout_page_id', 0 ) > 0
			&& (int) kmbk_member_engine()->get_setting( 'account_page_id', 0 ) > 0;

		$max_month = 1.0;
		foreach ( $series as $pt ) {
			if ( $pt['total'] > $max_month ) {
				$max_month = $pt['total'];
			}
		}
		?>
		<div class="wrap kmbkmb-admin-wrap">
			<?php
			AdminMenu::render_brand_header(
				__( 'KMBK Member Engine Dashboard', 'kmbk-member-engine' ),
				__( 'Monitor MRR, revenue, active members, churn, and protected content across your site.', 'kmbk-member-engine' )
			);
			?>

			<div class="kmbkmb-admin-stats" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));">
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( 'Active Members', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( (string) $active_members ); ?></strong>
				</div>
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( 'Estimated MRR', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( $mrr > 0 ? kmbk_member_engine()->format_price( $mrr ) : '$0.00' ); ?></strong>
				</div>
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( 'Revenue (30 Days)', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( $rev_30d > 0 ? kmbk_member_engine()->format_price( $rev_30d ) : '$0.00' ); ?></strong>
				</div>
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( 'Total Revenue', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( $total_revenue > 0 ? kmbk_member_engine()->format_price( $total_revenue ) : '$0.00' ); ?></strong>
				</div>
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( 'Pending Approvals', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( (string) $pending_members ); ?></strong>
				</div>
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( '30-Day Cancellations', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( (string) $churn_30d ); ?></strong>
				</div>
			</div>

			<div class="kmbkmb-admin-grid-2" style="margin-bottom:20px;">
				<div class="kmbkmb-admin-panel">
					<h2><?php esc_html_e( '6-Month Revenue Trend', 'kmbk-member-engine' ); ?></h2>
					<div style="display:flex;align-items:flex-end;gap:14px;height:150px;padding:18px 8px 6px;border-bottom:1px solid #e5e7eb;">
						<?php foreach ( $series as $pt ) : ?>
							<?php $pct = $pt['total'] > 0 ? max( 8, (int) round( ( $pt['total'] / $max_month ) * 100 ) ) : 4; ?>
							<div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;height:100%;justify-content:flex-end;">
								<span style="font-size:11px;color:#475569;font-weight:600;"><?php echo esc_html( $pt['total'] > 0 ? kmbk_member_engine()->format_price( $pt['total'] ) : '$0' ); ?></span>
								<div style="width:100%;max-width:46px;height:<?php echo esc_attr( (string) $pct ); ?>%;background:linear-gradient(180deg,#6366f1,#4f46e5);border-radius:6px 6px 0 0;"></div>
								<span style="font-size:11px;color:#64748b;"><?php echo esc_html( $pt['label'] ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="kmbkmb-admin-panel">
					<h2><?php esc_html_e( 'Active Members by Plan', 'kmbk-member-engine' ); ?></h2>
					<?php if ( empty( $all_plans ) ) : ?>
						<p class="description"><?php esc_html_e( 'Create your first membership plan to see tier breakdown here.', 'kmbk-member-engine' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Plan', 'kmbk-member-engine' ); ?></th>
									<th><?php esc_html_e( 'Price', 'kmbk-member-engine' ); ?></th>
									<th><?php esc_html_e( 'Active Members', 'kmbk-member-engine' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $all_plans as $pl ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $pl->name ); ?></strong></td>
										<td><?php echo esc_html( kmbk_member_engine()->format_plan_price( $pl ) ); ?></td>
										<td><strong><?php echo esc_html( (string) ( $counts_by_plan[ $pl->id ] ?? 0 ) ); ?></strong></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>

			<div class="kmbkmb-admin-grid-2">
				<div class="kmbkmb-admin-panel">
					<h2><?php esc_html_e( 'Quick Setup Checklist', 'kmbk-member-engine' ); ?></h2>
					<ul class="kmbkmb-checklist">
						<li class="<?php echo $has_pages ? 'is-done' : ''; ?>">
							<strong><?php esc_html_e( '1. Create Core Membership Pages', 'kmbk-member-engine' ); ?></strong>
							<p>
								<?php esc_html_e( 'Set up Pricing, Checkout, Account, Login, and Password Reset pages (or auto-generate them in 1 click).', 'kmbk-member-engine' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-settings&tab=general' ) ); ?>"><?php esc_html_e( 'Configure Pages →', 'kmbk-member-engine' ); ?></a>
							</p>
						</li>
						<li class="<?php echo $total_plans > 0 ? 'is-done' : ''; ?>">
							<strong><?php esc_html_e( '2. Create Free & Paid Plans', 'kmbk-member-engine' ); ?></strong>
							<p>
								<?php esc_html_e( 'Define free tiers, one-time/expiring passes, or recurring subscriptions with setup fees & trials.', 'kmbk-member-engine' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-plans' ) ); ?>"><?php esc_html_e( 'Manage Plans →', 'kmbk-member-engine' ); ?></a>
							</p>
						</li>
						<li class="<?php echo ! empty( $paid_gateways ) ? 'is-done' : ''; ?>">
							<strong><?php esc_html_e( '3. Connect Stripe, Offline, PayPal, or Square', 'kmbk-member-engine' ); ?></strong>
							<p>
								<?php esc_html_e( 'Enable payment gateways and configure webhook signing secrets for instant automatic renewals.', 'kmbk-member-engine' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-settings&tab=gateways' ) ); ?>"><?php esc_html_e( 'Payment Gateways →', 'kmbk-member-engine' ); ?></a>
							</p>
						</li>
						<li>
							<strong><?php esc_html_e( '4. Protect Pages, Categories & Menus', 'kmbk-member-engine' ); ?></strong>
							<p>
								<?php esc_html_e( 'Use the page sidebar box, Bulk Access Rules, or Appearance → Menus visibility rules.', 'kmbk-member-engine' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-rules' ) ); ?>"><?php esc_html_e( 'Manage Access Rules →', 'kmbk-member-engine' ); ?></a>
							</p>
						</li>
					</ul>
				</div>

				<div class="kmbkmb-admin-panel">
					<h2><?php esc_html_e( 'Shortcodes & Blocks Reference', 'kmbk-member-engine' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr><td><code>[kmbk_member_engine_pricing]</code></td><td><?php esc_html_e( 'Responsive pricing & join table', 'kmbk-member-engine' ); ?></td></tr>
							<tr><td><code>[kmbk_member_engine_checkout]</code></td><td><?php esc_html_e( 'Checkout & signup form (plan="pro")', 'kmbk-member-engine' ); ?></td></tr>
							<tr><td><code>[kmbk_member_engine_account]</code></td><td><?php esc_html_e( 'Member dashboard, portal, resume & invoices', 'kmbk-member-engine' ); ?></td></tr>
							<tr><td><code>[kmbk_member_engine_login]</code></td><td><?php esc_html_e( 'Branded member login form', 'kmbk-member-engine' ); ?></td></tr>
							<tr><td><code>[kmbk_member_engine_lost_password]</code></td><td><?php esc_html_e( 'Branded password reset form', 'kmbk-member-engine' ); ?></td></tr>
							<tr><td><code>[kmbk_member_engine_restrict plans="pro"]...[/kmbk_member_engine_restrict]</code></td><td><?php esc_html_e( 'Lock part of any page inline', 'kmbk-member-engine' ); ?></td></tr>
							<?php if ( kmbk_member_engine()->is_pro() ) : ?>
								<tr><td><code>[kmbk_member_engine_profile]</code></td><td><?php esc_html_e( 'Custom member profile editor (Pro)', 'kmbk-member-engine' ); ?></td></tr>
								<tr><td><code>[kmbk_member_engine_directory]</code></td><td><?php esc_html_e( 'Searchable member directory (Pro)', 'kmbk-member-engine' ); ?></td></tr>
								<tr><td><code>[kmbk_member_engine_downloads]</code></td><td><?php esc_html_e( 'Protected member file downloads (Pro)', 'kmbk-member-engine' ); ?></td></tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}
