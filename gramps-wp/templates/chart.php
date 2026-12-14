<?php
/**
 * Ancestor (pedigree) or descendant chart.
 *
 * @package GrampsWP
 * @var array  $root  Node from Tree::ancestors() or Tree::descendants().
 * @var string $type  'ancestors' or 'descendants'.
 */

use GrampsWP\Front\Html;
use GrampsWP\Front\Router;
use GrampsWP\Front\View;

defined( 'ABSPATH' ) || exit;

$gwp_other = 'descendants' === $type ? 'ancestors' : 'descendants';
?>
<div class="gwp gwp-chart-page">
	<p class="gwp-chart-links">
		<?php echo Html::person_link( $root['person'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> ·
		<a href="<?php echo esc_url( Router::tree_url( $root['person']->gramps_id, $gwp_other ) ); ?>">
			<?php echo 'descendants' === $gwp_other ? esc_html__( 'Show descendants', 'gramps-wp' ) : esc_html__( 'Show ancestors', 'gramps-wp' ); ?>
		</a>
	</p>
	<?php
	echo View::render( 'descendants' === $type ? 'partials/descendants' : 'partials/pedigree', array( 'root' => $root ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
</div>
