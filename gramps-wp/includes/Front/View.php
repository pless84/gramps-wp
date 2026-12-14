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

	/**
	 * The block theme's template part for an area ("header" or "footer"), rendered.
	 * Parts are found by area, so it works whatever the theme calls them; one whose
	 * slug matches the area wins. Empty when the theme has none.
	 */
	public static function template_part( string $area ): string {
		$parts = get_block_templates( array( 'area' => $area ), 'wp_template_part' );
		if ( ! $parts ) {
			return '';
		}
		usort( $parts, static fn( $a, $b ) => (int) ( $b->slug === $area ) <=> (int) ( $a->slug === $area ) );
		$block = array(
			'slug'    => $parts[0]->slug,
			'theme'   => $parts[0]->theme,
			'tagName' => 'footer' === $area ? 'footer' : 'header',
		);
		return do_blocks( '<!-- wp:template-part ' . wp_json_encode( $block ) . ' /-->' );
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
