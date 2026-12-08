<?php
/**
 * Member Login Form Template.
 *
 * Override by copying to: your-theme/membercraft/login-form.php
 *
 * @var bool               $is_logged_in
 * @var \WP_User           $current_user
 * @var string             $redirect
 * @var string             $pricing_url
 * @var array<int, string> $errors
 *
 * @package MemberCraft\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( $is_logged_in ) : ?>
	<div class="mc-card mc-login-card">
		<p>
			<?php
			printf(
				/* translators: %s: user display name */
				esc_html__( 'You are already logged in as %s.', 'membercraft' ),
				'<strong>' . esc_html( $current_user->display_name ) . '</strong>'
			);
			?>
		</p>
		<a href="<?php echo esc_url( membercraft()->get_account_url() ); ?>" class="mc-btn mc-btn--primary">
			<?php esc_html_e( 'Go to My Account', 'membercraft' ); ?>
		</a>
	</div>
	<?php
	return;
endif;
?>

<div class="mc-card mc-login-card">
	<h2><?php esc_html_e( 'Member Login', 'membercraft' ); ?></h2>

	<?php foreach ( $errors as $err ) : ?>
		<div class="mc-alert mc-alert--error"><?php echo esc_html( $err ); ?></div>
	<?php endforeach; ?>

	<form method="post" class="mc-form">
		<?php wp_nonce_field( 'mc_login', 'mc_login_nonce' ); ?>
		<input type="hidden" name="mc_action" value="login" />
		<input type="hidden" name="mc_redirect_to" value="<?php echo esc_attr( $redirect ); ?>" />

		<div class="mc-field">
			<label for="mc_user_login"><?php esc_html_e( 'Email or Username', 'membercraft' ); ?></label>
			<input type="text" id="mc_user_login" name="mc_user_login" class="mc-input" required />
		</div>

		<div class="mc-field">
			<label for="mc_user_pass"><?php esc_html_e( 'Password', 'membercraft' ); ?></label>
			<input type="password" id="mc_user_pass" name="mc_user_pass" class="mc-input" required />
		</div>

		<div class="mc-field mc-field--inline">
			<label>
				<input type="checkbox" name="mc_remember" value="1" />
				<?php esc_html_e( 'Remember me', 'membercraft' ); ?>
			</label>
			<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Forgot password?', 'membercraft' ); ?></a>
		</div>

		<button type="submit" class="mc-btn mc-btn--primary mc-btn--full">
			<?php esc_html_e( 'Log In', 'membercraft' ); ?>
		</button>
	</form>

	<p class="mc-login-footer">
		<?php esc_html_e( 'Not a member yet?', 'membercraft' ); ?>
		<a href="<?php echo esc_url( $pricing_url ); ?>"><?php esc_html_e( 'Join now', 'membercraft' ); ?></a>
	</p>
</div>
