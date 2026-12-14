<?php
/**
 * Pedigree chart: the person on the left, parents to the right, as nested lists
 * that CSS lays out as a tree.
 *
 * @package GrampsWP
 * @var array $root Node: person, father, mother.
 */

use GrampsWP\Front\Html;

defined( 'ABSPATH' ) || exit;

$gwp_node = static function ( ?array $node ) use ( &$gwp_node ): string {
	if ( null === $node ) {
		return '<li class="gwp-pedigree-empty"><div class="gwp-box gwp-box-empty">' . esc_html__( 'Unknown', 'gramps-wp' ) . '</div></li>';
	}
	$person  = $node['person'];
	$classes = 'gwp-box gwp-gender-' . strtolower( $person->gender ) . ( $person->masked ? ' gwp-masked' : '' );
	$html    = '<li><div class="' . esc_attr( $classes ) . '">' . Html::person_link( $person ) . '</div>';
	if ( $node['father'] || $node['mother'] ) {
		$html .= '<ul>' . $gwp_node( $node['father'] ) . $gwp_node( $node['mother'] ) . '</ul>';
	}
	return $html . '</li>';
};
?>
<div class="gwp-pedigree" role="tree" aria-label="<?php esc_attr_e( 'Ancestors', 'gramps-wp' ); ?>">
	<ul><?php echo $gwp_node( $root ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></ul>
</div>
