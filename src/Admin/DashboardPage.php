<?php
/**
 * KMBK Member Engine Admin Dashboard Page.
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
		$active_members  = $this->memberships->count( 'active' );
		$pending_members = $this->memberships->count( 'pending' );
		$total_plans     = count( $this->plans->all( array( 'status' => 'active' ) ) );
		$total_revenue   = $this->payments->total_revenue();
		$paid_gateways   = $this->gateways->get_available_paid_gateways();
		$has_pages       = (int) kmbk_member_engine()->get_setting( 'pricing_page_id', 0 ) > 0
			&& (int) kmbk_member_engine()->get_setting( 'checkout_page_id', 0 ) > 0
			&& (int) kmbk_member_engine()->get_setting( 'account_page_id', 0 ) > 0;
		?>
		<div class="wrap kmbkmb-admin-wrap">
			<?php
			AdminMenu::render_brand_header(
				__( 'KMBK Member Engine Dashboard', 'kmbk-member-engine' ),
				__( 'Manage free and paid memberships, protected pages, and payment gateways.', 'kmbk-member-engine' )
			);
			?>

			<div class="kmbkmb-admin-stats">
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( 'Active Memberships', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( (string) $active_members ); ?></strong>
				</div>
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( 'Pending Approvals', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( (string) $pending_members ); ?></strong>
				</div>
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( 'Active Plans', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( (string) $total_plans ); ?></strong>
				</div>
				<div class="kmbkmb-stat-card">
					<span class="kmbkmb-stat-label"><?php esc_html_e( 'Total Revenue', 'kmbk-member-engine' ); ?></span>
					<strong class="kmbkmb-stat-value"><?php echo esc_html( kmbk_member_engine()->format_price( $total_revenue ) ); ?></strong>
				</div>
			</div>

			<div class="kmbkmb-admin-grid-2">
				<div class="kmbkmb-admin-panel">
					<h2><?php esc_html_e( 'Quick Setup Checklist', 'kmbk-member-engine' ); ?></h2>
					<ul class="kmbkmb-checklist">
						<li class="<?php echo $has_pages ? 'is-done' : ''; ?>">
							<strong><?php esc_html_e( '1. Create Core Membership Pages', 'kmbk-member-engine' ); ?></strong>
							<p>
								<?php esc_html_e( 'Set up Pricing, Checkout, Account, and Login pages (or auto-generate them in 1 click under Settings).', 'kmbk-member-engine' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-settings&tab=general' ) ); ?>"><?php esc_html_e( 'Configure Pages →', 'kmbk-member-engine' ); ?></a>
							</p>
						</li>
						<li class="<?php echo $total_plans > 0 ? 'is-done' : ''; ?>">
							<strong><?php esc_html_e( '2. Create Free & Paid Plans', 'kmbk-member-engine' ); ?></strong>
							<p>
								<?php esc_html_e( 'Define your free tiers, one-time passes, or recurring subscriptions.', 'kmbk-member-engine' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-plans' ) ); ?>"><?php esc_html_e( 'Manage Plans →', 'kmbk-member-engine' ); ?></a>
							</p>
						</li>
						<li class="<?php echo ! empty( $paid_gateways ) ? 'is-done' : ''; ?>">
							<strong><?php esc_html_e( '3. Connect Stripe, PayPal, or Square', 'kmbk-member-engine' ); ?></strong>
							<p>
								<?php esc_html_e( 'Enable one or all payment gateways and paste your API credentials.', 'kmbk-member-engine' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-settings&tab=gateways' ) ); ?>"><?php esc_html_e( 'Payment Gateways →', 'kmbk-member-engine' ); ?></a>
							</p>
						</li>
						<li>
							<strong><?php esc_html_e( '4. Customize Branding & Gate Pages', 'kmbk-member-engine' ); ?></strong>
							<p>
								<?php esc_html_e( 'Match your site colors and protect any page/post via the "KMBK Member Engine" sidebar meta box.', 'kmbk-member-engine' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-member-engine-settings&tab=styling' ) ); ?>"><?php esc_html_e( 'Customize Styling →', 'kmbk-member-engine' ); ?></a>
							</p>
						</li>
					</ul>
				</div>

				<div class="kmbkmb-admin-panel">
					<h2><?php esc_html_e( 'Shortcodes & Blocks Reference', 'kmbk-member-engine' ); ?></h2>
					<p><?php esc_html_e( 'Drop these shortcodes (or use the native KMBK Member Engine Gutenberg blocks) on any page:', 'kmbk-member-engine' ); ?></p>
					<table class="widefat striped">
						<tbody>
							<tr>
								<td><code>[kmbk_member_engine_pricing]</code></td>
								<td><?php esc_html_e( 'Responsive pricing & join table for all active plans', 'kmbk-member-engine' ); ?></td>
							</tr>
							<tr>
								<td><code>[kmbk_member_engine_checkout]</code></td>
								<td><?php esc_html_e( 'Checkout & signup form (supports plan="pro" attribute)', 'kmbk-member-engine' ); ?></td>
							</tr>
							<tr>
								<td><code>[kmbk_member_engine_account]</code></td>
								<td><?php esc_html_e( 'Member dashboard, billing portal & payment history', 'kmbk-member-engine' ); ?></td>
							</tr>
							<tr>
								<td><code>[kmbk_member_engine_profile]</code></td>
								<td><?php esc_html_e( 'Custom member profile editor (replaces default WP profile)', 'kmbk-member-engine' ); ?></td>
							</tr>
							<tr>
								<td><code>[kmbk_member_engine_login]</code></td>
								<td><?php esc_html_e( 'Branded member login form', 'kmbk-member-engine' ); ?></td>
							</tr>
							<tr>
								<td><code>[kmbk_member_engine_restrict plans="pro"]...[/kmbk_member_engine_restrict]</code></td>
								<td><?php esc_html_e( 'Lock part of any page or post inline', 'kmbk-member-engine' ); ?></td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}
