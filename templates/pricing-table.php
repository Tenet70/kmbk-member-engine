<?php
/**
 * Pricing & Membership Join Table Template.
 *
 * Override by copying to: your-theme/kmbk-member-engine/pricing-table.php
 *
 * @var array<int, object> $plans
 * @var int                $columns
 * @var string             $button_text
 * @var array<int, int>    $user_plan_ids
 *
 * @package KMBKMemberEngine\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $plans ) ) : ?>
	<div class="kmbkmb-alert kmbkmb-alert--info">
		<?php esc_html_e( 'No membership plans are currently available.', 'kmbk-member-engine' ); ?>
	</div>
	<?php
	return;
endif;
?>

<div class="kmbkmb-pricing-grid kmbkmb-pricing-grid--cols-<?php echo esc_attr( (string) $columns ); ?>">
	<?php foreach ( $plans as $plan ) : ?>
		<?php
		$is_current = in_array( (int) $plan->id, $user_plan_ids, true );
		$card_class = 'kmbkmb-plan-card' . ( ! empty( $plan->is_featured ) ? ' kmbkmb-plan-card--featured' : '' );
		?>
		<div class="<?php echo esc_attr( $card_class ); ?>">
			<?php if ( ! empty( $plan->badge_text ) ) : ?>
				<span class="kmbkmb-plan-badge"><?php echo esc_html( (string) $plan->badge_text ); ?></span>
			<?php endif; ?>

			<div class="kmbkmb-plan-header">
				<h3 class="kmbkmb-plan-name"><?php echo esc_html( $plan->name ); ?></h3>
				<div class="kmbkmb-plan-price"><?php echo esc_html( kmbk_member_engine()->format_plan_price( $plan ) ); ?></div>
				<?php if ( (int) $plan->trial_days > 0 && 'recurring' === $plan->type ) : ?>
					<div class="kmbkmb-plan-trial">
						<?php
						printf(
							/* translators: %d: trial days */
							esc_html__( 'Includes %d-day free trial', 'kmbk-member-engine' ),
							(int) $plan->trial_days
						);
						?>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $plan->description ) ) : ?>
				<div class="kmbkmb-plan-description">
					<?php echo wp_kses_post( wpautop( $plan->description ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $plan->features ) ) : ?>
				<ul class="kmbkmb-plan-features">
					<?php foreach ( $plan->features as $feature ) : ?>
						<li><?php echo esc_html( (string) $feature ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<div class="kmbkmb-plan-footer">
				<?php if ( $is_current ) : ?>
					<a href="<?php echo esc_url( kmbk_member_engine()->get_account_url() ); ?>" class="kmbkmb-btn kmbkmb-btn--secondary kmbkmb-btn--full">
						<?php esc_html_e( 'Current Plan — Manage', 'kmbk-member-engine' ); ?>
					</a>
				<?php else : ?>
					<a href="<?php echo esc_url( kmbk_member_engine()->get_checkout_url( $plan->slug ) ); ?>" class="kmbkmb-btn kmbkmb-btn--primary kmbkmb-btn--full">
						<?php echo esc_html( $button_text ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
	<?php endforeach; ?>
</div>
