<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

while ( have_posts() ) : the_post();
	$jid     = get_the_ID();
	$dept    = (string) get_post_meta( $jid, '_ats_department', true );
	$loc     = (string) get_post_meta( $jid, '_ats_location', true );
	$type    = (string) get_post_meta( $jid, '_ats_employment_type', true );
	$closing = (string) get_post_meta( $jid, '_ats_closing_date', true );
	$is_open = function_exists( 'ats_is_job_open_for_applications' ) ? ats_is_job_open_for_applications( $jid ) : true;
	?>
	<article class="ats-card">
		<p><a href="<?php echo esc_url( get_post_type_archive_link( 'ats_job' ) ); ?>">&larr; Back to Jobs</a></p>
		<h1><?php the_title(); ?></h1>
		<div class="ats-meta">
			<?php if ( '' !== $dept ) : ?><span><strong>Department:</strong> <?php echo esc_html( $dept ); ?></span><?php endif; ?>
			<?php if ( '' !== $loc ) : ?><span><strong>Location:</strong> <?php echo esc_html( $loc ); ?></span><?php endif; ?>
			<?php if ( '' !== $type ) : ?><span><strong>Type:</strong> <?php echo esc_html( $type ); ?></span><?php endif; ?>
			<?php if ( '' !== $closing ) : ?><span><strong>Closing:</strong> <?php echo esc_html( $closing ); ?> (<?php echo esc_html( wp_timezone_string() ); ?>)</span><?php endif; ?>
			<span class="ats-badge <?php echo esc_attr( $is_open ? 'ats-badge-open' : 'ats-badge-closed' ); ?>">
				<?php echo esc_html( $is_open ? 'Open' : 'Closed' ); ?>
			</span>
		</div>
		<div style="margin-top:16px;"><?php the_content(); ?></div>
	</article>

	<section class="ats-card ats-form">
		<h2>Apply for this Position</h2>
		<?php echo do_shortcode( '[ats_apply_form]' ); ?>
	</section>
<?php endwhile;

get_footer();