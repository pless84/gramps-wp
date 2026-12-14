<?php
/**
 * Index of all surnames, grouped by first letter.
 *
 * @package GrampsWP
 * @var array<string,int> $surnames
 */

use GrampsWP\Front\Router;

defined( 'ABSPATH' ) || exit;

$gwp_groups = array();
foreach ( $surnames as $gwp_name => $gwp_count ) {
	$gwp_letter                  = mb_strtoupper( mb_substr( remove_accents( (string) $gwp_name ), 0, 1 ) );
	$gwp_groups[ $gwp_letter ][] = array( (string) $gwp_name, $gwp_count );
}
?>
<div class="gwp gwp-surnames">
	<?php if ( ! $gwp_groups ) : ?>
		<p><?php esc_html_e( 'The tree is empty.', 'gramps-wp' ); ?></p>
	<?php endif; ?>
	<p class="gwp-letters">
		<?php foreach ( array_keys( $gwp_groups ) as $gwp_letter ) : ?>
			<a href="#gwp-letter-<?php echo esc_attr( $gwp_letter ); ?>"><?php echo esc_html( $gwp_letter ); ?></a>
		<?php endforeach; ?>
	</p>
	<?php foreach ( $gwp_groups as $gwp_letter => $gwp_names ) : ?>
		<h2 id="gwp-letter-<?php echo esc_attr( $gwp_letter ); ?>"><?php echo esc_html( $gwp_letter ); ?></h2>
		<ul class="gwp-surname-list">
			<?php foreach ( $gwp_names as [ $gwp_name, $gwp_count ] ) : ?>
				<li><a href="<?php echo esc_url( Router::surname_url( $gwp_name ) ); ?>"><?php echo esc_html( $gwp_name ); ?></a> <span class="gwp-count"><?php echo esc_html( number_format_i18n( $gwp_count ) ); ?></span></li>
			<?php endforeach; ?>
		</ul>
	<?php endforeach; ?>
</div>
