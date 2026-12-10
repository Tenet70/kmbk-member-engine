<?php
/**
 * Member Login Form Template.
 *
 * Override by copying to: your-theme/kmbk-member-engine/login-form.php
 *
 * @var bool               $is_logged_in
 * @var \WP_User           $current_user
 * @var string             $redirect
 * @var string             $pricing_url
 * @var array<int, string> $errors
 *
 * @package KMBKMemberEngine\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( $is_logged_in ) : ?>
	<div class="kmbkmb-card kmbkmb-login-card">
		<p>
			<?php
			printf(
				/* translators: %s: user display name */
				esc_html__( 'You are already logged in as %s.', 'kmbk-member-engine' ),
				'<strong>' . esc_html( $current_user->display_name ) . '</strong>'
			);
			?>
		</p>
		<a href="<?php echo esc_url( kmbk_member_engine()->get_account_url() ); ?>" class="kmbkmb-btn kmbkmb-btn--primary">
			<?php esc_html_e( 'Go to My Account', 'kmbk-member-engine' ); ?>
		</a>
	</div>
	<?php
	return;
endif;
?>

<div class="kmbkmb-card kmbkmb-login-card">
	<h2><?php esc_html_e( 'Member Login', 'kmbk-member-engine' ); ?></h2>

	<?php foreach ( $errors as $err ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--error"><?php echo esc_html( $err ); ?></div>
	<?php endforeach; ?>

	<form method="post" class="kmbkmb-form">
		<?php wp_nonce_field( 'kmbkmb_login', 'kmbkmb_login_nonce' ); ?>
		<input type="hidden" name="kmbkmb_action" value="login" />
		<input type="hidden" name="kmbkmb_redirect_to" value="<?php echo esc_attr( $redirect ); ?>" />

		<div class="kmbkmb-field">
			<label for="kmbkmb_user_login"><?php esc_html_e( 'Email or Username', 'kmbk-member-engine' ); ?></label>
			<input type="text" id="kmbkmb_user_login" name="kmbkmb_user_login" class="kmbkmb-input" required />
		</div>

		<div class="kmbkmb-field">
			<label for="kmbkmb_user_pass"><?php esc_html_e( 'Password', 'kmbk-member-engine' ); ?></label>
			<input type="password" id="kmbkmb_user_pass" name="kmbkmb_user_pass" class="kmbkmb-input" required />
		</div>

		<div class="kmbkmb-field kmbkmb-field--inline">
			<label>
				<input type="checkbox" name="kmbkmb_remember" value="1" />
				<?php esc_html_e( 'Remember me', 'kmbk-member-engine' ); ?>
			</label>
			<a href="<?php echo esc_url( kmbk_member_engine()->get_lost_password_url() ); ?>"><?php esc_html_e( 'Forgot password?', 'kmbk-member-engine' ); ?></a>
		</div>

		<button type="submit" class="kmbkmb-btn kmbkmb-btn--primary kmbkmb-btn--full">
			<?php esc_html_e( 'Log In', 'kmbk-member-engine' ); ?>
		</button>
	</form>

	<p class="kmbkmb-login-footer">
		<?php esc_html_e( 'Not a member yet?', 'kmbk-member-engine' ); ?>
		<a href="<?php echo esc_url( $pricing_url ); ?>"><?php esc_html_e( 'Join now', 'kmbk-member-engine' ); ?></a>
	</p>
</div>
