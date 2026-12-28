<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$selected_dept = isset( $_GET['department'] ) ? sanitize_text_field( wp_unslash( $_GET['department'] ) ) : '';
$selected_loc  = isset( $_GET['location'] ) ? sanitize_text_field( wp_unslash( $_GET['location'] ) ) : '';

$meta_query = [];
if ( '' !== $selected_dept ) {
	$meta_query[] = [
		'key'   => '_ats_department',
		'value' => $selected_dept,
	];
}
if ( '' !== $selected_loc ) {
	$meta_query[] = [
		'key'   => '_ats_location',
		'value' => $selected_loc,
	];
}

$all_jobs = get_posts( [
	'post_type'      => 'ats_job',
	'post_status'    => 'publish',
	'posts_per_page' => -1,
] );

$departments = [];
$locations   = [];
foreach ( $all_jobs as $j ) {
	$d = (string) get_post_meta( $j->ID, '_ats_department', true );
	$l = (string) get_post_meta( $j->ID, '_ats_location', true );
	if ( '' !== $d && ! in_array( $d, $departments, true ) ) {
		$departments[] = $d;
	}
	if ( '' !== $l && ! in_array( $l, $locations, true ) ) {
		$locations[] = $l;
	}
}
sort( $departments );
sort( $locations );

$query_args = [
	'post_type'      => 'ats_job',
	'post_status'    => 'publish',
	'posts_per_page' => 20,
];
if ( ! empty( $meta_query ) ) {
	$query_args['meta_query'] = $meta_query;
}
$jobs = new WP_Query( $query_args );
?>

<h1>Open Positions</h1>

<form method="get" class="ats-card ats-filters">
	<div>
		<label for="ats-dept">Department</label>
		<select id="ats-dept" name="department">
			<option value="">All Departments</option>
			<?php foreach ( $departments as $d ) : ?>
				<option value="<?php echo esc_attr( $d ); ?>" <?php selected( $selected_dept, $d ); ?>><?php echo esc_html( $d ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div>
		<label for="ats-loc">Location</label>
		<select id="ats-loc" name="location">
			<option value="">All Locations</option>
			<?php foreach ( $locations as $l ) : ?>
				<option value="<?php echo esc_attr( $l ); ?>" <?php selected( $selected_loc, $l ); ?>><?php echo esc_html( $l ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div style="display:flex;align-items:flex-end;gap:8px;">
		<button type="submit" class="ats-btn">Filter</button>
		<a class="ats-btn ats-btn-secondary" href="<?php echo esc_url( get_post_type_archive_link( 'ats_job' ) ); ?>">Reset</a>
	</div>
</form>

<?php if ( $jobs->have_posts() ) : ?>
	<?php while ( $jobs->have_posts() ) : $jobs->the_post();
		$jid     = get_the_ID();
		$dept    = (string) get_post_meta( $jid, '_ats_department', true );
		$loc     = (string) get_post_meta( $jid, '_ats_location', true );
		$type    = (string) get_post_meta( $jid, '_ats_employment_type', true );
		$is_open = function_exists( 'ats_is_job_open_for_applications' ) ? ats_is_job_open_for_applications( $jid ) : true;
		?>
		<article class="ats-card">
			<h2 style="margin:0 0 6px;"><a href="<?php echo esc_url( get_permalink() ); ?>"><?php the_title(); ?></a></h2>
			<div class="ats-meta">
				<?php if ( '' !== $dept ) : ?><span>Department: <?php echo esc_html( $dept ); ?></span><?php endif; ?>
				<?php if ( '' !== $loc ) : ?><span>Location: <?php echo esc_html( $loc ); ?></span><?php endif; ?>
				<?php if ( '' !== $type ) : ?><span>Type: <?php echo esc_html( $type ); ?></span><?php endif; ?>
				<span class="ats-badge <?php echo esc_attr( $is_open ? 'ats-badge-open' : 'ats-badge-closed' ); ?>">
					<?php echo esc_html( $is_open ? 'Open' : 'Closed' ); ?>
				</span>
			</div>
			<a class="ats-btn" href="<?php echo esc_url( get_permalink() ); ?>">View &amp; Apply</a>
		</article>
	<?php endwhile; wp_reset_postdata(); ?>
<?php else : ?>
	<div class="ats-card"><p>No positions match your filters.</p></div>
<?php endif; ?>

<?php get_footer(); ?>