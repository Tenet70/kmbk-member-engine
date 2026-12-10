<?php
/**
 * Checkout & Membership Join Form Template.
 *
 * Override by copying to: your-theme/kmbk-member-engine/checkout-form.php
 *
 * @var object|null                         $plan
 * @var array<int, object>                  $all_plans
 * @var array<string, \KMBKMemberEngine\Gateways\GatewayInterface> $paid_gateways
 * @var array<int, array<string, mixed>>    $custom_fields
 * @var array<int, string>                  $errors
 * @var array<int, string>                  $notices
 * @var bool                                $is_logged_in
 * @var \WP_User                            $current_user
 *
 * @package KMBKMemberEngine\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! $plan ) : ?>
	<div class="kmbkmb-alert kmbkmb-alert--info">
		<?php esc_html_e( 'Please select a membership plan first.', 'kmbk-member-engine' ); ?>
		<a href="<?php echo esc_url( kmbk_member_engine()->get_pricing_url() ); ?>"><?php esc_html_e( 'View plans', 'kmbk-member-engine' ); ?></a>
	</div>
	<?php
	return;
endif;

$is_free = ( 'free' === $plan->type || (float) $plan->price <= 0 );
?>

<div class="kmbkmb-checkout-wrap">
	<?php foreach ( $errors as $err ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--error"><?php echo esc_html( $err ); ?></div>
	<?php endforeach; ?>

	<?php foreach ( $notices as $notice ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--success"><?php echo esc_html( $notice ); ?></div>
	<?php endforeach; ?>

	<div class="kmbkmb-card kmbkmb-checkout-card">
		<div class="kmbkmb-checkout-summary">
			<div>
				<span class="kmbkmb-kicker"><?php esc_html_e( 'Selected Membership', 'kmbk-member-engine' ); ?></span>
				<h2 class="kmbkmb-checkout-plan-title"><?php echo esc_html( $plan->name ); ?></h2>
			</div>
			<div class="kmbkmb-checkout-plan-price">
				<?php echo esc_html( kmbk_member_engine()->format_plan_price( $plan ) ); ?>
			</div>
		</div>

		<?php if ( count( $all_plans ) > 1 ) : ?>
			<div class="kmbkmb-plan-switcher">
				<label for="kmbkmb-switch-plan"><?php esc_html_e( 'Switch plan:', 'kmbk-member-engine' ); ?></label>
				<select id="kmbkmb-switch-plan" class="kmbkmb-input kmbkmb-plan-switch-select">
					<?php foreach ( $all_plans as $option_plan ) : ?>
						<option value="<?php echo esc_url( kmbk_member_engine()->get_checkout_url( $option_plan->slug ) ); ?>" <?php selected( $option_plan->id, $plan->id ); ?>>
							<?php echo esc_html( $option_plan->name . ' — ' . kmbk_member_engine()->format_plan_price( $option_plan ) ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>

		<form method="post" class="kmbkmb-form">
			<?php wp_nonce_field( 'kmbkmb_checkout', 'kmbkmb_checkout_nonce' ); ?>
			<input type="hidden" name="kmbkmb_action" value="checkout" />
			<input type="hidden" name="kmbkmb_plan_id" value="<?php echo esc_attr( (string) $plan->id ); ?>" />
			<input type="text" name="kmbkmb_hp_company" value="" style="display:none !important;" tabindex="-1" autocomplete="off" aria-hidden="true" />

			<?php if ( $is_logged_in ) : ?>
				<div class="kmbkmb-logged-in-banner">
					<?php
					printf(
						/* translators: 1: user name, 2: email */
						esc_html__( 'Joining as %1$s (%2$s)', 'kmbk-member-engine' ),
						'<strong>' . esc_html( $current_user->display_name ) . '</strong>',
						esc_html( $current_user->user_email )
					);
					?>
				</div>
			<?php else : ?>
				<fieldset class="kmbkmb-fieldset">
					<legend><?php esc_html_e( 'Create Your Account', 'kmbk-member-engine' ); ?></legend>
					<p class="kmbkmb-muted-note">
						<?php esc_html_e( 'Already have an account?', 'kmbk-member-engine' ); ?>
						<a href="<?php echo esc_url( kmbk_member_engine()->get_login_url( kmbk_member_engine()->get_checkout_url( $plan->slug ) ) ); ?>">
							<?php esc_html_e( 'Log in here', 'kmbk-member-engine' ); ?>
						</a>
					</p>

					<div class="kmbkmb-field">
						<label for="kmbkmb_name"><?php esc_html_e( 'Full Name', 'kmbk-member-engine' ); ?></label>
						<input type="text" id="kmbkmb_name" name="kmbkmb_name" class="kmbkmb-input" required />
					</div>

					<div class="kmbkmb-field">
						<label for="kmbkmb_email"><?php esc_html_e( 'Email Address', 'kmbk-member-engine' ); ?></label>
						<input type="email" id="kmbkmb_email" name="kmbkmb_email" class="kmbkmb-input" required />
					</div>

					<div class="kmbkmb-field">
						<label for="kmbkmb_password"><?php esc_html_e( 'Password (min. 8 characters)', 'kmbk-member-engine' ); ?></label>
						<input type="password" id="kmbkmb_password" name="kmbkmb_password" class="kmbkmb-input" minlength="8" required />
					</div>
				</fieldset>
			<?php endif; ?>

			<?php if ( ! empty( $custom_fields ) ) : ?>
				<fieldset class="kmbkmb-fieldset">
					<legend><?php esc_html_e( 'Member Information', 'kmbk-member-engine' ); ?></legend>
					<?php foreach ( $custom_fields as $field ) : ?>
						<?php
						$key      = sanitize_key( (string) ( $field['key'] ?? '' ) );
						$label    = (string) ( $field['label'] ?? $key );
						$type     = (string) ( $field['type'] ?? 'text' );
						$required = ! empty( $field['required'] );
						if ( '' === $key ) {
							continue;
						}
						?>
						<div class="kmbkmb-field">
							<label for="kmbkmb_field_<?php echo esc_attr( $key ); ?>">
								<?php echo esc_html( $label ); ?>
								<?php if ( $required ) : ?>
									<span class="kmbkmb-required">*</span>
								<?php endif; ?>
							</label>
							<?php if ( 'textarea' === $type ) : ?>
								<textarea id="kmbkmb_field_<?php echo esc_attr( $key ); ?>" name="kmbkmb_field_<?php echo esc_attr( $key ); ?>" class="kmbkmb-input" rows="3" <?php echo $required ? 'required' : ''; ?>></textarea>
							<?php elseif ( 'select' === $type && ! empty( $field['options'] ) ) : ?>
								<select id="kmbkmb_field_<?php echo esc_attr( $key ); ?>" name="kmbkmb_field_<?php echo esc_attr( $key ); ?>" class="kmbkmb-input" <?php echo $required ? 'required' : ''; ?>>
									<?php foreach ( explode( ',', (string) $field['options'] ) as $opt ) : ?>
										<?php $opt = trim( $opt ); ?>
										<option value="<?php echo esc_attr( $opt ); ?>"><?php echo esc_html( $opt ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php else : ?>
								<input type="<?php echo esc_attr( in_array( $type, array( 'text', 'tel', 'url', 'number' ), true ) ? $type : 'text' ); ?>" id="kmbkmb_field_<?php echo esc_attr( $key ); ?>" name="kmbkmb_field_<?php echo esc_attr( $key ); ?>" class="kmbkmb-input" <?php echo $required ? 'required' : ''; ?> />
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>

			<?php do_action( 'kmbk_member_engine_checkout_before_payment', $plan ); ?>

			<?php if ( ! $is_free ) : ?>
				<?php $tax_rate = (float) kmbk_member_engine()->get_setting( 'tax_rate', 0 ); ?>
				<?php if ( $tax_rate > 0 ) : ?>
					<p class="kmbkmb-muted-note" style="margin:0 0 12px;">
						<?php
						printf(
							/* translators: %s: tax percentage */
							esc_html__( 'Applicable tax (%s%%) will be added at checkout.', 'kmbk-member-engine' ),
							esc_html( rtrim( rtrim( number_format( $tax_rate, 2 ), '0' ), '.' ) )
						);
						?>
					</p>
				<?php endif; ?>
				<fieldset class="kmbkmb-fieldset">
					<legend><?php esc_html_e( 'Select Payment Method', 'kmbk-member-engine' ); ?></legend>
					<?php if ( empty( $paid_gateways ) ) : ?>
						<div class="kmbkmb-alert kmbkmb-alert--error">
							<?php esc_html_e( 'No payment gateways are currently configured. Please enable Stripe, Offline, PayPal, or Square in KMBK Member Engine Settings.', 'kmbk-member-engine' ); ?>
						</div>
					<?php else : ?>
						<div class="kmbkmb-gateway-list">
							<?php $first = true; ?>
							<?php foreach ( $paid_gateways as $gw_id => $gateway ) : ?>
								<label class="kmbkmb-gateway-option <?php echo $first ? 'is-selected' : ''; ?>">
									<input type="radio" name="kmbkmb_gateway" value="<?php echo esc_attr( $gw_id ); ?>" <?php checked( $first ); ?> required />
									<span class="kmbkmb-gateway-label"><?php echo esc_html( $gateway->get_label() ); ?></span>
									<span class="kmbkmb-gateway-badge"><?php echo esc_html( strtoupper( $gw_id ) ); ?></span>
								</label>
								<?php $first = false; ?>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</fieldset>
			<?php endif; ?>

			<?php do_action( 'kmbk_member_engine_checkout_before_submit', $plan ); ?>

			<button type="submit" class="kmbkmb-btn kmbkmb-btn--primary kmbkmb-btn--full kmbkmb-btn--lg" <?php echo ( ! $is_free && empty( $paid_gateways ) ) ? 'disabled' : ''; ?>>
				<?php
				if ( $is_free ) {
					esc_html_e( 'Complete Free Registration', 'kmbk-member-engine' );
				} else {
					printf(
						/* translators: %s: plan price */
						esc_html__( 'Continue to Payment — %s', 'kmbk-member-engine' ),
						esc_html( kmbk_member_engine()->format_plan_price( $plan ) )
					);
				}
				?>
			</button>
		</form>
	</div>
</div>
