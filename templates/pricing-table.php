<?php
/**
 * Pricing & Membership Join Table Template.
 *
 * Override by copying to: your-theme/membercraft/pricing-table.php
 *
 * @var array<int, object> $plans
 * @var int                $columns
 * @var string             $button_text
 * @var array<int, int>    $user_plan_ids
 *
 * @package MemberCraft\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $plans ) ) : ?>
	<div class="mc-alert mc-alert--info">
		<?php esc_html_e( 'No membership plans are currently available.', 'membercraft' ); ?>
	</div>
	<?php
	return;
endif;
?>

<div class="mc-pricing-grid mc-pricing-grid--cols-<?php echo esc_attr( (string) $columns ); ?>">
	<?php foreach ( $plans as $plan ) : ?>
		<?php
		$is_current = in_array( (int) $plan->id, $user_plan_ids, true );
		$card_class = 'mc-plan-card' . ( ! empty( $plan->is_featured ) ? ' mc-plan-card--featured' : '' );
		?>
		<div class="<?php echo esc_attr( $card_class ); ?>">
			<?php if ( ! empty( $plan->badge_text ) ) : ?>
				<span class="mc-plan-badge"><?php echo esc_html( (string) $plan->badge_text ); ?></span>
			<?php endif; ?>

			<div class="mc-plan-header">
				<h3 class="mc-plan-name"><?php echo esc_html( $plan->name ); ?></h3>
				<div class="mc-plan-price"><?php echo esc_html( membercraft()->format_plan_price( $plan ) ); ?></div>
				<?php if ( (int) $plan->trial_days > 0 && 'recurring' === $plan->type ) : ?>
					<div class="mc-plan-trial">
						<?php
						printf(
							/* translators: %d: trial days */
							esc_html__( 'Includes %d-day free trial', 'membercraft' ),
							(int) $plan->trial_days
						);
						?>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $plan->description ) ) : ?>
				<div class="mc-plan-description">
					<?php echo wp_kses_post( wpautop( $plan->description ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $plan->features ) ) : ?>
				<ul class="mc-plan-features">
					<?php foreach ( $plan->features as $feature ) : ?>
						<li><?php echo esc_html( (string) $feature ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<div class="mc-plan-footer">
				<?php if ( $is_current ) : ?>
					<a href="<?php echo esc_url( membercraft()->get_account_url() ); ?>" class="mc-btn mc-btn--secondary mc-btn--full">
						<?php esc_html_e( 'Current Plan — Manage', 'membercraft' ); ?>
					</a>
				<?php else : ?>
					<a href="<?php echo esc_url( membercraft()->get_checkout_url( $plan->slug ) ); ?>" class="mc-btn mc-btn--primary mc-btn--full">
						<?php echo esc_html( $button_text ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
	<?php endforeach; ?>
</div>
