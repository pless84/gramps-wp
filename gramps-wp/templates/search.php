<?php
/**
 * Search page.
 *
 * @package GrampsWP
 * @var string                             $query
 * @var \GrampsWP\Model\SearchResult|null $result
 */

use GrampsWP\Front\Router;
use GrampsWP\Front\View;

defined( 'ABSPATH' ) || exit;
?>
<div class="gwp gwp-search">
	<?php echo View::render( 'partials/search-form', array( 'query' => $query ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php if ( $result ) : ?>
		<p class="gwp-result-count">
			<?php
			/* translators: %d: number of people found */
			echo esc_html( sprintf( _n( '%d person found', '%d people found', $result->total, 'gramps-wp' ), $result->total ) );
			?>
		</p>
		<?php
		$gwp_list = View::render(
			'partials/people-list',
			array(
				'result'   => $result,
				'page_url' => static fn( int $p ) => add_query_arg( 'gp', $p, Router::search_url( $query ) ),
			)
		);
		echo $gwp_list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
		?>
	<?php endif; ?>
</div>
