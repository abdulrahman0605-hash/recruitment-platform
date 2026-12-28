<?php
/**
 * Plugin Name: ATS Core
 * Description: Core recruitment logic, custom tables, roles, dynamic questions, and applications.
 * Version: 0.3.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ATS_CORE_VERSION', '0.3.3' );
define( 'ATS_CORE_DB_VERSION', '1.0.0' );

function ats_job_capabilities() {
	return [
		'edit_post'              => 'edit_ats_job',
		'read_post'              => 'read_ats_job',
		'delete_post'            => 'delete_ats_job',
		'edit_posts'             => 'edit_ats_jobs',
		'edit_others_posts'      => 'edit_others_ats_jobs',
		'publish_posts'          => 'publish_ats_jobs',
		'read_private_posts'     => 'read_private_ats_jobs',
		'delete_posts'           => 'delete_ats_jobs',
		'delete_private_posts'   => 'delete_private_ats_jobs',
		'delete_published_posts' => 'delete_published_ats_jobs',
		'delete_others_posts'    => 'delete_others_ats_jobs',
		'edit_private_posts'     => 'edit_private_ats_jobs',
		'edit_published_posts'   => 'edit_published_ats_jobs',
		'create_posts'           => 'create_ats_jobs',
	];
}

function ats_register_roles() {
	add_role(
		'ats_applicant',
		'Applicant',
		[ 'read' => true ]
	);

	$job_caps = ats_job_capabilities();
	$hr_caps  = [
		'read'                  => true,
		'ats_manage_jobs'       => true,
		'ats_manage_questions'  => true,
		'ats_view_applications' => true,
		'ats_move_applications' => true,
		'ats_add_notes'         => true,
		'ats_download_cvs'      => true,
		'ats_manage_interviews' => true,
	];

	foreach ( $job_caps as $cap ) {
		$hr_caps[ $cap ] = true;
	}

	$hr_role = get_role( 'ats_hr_manager' );
	if ( ! $hr_role ) {
		add_role( 'ats_hr_manager', 'HR Manager', $hr_caps );
	} else {
		foreach ( $hr_caps as $cap => $grant ) {
			$hr_role->add_cap( $cap, $grant );
		}
	}

	$admin = get_role( 'administrator' );
	if ( $admin ) {
		foreach ( $hr_caps as $cap => $grant ) {
			$admin->add_cap( $cap, true );
		}
	}
}

function ats_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset = $wpdb->get_charset_collate();
	$prefix  = $wpdb->prefix;

	$sql_questions = "CREATE TABLE {$prefix}ats_job_questions (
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
	) {$charset};";

	$sql_applications = "CREATE TABLE {$prefix}ats_applications (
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
	) {$charset};";

	$sql_history = "CREATE TABLE {$prefix}ats_application_history (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		application_id BIGINT UNSIGNED NOT NULL,
		from_stage VARCHAR(32) NULL,
		to_stage VARCHAR(32) NOT NULL,
		changed_by BIGINT UNSIGNED NOT NULL,
		changed_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY idx_application (application_id)
	) {$charset};";

	$sql_interviews = "CREATE TABLE {$prefix}ats_interviews (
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
	) {$charset};";

	dbDelta( $sql_questions );
	dbDelta( $sql_applications );
	dbDelta( $sql_history );
	dbDelta( $sql_interviews );

	update_option( 'ats_core_db_version', ATS_CORE_DB_VERSION );
}

function ats_private_cv_dir() {
	if ( defined( 'ATS_CV_STORAGE_DIR' ) && is_string( ATS_CV_STORAGE_DIR ) && '' !== ATS_CV_STORAGE_DIR ) {
		$dir = ATS_CV_STORAGE_DIR;
	} else {
		$dir = WP_CONTENT_DIR . '/ats-private-cvs';
	}

	if ( ! file_exists( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( file_exists( $dir ) ) {
		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			@file_put_contents( $htaccess, "Deny from all\n" );
		}
		$index_file = $dir . '/index.php';
		if ( ! file_exists( $index_file ) ) {
			@file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
		}
	}
	return $dir;
}

function ats_register_job_cpt() {
	register_post_type(
		'ats_job',
		[
			'labels' => [
				'name'          => 'Jobs',
				'singular_name' => 'Job',
				'add_new_item'  => 'Add New Job',
			],
			'public'          => true,
			'has_archive'     => true,
			'menu_icon'       => 'dashicons-businessman',
			'supports'        => [ 'title', 'editor' ],
			'rewrite'         => [ 'slug' => 'jobs' ],
			'show_in_rest'    => true,
			'capability_type' => 'ats_job',
			'map_meta_cap'    => true,
			'capabilities'    => ats_job_capabilities(),
		]
	);
}

function ats_ensure_required_pages() {
	$pages = [
		'applicant-portal' => [
			'title'    => 'Applicant Portal',
			'template' => 'page-applicant-portal.php',
		],
		'sign-in' => [
			'title'    => 'Sign In',
			'template' => 'page-sign-in.php',
		],
		'register' => [
			'title'    => 'Register',
			'template' => 'page-register.php',
		],
	];

	foreach ( $pages as $slug => $cfg ) {
		$existing = get_page_by_path( $slug, OBJECT, 'page' );
		if ( ! $existing ) {
			$page_id = wp_insert_post( [
				'post_title'   => $cfg['title'],
				'post_name'    => $slug,
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => '',
			] );
			if ( ! is_wp_error( $page_id ) && $page_id ) {
				update_post_meta( $page_id, '_wp_page_template', $cfg['template'] );
			}
		} else {
			update_post_meta( $existing->ID, '_wp_page_template', $cfg['template'] );
		}
	}
}

register_activation_hook( __FILE__, function () {
	ats_register_roles();
	ats_install_tables();
	ats_private_cv_dir();
	ats_register_job_cpt();
	ats_ensure_required_pages();
	flush_rewrite_rules();
} );

add_action( 'init', function () {
	if ( get_option( 'ats_core_roles_version' ) !== ATS_CORE_VERSION ) {
		ats_register_roles();
		update_option( 'ats_core_roles_version', ATS_CORE_VERSION );
	}
	ats_register_job_cpt();
} );

function ats_job_types() {
	return [ 'Full-time', 'Part-time', 'Contract', 'Internship', 'Remote' ];
}

function ats_get_job_questions( $job_id ) {
	global $wpdb;
	$table = $wpdb->prefix . 'ats_job_questions';
	$sql   = $wpdb->prepare(
		"SELECT id, job_id, question_text, question_type, options_json, is_required, sort_order
		 FROM {$table} WHERE job_id = %d ORDER BY sort_order ASC, id ASC",
		(int) $job_id
	);
	$rows = $wpdb->get_results( $sql, ARRAY_A );
	return is_array( $rows ) ? $rows : [];
}

function ats_is_job_open_for_applications( $job_id ) {
	$post = get_post( (int) $job_id );
	if ( ! $post || 'ats_job' !== $post->post_type || 'publish' !== $post->post_status ) {
		return false;
	}
	if ( 'closed' === get_post_meta( $post->ID, '_ats_job_status', true ) ) {
		return false;
	}
	$closing = (string) get_post_meta( $post->ID, '_ats_closing_date', true );
	if ( '' !== $closing ) {
		$deadline = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $closing, wp_timezone() );
		if ( $deadline && current_datetime() >= $deadline ) {
			return false;
		}
	}
	return true;
}

add_action( 'add_meta_boxes_ats_job', function () {
	add_meta_box( 'ats_job_details', 'Job Details & Closing Rules', 'ats_render_job_details_box', 'ats_job', 'normal', 'high' );
	add_meta_box( 'ats_job_questions', 'Application Questions', 'ats_render_job_questions_box', 'ats_job', 'normal', 'default' );
} );

function ats_render_job_details_box( $post ) {
	wp_nonce_field( 'ats_save_job_' . $post->ID, 'ats_job_nonce' );

	$dept    = (string) get_post_meta( $post->ID, '_ats_department', true );
	$loc     = (string) get_post_meta( $post->ID, '_ats_location', true );
	$type    = (string) get_post_meta( $post->ID, '_ats_employment_type', true );
	$closing = (string) get_post_meta( $post->ID, '_ats_closing_date', true );
	$status  = (string) get_post_meta( $post->ID, '_ats_job_status', true );

	if ( ! in_array( $type, ats_job_types(), true ) ) {
		$type = 'Full-time';
	}
	if ( ! in_array( $status, [ 'open', 'closed' ], true ) ) {
		$status = 'open';
	}
	?>
	<p>
		<label><strong>Department</strong><br>
			<input type="text" name="ats_department" class="widefat" value="<?php echo esc_attr( $dept ); ?>">
		</label>
	</p>
	<p>
		<label><strong>Location</strong><br>
			<input type="text" name="ats_location" class="widefat" value="<?php echo esc_attr( $loc ); ?>">
		</label>
	</p>
	<p>
		<label><strong>Employment Type</strong><br>
			<select name="ats_employment_type">
				<?php foreach ( ats_job_types() as $opt ) : ?>
					<option value="<?php echo esc_attr( $opt ); ?>" <?php selected( $type, $opt ); ?>><?php echo esc_html( $opt ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
	</p>
	<p>
		<label><strong>Closing Date & Time (<?php echo esc_html( wp_timezone_string() ); ?>)</strong><br>
			<input type="datetime-local" name="ats_closing_date" value="<?php echo esc_attr( $closing ); ?>">
		</label>
	</p>
	<p>
		<label><strong>Status</strong><br>
			<select name="ats_job_status">
				<option value="open" <?php selected( $status, 'open' ); ?>>Open</option>
				<option value="closed" <?php selected( $status, 'closed' ); ?>>Closed</option>
			</select>
		</label>
	</p>
	<?php
}

function ats_render_job_questions_box( $post ) {
	$questions = $post->ID ? ats_get_job_questions( $post->ID ) : [];
	$rows      = max( 3, count( $questions ) + 2 );
	?>
	<p class="description">Types: <code>short_text</code>, <code>single_choice</code> (one option per line), <code>yes_no</code>. Leave text empty to skip.</p>
	<table class="widefat striped">
		<thead>
			<tr>
				<th style="width:70px;">Order</th>
				<th>Question</th>
				<th style="width:150px;">Type</th>
				<th style="width:220px;">Options</th>
				<th style="width:85px;">Required</th>
			</tr>
		</thead>
		<tbody>
			<?php
			for ( $i = 0; $i < $rows; $i++ ) :
				$q       = isset( $questions[ $i ] ) ? $questions[ $i ] : null;
				$text    = $q ? $q['question_text'] : '';
				$type    = $q ? $q['question_type'] : 'short_text';
				$order   = $q ? (int) $q['sort_order'] : ( $i + 1 );
				$req     = $q ? ! empty( $q['is_required'] ) : false;
				$options = '';
				if ( $q && ! empty( $q['options_json'] ) ) {
					$decoded = json_decode( $q['options_json'], true );
					if ( is_array( $decoded ) ) {
						$options = implode( "\n", $decoded );
					}
				}
				?>
				<tr>
					<td><input type="number" name="ats_q_order[]" value="<?php echo esc_attr( $order ); ?>" min="0" style="width:60px;"></td>
					<td><input type="text" name="ats_q_text[]" class="widefat" value="<?php echo esc_attr( $text ); ?>"></td>
					<td>
						<select name="ats_q_type[]">
							<option value="short_text" <?php selected( $type, 'short_text' ); ?>>short_text</option>
							<option value="single_choice" <?php selected( $type, 'single_choice' ); ?>>single_choice</option>
							<option value="yes_no" <?php selected( $type, 'yes_no' ); ?>>yes_no</option>
						</select>
					</td>
					<td><textarea name="ats_q_options[]" rows="2" class="widefat"><?php echo esc_textarea( $options ); ?></textarea></td>
					<td style="text-align:center;"><input type="checkbox" name="ats_q_required[]" value="<?php echo esc_attr( $i ); ?>" <?php checked( $req ); ?>></td>
				</tr>
			<?php endfor; ?>
		</tbody>
	</table>
	<?php
}

add_action( 'save_post_ats_job', function ( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( ! isset( $_POST['ats_job_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ats_job_nonce'] ) ), 'ats_save_job_' . $post_id ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$dept    = isset( $_POST['ats_department'] ) ? sanitize_text_field( wp_unslash( $_POST['ats_department'] ) ) : '';
	$loc     = isset( $_POST['ats_location'] ) ? sanitize_text_field( wp_unslash( $_POST['ats_location'] ) ) : '';
	$type    = isset( $_POST['ats_employment_type'] ) ? sanitize_text_field( wp_unslash( $_POST['ats_employment_type'] ) ) : 'Full-time';
	$closing = isset( $_POST['ats_closing_date'] ) ? sanitize_text_field( wp_unslash( $_POST['ats_closing_date'] ) ) : '';
	$status  = isset( $_POST['ats_job_status'] ) ? sanitize_text_field( wp_unslash( $_POST['ats_job_status'] ) ) : 'open';

	if ( ! in_array( $type, ats_job_types(), true ) ) {
		$type = 'Full-time';
	}
	if ( ! in_array( $status, [ 'open', 'closed' ], true ) ) {
		$status = 'open';
	}
	if ( '' !== $closing ) {
		$dt      = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $closing, wp_timezone() );
		$closing = $dt ? $dt->format( 'Y-m-d\TH:i' ) : '';
	}

	update_post_meta( $post_id, '_ats_department', $dept );
	update_post_meta( $post_id, '_ats_location', $loc );
	update_post_meta( $post_id, '_ats_employment_type', $type );
	update_post_meta( $post_id, '_ats_closing_date', $closing );
	update_post_meta( $post_id, '_ats_job_status', $status );

	global $wpdb;
	$q_table = $wpdb->prefix . 'ats_job_questions';
	$texts   = isset( $_POST['ats_q_text'] ) && is_array( $_POST['ats_q_text'] ) ? $_POST['ats_q_text'] : [];
	$types   = isset( $_POST['ats_q_type'] ) && is_array( $_POST['ats_q_type'] ) ? $_POST['ats_q_type'] : [];
	$orders  = isset( $_POST['ats_q_order'] ) && is_array( $_POST['ats_q_order'] ) ? $_POST['ats_q_order'] : [];
	$opts    = isset( $_POST['ats_q_options'] ) && is_array( $_POST['ats_q_options'] ) ? $_POST['ats_q_options'] : [];
	$reqs    = isset( $_POST['ats_q_required'] ) && is_array( $_POST['ats_q_required'] ) ? array_map( 'intval', $_POST['ats_q_required'] ) : [];
	$now     = current_time( 'mysql', true );

	$wpdb->delete( $q_table, [ 'job_id' => $post_id ], [ '%d' ] );

	foreach ( $texts as $i => $raw_text ) {
		$q_text = sanitize_text_field( wp_unslash( (string) $raw_text ) );
		if ( '' === $q_text ) {
			continue;
		}
		$q_type = isset( $types[ $i ] ) ? sanitize_key( wp_unslash( (string) $types[ $i ] ) ) : 'short_text';
		if ( ! in_array( $q_type, [ 'short_text', 'single_choice', 'yes_no' ], true ) ) {
			$q_type = 'short_text';
		}
		$q_order = isset( $orders[ $i ] ) ? max( 0, (int) $orders[ $i ] ) : ( $i + 1 );
		$is_req  = in_array( (int) $i, $reqs, true ) ? 1 : 0;

		$options_json = null;
		if ( 'single_choice' === $q_type ) {
			$lines = preg_split( '/\r\n|\r|\n/', isset( $opts[ $i ] ) ? (string) wp_unslash( $opts[ $i ] ) : '' );
			$clean = [];
			foreach ( (array) $lines as $line ) {
				$item = sanitize_text_field( trim( $line ) );
				if ( '' !== $item && ! in_array( $item, $clean, true ) ) {
					$clean[] = $item;
				}
			}
			$options_json = wp_json_encode( $clean );
		}

		$wpdb->insert(
			$q_table,
			[
				'job_id'        => $post_id,
				'question_text' => $q_text,
				'question_type' => $q_type,
				'options_json'  => $options_json,
				'is_required'   => $is_req,
				'sort_order'    => $q_order,
				'created_at'    => $now,
				'updated_at'    => $now,
			],
			[ '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s' ]
		);
	}
} );

function ats_is_valid_pdf_upload( array $file, $max_bytes ) {
	if ( empty( $file['tmp_name'] ) || (int) $file['error'] !== UPLOAD_ERR_OK ) {
		return 'Please upload a PDF resume (up to 5 MB).';
	}
	if ( (int) $file['size'] <= 0 || (int) $file['size'] > $max_bytes ) {
		return 'Resume must be 5 MB or smaller.';
	}

	$ext    = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
	$header = @file_get_contents( $file['tmp_name'], false, null, 0, 5 );
	if ( 'pdf' !== $ext || '%PDF-' !== $header ) {
		return 'Only valid PDF files are accepted.';
	}

	$finfo = function_exists( 'finfo_open' ) ? finfo_open( FILEINFO_MIME_TYPE ) : false;
	if ( $finfo ) {
		$mime = (string) finfo_file( $finfo, $file['tmp_name'] );
		finfo_close( $finfo );
		$allowed_mimes = [ 'application/pdf', 'application/x-pdf' ];
		if ( '' === $mime || ! in_array( $mime, $allowed_mimes, true ) ) {
			return 'Only valid PDF files are accepted.';
		}
	}

	return true;
}

add_shortcode( 'ats_apply_form', function () {
	if ( ! is_singular( 'ats_job' ) ) {
		return '';
	}

	$job_id = (int) get_the_ID();
	if ( ! ats_is_job_open_for_applications( $job_id ) ) {
		return '<p>Applications are closed for this position.</p>';
	}

	if ( ! is_user_logged_in() ) {
		$login_url = wp_login_url( get_permalink( $job_id ) );
		return '<p>Please <a href="' . esc_url( $login_url ) . '">sign in</a> with an applicant account to apply.</p>';
	}

	global $wpdb;
	$apps_table = $wpdb->prefix . 'ats_applications';
	$user_id    = get_current_user_id();
	$user       = wp_get_current_user();

	$existing_id = $wpdb->get_var(
		$wpdb->prepare( "SELECT id FROM {$apps_table} WHERE job_id = %d AND applicant_user_id = %d", $job_id, $user_id )
	);
	if ( $existing_id ) {
		return '<p>You have already submitted an application for this job.</p>';
	}

	$questions = ats_get_job_questions( $job_id );
	$errors    = [];
	$name_val  = $user->display_name ? $user->display_name : '';
	$email_val = $user->user_email ? $user->user_email : '';

	if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['ats_apply_submit'] ) ) {
		$nonce_ok = isset( $_POST['ats_apply_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ats_apply_nonce'] ) ), 'ats_apply_' . $job_id );
		if ( ! $nonce_ok ) {
			$errors[] = 'Security check failed. Please refresh and try again.';
		}

		$name_val  = isset( $_POST['applicant_name'] ) ? sanitize_text_field( wp_unslash( $_POST['applicant_name'] ) ) : '';
		$email_val = isset( $_POST['applicant_email'] ) ? sanitize_email( wp_unslash( $_POST['applicant_email'] ) ) : '';

		if ( '' === $name_val ) {
			$errors[] = 'Full name is required.';
		}
		if ( ! is_email( $email_val ) ) {
			$errors[] = 'A valid email address is required.';
		}

		$snapshot = [];
		foreach ( $questions as $q ) {
			$qid    = (int) $q['id'];
			$answer = isset( $_POST['ats_answers'][ $qid ] ) ? sanitize_text_field( wp_unslash( (string) $_POST['ats_answers'][ $qid ] ) ) : '';
			$q_type = $q['question_type'];

			if ( ! empty( $q['is_required'] ) && '' === $answer ) {
				$errors[] = 'Required answer missing: ' . $q['question_text'];
			} elseif ( '' !== $answer ) {
				if ( 'yes_no' === $q_type && ! in_array( $answer, [ 'Yes', 'No' ], true ) ) {
					$errors[] = 'Invalid answer for: ' . $q['question_text'];
				} elseif ( 'single_choice' === $q_type ) {
					$allowed_opts = json_decode( (string) $q['options_json'], true );
					if ( ! is_array( $allowed_opts ) || ! in_array( $answer, $allowed_opts, true ) ) {
						$errors[] = 'Invalid option selected for: ' . $q['question_text'];
					}
				}
			}

			$snapshot[] = [
				'question_id'   => $qid,
				'question_text' => $q['question_text'],
				'question_type' => $q_type,
				'answer'        => $answer,
			];
		}

		$cv_file   = isset( $_FILES['applicant_cv'] ) && is_array( $_FILES['applicant_cv'] ) ? $_FILES['applicant_cv'] : [];
		$max_bytes = 5 * 1024 * 1024;
		$pdf_check = ats_is_valid_pdf_upload( $cv_file, $max_bytes );
		if ( true !== $pdf_check ) {
			$errors[] = $pdf_check;
		}

		if ( empty( $errors ) ) {
			$cv_dir  = ats_private_cv_dir();
			$cv_key  = wp_generate_uuid4() . '.pdf';
			$cv_path = $cv_dir . '/' . $cv_key;

			if ( ! move_uploaded_file( $cv_file['tmp_name'], $cv_path ) ) {
				$errors[] = 'Could not store your resume securely.';
			} else {
				$now      = current_time( 'mysql', true );
				$inserted = $wpdb->insert(
					$apps_table,
					[
						'job_id'                => $job_id,
						'applicant_user_id'     => $user_id,
						'applicant_name'        => $name_val,
						'applicant_email'       => $email_val,
						'cv_storage_key'        => $cv_key,
						'cv_mime_type'          => 'application/pdf',
						'cv_size_bytes'         => (int) $cv_file['size'],
						'answers_snapshot_json' => wp_json_encode( $snapshot ),
						'stage'                 => 'applied',
						'version'               => 1,
						'submitted_at'          => $now,
						'updated_at'            => $now,
					],
					[ '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s' ]
				);

				if ( false === $inserted ) {
					@unlink( $cv_path );
					$errors[] = 'You have already applied or a database error occurred.';
				} else {
					$app_id = (int) $wpdb->insert_id;
					$wpdb->insert(
						$wpdb->prefix . 'ats_application_history',
						[
							'application_id' => $app_id,
							'from_stage'     => null,
							'to_stage'       => 'applied',
							'changed_by'     => $user_id,
							'changed_at'     => $now,
						],
						[ '%d', '%s', '%s', '%d', '%s' ]
					);
					ats_send_application_confirmation_email( $app_id );
					return '<p>Your application has been submitted.</p>';
				}
			}
		}
	}

	ob_start();
	if ( ! empty( $errors ) ) {
		echo '<ul>';
		foreach ( $errors as $err ) {
			echo '<li>' . esc_html( $err ) . '</li>';
		}
		echo '</ul>';
	}
	?>
	<form method="post" enctype="multipart/form-data">
		<?php wp_nonce_field( 'ats_apply_' . $job_id, 'ats_apply_nonce' ); ?>
		<p>
			<label>Full Name<br>
				<input type="text" name="applicant_name" value="<?php echo esc_attr( $name_val ); ?>" required>
			</label>
		</p>
		<p>
			<label>Email<br>
				<input type="email" name="applicant_email" value="<?php echo esc_attr( $email_val ); ?>" required>
			</label>
		</p>
		<?php foreach ( $questions as $q ) :
			$qid     = (int) $q['id'];
			$req     = ! empty( $q['is_required'] );
			$old_ans = isset( $_POST['ats_answers'][ $qid ] ) ? sanitize_text_field( wp_unslash( (string) $_POST['ats_answers'][ $qid ] ) ) : '';
			?>
			<p>
				<label><?php echo esc_html( $q['question_text'] ); ?><?php echo $req ? ' *' : ''; ?><br>
					<?php if ( 'yes_no' === $q['question_type'] ) : ?>
						<select name="ats_answers[<?php echo esc_attr( $qid ); ?>]" <?php echo $req ? 'required' : ''; ?>>
							<option value="">Select...</option>
							<option value="Yes" <?php selected( $old_ans, 'Yes' ); ?>>Yes</option>
							<option value="No" <?php selected( $old_ans, 'No' ); ?>>No</option>
						</select>
					<?php elseif ( 'single_choice' === $q['question_type'] ) :
						$opts = json_decode( (string) $q['options_json'], true );
						?>
						<select name="ats_answers[<?php echo esc_attr( $qid ); ?>]" <?php echo $req ? 'required' : ''; ?>>
							<option value="">Select...</option>
							<?php foreach ( (array) $opts as $opt ) : ?>
								<option value="<?php echo esc_attr( $opt ); ?>" <?php selected( $old_ans, $opt ); ?>><?php echo esc_html( $opt ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<input type="text" name="ats_answers[<?php echo esc_attr( $qid ); ?>]" value="<?php echo esc_attr( $old_ans ); ?>" <?php echo $req ? 'required' : ''; ?>>
					<?php endif; ?>
				</label>
			</p>
		<?php endforeach; ?>
		<p>
			<label>Resume (PDF, max 5 MB)<br>
				<input type="file" name="applicant_cv" accept="application/pdf" required>
			</label>
		</p>
		<button type="submit" name="ats_apply_submit" value="1">Submit Application</button>
	</form>
	<?php
	return ob_get_clean();
} );

add_action( 'admin_post_ats_download_cv', 'ats_handle_download_cv' );

function ats_handle_download_cv() {
	if ( ! is_user_logged_in() ) {
		wp_die( 'Unauthorized', 403 );
	}

	$app_id = isset( $_GET['application_id'] ) ? absint( $_GET['application_id'] ) : 0;
	if ( ! $app_id ) {
		wp_die( 'Invalid application.', 400 );
	}

	check_admin_referer( 'ats_download_cv_' . $app_id );

	global $wpdb;
	$table = $wpdb->prefix . 'ats_applications';
	$app   = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT id, applicant_user_id, cv_storage_key, cv_mime_type FROM {$table} WHERE id = %d",
			$app_id
		),
		ARRAY_A
	);

	if ( ! $app ) {
		wp_die( 'Application not found.', 404 );
	}

	$user_id  = get_current_user_id();
	$is_owner = ( (int) $app['applicant_user_id'] === $user_id );
	$is_hr    = current_user_can( 'ats_download_cvs' );

	if ( ! $is_owner && ! $is_hr ) {
		wp_die( 'Forbidden', 403 );
	}

	$key     = basename( (string) $app['cv_storage_key'] );
	$cv_dir  = realpath( ats_private_cv_dir() );
	$cv_path = $cv_dir ? realpath( $cv_dir . '/' . $key ) : false;

	if ( ! $cv_dir || ! $cv_path || 0 !== strpos( $cv_path, $cv_dir . DIRECTORY_SEPARATOR ) || ! is_readable( $cv_path ) ) {
		wp_die( 'CV file not found.', 404 );
	}

	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="cv-' . $app_id . '.pdf"' );
	header( 'Content-Length: ' . filesize( $cv_path ) );
	header( 'X-Content-Type-Options: nosniff' );

	readfile( $cv_path );
	exit;
}

function ats_get_cv_download_url( $application_id ) {
	$url = admin_url( 'admin-post.php?action=ats_download_cv&application_id=' . absint( $application_id ) );
	return wp_nonce_url( $url, 'ats_download_cv_' . absint( $application_id ) );
}

function ats_allowed_stage_transitions() {
	return [
		'applied'     => [ 'shortlisted', 'rejected' ],
		'shortlisted' => [ 'interview', 'rejected' ],
		'interview'   => [ 'hired', 'rejected' ],
		'hired'       => [],
		'rejected'    => [],
	];
}

function ats_stage_label( $stage ) {
	$map = [
		'applied'     => 'Applied',
		'shortlisted' => 'Shortlisted',
		'interview'   => 'Interview',
		'hired'       => 'Hired',
		'rejected'    => 'Rejected',
	];
	return isset( $map[ $stage ] ) ? $map[ $stage ] : 'Applied';
}

add_action( 'admin_menu', function () {
	add_menu_page(
		'Recruitment Board',
		'ATS Board',
		'ats_view_applications',
		'ats-kanban',
		'ats_render_kanban_page',
		'dashicons-columns',
		26
	);
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_ats-kanban' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'jquery-ui-sortable' );
	wp_add_inline_script(
		'jquery-ui-sortable',
		'window.ATS_BOARD = ' . wp_json_encode( [
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'ats_kanban_nonce' ),
			'canMove'    => current_user_can( 'ats_move_applications' ),
			'canNote'    => current_user_can( 'ats_add_notes' ),
			'stageLabel' => [
				'applied'     => 'Applied',
				'shortlisted' => 'Shortlisted',
				'interview'   => 'Interview',
				'hired'       => 'Hired',
				'rejected'    => 'Rejected',
			],
		] ) . ';',
		'before'
	);
} );

function ats_render_kanban_page() {
	if ( ! current_user_can( 'ats_view_applications' ) ) {
		wp_die( 'Forbidden', 403 );
	}

	$jobs = get_posts( [
		'post_type'      => 'ats_job',
		'post_status'    => [ 'publish', 'draft', 'private' ],
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
	] );

	$selected_job = isset( $_GET['job_id'] ) ? absint( $_GET['job_id'] ) : ( ! empty( $jobs ) ? (int) $jobs[0]->ID : 0 );
	$search       = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

	global $wpdb;
	$apps_table = $wpdb->prefix . 'ats_applications';

	$where  = [ 'job_id = %d' ];
	$params = [ $selected_job ];
	if ( '' !== $search ) {
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$where[]  = '(applicant_name LIKE %s OR applicant_email LIKE %s)';
		$params[] = $like;
		$params[] = $like;
	}

	$apps = $selected_job
		? $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$apps_table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY submitted_at DESC',
				$params
			),
			ARRAY_A
		)
		: [];

	$stages  = [ 'applied', 'shortlisted', 'interview', 'hired', 'rejected' ];
	$grouped = array_fill_keys( $stages, [] );
	foreach ( (array) $apps as $app ) {
		$st = in_array( $app['stage'], $stages, true ) ? $app['stage'] : 'applied';
		$grouped[ $st ][] = $app;
	}
	?>
	<div class="wrap">
		<h1>Recruitment Kanban Board</h1>

		<form method="get" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
			<input type="hidden" name="page" value="ats-kanban">
			<select name="job_id">
				<?php foreach ( $jobs as $job ) : ?>
					<option value="<?php echo esc_attr( $job->ID ); ?>" <?php selected( $selected_job, (int) $job->ID ); ?>>
						<?php echo esc_html( $job->post_title ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search name or email">
			<button type="submit" class="button">Filter</button>
		</form>

		<div id="ats-board-notice" class="notice" style="display:none;"><p></p></div>

		<div id="ats-kanban-grid" style="display:grid;grid-template-columns:repeat(5,minmax(220px,1fr));gap:12px;overflow-x:auto;align-items:start;">
			<?php foreach ( $stages as $stage ) : ?>
				<div class="ats-col" data-stage="<?php echo esc_attr( $stage ); ?>" style="background:#f6f7f7;border:1px solid #ccd0d4;border-radius:4px;padding:10px;">
					<h2 style="margin:0 0 10px;font-size:14px;">
						<?php echo esc_html( ats_stage_label( $stage ) ); ?>
						(<span class="ats-col-count"><?php echo count( $grouped[ $stage ] ); ?></span>)
					</h2>
					<div class="ats-col-cards" data-stage="<?php echo esc_attr( $stage ); ?>" style="min-height:240px;">
						<?php foreach ( $grouped[ $stage ] as $app ) :
							$allowed = ats_allowed_stage_transitions()[ $stage ];
							?>
							<div class="ats-card"
								data-id="<?php echo esc_attr( $app['id'] ); ?>"
								data-version="<?php echo esc_attr( $app['version'] ); ?>"
								data-stage="<?php echo esc_attr( $stage ); ?>"
								style="background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:10px;margin-bottom:8px;">
								<strong><?php echo esc_html( $app['applicant_name'] ); ?></strong><br>
								<small><?php echo esc_html( $app['applicant_email'] ); ?></small><br>
								<small>v<?php echo esc_html( $app['version'] ); ?> · <?php echo esc_html( $app['submitted_at'] ); ?></small>

								<div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap;">
									<button type="button" class="button button-small ats-open-details" data-id="<?php echo esc_attr( $app['id'] ); ?>">Details</button>
									<?php if ( current_user_can( 'ats_move_applications' ) && ! empty( $allowed ) ) : ?>
										<select class="ats-stage-select" data-id="<?php echo esc_attr( $app['id'] ); ?>" data-version="<?php echo esc_attr( $app['version'] ); ?>" aria-label="Move <?php echo esc_attr( $app['applicant_name'] ); ?>">
											<option value="">Move to...</option>
											<?php foreach ( $allowed as $target ) : ?>
												<option value="<?php echo esc_attr( $target ); ?>"><?php echo esc_html( ats_stage_label( $target ) ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<div id="ats-app-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;padding:30px;overflow:auto;">
			<div style="background:#fff;max-width:720px;margin:0 auto;padding:20px;border-radius:6px;position:relative;">
				<button type="button" id="ats-close-modal" class="button" style="float:right;">Close</button>
				<div id="ats-modal-body">Loading...</div>
			</div>
		</div>
	</div>

	<script>
	jQuery(function($) {
		function showNotice(type, msg) {
			var $n = $('#ats-board-notice');
			$n.removeClass('notice-success notice-error notice-warning').addClass('notice-' + type).show().find('p').text(msg);
		}
		function refreshCounts() {
			$('.ats-col').each(function() {
				$(this).find('.ats-col-count').text($(this).find('.ats-card').length);
			});
		}
		function rebuildStageSelect($card, allowed, version) {
			var $wrap = $card.find('.ats-stage-select').parent();
			$card.find('.ats-stage-select').remove();
			if (!ATS_BOARD.canMove || !allowed || !allowed.length) {
				return;
			}
			var label = $card.find('strong').text();
			var $sel = $('<select class="ats-stage-select" data-id="' + $card.data('id') + '" data-version="' + version + '"></select>');
			$sel.attr('aria-label', 'Move ' + label);
			$sel.append('<option value="">Move to...</option>');
			allowed.forEach(function(target) {
				var txt = (ATS_BOARD.stageLabel && ATS_BOARD.stageLabel[target]) ? ATS_BOARD.stageLabel[target] : target;
				$sel.append('<option value="' + target + '">' + txt + '</option>');
			});
			$wrap.append($sel);
		}
		function moveCard(cardId, toStage, version, onFail) {
			$.post(ATS_BOARD.ajaxUrl, {
				action: 'ats_move_application',
				nonce: ATS_BOARD.nonce,
				application_id: cardId,
				to_stage: toStage,
				version: version
			}).done(function(res) {
				var $card = $('.ats-card[data-id="' + cardId + '"]');
				if (res && res.success) {
					var d = res.data;
					$card.attr('data-version', d.version).attr('data-stage', d.stage);
					$('.ats-col-cards[data-stage="' + d.stage + '"]').prepend($card);
					rebuildStageSelect($card, d.allowed_transitions || [], d.version);
					refreshCounts();
					showNotice('success', 'Moved to ' + d.stage_label + ' (v' + d.version + ').');
				} else {
					var errMsg = (res && res.data && res.data.message) ? res.data.message : 'Move failed.';
					if (res && res.data && res.data.current_stage) {
						$card.attr('data-version', res.data.current_version).attr('data-stage', res.data.current_stage);
						$('.ats-col-cards[data-stage="' + res.data.current_stage + '"]').prepend($card);
						rebuildStageSelect($card, res.data.allowed_transitions || [], res.data.current_version);
						refreshCounts();
					} else if (onFail) {
						onFail();
					}
					showNotice('error', errMsg);
				}
			}).fail(function() {
				showNotice('error', 'Network error while updating stage.');
				if (onFail) onFail();
			});
		}

		if (ATS_BOARD.canMove) {
			$('.ats-col-cards').sortable({
				connectWith: '.ats-col-cards',
				placeholder: 'ats-placeholder',
				receive: function(event, ui) {
					var $card = ui.item;
					var cardId = $card.data('id');
					var version = $card.attr('data-version');
					var toStage = $(this).data('stage');
					var $prevList = ui.sender;
					moveCard(cardId, toStage, version, function() {
						$prevList.append($card);
						refreshCounts();
					});
				}
			});
		}

		$(document).on('change', '.ats-stage-select', function() {
			var $sel = $(this);
			var stage = $sel.val();
			if (!stage) return;
			moveCard($sel.data('id'), stage, $sel.attr('data-version'), function() {
				$sel.val('');
			});
		});

		$(document).on('click', '.ats-open-details', function() {
			var id = $(this).data('id');
			$('#ats-app-modal').show();
			$('#ats-modal-body').text('Loading...');
			$.post(ATS_BOARD.ajaxUrl, {
				action: 'ats_get_application_details',
				nonce: ATS_BOARD.nonce,
				application_id: id
			}).done(function(res) {
				if (res && res.success) {
					$('#ats-modal-body').html(res.data.html);
				} else {
					$('#ats-modal-body').text((res && res.data && res.data.message) || 'Could not load details.');
				}
			});
		});

		$('#ats-close-modal').on('click', function() { $('#ats-app-modal').hide(); });

		$(document).on('submit', '#ats-note-form', function(e) {
			e.preventDefault();
			var $f = $(this);
			$.post(ATS_BOARD.ajaxUrl, {
				action: 'ats_save_note',
				nonce: ATS_BOARD.nonce,
				application_id: $f.find('[name="application_id"]').val(),
				internal_notes: $f.find('[name="internal_notes"]').val()
			}).done(function(res) {
				if (res && res.success) {
					showNotice('success', 'Internal note saved.');
				} else {
					showNotice('error', (res && res.data && res.data.message) || 'Could not save note.');
				}
			});
		});
	});
	</script>
	<?php
}

add_action( 'wp_ajax_ats_move_application', function () {
	check_ajax_referer( 'ats_kanban_nonce', 'nonce' );
	if ( ! current_user_can( 'ats_move_applications' ) ) {
		wp_send_json_error( [ 'message' => 'Forbidden.' ], 403 );
	}

	$app_id   = isset( $_POST['application_id'] ) ? absint( $_POST['application_id'] ) : 0;
	$to_stage = isset( $_POST['to_stage'] ) ? sanitize_key( wp_unslash( $_POST['to_stage'] ) ) : '';
	$version  = isset( $_POST['version'] ) ? absint( $_POST['version'] ) : 0;

	if ( ! $app_id || ! $version || ! array_key_exists( $to_stage, ats_allowed_stage_transitions() ) ) {
		wp_send_json_error( [ 'message' => 'Invalid request.' ], 400 );
	}

	global $wpdb;
	$apps_table       = $wpdb->prefix . 'ats_applications';
	$hist_table       = $wpdb->prefix . 'ats_application_history';
	$interviews_table = $wpdb->prefix . 'ats_interviews';

	$app = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$apps_table} WHERE id = %d", $app_id ), ARRAY_A );
	if ( ! $app ) {
		wp_send_json_error( [ 'message' => 'Application not found.' ], 404 );
	}

	$from_stage = $app['stage'];
	$allowed    = ats_allowed_stage_transitions()[ $from_stage ] ?? [];
	if ( ! in_array( $to_stage, $allowed, true ) ) {
		wp_send_json_error( [
			'message'             => 'Invalid stage transition from ' . ats_stage_label( $from_stage ) . ' to ' . ats_stage_label( $to_stage ) . '.',
			'current_stage'       => $from_stage,
			'current_version'     => (int) $app['version'],
			'allowed_transitions' => $allowed,
		], 409 );
	}

	$new_version = (int) $app['version'] + 1;
	$now_utc     = current_time( 'mysql', true );
	$user_id     = get_current_user_id();

	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$apps_table}
			 SET stage = %s, version = %d, updated_at = %s
			 WHERE id = %d AND version = %d AND stage = %s",
			$to_stage,
			$new_version,
			$now_utc,
			$app_id,
			$version,
			$from_stage
		)
	);

	if ( 1 !== (int) $updated ) {
		$fresh       = $wpdb->get_row( $wpdb->prepare( "SELECT stage, version FROM {$apps_table} WHERE id = %d", $app_id ), ARRAY_A );
		$fresh_stage = $fresh['stage'] ?? $from_stage;
		$fresh_trans = ats_allowed_stage_transitions()[ $fresh_stage ] ?? [];
		wp_send_json_error( [
			'message'             => 'Conflict: another reviewer already updated this application to ' . ats_stage_label( $fresh_stage ) . '. Please retry.',
			'current_stage'       => $fresh_stage,
			'current_version'     => (int) ( $fresh['version'] ?? $app['version'] ),
			'allowed_transitions' => $fresh_trans,
		], 409 );
	}

	$wpdb->insert(
		$hist_table,
		[
			'application_id' => $app_id,
			'from_stage'     => $from_stage,
			'to_stage'       => $to_stage,
			'changed_by'     => $user_id,
			'changed_at'     => $now_utc,
		],
		[ '%d', '%s', '%s', '%d', '%s' ]
	);

	$cancelled_interview = false;
	if ( 'rejected' === $to_stage ) {
		$cancelled = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$interviews_table}
				 SET status = 'cancelled', updated_at = %s
				 WHERE application_id = %d AND status IN ('scheduled', 'rescheduled')",
				$now_utc,
				$app_id
			)
		);
		$cancelled_interview = ( $cancelled && (int) $cancelled > 0 );
	}

	$job_title = get_the_title( (int) $app['job_id'] );
	$body      = "Hello {$app['applicant_name']},\n\nYour application for {$job_title} is now in stage: " . ats_stage_label( $to_stage ) . '.';

	$latest_iv = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM {$interviews_table} WHERE application_id = %d ORDER BY id DESC LIMIT 1",
			$app_id
		),
		ARRAY_A
	);
	if ( $latest_iv ) {
		$dt_utc = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $latest_iv['start_at'], new DateTimeZone( 'UTC' ) );
		$dt_loc = $dt_utc ? $dt_utc->setTimezone( wp_timezone() )->format( 'Y-m-d H:i' ) . ' (' . wp_timezone_string() . ')' : $latest_iv['start_at'];
		$body  .= "\n\nLatest Interview Details:\nDate & Time: {$dt_loc}\nDuration: {$latest_iv['duration_minutes']} minutes\nLocation/Link: {$latest_iv['location_or_link']}\nStatus: " . ( $cancelled_interview ? 'cancelled' : $latest_iv['status'] );
	}

	wp_mail(
		$app['applicant_email'],
		'Application Update: ' . $job_title,
		$body
	);

	wp_send_json_success( [
		'stage'               => $to_stage,
		'stage_label'         => ats_stage_label( $to_stage ),
		'version'             => $new_version,
		'allowed_transitions' => ats_allowed_stage_transitions()[ $to_stage ] ?? [],
		'terminal'            => in_array( $to_stage, [ 'hired', 'rejected' ], true ),
	] );
} );

add_action( 'wp_ajax_ats_get_application_details', function () {
	check_ajax_referer( 'ats_kanban_nonce', 'nonce' );
	if ( ! current_user_can( 'ats_view_applications' ) ) {
		wp_send_json_error( [ 'message' => 'Forbidden.' ], 403 );
	}

	$app_id = isset( $_POST['application_id'] ) ? absint( $_POST['application_id'] ) : 0;
	if ( ! $app_id ) {
		wp_send_json_error( [ 'message' => 'Invalid application.' ], 400 );
	}

	global $wpdb;
	$apps_table = $wpdb->prefix . 'ats_applications';
	$hist_table = $wpdb->prefix . 'ats_application_history';

	$app = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$apps_table} WHERE id = %d", $app_id ), ARRAY_A );
	if ( ! $app ) {
		wp_send_json_error( [ 'message' => 'Not found.' ], 404 );
	}

	$answers = json_decode( (string) $app['answers_snapshot_json'], true );
	$history = $wpdb->get_results(
		$wpdb->prepare( "SELECT * FROM {$hist_table} WHERE application_id = %d ORDER BY changed_at DESC, id DESC", $app_id ),
		ARRAY_A
	);

	ob_start();
	?>
	<h2><?php echo esc_html( $app['applicant_name'] ); ?></h2>
	<p><strong>Email:</strong> <?php echo esc_html( $app['applicant_email'] ); ?> | <strong>Stage:</strong> <?php echo esc_html( ats_stage_label( $app['stage'] ) ); ?></p>
	<?php if ( current_user_can( 'ats_download_cvs' ) ) : ?>
		<p><a class="button button-primary" href="<?php echo esc_url( ats_get_cv_download_url( $app['id'] ) ); ?>">Download CV (PDF)</a></p>
	<?php endif; ?>

	<h3>Answers Snapshot</h3>
	<ul>
		<?php foreach ( (array) $answers as $row ) : ?>
			<li><strong><?php echo esc_html( $row['question_text'] ?? '' ); ?>:</strong> <?php echo esc_html( $row['answer'] ?? '' ); ?></li>
		<?php endforeach; ?>
	</ul>

	<?php if ( current_user_can( 'ats_add_notes' ) ) : ?>
		<form id="ats-note-form">
			<input type="hidden" name="application_id" value="<?php echo esc_attr( $app['id'] ); ?>">
			<label><strong>Internal Notes (HR / Admin only)</strong><br>
				<textarea name="internal_notes" rows="3" class="large-text"><?php echo esc_textarea( (string) $app['internal_notes'] ); ?></textarea>
			</label><br><br>
			<button type="submit" class="button">Save Note</button>
		</form>
	<?php endif; ?>

	<h3>History</h3>
	<ul>
		<?php foreach ( (array) $history as $h ) :
			$u = get_userdata( (int) $h['changed_by'] );
			?>
			<li>
				<?php echo esc_html( ( $h['from_stage'] ? ats_stage_label( $h['from_stage'] ) . ' → ' : '' ) . ats_stage_label( $h['to_stage'] ) ); ?>
				by <?php echo esc_html( $u ? $u->display_name : 'User #' . (int) $h['changed_by'] ); ?>
				(<?php echo esc_html( $h['changed_at'] ); ?>)
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
	wp_send_json_success( [ 'html' => ob_get_clean() ] );
} );

add_action( 'wp_ajax_ats_save_note', function () {
	check_ajax_referer( 'ats_kanban_nonce', 'nonce' );
	if ( ! current_user_can( 'ats_add_notes' ) ) {
		wp_send_json_error( [ 'message' => 'Forbidden.' ], 403 );
	}

	$app_id = isset( $_POST['application_id'] ) ? absint( $_POST['application_id'] ) : 0;
	if ( ! $app_id ) {
		wp_send_json_error( [ 'message' => 'Invalid application.' ], 400 );
	}

	$notes = isset( $_POST['internal_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['internal_notes'] ) ) : '';

	global $wpdb;
	$table  = $wpdb->prefix . 'ats_applications';
	$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d", $app_id ) );
	if ( ! $exists ) {
		wp_send_json_error( [ 'message' => 'Application not found.' ], 404 );
	}

	$ok = $wpdb->update(
		$table,
		[ 'internal_notes' => $notes, 'updated_at' => current_time( 'mysql', true ) ],
		[ 'id' => $app_id ],
		[ '%s', '%s' ],
		[ '%d' ]
	);

	if ( false === $ok ) {
		wp_send_json_error( [ 'message' => 'Database error.' ], 500 );
	}
	wp_send_json_success();
} );

function ats_send_application_confirmation_email( $application_id ) {
	global $wpdb;
	$table = $wpdb->prefix . 'ats_applications';
	$app   = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $application_id ) ),
		ARRAY_A
	);
	if ( ! $app ) {
		return false;
	}

	$job_title = get_the_title( (int) $app['job_id'] );
	$subject   = 'Application Received: ' . $job_title;
	$body      = sprintf(
		"Hello %s,\n\nWe have received your application for %s.\nCurrent stage: %s.\n\nThank you.",
		$app['applicant_name'],
		$job_title,
		ats_stage_label( $app['stage'] )
	);

	return wp_mail( $app['applicant_email'], $subject, $body );
}

function ats_get_interviewers_list() {
	$users = get_users( [
		'role__in' => [ 'ats_hr_manager', 'administrator' ],
		'orderby'  => 'display_name',
		'order'    => 'ASC',
	] );
	return is_array( $users ) ? $users : [];
}

function ats_is_valid_interviewer( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user ) {
		return false;
	}
	$roles = (array) $user->roles;
	return (bool) array_intersect( [ 'ats_hr_manager', 'administrator' ], $roles );
}

function ats_has_interviewer_conflict( $interviewer_id, $start_utc, $duration_minutes, $exclude_interview_id = 0 ) {
	global $wpdb;
	$table = $wpdb->prefix . 'ats_interviews';

	$start_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $start_utc, new DateTimeZone( 'UTC' ) );
	if ( ! $start_dt ) {
		return true;
	}
	$end_dt = $start_dt->modify( '+' . max( 15, (int) $duration_minutes ) . ' minutes' );

	$sql    = "SELECT id, start_at, duration_minutes
			FROM {$table}
			WHERE interviewer_user_id = %d
			  AND status <> 'cancelled'";
	$params = [ (int) $interviewer_id ];

	if ( $exclude_interview_id > 0 ) {
		$sql     .= ' AND id <> %d';
		$params[] = (int) $exclude_interview_id;
	}

	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
	foreach ( (array) $rows as $row ) {
		$ex_start = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $row['start_at'], new DateTimeZone( 'UTC' ) );
		if ( ! $ex_start ) {
			continue;
		}
		$ex_end = $ex_start->modify( '+' . max( 15, (int) $row['duration_minutes'] ) . ' minutes' );
		if ( $start_dt < $ex_end && $end_dt > $ex_start ) {
			return true;
		}
	}

	return false;
}

add_action( 'admin_menu', function () {
	add_submenu_page(
		'ats-kanban',
		'Interviews',
		'Interviews',
		'ats_manage_interviews',
		'ats-interviews',
		'ats_render_interviews_page'
	);
} );

function ats_render_interviews_page() {
	if ( ! current_user_can( 'ats_manage_interviews' ) ) {
		wp_die( 'Forbidden', 403 );
	}

	global $wpdb;
	$apps_table       = $wpdb->prefix . 'ats_applications';
	$interviews_table = $wpdb->prefix . 'ats_interviews';
	$notice           = '';
	$notice_type      = 'updated';

	if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['ats_save_interview_submit'] ) ) {
		check_admin_referer( 'ats_save_interview_action', 'ats_interview_nonce' );

		$app_id         = isset( $_POST['application_id'] ) ? absint( $_POST['application_id'] ) : 0;
		$interviewer_id = isset( $_POST['interviewer_user_id'] ) ? absint( $_POST['interviewer_user_id'] ) : 0;
		$duration       = isset( $_POST['duration_minutes'] ) ? max( 15, min( 240, absint( $_POST['duration_minutes'] ) ) ) : 30;
		$location       = isset( $_POST['location_or_link'] ) ? sanitize_text_field( wp_unslash( $_POST['location_or_link'] ) ) : '';
		$start_local    = isset( $_POST['start_at_local'] ) ? sanitize_text_field( wp_unslash( $_POST['start_at_local'] ) ) : '';
		$status         = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'scheduled';

		if ( ! in_array( $status, [ 'scheduled', 'rescheduled', 'completed', 'cancelled' ], true ) ) {
			$status = 'scheduled';
		}

		$app = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$apps_table} WHERE id = %d", $app_id ), ARRAY_A );
		$dt  = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $start_local, wp_timezone() );

		if ( ! $app ) {
			$notice      = 'Invalid application selected.';
			$notice_type = 'error';
		} elseif ( 'interview' !== $app['stage'] ) {
			$notice      = 'Interviews can only be scheduled or updated for applications in the Interview stage.';
			$notice_type = 'error';
		} elseif ( ! $interviewer_id || ! ats_is_valid_interviewer( $interviewer_id ) ) {
			$notice      = 'Please select a valid HR or administrator interviewer.';
			$notice_type = 'error';
		} elseif ( '' === $location ) {
			$notice      = 'Meeting link or location is required.';
			$notice_type = 'error';
		} elseif ( ! $dt ) {
			$notice      = 'Invalid date and time format.';
			$notice_type = 'error';
		} elseif ( 'cancelled' !== $status && $dt <= current_datetime() ) {
			$notice      = 'Interviews cannot be scheduled in the past.';
			$notice_type = 'error';
		} else {
			$start_utc  = $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			$existing   = $wpdb->get_row(
				$wpdb->prepare( "SELECT id FROM {$interviews_table} WHERE application_id = %d ORDER BY id DESC LIMIT 1", $app_id ),
				ARRAY_A
			);
			$exclude_id = $existing ? (int) $existing['id'] : 0;

			if ( 'cancelled' !== $status && ats_has_interviewer_conflict( $interviewer_id, $start_utc, $duration, $exclude_id ) ) {
				$notice      = 'Conflict: this interviewer already has an overlapping interview.';
				$notice_type = 'error';
			} else {
				$now_utc   = current_time( 'mysql', true );
				$is_update = (bool) $existing;

				if ( $is_update ) {
					$final_status = ( 'scheduled' === $status ) ? 'rescheduled' : $status;
					$ok           = $wpdb->update(
						$interviews_table,
						[
							'interviewer_user_id' => $interviewer_id,
							'start_at'            => $start_utc,
							'duration_minutes'    => $duration,
							'location_or_link'    => $location,
							'status'              => $final_status,
							'updated_at'          => $now_utc,
						],
						[ 'id' => (int) $existing['id'] ],
						[ '%d', '%s', '%d', '%s', '%s', '%s' ],
						[ '%d' ]
					);
				} else {
					$final_status = 'scheduled';
					$ok           = $wpdb->insert(
						$interviews_table,
						[
							'application_id'      => $app_id,
							'interviewer_user_id' => $interviewer_id,
							'start_at'            => $start_utc,
							'duration_minutes'    => $duration,
							'location_or_link'    => $location,
							'status'              => $final_status,
							'created_at'          => $now_utc,
							'updated_at'          => $now_utc,
						],
						[ '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s' ]
					);
				}

				if ( false === $ok ) {
					$notice      = 'Database error while saving interview.';
					$notice_type = 'error';
				} else {
					$job_title = get_the_title( (int) $app['job_id'] );
					$label_dt  = $dt->format( 'Y-m-d H:i' ) . ' (' . wp_timezone_string() . ')';
					$sent      = wp_mail(
						$app['applicant_email'],
						( $is_update ? 'Interview Updated: ' : 'Interview Scheduled: ' ) . $job_title,
						sprintf(
							"Hello %s,\n\nYour interview for %s is set for %s (%d minutes).\nLocation/Link: %s\nStatus: %s.",
							$app['applicant_name'],
							$job_title,
							$label_dt,
							$duration,
							$location,
							$final_status
						)
					);
					$notice      = $sent
						? ( $is_update ? 'Interview updated and notification sent.' : 'Interview scheduled and notification sent.' )
						: ( $is_update ? 'Interview updated (email delivery could not be confirmed).' : 'Interview scheduled (email delivery could not be confirmed).' );
					$notice_type = 'updated';
				}
			}
		}
	}

	$applications = $wpdb->get_results(
		"SELECT id, job_id, applicant_name, applicant_email, stage
		 FROM {$apps_table}
		 WHERE stage = 'interview'
		 ORDER BY submitted_at DESC",
		ARRAY_A
	);
	$interviewers = ats_get_interviewers_list();
	$interviews   = $wpdb->get_results(
		"SELECT i.*, a.applicant_name, a.applicant_email, a.job_id
		 FROM {$interviews_table} i
		 INNER JOIN {$apps_table} a ON a.id = i.application_id
		 ORDER BY i.start_at ASC",
		ARRAY_A
	);
	$preselect_app = isset( $_GET['application_id'] ) ? absint( $_GET['application_id'] ) : 0;
	?>
	<div class="wrap">
		<h1>Interviews Schedule</h1>

		<?php if ( '' !== $notice ) : ?>
			<div class="notice <?php echo esc_attr( 'error' === $notice_type ? 'notice-error' : 'notice-success' ); ?>"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<h2>Schedule / Reschedule Interview</h2>
		<form method="post" style="max-width:640px;background:#fff;padding:16px;border:1px solid #ccd0d4;margin-bottom:24px;">
			<?php wp_nonce_field( 'ats_save_interview_action', 'ats_interview_nonce' ); ?>
			<p>
				<label><strong>Application (Interview stage only)</strong><br>
					<select name="application_id" class="widefat" required>
						<option value="">Select application...</option>
						<?php foreach ( (array) $applications as $a ) : ?>
							<option value="<?php echo esc_attr( $a['id'] ); ?>" <?php selected( $preselect_app, (int) $a['id'] ); ?>>
								#<?php echo esc_html( $a['id'] ); ?> — <?php echo esc_html( $a['applicant_name'] ); ?> (<?php echo esc_html( get_the_title( (int) $a['job_id'] ) ); ?>)
							</option>
						<?php endforeach; ?>
					</select>
				</label>
			</p>
			<p>
				<label><strong>Interviewer</strong><br>
					<select name="interviewer_user_id" class="widefat" required>
						<option value="">Select interviewer...</option>
						<?php foreach ( $interviewers as $u ) : ?>
							<option value="<?php echo esc_attr( $u->ID ); ?>"><?php echo esc_html( $u->display_name . ' (' . $u->user_email . ')' ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</p>
			<p>
				<label><strong>Date & Time (<?php echo esc_html( wp_timezone_string() ); ?>)</strong><br>
					<input type="datetime-local" name="start_at_local" required>
				</label>
			</p>
			<p>
				<label><strong>Duration (minutes)</strong><br>
					<input type="number" name="duration_minutes" value="30" min="15" max="240" step="15" required>
				</label>
			</p>
			<p>
				<label><strong>Meeting Link or Location</strong><br>
					<input type="text" name="location_or_link" class="widefat" required>
				</label>
			</p>
			<p>
				<label><strong>Status</strong><br>
					<select name="status">
						<option value="scheduled">Scheduled</option>
						<option value="rescheduled">Rescheduled</option>
						<option value="completed">Completed</option>
						<option value="cancelled">Cancelled</option>
					</select>
				</label>
			</p>
			<button type="submit" name="ats_save_interview_submit" value="1" class="button button-primary">Save Interview</button>
		</form>

		<h2>Scheduled Interviews</h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th>Candidate</th>
					<th>Job</th>
					<th>Interviewer</th>
					<th>Date & Time (<?php echo esc_html( wp_timezone_string() ); ?>)</th>
					<th>Duration</th>
					<th>Location / Link</th>
					<th>Status</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( (array) $interviews as $iv ) :
					$u      = get_userdata( (int) $iv['interviewer_user_id'] );
					$dt_utc = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $iv['start_at'], new DateTimeZone( 'UTC' ) );
					$dt_loc = $dt_utc ? $dt_utc->setTimezone( wp_timezone() )->format( 'Y-m-d H:i' ) : $iv['start_at'];
					?>
					<tr>
						<td><?php echo esc_html( $iv['applicant_name'] ); ?></td>
						<td><?php echo esc_html( get_the_title( (int) $iv['job_id'] ) ); ?></td>
						<td><?php echo esc_html( $u ? $u->display_name : '#' . (int) $iv['interviewer_user_id'] ); ?></td>
						<td><?php echo esc_html( $dt_loc ); ?></td>
						<td><?php echo esc_html( $iv['duration_minutes'] ); ?> min</td>
						<td><?php echo esc_html( $iv['location_or_link'] ); ?></td>
						<td><?php echo esc_html( $iv['status'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/* -------------------------------------------------------------------------
 * Custom Front-end Auth (Applicant isolation from wp-login.php & wp-admin)
 * ------------------------------------------------------------------------- */

function ats_auth_page_url( $slug, $fallback_path = '' ) {
	$page = get_page_by_path( $slug );
	if ( $page instanceof WP_Post ) {
		return get_permalink( $page->ID );
	}
	return home_url( $fallback_path ? $fallback_path : '/' . trim( $slug, '/' ) . '/' );
}

add_filter( 'login_url', function ( $login_url, $redirect, $force_reauth ) {
	$url = ats_auth_page_url( 'sign-in' );
	if ( $redirect ) {
		$url = add_query_arg( 'redirect_to', $redirect, $url );
	}
	return $url;
}, 10, 3 );

add_filter( 'register_url', function () {
	return ats_auth_page_url( 'register' );
} );

add_filter( 'logout_url', function ( $logout_url, $redirect ) {
	$target = $redirect ? $redirect : home_url( '/' );
	return wp_nonce_url(
		add_query_arg(
			[
				'action'      => 'ats_logout',
				'redirect_to' => $target,
			],
			admin_url( 'admin-post.php' )
		),
		'ats_logout_action'
	);
}, 10, 2 );

add_action( 'admin_post_ats_logout', 'ats_handle_custom_logout' );
add_action( 'admin_post_nopriv_ats_logout', 'ats_handle_custom_logout' );

function ats_handle_custom_logout() {
	check_admin_referer( 'ats_logout_action' );
	wp_logout();
	$redirect = isset( $_GET['redirect_to'] ) ? wp_unslash( $_GET['redirect_to'] ) : home_url( '/' );
	wp_safe_redirect( wp_validate_redirect( $redirect, home_url( '/' ) ) );
	exit;
}

// Keep applicants out of wp-admin while allowing AJAX and admin-post (CV download/logout).
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		return;
	}
	global $pagenow;
	if ( in_array( $pagenow, [ 'admin-post.php', 'admin-ajax.php' ], true ) ) {
		return;
	}
	if ( is_user_logged_in() && ! current_user_can( 'ats_view_applications' ) && ! current_user_can( 'manage_options' ) ) {
		wp_safe_redirect( ats_auth_page_url( 'applicant-portal' ) );
		exit;
	}
} );

// Hide WordPress admin bar for applicants on the front-end.
add_action( 'after_setup_theme', function () {
	if ( is_user_logged_in() && ! current_user_can( 'ats_view_applications' ) && ! current_user_can( 'manage_options' ) ) {
		show_admin_bar( false );
	}
} );