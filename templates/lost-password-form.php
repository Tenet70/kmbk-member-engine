<?php
/**
 * Branded Password Reset Request Form Template.
 *
 * Override by copying to: your-theme/kmbk-member-engine/lost-password-form.php
 *
 * @var array<int, string> $errors
 * @var array<int, string> $notices
 * @var string             $login_url
 *
 * @package KMBKMemberEngine\Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="kmbkmb-card kmbkmb-login-card">
	<h2><?php esc_html_e( 'Reset Your Password', 'kmbk-member-engine' ); ?></h2>
	<p class="kmbkmb-muted-note"><?php esc_html_e( 'Enter the email address or username associated with your membership and we will email you a password reset link.', 'kmbk-member-engine' ); ?></p>

	<?php foreach ( $errors as $err ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--error"><?php echo esc_html( $err ); ?></div>
	<?php endforeach; ?>

	<?php foreach ( $notices as $notice ) : ?>
		<div class="kmbkmb-alert kmbkmb-alert--success"><?php echo esc_html( $notice ); ?></div>
	<?php endforeach; ?>

	<form method="post" class="kmbkmb-form">
		<?php wp_nonce_field( 'kmbkmb_lost_password', 'kmbkmb_lostpw_nonce' ); ?>
		<input type="hidden" name="kmbkmb_action" value="lost_password" />

		<div class="kmbkmb-field">
			<label for="kmbkmb_lost_login"><?php esc_html_e( 'Email or Username', 'kmbk-member-engine' ); ?></label>
			<input type="text" id="kmbkmb_lost_login" name="kmbkmb_user_login" class="kmbkmb-input" required />
		</div>

		<button type="submit" class="kmbkmb-btn kmbkmb-btn--primary kmbkmb-btn--full">
			<?php esc_html_e( 'Send Password Reset Link', 'kmbk-member-engine' ); ?>
		</button>
	</form>

	<p class="kmbkmb-login-footer">
		<a href="<?php echo esc_url( $login_url ); ?>">&larr; <?php esc_html_e( 'Back to Login', 'kmbk-member-engine' ); ?></a>
	</p>
</div>
