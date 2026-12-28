<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( is_user_logged_in() ) {
	wp_safe_redirect( ats_theme_portal_url() );
	exit;
}

$errors    = [];
$name_val  = '';
$email_val = '';

if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['ats_register_submit'] ) ) {
	if ( ! isset( $_POST['ats_register_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ats_register_nonce'] ) ), 'ats_register_action' ) ) {
		$errors[] = 'Security check failed. Please refresh and try again.';
	}

	$name_val  = isset( $_POST['full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['full_name'] ) ) : '';
	$email_val = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
	$pass      = isset( $_POST['user_pass'] ) ? (string) wp_unslash( $_POST['user_pass'] ) : '';
	$pass_conf = isset( $_POST['user_pass_confirm'] ) ? (string) wp_unslash( $_POST['user_pass_confirm'] ) : '';

	if ( '' === $name_val ) {
		$errors[] = 'Full name is required.';
	}
	if ( ! is_email( $email_val ) ) {
		$errors[] = 'Please enter a valid email address.';
	} elseif ( email_exists( $email_val ) ) {
		$errors[] = 'An account with this email already exists.';
	}
	if ( strlen( $pass ) < 8 ) {
		$errors[] = 'Password must be at least 8 characters.';
	} elseif ( $pass !== $pass_conf ) {
		$errors[] = 'Passwords do not match.';
	}

	if ( empty( $errors ) ) {
		$user_id = wp_insert_user( [
			'user_login'   => $email_val,
			'user_email'   => $email_val,
			'user_pass'    => $pass,
			'display_name' => $name_val,
			'first_name'   => $name_val,
			'role'         => 'ats_applicant',
		] );

		if ( is_wp_error( $user_id ) ) {
			$errors[] = $user_id->get_error_message();
		} else {
			wp_set_current_user( $user_id );
			wp_set_auth_cookie( $user_id, true, is_ssl() );
			wp_safe_redirect( ats_theme_portal_url() );
			exit;
		}
	}
}

get_header();
?>
<div class="ats-card ats-form" style="max-width:460px;margin:24px auto;">
	<h1>Create Applicant Account</h1>
	<p style="color:var(--ats-muted);margin-top:-8px;">Register once to apply for jobs and follow your application status.</p>

	<?php if ( ! empty( $errors ) ) : ?>
		<ul style="background:#fee2e2;color:#991b1b;padding:12px 12px 12px 28px;border-radius:8px;margin-bottom:14px;">
			<?php foreach ( $errors as $err ) : ?>
				<li><?php echo esc_html( $err ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<form method="post">
		<?php wp_nonce_field( 'ats_register_action', 'ats_register_nonce' ); ?>
		<p>
			<label for="ats-name">Full Name</label>
			<input id="ats-name" type="text" name="full_name" value="<?php echo esc_attr( $name_val ); ?>" required>
		</p>
		<p>
			<label for="ats-email">Email Address</label>
			<input id="ats-email" type="email" name="user_email" value="<?php echo esc_attr( $email_val ); ?>" required autocomplete="email">
		</p>
		<p>
			<label for="ats-pass">Password (min 8 characters)</label>
			<input id="ats-pass" type="password" name="user_pass" required minlength="8" autocomplete="new-password">
		</p>
		<p>
			<label for="ats-pass2">Confirm Password</label>
			<input id="ats-pass2" type="password" name="user_pass_confirm" required minlength="8" autocomplete="new-password">
		</p>
		<button type="submit" name="ats_register_submit" value="1" class="ats-btn" style="width:100%;">Create Account</button>
	</form>

	<p style="margin-top:16px;text-align:center;">
		Already have an account? <a href="<?php echo esc_url( wp_login_url( ats_theme_portal_url() ) ); ?>">Sign in</a>
	</p>
</div>
<?php get_footer(); ?>