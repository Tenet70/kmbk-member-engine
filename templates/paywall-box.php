<?php
/**
 * Paywall / Restricted Content Box Template.
 *
 * Override by copying to: your-theme/membercraft/paywall-box.php
 *
 * @var string             $heading
 * @var string             $message
 * @var string             $cta_label
 * @var string             $login_label
 * @var string             $layout
 * @var array<int, object> $plans
 * @var string             $pricing_url
 * @var string             $login_url
 * @var bool               $is_logged_in
 * @var int                $post_id
 *
 * @package MemberCraft\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="mc-paywall mc-paywall--<?php echo esc_attr( sanitize_html_class( $layout ) ); ?>">
	<div class="mc-paywall-icon" aria-hidden="true">&#128274;</div>
	<h3 class="mc-paywall-heading"><?php echo esc_html( $heading ); ?></h3>
	<div class="mc-paywall-message"><?php echo wp_kses_post( wpautop( $message ) ); ?></div>

	<?php if ( ! empty( $plans ) ) : ?>
		<div class="mc-paywall-plans">
			<?php foreach ( $plans as $plan ) : ?>
				<a href="<?php echo esc_url( membercraft()->get_checkout_url( $plan->slug ) ); ?>" class="mc-btn mc-btn--primary">
					<?php
					printf(
						/* translators: 1: plan name, 2: plan price */
						esc_html__( 'Join %1$s (%2$s)', 'membercraft' ),
						esc_html( $plan->name ),
						esc_html( membercraft()->format_plan_price( $plan ) )
					);
					?>
				</a>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<div class="mc-paywall-actions">
			<a href="<?php echo esc_url( $pricing_url ); ?>" class="mc-btn mc-btn--primary">
				<?php echo esc_html( $cta_label ); ?>
			</a>
		</div>
	<?php endif; ?>

	<?php if ( ! $is_logged_in ) : ?>
		<p class="mc-paywall-login">
			<a href="<?php echo esc_url( $login_url ); ?>">
				<?php echo esc_html( $login_label ); ?>
			</a>
		</p>
	<?php endif; ?>
</div>
