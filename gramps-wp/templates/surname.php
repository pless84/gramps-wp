<?php
/**
 * People with one surname.
 *
 * @package GrampsWP
 * @var string                        $surname
 * @var \GrampsWP\Model\SearchResult $result
 */

use GrampsWP\Front\Router;
use GrampsWP\Front\View;

defined( 'ABSPATH' ) || exit;
?>
<div class="gwp gwp-surname">
	<p><a href="<?php echo esc_url( Router::url( 'surnames' ) ); ?>"><?php esc_html_e( '← All surnames', 'gramps-wp' ); ?></a></p>
	<?php
	$gwp_list = View::render(
		'partials/people-list',
		array(
			'result'   => $result,
			'page_url' => static fn( int $p ) => add_query_arg( 'gp', $p, Router::surname_url( $surname ) ),
		)
	);
	echo $gwp_list; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
	?>
</div>
