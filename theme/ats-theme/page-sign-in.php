<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$redirect_to = isset( $_REQUEST['redirect_to'] ) ? wp_validate_redirect( wp_unslash( $_REQUEST['redirect_to'] ), ats_theme_portal_url() ) : ats_theme_portal_url();
$error       = '';

if ( is_user_logged_in() ) {
	wp_safe_redirect( $redirect_to );
	exit;
}

if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['ats_signin_submit'] ) ) {
	if ( ! isset( $_POST['ats_signin_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ats_signin_nonce'] ) ), 'ats_signin_action' ) ) {
		$error = 'Security check failed. Please refresh and try again.';
	} else {
		$creds = [
			'user_login'    => isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '',
			'user_password' => isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '',
			'remember'      => ! empty( $_POST['rememberme'] ),
		];
		$user = wp_signon( $creds, is_ssl() );
		if ( is_wp_error( $user ) ) {
			$error = 'Invalid email/username or password.';
		} else {
			wp_safe_redirect( $redirect_to );
			exit;
		}
	}
}

get_header();
?>
<div class="ats-card ats-form" style="max-width:460px;margin:24px auto;">
	<h1>Sign In</h1>
	<p style="color:var(--ats-muted);margin-top:-8px;">Access your applicant portal and track your applications.</p>

	<?php if ( '' !== $error ) : ?>
		<div style="background:#fee2e2;color:#991b1b;padding:10px 12px;border-radius:8px;margin-bottom:14px;">
			<?php echo esc_html( $error ); ?>
		</div>
	<?php endif; ?>

	<form method="post">
		<?php wp_nonce_field( 'ats_signin_action', 'ats_signin_nonce' ); ?>
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">
		<p>
			<label for="ats-log">Username or Email</label>
			<input id="ats-log" type="text" name="log" required autocomplete="username">
		</p>
		<p>
			<label for="ats-pwd">Password</label>
			<input id="ats-pwd" type="password" name="pwd" required autocomplete="current-password">
		</p>
		<p style="display:flex;align-items:center;gap:8px;">
			<input id="ats-rem" type="checkbox" name="rememberme" value="1" style="width:auto;min-height:auto;">
			<label for="ats-rem" style="margin:0;">Remember me</label>
		</p>
		<button type="submit" name="ats_signin_submit" value="1" class="ats-btn" style="width:100%;">Sign In</button>
	</form>

	<p style="margin-top:16px;text-align:center;">
		New applicant? <a href="<?php echo esc_url( wp_registration_url() ); ?>">Create an account</a>
	</p>
</div>
<?php get_footer(); ?>