<?php
/**
 * A person's page.
 *
 * @package GrampsWP
 * @var \GrampsWP\Model\Person $person
 */

use GrampsWP\Front\Html;
use GrampsWP\Front\MediaProxy;
use GrampsWP\Front\Router;

defined( 'ABSPATH' ) || exit;

$gwp_parents  = $person->parent_family;
$gwp_siblings = $gwp_parents ? array_filter( $gwp_parents->children, static fn( $c ) => $c->handle !== $person->handle ) : array();
// Gramps treats the first image of a person as their portrait.
$gwp_portrait = current( array_filter( $person->media, static fn( $m ) => $m->is_image() ) ) ?: null;
?>
<div class="gwp gwp-person gwp-gender-<?php echo esc_attr( strtolower( $person->gender ) ); ?>">

	<?php if ( $person->masked ) : ?>
		<p class="gwp-notice"><?php esc_html_e( 'Details of people who may still be alive are not shown.', 'gramps-wp' ); ?></p>
	<?php endif; ?>

	<?php if ( $gwp_portrait ) : ?>
		<figure class="gwp-portrait">
			<a href="<?php echo esc_url( MediaProxy::url( $gwp_portrait, 'large' ) ); ?>">
				<img src="<?php echo esc_url( MediaProxy::url( $gwp_portrait, MediaProxy::portrait_variant( $gwp_portrait ) ) ); ?>" alt="<?php echo esc_attr( $person->name() ); ?>">
			</a>
		</figure>
	<?php endif; ?>

	<dl class="gwp-vitals">
		<?php if ( $person->birth ) : ?>
			<dt><?php echo Html::event_type( $person->birth->type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dt>
			<dd><?php echo Html::event_summary( $person->birth ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
		<?php endif; ?>
		<?php if ( $person->death ) : ?>
			<dt><?php echo Html::event_type( $person->death->type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dt>
			<dd><?php echo Html::event_summary( $person->death ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
		<?php endif; ?>
		<?php if ( $person->alternate_names ) : ?>
			<dt><?php esc_html_e( 'Also known as', 'gramps-wp' ); ?></dt>
			<dd><?php echo esc_html( implode( '; ', $person->alternate_names ) ); ?></dd>
		<?php endif; ?>
		<dt><?php esc_html_e( 'ID', 'gramps-wp' ); ?></dt>
		<dd><?php echo esc_html( $person->gramps_id ); ?></dd>
	</dl>

	<p class="gwp-chart-links">
		<a href="<?php echo esc_url( Router::tree_url( $person->gramps_id ) ); ?>"><?php esc_html_e( 'Ancestors', 'gramps-wp' ); ?></a> ·
		<a href="<?php echo esc_url( Router::tree_url( $person->gramps_id, 'descendants' ) ); ?>"><?php esc_html_e( 'Descendants', 'gramps-wp' ); ?></a>
	</p>

	<?php if ( $person->events ) : ?>
		<h2><?php esc_html_e( 'Events', 'gramps-wp' ); ?></h2>
		<?php echo \GrampsWP\Front\View::render( 'partials/events', array( 'events' => $person->events ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>

	<?php if ( $gwp_parents ) : ?>
		<h2><?php esc_html_e( 'Parents', 'gramps-wp' ); ?></h2>
		<ul class="gwp-relatives">
			<?php if ( $gwp_parents->father ) : ?>
				<li><?php echo Html::person_link( $gwp_parents->father ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
			<?php endif; ?>
			<?php if ( $gwp_parents->mother ) : ?>
				<li><?php echo Html::person_link( $gwp_parents->mother ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
			<?php endif; ?>
		</ul>
		<p class="gwp-family-link"><a href="<?php echo esc_url( Router::family_url( $gwp_parents->gramps_id ) ); ?>"><?php esc_html_e( 'View family', 'gramps-wp' ); ?></a></p>

		<?php if ( $gwp_siblings ) : ?>
			<h2><?php esc_html_e( 'Siblings', 'gramps-wp' ); ?></h2>
			<ul class="gwp-relatives">
				<?php foreach ( $gwp_siblings as $gwp_sibling ) : ?>
					<li><?php echo Html::person_link( $gwp_sibling ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	<?php endif; ?>

	<?php foreach ( $person->families as $gwp_family ) : ?>
		<?php $gwp_spouse = $gwp_family->spouse_of( $person->handle ); ?>
		<section class="gwp-family-section">
			<h2>
				<?php
				if ( $gwp_spouse ) {
					/* translators: %s: link to the partner */
					printf( esc_html__( 'Family with %s', 'gramps-wp' ), Html::person_link( $gwp_spouse, false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} else {
					esc_html_e( 'Family', 'gramps-wp' );
				}
				?>
			</h2>
			<?php if ( $gwp_family->marriage() ) : ?>
				<p><?php esc_html_e( 'Married', 'gramps-wp' ); ?> <?php echo Html::event_summary( $gwp_family->marriage() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<?php endif; ?>
			<?php if ( $gwp_family->children ) : ?>
				<h3><?php esc_html_e( 'Children', 'gramps-wp' ); ?></h3>
				<ul class="gwp-relatives">
					<?php foreach ( $gwp_family->children as $gwp_child ) : ?>
						<li><?php echo Html::person_link( $gwp_child ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p class="gwp-family-link"><a href="<?php echo esc_url( Router::family_url( $gwp_family->gramps_id ) ); ?>"><?php esc_html_e( 'View family', 'gramps-wp' ); ?></a></p>
		</section>
	<?php endforeach; ?>

	<?php if ( $person->media ) : ?>
		<h2><?php esc_html_e( 'Photos and documents', 'gramps-wp' ); ?></h2>
		<?php echo \GrampsWP\Front\View::render( 'partials/media', array( 'media' => $person->media ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>

	<?php if ( $person->notes ) : ?>
		<h2><?php esc_html_e( 'Notes', 'gramps-wp' ); ?></h2>
		<?php foreach ( $person->notes as $gwp_note ) : ?>
			<div class="gwp-note"><?php echo Html::note( $gwp_note ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
