<?php
/**
 * A family's page.
 *
 * @package GrampsWP
 * @var \GrampsWP\Model\Family $family
 */

use GrampsWP\Front\Html;
use GrampsWP\Front\View;

defined( 'ABSPATH' ) || exit;
?>
<div class="gwp gwp-family">
	<dl class="gwp-vitals">
		<dt><?php esc_html_e( 'Father', 'gramps-wp' ); ?></dt>
		<dd><?php echo Html::person_link( $family->father ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
		<dt><?php esc_html_e( 'Mother', 'gramps-wp' ); ?></dt>
		<dd><?php echo Html::person_link( $family->mother ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
		<?php if ( '' !== $family->relationship ) : ?>
			<dt><?php esc_html_e( 'Relationship', 'gramps-wp' ); ?></dt>
			<dd><?php echo esc_html( $family->relationship ); ?></dd>
		<?php endif; ?>
		<dt><?php esc_html_e( 'ID', 'gramps-wp' ); ?></dt>
		<dd><?php echo esc_html( $family->gramps_id ); ?></dd>
	</dl>

	<?php if ( $family->events ) : ?>
		<h2><?php esc_html_e( 'Events', 'gramps-wp' ); ?></h2>
		<?php echo View::render( 'partials/events', array( 'events' => $family->events ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>

	<?php if ( $family->children ) : ?>
		<h2><?php esc_html_e( 'Children', 'gramps-wp' ); ?></h2>
		<ul class="gwp-relatives">
			<?php foreach ( $family->children as $gwp_child ) : ?>
				<li><?php echo Html::person_link( $gwp_child ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $family->notes ) : ?>
		<h2><?php esc_html_e( 'Notes', 'gramps-wp' ); ?></h2>
		<?php foreach ( $family->notes as $gwp_note ) : ?>
			<div class="gwp-note"><?php echo Html::note( $gwp_note ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
