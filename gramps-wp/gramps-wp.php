<?php
/**
 * Plugin Name:       Gramps for WordPress
 * Description:       Show a Gramps family tree on your site, from a Gramps Web server or an imported Gramps XML / GEDCOM file.
 * Version:           0.1.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * License:           GPL-2.0-or-later
 * Text Domain:       gramps-wp
 *
 * @package GrampsWP
 */

defined( 'ABSPATH' ) || exit;

define( 'GRAMPS_WP_VERSION', '0.1.1' );
define( 'GRAMPS_WP_FILE', __FILE__ );
define( 'GRAMPS_WP_DIR', plugin_dir_path( __FILE__ ) );
define( 'GRAMPS_WP_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class ): void {
		if ( ! str_starts_with( $class, 'GrampsWP\\' ) ) {
			return;
		}
		$path = GRAMPS_WP_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, 9 ) ) . '.php';
		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

register_activation_hook( __FILE__, array( \GrampsWP\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \GrampsWP\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \GrampsWP\Plugin::class, 'instance' ) );
