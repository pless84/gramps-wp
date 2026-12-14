<?php
/**
 * Descendant chart as an indented list: person, then per family the partner and the children.
 *
 * @package GrampsWP
 * @var array $root Node: person, families[ {family, spouse, children[]} ].
 */

use GrampsWP\Front\Html;

defined( 'ABSPATH' ) || exit;

$gwp_node = static function ( array $node, int $generation ) use ( &$gwp_node ): string {
	$person = $node['person'];
	$html   = '<li><span class="gwp-gen">' . (int) $generation . '.</span> ' . Html::person_link( $person );
	foreach ( $node['families'] as $family ) {
		$html .= '<div class="gwp-spouse">';
		if ( $family['spouse'] ) {
			$html .= '<span class="gwp-spouse-label">' . esc_html_x( 'with', 'partner', 'gramps-wp' ) . '</span> ' . Html::person_link( $family['spouse'] );
		}
		$html .= '</div>';
		if ( $family['children'] ) {
			$html .= '<ul>';
			foreach ( $family['children'] as $child ) {
				$html .= $gwp_node( $child, $generation + 1 );
			}
			$html .= '</ul>';
		}
	}
	return $html . '</li>';
};
?>
<div class="gwp-descendants">
	<ul><?php echo $gwp_node( $root, 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></ul>
</div>
