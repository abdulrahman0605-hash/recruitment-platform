<?php
/**
 * Plugin Name: ATS Core
 * Description: Core recruitment logic, custom tables, roles, and capabilities.
 * Version: 0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ATS_CORE_VERSION', '0.2.0' );
define( 'ATS_CORE_DB_VERSION', '1.0.0' );

function ats_core_register_roles(): void {
	// Applicant role: account-level access only.
	add_role(
		'ats_applicant',
		'Applicant',
		[
			'read' => true,
		]
	);

	// HR Manager role: can run hiring workflows without full administrator privileges.
	$hr_caps = [
		'read'                  => true,
		'ats_manage_jobs'       => true,
		'ats_manage_questions'  => true,
		'ats_view_applications' => true,
		'ats_move_applications' => true,
		'ats_add_notes'         => true,
		'ats_download_cvs'      => true,
		'ats_manage_interviews' => true,
	];

	$hr_role = get_role( 'ats_hr_manager' );
	if ( ! $hr_role ) {
		add_role( 'ats_hr_manager', 'HR Manager', $hr_caps );
	} else {
		foreach ( $hr_caps as $cap => $grant ) {
			$hr_role->add_cap( $cap, $grant );
		}
	}

	// Ensure Administrator also has all ATS capabilities.
	$admin_role = get_role( 'administrator' );
	if ( $admin_role ) {
		foreach ( array_keys( $hr_caps ) as $cap ) {
			$admin_role->add_cap( $cap, true );
		}
	}
}

function ats_core_install_tables(): void {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset_collate = $wpdb->get_charset_collate();
	$prefix          = $wpdb->prefix;

	$questions_table = $prefix . 'ats_job_questions';
	$sql_questions   = "CREATE TABLE {$questions_table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		job_id BIGINT UNSIGNED NOT NULL,
		question_text TEXT NOT NULL,
		question_type VARCHAR(32) NOT NULL,
		options_json LONGTEXT NULL,
		is_required TINYINT(1) NOT NULL DEFAULT 0,
		sort_order INT NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY idx_job_sort (job_id, sort_order)
	) {$charset_collate};";

	$applications_table = $prefix . 'ats_applications';
	$sql_applications   = "CREATE TABLE {$applications_table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		job_id BIGINT UNSIGNED NOT NULL,
		applicant_user_id BIGINT UNSIGNED NOT NULL,
		applicant_name VARCHAR(190) NOT NULL,
		applicant_email VARCHAR(190) NOT NULL,
		cv_storage_key VARCHAR(255) NOT NULL,
		cv_mime_type VARCHAR(100) NOT NULL,
		cv_size_bytes BIGINT UNSIGNED NOT NULL,
		answers_snapshot_json LONGTEXT NOT NULL,
		stage VARCHAR(32) NOT NULL DEFAULT 'applied',
		version INT UNSIGNED NOT NULL DEFAULT 1,
		internal_notes LONGTEXT NULL,
		submitted_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY uniq_job_applicant (job_id, applicant_user_id),
		KEY idx_job_stage (job_id, stage),
		KEY idx_applicant (applicant_user_id)
	) {$charset_collate};";

	$history_table = $prefix . 'ats_application_history';
	$sql_history   = "CREATE TABLE {$history_table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		application_id BIGINT UNSIGNED NOT NULL,
		from_stage VARCHAR(32) NULL,
		to_stage VARCHAR(32) NOT NULL,
		changed_by BIGINT UNSIGNED NOT NULL,
		changed_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY idx_application (application_id)
	) {$charset_collate};";

	$interviews_table = $prefix . 'ats_interviews';
	$sql_interviews   = "CREATE TABLE {$interviews_table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		application_id BIGINT UNSIGNED NOT NULL,
		interviewer_user_id BIGINT UNSIGNED NOT NULL,
		start_at DATETIME NOT NULL,
		duration_minutes INT UNSIGNED NOT NULL DEFAULT 30,
		location_or_link VARCHAR(255) NOT NULL,
		status VARCHAR(32) NOT NULL DEFAULT 'scheduled',
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY idx_interviewer_time (interviewer_user_id, start_at),
		KEY idx_application (application_id)
	) {$charset_collate};";

	dbDelta( $sql_questions );
	dbDelta( $sql_applications );
	dbDelta( $sql_history );
	dbDelta( $sql_interviews );

	update_option( 'ats_core_db_version', ATS_CORE_DB_VERSION );
}

register_activation_hook( __FILE__, function () {
	ats_core_register_roles();
	ats_core_install_tables();
} );

add_action( 'init', function () {
	// Keep roles/caps synced if plugin code updates without re-activating.
	if ( get_option( 'ats_core_roles_version' ) !== ATS_CORE_VERSION ) {
		ats_core_register_roles();
		update_option( 'ats_core_roles_version', ATS_CORE_VERSION );
	}

	register_post_type(
		'ats_job',
		[
			'labels' => [
				'name'          => 'Jobs',
				'singular_name' => 'Job',
				'add_new_item'  => 'Add New Job',
			],
			'public'       => true,
			'has_archive'  => true,
			'menu_icon'    => 'dashicons-businessman',
			'supports'     => [ 'title', 'editor' ],
			'rewrite'      => [ 'slug' => 'jobs' ],
			'show_in_rest' => true,
		]
	);
} );