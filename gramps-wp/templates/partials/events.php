<?php
/**
 * Table of events.
 *
 * @package GrampsWP
 * @var \GrampsWP\Model\Event[] $events
 */

use GrampsWP\Front\Html;

defined( 'ABSPATH' ) || exit;
?>
<table class="gwp-events">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Event', 'gramps-wp' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Date', 'gramps-wp' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Place', 'gramps-wp' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Description', 'gramps-wp' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $events as $gwp_event ) : ?>
			<tr>
				<td><?php echo Html::event_type( $gwp_event->type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
				<td><?php echo esc_html( $gwp_event->date ); ?></td>
				<td><?php echo esc_html( $gwp_event->place ); ?></td>
				<td><?php echo esc_html( $gwp_event->description ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
