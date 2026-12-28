<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<header class="ats-header">
	<div class="ats-container ats-nav">
		<a class="ats-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a>

		<button
			type="button"
			class="ats-nav-toggle"
			aria-label="Toggle navigation"
			aria-expanded="false"
			aria-controls="ats-primary-nav"
		>
			<span></span>
		</button>

		<nav id="ats-primary-nav" class="ats-nav-links" aria-label="Primary Navigation">
			<a href="<?php echo esc_url( get_post_type_archive_link( 'ats_job' ) ); ?>">Jobs</a>
			<a href="<?php echo esc_url( ats_theme_portal_url() ); ?>">Applicant Portal</a>
			<?php if ( is_user_logged_in() ) : ?>
				<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Sign Out</a>
			<?php else : ?>
				<a href="<?php echo esc_url( wp_login_url( ats_theme_portal_url() ) ); ?>">Sign In</a>
			<?php endif; ?>
		</nav>
	</div>
	<script>
(function () {
	var btn = document.querySelector('.ats-nav-toggle');
	var nav = document.getElementById('ats-primary-nav');
	if (!btn || !nav) return;

	btn.addEventListener('click', function () {
		var isOpen = nav.classList.toggle('is-open');
		btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
	});
})();
</script>
</header>
<main id="primary" class="ats-container">