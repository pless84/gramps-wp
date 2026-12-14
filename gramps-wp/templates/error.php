<?php
/**
 * Message shown when a page can't be displayed.
 *
 * @package GrampsWP
 * @var string $message
 */

use GrampsWP\Front\Router;

defined( 'ABSPATH' ) || exit;
?>
<div class="gwp gwp-error">
	<p><?php echo esc_html( $message ); ?></p>
	<p><a href="<?php echo esc_url( Router::url() ); ?>"><?php esc_html_e( 'Go to the family tree', 'gramps-wp' ); ?></a></p>
</div>
