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
		<nav class="ats-nav-links" aria-label="Primary Navigation">
			<a href="<?php echo esc_url( get_post_type_archive_link( 'ats_job' ) ); ?>">Jobs</a>
			<a href="<?php echo esc_url( ats_theme_portal_url() ); ?>">Applicant Portal</a>
			<?php if ( is_user_logged_in() ) : ?>
				<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Sign Out</a>
			<?php else : ?>
				<a href="<?php echo esc_url( wp_login_url( ats_theme_portal_url() ) ); ?>">Sign In</a>
			<?php endif; ?>
		</nav>
	</div>
</header>
<main id="primary" class="ats-container">