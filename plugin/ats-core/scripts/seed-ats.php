<?php
/**
 * Repeatable Seed Script for ATS Core (local/dev testing only).
 *
 * Usage (CLI):
 *   php wp-content/plugins/ats-core/scripts/seed-ats.php
 * Or via WP-CLI:
 *   wp eval-file wp-content/plugins/ats-core/scripts/seed-ats.php
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 403 );
	exit( 'Forbidden' );
}

if ( ! defined( 'ABSPATH' ) ) {
	$candidates = [
		dirname( __DIR__, 4 ) . '/wp-load.php',
		dirname( __DIR__, 5 ) . '/wp-load.php',
		'C:/MAMP/htdocs/cv-site/wp-load.php',
	];
	$wp_load = '';
	foreach ( $candidates as $candidate ) {
		if ( file_exists( $candidate ) ) {
			$wp_load = $candidate;
			break;
		}
	}
	if ( '' === $wp_load ) {
		fwrite( STDERR, "wp-load.php not found.\n" );
		exit( 1 );
	}
	require_once $wp_load;
}

if ( ! function_exists( 'ats_install_tables' ) || ! function_exists( 'ats_ensure_required_pages' ) ) {
	fwrite( STDERR, "ATS Core plugin must be active before seeding.\n" );
	exit( 1 );
}

ats_register_roles();
ats_install_tables();
ats_private_cv_dir();
ats_register_job_cpt();
ats_ensure_required_pages();

function ats_seed_user( $email, $display_name, $role, $password ) {
	$existing = get_user_by( 'email', $email );
	if ( $existing ) {
		$user_id = (int) $existing->ID;
		wp_update_user( [
			'ID'           => $user_id,
			'display_name' => $display_name,
		] );
		$u = new WP_User( $user_id );
		$u->set_role( $role );
		return $user_id;
	}

	$user_id = wp_insert_user( [
		'user_login'   => $email,
		'user_email'   => $email,
		'user_pass'    => $password,
		'display_name' => $display_name,
		'role'         => $role,
	] );

	if ( is_wp_error( $user_id ) ) {
		fwrite( STDERR, "Failed creating user {$email}: " . $user_id->get_error_message() . "\n" );
		return 0;
	}
	return (int) $user_id;
}

function ats_seed_job( $slug, $title, $content, $meta, $questions ) {
	global $wpdb;
	$q_table = $wpdb->prefix . 'ats_job_questions';

	$existing = get_page_by_path( $slug, OBJECT, 'ats_job' );
	$post_arr = [
		'post_title'   => $title,
		'post_name'    => $slug,
		'post_content' => $content,
		'post_status'  => 'publish',
		'post_type'    => 'ats_job',
	];

	if ( $existing ) {
		$post_arr['ID'] = (int) $existing->ID;
		$job_id        = (int) wp_update_post( $post_arr, true );
	} else {
		$job_id = (int) wp_insert_post( $post_arr, true );
	}

	if ( ! $job_id || is_wp_error( $job_id ) ) {
		fwrite( STDERR, "Failed creating job {$slug}.\n" );
		return 0;
	}

	foreach ( $meta as $k => $v ) {
		update_post_meta( $job_id, $k, $v );
	}

	$wpdb->delete( $q_table, [ 'job_id' => $job_id ], [ '%d' ] );
	$now = current_time( 'mysql', true );

	foreach ( $questions as $idx => $q ) {
		$wpdb->insert(
			$q_table,
			[
				'job_id'        => $job_id,
				'question_text' => $q['text'],
				'question_type' => $q['type'],
				'options_json'  => isset( $q['options'] ) ? wp_json_encode( $q['options'] ) : null,
				'is_required'   => ! empty( $q['required'] ) ? 1 : 0,
				'sort_order'    => isset( $q['order'] ) ? (int) $q['order'] : ( $idx + 1 ),
				'created_at'    => $now,
				'updated_at'    => $now,
			],
			[ '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s' ]
		);
	}

	return $job_id;
}

// 1. Fictional test users.
$hr1_id   = ats_seed_user( 'hr1@example.test', 'HR Manager One', 'ats_hr_manager', 'HrPass!2026' );
$hr2_id   = ats_seed_user( 'hr2@example.test', 'HR Manager Two', 'ats_hr_manager', 'HrPass!2026' );
$app1_id  = ats_seed_user( 'applicant1@example.test', 'Applicant One', 'ats_applicant', 'AppPass!2026' );
$app2_id  = ats_seed_user( 'applicant2@example.test', 'Applicant Two', 'ats_applicant', 'AppPass!2026' );

// 2. Deadlines in site timezone.
$future_closing = current_datetime()->modify( '+14 days' )->format( 'Y-m-d\TH:i' );
$past_closing   = current_datetime()->modify( '-2 days' )->format( 'Y-m-d\TH:i' );

// 3. Open Job #1.
$job1_id = ats_seed_job(
	'seed-backend-engineer',
	'Backend WordPress Engineer',
	'Build and maintain custom plugins, database schemas, and secure APIs.',
	[
		'_ats_department'      => 'Engineering',
		'_ats_location'        => 'Remote',
		'_ats_employment_type' => 'Full-time',
		'_ats_closing_date'    => $future_closing,
		'_ats_job_status'      => 'open',
	],
	[
		[
			'order'    => 1,
			'text'     => 'Years of WordPress plugin development experience',
			'type'     => 'single_choice',
			'options'  => [ '1-2 years', '3-5 years', '5+ years' ],
			'required' => true,
		],
		[
			'order'    => 2,
			'text'     => 'Are you comfortable writing custom SQL with wpdb prepare?',
			'type'     => 'yes_no',
			'required' => true,
		],
		[
			'order'    => 3,
			'text'     => 'Link to a public code sample or portfolio',
			'type'     => 'short_text',
			'required' => false,
		],
	]
);

// 4. Open Job #2 (different questions).
$job2_id = ats_seed_job(
	'seed-product-designer',
	'Product Designer',
	'Design accessible web and mobile workflows for hiring teams and candidates.',
	[
		'_ats_department'      => 'Design',
		'_ats_location'        => 'Berlin',
		'_ats_employment_type' => 'Contract',
		'_ats_closing_date'    => $future_closing,
		'_ats_job_status'      => 'open',
	],
	[
		[
			'order'    => 1,
			'text'     => 'Primary design tool',
			'type'     => 'single_choice',
			'options'  => [ 'Figma', 'Sketch', 'Other' ],
			'required' => true,
		],
		[
			'order'    => 2,
			'text'     => 'Have you designed WCAG keyboard-accessible components?',
			'type'     => 'yes_no',
			'required' => true,
		],
	]
);

// 5. Closed Job #3.
$job3_id = ats_seed_job(
	'seed-closed-operations-lead',
	'Operations Lead (Closed)',
	'This position is closed for applications.',
	[
		'_ats_department'      => 'Operations',
		'_ats_location'        => 'London',
		'_ats_employment_type' => 'Full-time',
		'_ats_closing_date'    => $past_closing,
		'_ats_job_status'      => 'closed',
	],
	[
		[
			'order'    => 1,
			'text'     => 'Notice period',
			'type'     => 'short_text',
			'required' => true,
		],
	]
);

// 6. Minimal valid sample PDF for upload testing.
$sample_pdf = dirname( __DIR__ ) . '/tests/sample-cv.pdf';
if ( ! file_exists( dirname( $sample_pdf ) ) ) {
	wp_mkdir_p( dirname( $sample_pdf ) );
}
if ( ! file_exists( $sample_pdf ) ) {
	$pdf_bytes = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
		. "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
		. "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n"
		. "xref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n"
		. "trailer<</Size 4/Root 1 0 R>>\nstartxref\n181\n%%EOF\n";
	file_put_contents( $sample_pdf, $pdf_bytes );
}

flush_rewrite_rules();

echo "Seed complete:\n";
echo "  HR users: {$hr1_id}, {$hr2_id}\n";
echo "  Applicants: {$app1_id}, {$app2_id}\n";
echo "  Jobs (open/open/closed): {$job1_id}, {$job2_id}, {$job3_id}\n";
echo "  Sample PDF: {$sample_pdf}\n";