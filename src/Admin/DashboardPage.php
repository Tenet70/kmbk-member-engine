<?php
/**
 * MemberCraft Admin Dashboard Page.
 *
 * @package MemberCraft\Admin
 */

declare(strict_types=1);

namespace MemberCraft\Admin;

use MemberCraft\Database\MembershipRepository;
use MemberCraft\Database\PaymentRepository;
use MemberCraft\Database\PlanRepository;
use MemberCraft\Gateways\GatewayManager;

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
		$has_pages       = (int) membercraft()->get_setting( 'pricing_page_id', 0 ) > 0
			&& (int) membercraft()->get_setting( 'checkout_page_id', 0 ) > 0
			&& (int) membercraft()->get_setting( 'account_page_id', 0 ) > 0;
		?>
		<div class="wrap mc-admin-wrap">
			<?php
			AdminMenu::render_brand_header(
				__( 'MemberCraft Dashboard', 'membercraft' ),
				__( 'Manage free and paid memberships, protected pages, and payment gateways.', 'membercraft' )
			);
			?>

			<div class="mc-admin-stats">
				<div class="mc-stat-card">
					<span class="mc-stat-label"><?php esc_html_e( 'Active Memberships', 'membercraft' ); ?></span>
					<strong class="mc-stat-value"><?php echo esc_html( (string) $active_members ); ?></strong>
				</div>
				<div class="mc-stat-card">
					<span class="mc-stat-label"><?php esc_html_e( 'Pending Approvals', 'membercraft' ); ?></span>
					<strong class="mc-stat-value"><?php echo esc_html( (string) $pending_members ); ?></strong>
				</div>
				<div class="mc-stat-card">
					<span class="mc-stat-label"><?php esc_html_e( 'Active Plans', 'membercraft' ); ?></span>
					<strong class="mc-stat-value"><?php echo esc_html( (string) $total_plans ); ?></strong>
				</div>
				<div class="mc-stat-card">
					<span class="mc-stat-label"><?php esc_html_e( 'Total Revenue', 'membercraft' ); ?></span>
					<strong class="mc-stat-value"><?php echo esc_html( membercraft()->format_price( $total_revenue ) ); ?></strong>
				</div>
			</div>

			<div class="mc-admin-grid-2">
				<div class="mc-admin-panel">
					<h2><?php esc_html_e( 'Quick Setup Checklist', 'membercraft' ); ?></h2>
					<ul class="mc-checklist">
						<li class="<?php echo $has_pages ? 'is-done' : ''; ?>">
							<strong><?php esc_html_e( '1. Create Core Membership Pages', 'membercraft' ); ?></strong>
							<p>
								<?php esc_html_e( 'Set up Pricing, Checkout, Account, and Login pages (or auto-generate them in 1 click under Settings).', 'membercraft' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-settings&tab=general' ) ); ?>"><?php esc_html_e( 'Configure Pages →', 'membercraft' ); ?></a>
							</p>
						</li>
						<li class="<?php echo $total_plans > 0 ? 'is-done' : ''; ?>">
							<strong><?php esc_html_e( '2. Create Free & Paid Plans', 'membercraft' ); ?></strong>
							<p>
								<?php esc_html_e( 'Define your free tiers, one-time passes, or recurring subscriptions.', 'membercraft' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-plans' ) ); ?>"><?php esc_html_e( 'Manage Plans →', 'membercraft' ); ?></a>
							</p>
						</li>
						<li class="<?php echo ! empty( $paid_gateways ) ? 'is-done' : ''; ?>">
							<strong><?php esc_html_e( '3. Connect Stripe, PayPal, or Square', 'membercraft' ); ?></strong>
							<p>
								<?php esc_html_e( 'Enable one or all payment gateways and paste your API credentials.', 'membercraft' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-settings&tab=gateways' ) ); ?>"><?php esc_html_e( 'Payment Gateways →', 'membercraft' ); ?></a>
							</p>
						</li>
						<li>
							<strong><?php esc_html_e( '4. Customize Branding & Gate Pages', 'membercraft' ); ?></strong>
							<p>
								<?php esc_html_e( 'Match your site colors and protect any page/post via the "MemberCraft" sidebar meta box.', 'membercraft' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=membercraft-settings&tab=styling' ) ); ?>"><?php esc_html_e( 'Customize Styling →', 'membercraft' ); ?></a>
							</p>
						</li>
					</ul>
				</div>

				<div class="mc-admin-panel">
					<h2><?php esc_html_e( 'Shortcodes & Blocks Reference', 'membercraft' ); ?></h2>
					<p><?php esc_html_e( 'Drop these shortcodes (or use the native MemberCraft Gutenberg blocks) on any page:', 'membercraft' ); ?></p>
					<table class="widefat striped">
						<tbody>
							<tr>
								<td><code>[membercraft_pricing]</code></td>
								<td><?php esc_html_e( 'Responsive pricing & join table for all active plans', 'membercraft' ); ?></td>
							</tr>
							<tr>
								<td><code>[membercraft_checkout]</code></td>
								<td><?php esc_html_e( 'Checkout & signup form (supports plan="pro" attribute)', 'membercraft' ); ?></td>
							</tr>
							<tr>
								<td><code>[membercraft_account]</code></td>
								<td><?php esc_html_e( 'Member dashboard, billing portal & payment history', 'membercraft' ); ?></td>
							</tr>
							<tr>
								<td><code>[membercraft_profile]</code></td>
								<td><?php esc_html_e( 'Custom member profile editor (replaces default WP profile)', 'membercraft' ); ?></td>
							</tr>
							<tr>
								<td><code>[membercraft_login]</code></td>
								<td><?php esc_html_e( 'Branded member login form', 'membercraft' ); ?></td>
							</tr>
							<tr>
								<td><code>[membercraft_restrict plans="pro"]...[/membercraft_restrict]</code></td>
								<td><?php esc_html_e( 'Lock part of any page or post inline', 'membercraft' ); ?></td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}
