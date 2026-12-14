<?php
/**
 * Shortcodes:
 *
 *   [gramps_person id="I0044"]                       person card
 *   [gramps_tree id="I0044" type="ancestors|descendants" generations="4"]
 *   [gramps_search]                                  search form (results open on the tree's search page)
 *   [gramps_surnames]                                surname index
 *
 * @package GrampsWP
 */

namespace GrampsWP;

use GrampsWP\Api\ApiException;
use GrampsWP\Front\View;

defined( 'ABSPATH' ) || exit;

final class Shortcodes {

	public function register(): void {
		add_shortcode( 'gramps_person', array( $this, 'person' ) );
		add_shortcode( 'gramps_tree', array( $this, 'tree' ) );
		add_shortcode( 'gramps_search', array( $this, 'search' ) );
		add_shortcode( 'gramps_surnames', array( $this, 'surnames' ) );
	}

	/**
	 * @param array<string,string>|string $atts
	 */
	public function person( $atts ): string {
		$atts = shortcode_atts( array( 'id' => '' ), (array) $atts, 'gramps_person' );
		return self::render_person( (string) $atts['id'] );
	}

	/**
	 * @param array<string,string>|string $atts
	 */
	public function tree( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'          => '',
				'type'        => 'ancestors',
				'generations' => (string) Settings::get( 'tree_generations' ),
			),
			(array) $atts,
			'gramps_tree'
		);
		return self::render_tree( (string) $atts['id'], (string) $atts['type'], (int) $atts['generations'] );
	}

	public function search(): string {
		return self::render_search();
	}

	public function surnames(): string {
		return self::render_surnames();
	}

	/* The render_* methods are shared with the blocks. */

	public static function render_person( string $id ): string {
		return self::guard(
			static function () use ( $id ) {
				$person = Plugin::instance()->tree()->person( $id );
				return $person ? View::render( 'person-card', compact( 'person' ) ) : self::missing( $id );
			}
		);
	}

	public static function render_tree( string $id, string $type, int $generations ): string {
		$type        = 'descendants' === $type ? 'descendants' : 'ancestors';
		$generations = max( 1, min( 6, $generations ) );
		return self::guard(
			static function () use ( $id, $type, $generations ) {
				$tree = Plugin::instance()->tree();
				$root = 'descendants' === $type ? $tree->descendants( $id, $generations ) : $tree->ancestors( $id, $generations );
				if ( ! $root ) {
					return self::missing( $id );
				}
				return '<div class="gwp">' . View::render( 'descendants' === $type ? 'partials/descendants' : 'partials/pedigree', compact( 'root' ) ) . '</div>';
			}
		);
	}

	public static function render_search(): string {
		wp_enqueue_style( 'gramps-wp' );
		return '<div class="gwp">' . View::render( 'partials/search-form', array( 'query' => '' ) ) . '</div>';
	}

	public static function render_surnames(): string {
		return self::guard(
			static fn() => View::render( 'surnames', array( 'surnames' => Plugin::instance()->tree()->surnames() ) )
		);
	}

	/**
	 * Run a renderer; on a Gramps Web failure show a short message instead of breaking the post.
	 */
	private static function guard( callable $render ): string {
		wp_enqueue_style( 'gramps-wp' );
		try {
			return (string) $render();
		} catch ( ApiException $e ) {
			// The raw error can name internal hosts, so only site admins see it.
			$message = current_user_can( 'manage_options' )
				? $e->admin_message()
				: __( 'The family tree is not available right now.', 'gramps-wp' );
			return '<div class="gwp gwp-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	private static function missing( string $id ): string {
		// Only people who can edit the post learn why nothing is shown.
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		/* translators: %s: Gramps ID */
		return '<div class="gwp gwp-error"><p>' . esc_html( sprintf( __( 'Gramps: nothing to show for "%s" (wrong ID, or hidden from visitors).', 'gramps-wp' ), $id ) ) . '</p></div>';
	}
}
