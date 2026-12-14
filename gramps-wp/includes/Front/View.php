<?php
/**
 * Renders the plugin's templates. A theme can override any of them by copying it to
 * a "gramps-wp" folder in the theme, e.g. wp-content/themes/mytheme/gramps-wp/person.php.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Front;

defined( 'ABSPATH' ) || exit;

final class View {

	/**
	 * @param array<string,mixed> $vars Variables the template can use.
	 */
	public static function render( string $template, array $vars = array() ): string {
		$file = self::locate( $template );
		if ( null === $file ) {
			return '';
		}
		ob_start();
		( static function ( string $__file, array $__vars ): void {
			extract( $__vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			include $__file;
		} )( $file, $vars );
		return (string) ob_get_clean();
	}

	public static function locate( string $template ): ?string {
		$template = ltrim( str_replace( '..', '', $template ), '/' ) . '.php';
		$theme    = locate_template( 'gramps-wp/' . $template );
		if ( $theme ) {
			return $theme;
		}
		$own = GRAMPS_WP_DIR . 'templates/' . $template;
		return is_readable( $own ) ? $own : null;
	}
}
