<?php
/**
 * Checkout & Membership Join Form Template.
 *
 * Override by copying to: your-theme/membercraft/checkout-form.php
 *
 * @var object|null                         $plan
 * @var array<int, object>                  $all_plans
 * @var array<string, \MemberCraft\Gateways\GatewayInterface> $paid_gateways
 * @var array<int, array<string, mixed>>    $custom_fields
 * @var array<int, string>                  $errors
 * @var array<int, string>                  $notices
 * @var bool                                $is_logged_in
 * @var \WP_User                            $current_user
 *
 * @package MemberCraft\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! $plan ) : ?>
	<div class="mc-alert mc-alert--info">
		<?php esc_html_e( 'Please select a membership plan first.', 'membercraft' ); ?>
		<a href="<?php echo esc_url( membercraft()->get_pricing_url() ); ?>"><?php esc_html_e( 'View plans', 'membercraft' ); ?></a>
	</div>
	<?php
	return;
endif;

$is_free = ( 'free' === $plan->type || (float) $plan->price <= 0 );
?>

<div class="mc-checkout-wrap">
	<?php foreach ( $errors as $err ) : ?>
		<div class="mc-alert mc-alert--error"><?php echo esc_html( $err ); ?></div>
	<?php endforeach; ?>

	<?php foreach ( $notices as $notice ) : ?>
		<div class="mc-alert mc-alert--success"><?php echo esc_html( $notice ); ?></div>
	<?php endforeach; ?>

	<div class="mc-card mc-checkout-card">
		<div class="mc-checkout-summary">
			<div>
				<span class="mc-kicker"><?php esc_html_e( 'Selected Membership', 'membercraft' ); ?></span>
				<h2 class="mc-checkout-plan-title"><?php echo esc_html( $plan->name ); ?></h2>
			</div>
			<div class="mc-checkout-plan-price">
				<?php echo esc_html( membercraft()->format_plan_price( $plan ) ); ?>
			</div>
		</div>

		<?php if ( count( $all_plans ) > 1 ) : ?>
			<div class="mc-plan-switcher">
				<label for="mc-switch-plan"><?php esc_html_e( 'Switch plan:', 'membercraft' ); ?></label>
				<select id="mc-switch-plan" class="mc-input mc-plan-switch-select">
					<?php foreach ( $all_plans as $option_plan ) : ?>
						<option value="<?php echo esc_url( membercraft()->get_checkout_url( $option_plan->slug ) ); ?>" <?php selected( $option_plan->id, $plan->id ); ?>>
							<?php echo esc_html( $option_plan->name . ' — ' . membercraft()->format_plan_price( $option_plan ) ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>

		<form method="post" class="mc-form">
			<?php wp_nonce_field( 'mc_checkout', 'mc_checkout_nonce' ); ?>
			<input type="hidden" name="mc_action" value="checkout" />
			<input type="hidden" name="mc_plan_id" value="<?php echo esc_attr( (string) $plan->id ); ?>" />

			<?php if ( $is_logged_in ) : ?>
				<div class="mc-logged-in-banner">
					<?php
					printf(
						/* translators: 1: user name, 2: email */
						esc_html__( 'Joining as %1$s (%2$s)', 'membercraft' ),
						'<strong>' . esc_html( $current_user->display_name ) . '</strong>',
						esc_html( $current_user->user_email )
					);
					?>
				</div>
			<?php else : ?>
				<fieldset class="mc-fieldset">
					<legend><?php esc_html_e( 'Create Your Account', 'membercraft' ); ?></legend>
					<p class="mc-muted-note">
						<?php esc_html_e( 'Already have an account?', 'membercraft' ); ?>
						<a href="<?php echo esc_url( membercraft()->get_login_url( membercraft()->get_checkout_url( $plan->slug ) ) ); ?>">
							<?php esc_html_e( 'Log in here', 'membercraft' ); ?>
						</a>
					</p>

					<div class="mc-field">
						<label for="mc_name"><?php esc_html_e( 'Full Name', 'membercraft' ); ?></label>
						<input type="text" id="mc_name" name="mc_name" class="mc-input" required />
					</div>

					<div class="mc-field">
						<label for="mc_email"><?php esc_html_e( 'Email Address', 'membercraft' ); ?></label>
						<input type="email" id="mc_email" name="mc_email" class="mc-input" required />
					</div>

					<div class="mc-field">
						<label for="mc_password"><?php esc_html_e( 'Password (min. 8 characters)', 'membercraft' ); ?></label>
						<input type="password" id="mc_password" name="mc_password" class="mc-input" minlength="8" required />
					</div>
				</fieldset>
			<?php endif; ?>

			<?php if ( ! empty( $custom_fields ) ) : ?>
				<fieldset class="mc-fieldset">
					<legend><?php esc_html_e( 'Member Information', 'membercraft' ); ?></legend>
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
						<div class="mc-field">
							<label for="mc_field_<?php echo esc_attr( $key ); ?>">
								<?php echo esc_html( $label ); ?>
								<?php if ( $required ) : ?>
									<span class="mc-required">*</span>
								<?php endif; ?>
							</label>
							<?php if ( 'textarea' === $type ) : ?>
								<textarea id="mc_field_<?php echo esc_attr( $key ); ?>" name="mc_field_<?php echo esc_attr( $key ); ?>" class="mc-input" rows="3" <?php echo $required ? 'required' : ''; ?>></textarea>
							<?php elseif ( 'select' === $type && ! empty( $field['options'] ) ) : ?>
								<select id="mc_field_<?php echo esc_attr( $key ); ?>" name="mc_field_<?php echo esc_attr( $key ); ?>" class="mc-input" <?php echo $required ? 'required' : ''; ?>>
									<?php foreach ( explode( ',', (string) $field['options'] ) as $opt ) : ?>
										<?php $opt = trim( $opt ); ?>
										<option value="<?php echo esc_attr( $opt ); ?>"><?php echo esc_html( $opt ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php else : ?>
								<input type="<?php echo esc_attr( in_array( $type, array( 'text', 'tel', 'url', 'number' ), true ) ? $type : 'text' ); ?>" id="mc_field_<?php echo esc_attr( $key ); ?>" name="mc_field_<?php echo esc_attr( $key ); ?>" class="mc-input" <?php echo $required ? 'required' : ''; ?> />
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>

			<?php if ( ! $is_free ) : ?>
				<fieldset class="mc-fieldset">
					<legend><?php esc_html_e( 'Select Payment Method', 'membercraft' ); ?></legend>
					<?php if ( empty( $paid_gateways ) ) : ?>
						<div class="mc-alert mc-alert--error">
							<?php esc_html_e( 'No payment gateways are currently configured. Please enable Stripe, PayPal, or Square in MemberCraft Settings.', 'membercraft' ); ?>
						</div>
					<?php else : ?>
						<div class="mc-gateway-list">
							<?php $first = true; ?>
							<?php foreach ( $paid_gateways as $gw_id => $gateway ) : ?>
								<label class="mc-gateway-option <?php echo $first ? 'is-selected' : ''; ?>">
									<input type="radio" name="mc_gateway" value="<?php echo esc_attr( $gw_id ); ?>" <?php checked( $first ); ?> required />
									<span class="mc-gateway-label"><?php echo esc_html( $gateway->get_label() ); ?></span>
									<span class="mc-gateway-badge"><?php echo esc_html( strtoupper( $gw_id ) ); ?></span>
								</label>
								<?php $first = false; ?>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</fieldset>
			<?php endif; ?>

			<button type="submit" class="mc-btn mc-btn--primary mc-btn--full mc-btn--lg" <?php echo ( ! $is_free && empty( $paid_gateways ) ) ? 'disabled' : ''; ?>>
				<?php
				if ( $is_free ) {
					esc_html_e( 'Complete Free Registration', 'membercraft' );
				} else {
					printf(
						/* translators: %s: plan price */
						esc_html__( 'Continue to Payment — %s', 'membercraft' ),
						esc_html( membercraft()->format_plan_price( $plan ) )
					);
				}
				?>
			</button>
		</form>
	</div>
</div>
