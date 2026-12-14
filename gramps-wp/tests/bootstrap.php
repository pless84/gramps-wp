<?php
/**
 * Unit-test bootstrap: no WordPress, just enough stubs for the classes under test.
 *
 * @package GrampsWP
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'GRAMPS_WP_DIR', dirname( __DIR__ ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'WEEK_IN_SECONDS', 604800 );

require __DIR__ . '/stubs.php';

spl_autoload_register(
	static function ( string $class ): void {
		if ( str_starts_with( $class, 'GrampsWP\\Tests\\' ) ) {
			$path = __DIR__ . '/' . str_replace( '\\', '/', substr( $class, 15 ) ) . '.php';
		} elseif ( str_starts_with( $class, 'GrampsWP\\' ) ) {
			$path = GRAMPS_WP_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, 9 ) ) . '.php';
		} else {
			return;
		}
		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);
