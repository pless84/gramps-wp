<?php
/**
 * Compact person card, used by the [gramps_person] shortcode and the Person block.
 *
 * @package GrampsWP
 * @var \GrampsWP\Model\Person $person
 */

use GrampsWP\Front\Html;

defined( 'ABSPATH' ) || exit;
?>
<div class="gwp gwp-card gwp-gender-<?php echo esc_attr( strtolower( $person->gender ) ); ?>">
	<p class="gwp-card-name"><?php echo Html::person_link( $person, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
	<?php if ( $person->birth ) : ?>
		<p><span class="gwp-label"><?php echo Html::event_type( $person->birth->type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>:</span> <?php echo Html::event_summary( $person->birth ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
	<?php endif; ?>
	<?php if ( $person->death ) : ?>
		<p><span class="gwp-label"><?php echo Html::event_type( $person->death->type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>:</span> <?php echo Html::event_summary( $person->death ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
	<?php endif; ?>
	<?php if ( $person->parent_family && ( $person->parent_family->father || $person->parent_family->mother ) ) : ?>
		<p><span class="gwp-label"><?php esc_html_e( 'Parents', 'gramps-wp' ); ?>:</span>
			<?php echo implode( ', ', array_map( array( Html::class, 'person_link' ), array_filter( array( $person->parent_family->father, $person->parent_family->mother ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</p>
	<?php endif; ?>
</div>
