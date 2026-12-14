<?php
/**
 * Tree home page: search form and surname index.
 *
 * @package GrampsWP
 * @var array<string,int> $surnames
 */

use GrampsWP\Front\View;

defined( 'ABSPATH' ) || exit;
?>
<div class="gwp gwp-home">
	<?php echo View::render( 'partials/search-form', array( 'query' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<h2><?php esc_html_e( 'Surnames', 'gramps-wp' ); ?></h2>
	<?php echo View::render( 'surnames', array( 'surnames' => $surnames ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
