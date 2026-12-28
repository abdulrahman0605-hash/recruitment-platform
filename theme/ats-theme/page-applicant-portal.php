<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<h1>Applicant Portal</h1>

<?php if ( ! is_user_logged_in() ) : ?>
	<div class="ats-card ats-form">
		<h2>Sign In</h2>
		<p>Sign in with your applicant account to track your applications and upcoming interviews.</p>
		<?php wp_login_form( [ 'redirect' => ats_theme_portal_url() ] ); ?>
		<p>New here? <a href="<?php echo esc_url( wp_registration_url() ); ?>">Create an applicant account</a>.</p>
	</div>
<?php else :
	global $wpdb;
	$user_id          = get_current_user_id();
	$apps_table       = $wpdb->prefix . 'ats_applications';
	$interviews_table = $wpdb->prefix . 'ats_interviews';

	$apps = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, job_id, stage, submitted_at
			 FROM {$apps_table}
			 WHERE applicant_user_id = %d
			 ORDER BY submitted_at DESC",
			$user_id
		),
		ARRAY_A
	);
	?>
	<div class="ats-card">
		<h2>My Applications</h2>
		<?php if ( empty( $apps ) ) : ?>
			<p>You have not applied to any jobs yet. <a href="<?php echo esc_url( get_post_type_archive_link( 'ats_job' ) ); ?>">Browse open jobs</a>.</p>
		<?php else : ?>
			<div class="ats-table-wrap">
				<table class="ats-table">
					<thead>
						<tr>
							<th>Job</th>
							<th>Submitted</th>
							<th>Stage</th>
							<th>Upcoming Interview</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $apps as $app ) :
							$iv = $wpdb->get_row(
								$wpdb->prepare(
									"SELECT start_at, duration_minutes, location_or_link, status
									 FROM {$interviews_table}
									 WHERE application_id = %d AND status <> 'cancelled'
									 ORDER BY start_at DESC LIMIT 1",
									(int) $app['id']
								),
								ARRAY_A
							);
							$stage_label = function_exists( 'ats_stage_label' ) ? ats_stage_label( $app['stage'] ) : ucfirst( $app['stage'] );
							?>
							<tr>
								<td><a href="<?php echo esc_url( get_permalink( (int) $app['job_id'] ) ); ?>"><?php echo esc_html( get_the_title( (int) $app['job_id'] ) ); ?></a></td>
								<td><?php echo esc_html( $app['submitted_at'] ); ?></td>
								<td><span class="ats-badge"><?php echo esc_html( $stage_label ); ?></span></td>
								<td>
									<?php if ( $iv ) :
										$dt_utc = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $iv['start_at'], new DateTimeZone( 'UTC' ) );
										$dt_loc = $dt_utc ? $dt_utc->setTimezone( wp_timezone() )->format( 'Y-m-d H:i' ) : $iv['start_at'];
										?>
										<?php echo esc_html( $dt_loc . ' (' . wp_timezone_string() . '), ' . $iv['duration_minutes'] . ' min' ); ?><br>
										<small><?php echo esc_html( $iv['location_or_link'] ); ?></small>
									<?php else : ?>
										—
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>
<?php endif;

get_footer();