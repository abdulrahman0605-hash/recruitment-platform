<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	register_nav_menus( [ 'primary' => 'Primary Menu' ] );
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'ats-theme-style', get_stylesheet_uri(), [], '1.0.1' );
} );

function ats_theme_portal_url() {
	if ( function_exists( 'ats_auth_page_url' ) ) {
		return ats_auth_page_url( 'applicant-portal' );
	}
	$page = get_page_by_path( 'applicant-portal' );
	return $page ? get_permalink( $page->ID ) : home_url( '/applicant-portal/' );
}