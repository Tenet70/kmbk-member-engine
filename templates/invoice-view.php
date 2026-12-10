<?php
/**
 * Printable Member Invoice / Payment Receipt View.
 *
 * @var object        $payment
 * @var \WP_User|false $user
 * @var object|null   $plan
 *
 * @package KMBKMemberEngine\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$style        = kmbk_member_engine()->get_style_settings();
$primary      = sanitize_hex_color( (string) ( $style['primary_color'] ?? '#4f46e5' ) ) ?: '#4f46e5';
$company_name = (string) kmbk_member_engine()->get_setting( 'invoice_company_name', get_bloginfo( 'name' ) );
$company_addr = (string) kmbk_member_engine()->get_setting( 'invoice_company_address', '' );
$tax_id       = (string) kmbk_member_engine()->get_setting( 'invoice_tax_id', '' );
$inv_num      = (string) ( $payment->invoice_number ?: 'INV-' . $payment->id );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title><?php echo esc_html( $inv_num . ' — ' . $company_name ); ?></title>
	<style>
		body { margin: 0; padding: 32px 16px; background: #f1f5f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #0f172a; }
		.inv-sheet { max-width: 740px; margin: 0 auto; background: #fff; border-radius: 14px; border: 1px solid #e2e8f0; padding: 40px; box-shadow: 0 12px 30px rgba(15,23,42,0.06); }
		.inv-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; border-bottom: 2px solid <?php echo esc_attr( $primary ); ?>; padding-bottom: 22px; margin-bottom: 26px; }
		.inv-brand h1 { margin: 0 0 6px; font-size: 22px; color: #0f172a; }
		.inv-brand p { margin: 0; font-size: 13px; color: #64748b; white-space: pre-line; }
		.inv-meta { text-align: right; }
		.inv-meta h2 { margin: 0 0 6px; font-size: 18px; color: <?php echo esc_attr( $primary ); ?>; text-transform: uppercase; letter-spacing: 0.04em; }
		.inv-meta div { font-size: 13px; color: #475569; margin-bottom: 3px; }
		.inv-billto { margin-bottom: 26px; font-size: 14px; }
		.inv-billto strong { display: block; font-size: 11px; text-transform: uppercase; letter-spacing: 0.06em; color: #64748b; margin-bottom: 6px; }
		table { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
		th { text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; border-bottom: 1px solid #cbd5e1; padding: 10px 8px; }
		td { padding: 14px 8px; border-bottom: 1px solid #f1f5f9; font-size: 14px; }
		.num { text-align: right; }
		.inv-totals { max-width: 280px; margin-left: auto; }
		.inv-totals-row { display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; color: #475569; }
		.inv-totals-row.grand { border-top: 2px solid #0f172a; margin-top: 8px; padding-top: 10px; font-size: 17px; font-weight: 800; color: #0f172a; }
		.inv-actions { text-align: center; margin-top: 28px; }
		.inv-print-btn { background: <?php echo esc_attr( $primary ); ?>; color: #fff; border: none; padding: 10px 22px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; }
		@media print { body { background: #fff; padding: 0; } .inv-sheet { border: none; box-shadow: none; padding: 0; } .inv-actions { display: none; } }
	</style>
</head>
<body>
	<div class="inv-sheet">
		<div class="inv-head">
			<div class="inv-brand">
				<h1><?php echo esc_html( $company_name ); ?></h1>
				<?php if ( '' !== $company_addr ) : ?>
					<p><?php echo esc_html( $company_addr ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $tax_id ) : ?>
					<p><?php echo esc_html( __( 'Tax / VAT ID: ', 'kmbk-member-engine' ) . $tax_id ); ?></p>
				<?php endif; ?>
			</div>
			<div class="inv-meta">
				<h2><?php esc_html_e( 'Receipt / Invoice', 'kmbk-member-engine' ); ?></h2>
				<div><strong><?php echo esc_html( $inv_num ); ?></strong></div>
				<div><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $payment->created_at ) ) ); ?></div>
				<div><?php echo esc_html( __( 'Status: ', 'kmbk-member-engine' ) . ucfirst( (string) $payment->status ) ); ?></div>
			</div>
		</div>

		<div class="inv-billto">
			<strong><?php esc_html_e( 'Billed To', 'kmbk-member-engine' ); ?></strong>
			<?php if ( $user ) : ?>
				<div><?php echo esc_html( $user->display_name ); ?></div>
				<div><?php echo esc_html( $user->user_email ); ?></div>
			<?php else : ?>
				<div><?php echo esc_html( 'User #' . $payment->user_id ); ?></div>
			<?php endif; ?>
		</div>

		<table>
			<thead>
				<tr>
					<th><?php esc_html_e( 'Description', 'kmbk-member-engine' ); ?></th>
					<th><?php esc_html_e( 'Method', 'kmbk-member-engine' ); ?></th>
					<th><?php esc_html_e( 'Transaction ID', 'kmbk-member-engine' ); ?></th>
					<th class="num"><?php esc_html_e( 'Amount', 'kmbk-member-engine' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><strong><?php echo esc_html( $plan ? $plan->name : __( 'Membership Plan', 'kmbk-member-engine' ) ); ?></strong></td>
					<td><?php echo esc_html( ucfirst( (string) $payment->gateway ) ); ?></td>
					<td><code><?php echo esc_html( (string) ( $payment->gateway_transaction_id ?: '—' ) ); ?></code></td>
					<td class="num"><?php echo esc_html( kmbk_member_engine()->format_price( (float) $payment->subtotal, (string) $payment->currency ) ); ?></td>
				</tr>
			</tbody>
		</table>

		<div class="inv-totals">
			<div class="inv-totals-row">
				<span><?php esc_html_e( 'Subtotal', 'kmbk-member-engine' ); ?></span>
				<span><?php echo esc_html( kmbk_member_engine()->format_price( (float) $payment->subtotal, (string) $payment->currency ) ); ?></span>
			</div>
			<?php if ( (float) $payment->discount_amount > 0 ) : ?>
				<div class="inv-totals-row">
					<span><?php echo esc_html( __( 'Discount', 'kmbk-member-engine' ) . ( ! empty( $payment->coupon_code ) ? ' (' . $payment->coupon_code . ')' : '' ) ); ?></span>
					<span>-<?php echo esc_html( kmbk_member_engine()->format_price( (float) $payment->discount_amount, (string) $payment->currency ) ); ?></span>
				</div>
			<?php endif; ?>
			<?php if ( (float) $payment->tax_amount > 0 ) : ?>
				<div class="inv-totals-row">
					<span><?php esc_html_e( 'Tax', 'kmbk-member-engine' ); ?></span>
					<span><?php echo esc_html( kmbk_member_engine()->format_price( (float) $payment->tax_amount, (string) $payment->currency ) ); ?></span>
				</div>
			<?php endif; ?>
			<div class="inv-totals-row grand">
				<span><?php esc_html_e( 'Total Paid', 'kmbk-member-engine' ); ?></span>
				<span><?php echo esc_html( kmbk_member_engine()->format_price( (float) $payment->amount, (string) $payment->currency ) ); ?></span>
			</div>
		</div>

		<div class="inv-actions">
			<button type="button" class="inv-print-btn" onclick="window.print();"><?php esc_html_e( 'Print / Save PDF', 'kmbk-member-engine' ); ?></button>
		</div>
	</div>
</body>
</html>
