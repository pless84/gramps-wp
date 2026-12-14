<?php
/**
 * Dynamic blocks; rendered on the server by the same code as the shortcodes.
 *
 * @package GrampsWP
 */

namespace GrampsWP;

defined( 'ABSPATH' ) || exit;

final class Blocks {

	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	public function register_blocks(): void {
		wp_register_script(
			'gramps-wp-blocks',
			GRAMPS_WP_URL . 'assets/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			GRAMPS_WP_VERSION,
			true
		);
		wp_set_script_translations( 'gramps-wp-blocks', 'gramps-wp', GRAMPS_WP_DIR . 'languages' );
		// The block.json files name this style; the front end registers it too, but blocks need it in the editor.
		if ( ! wp_style_is( 'gramps-wp', 'registered' ) ) {
			wp_register_style( 'gramps-wp', GRAMPS_WP_URL . 'assets/front.css', array(), GRAMPS_WP_VERSION );
		}

		$wrap = static fn( string $html, string $class ): string => sprintf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => $class ) ), $html );

		register_block_type(
			GRAMPS_WP_DIR . 'blocks/person',
			array( 'render_callback' => static fn( array $a ) => $wrap( Shortcodes::render_person( (string) ( $a['id'] ?? '' ) ), 'gwp-block' ) )
		);
		register_block_type(
			GRAMPS_WP_DIR . 'blocks/tree',
			array(
				'render_callback' => static fn( array $a ) => $wrap(
					Shortcodes::render_tree( (string) ( $a['id'] ?? '' ), (string) ( $a['type'] ?? 'ancestors' ), (int) ( $a['generations'] ?? 4 ) ),
					'gwp-block'
				),
			)
		);
		register_block_type(
			GRAMPS_WP_DIR . 'blocks/search',
			array( 'render_callback' => static fn() => $wrap( Shortcodes::render_search(), 'gwp-block' ) )
		);
		register_block_type(
			GRAMPS_WP_DIR . 'blocks/surnames',
			array( 'render_callback' => static fn() => $wrap( Shortcodes::render_surnames(), 'gwp-block' ) )
		);
	}
}
