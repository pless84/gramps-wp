<?php
/**
 * Search form.
 *
 * @package GrampsWP
 * @var string $query Current search text.
 */

use GrampsWP\Front\Router;

defined( 'ABSPATH' ) || exit;

$gwp_field = wp_unique_id( 'gwp-q-' );
?>
<form class="gwp-search-form" role="search" method="get" action="<?php echo esc_url( Router::search_url() ); ?>">
	<label for="<?php echo esc_attr( $gwp_field ); ?>"><?php esc_html_e( 'Search people by name', 'gramps-wp' ); ?></label>
	<input type="search" id="<?php echo esc_attr( $gwp_field ); ?>" name="gq" value="<?php echo esc_attr( $query ?? '' ); ?>" required>
	<button type="submit"><?php esc_html_e( 'Search', 'gramps-wp' ); ?></button>
</form>
