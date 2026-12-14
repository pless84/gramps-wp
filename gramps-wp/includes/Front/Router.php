<?php
/**
 * Public URLs of the tree, under a configurable base (default /family-tree/):
 *
 *   /family-tree/                     home: search form and surname index (or the home person)
 *   /family-tree/person/I0044/        a person
 *   /family-tree/family/F0017/        a family
 *   /family-tree/tree/I0044/          pedigree chart (?type=descendants for descendants)
 *   /family-tree/search/?gq=garner    search
 *   /family-tree/surnames/            all surnames
 *   /family-tree/surname/Garner/      people with one surname
 *   /family-tree/media/{handle}/thumb/?s=...  a media file (see MediaProxy)
 *
 * @package GrampsWP
 */

namespace GrampsWP\Front;

use GrampsWP\Api\ApiException;
use GrampsWP\Plugin;
use GrampsWP\Settings;
use GrampsWP\Tree;

defined( 'ABSPATH' ) || exit;

final class Router {

	private const FLUSH_FLAG = 'gramps_wp_flush_rules';

	/** Bump when the rules below change: WordPress keeps the old ones until they are flushed. */
	private const RULES_VERSION        = 2;
	private const RULES_VERSION_OPTION = 'gramps_wp_rules_version';

	/** Set while a tree page is being served: [title, html, status]. */
	private ?array $page = null;

	public function register(): void {
		add_action( 'init', array( $this, 'add_rules' ) );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'dispatch' ) );
	}

	public function add_rules(): void {
		$base = preg_quote( self::base(), '#' );
		$id   = '([A-Za-z0-9_-]+)';
		add_rewrite_rule( "^{$base}/?$", 'index.php?gramps_view=home', 'top' );
		add_rewrite_rule( "^{$base}/person/{$id}/?$", 'index.php?gramps_view=person&gramps_id=$matches[1]', 'top' );
		add_rewrite_rule( "^{$base}/family/{$id}/?$", 'index.php?gramps_view=family&gramps_id=$matches[1]', 'top' );
		add_rewrite_rule( "^{$base}/tree/{$id}/?$", 'index.php?gramps_view=tree&gramps_id=$matches[1]', 'top' );
		add_rewrite_rule( "^{$base}/search/?$", 'index.php?gramps_view=search', 'top' );
		add_rewrite_rule( "^{$base}/surnames/?$", 'index.php?gramps_view=surnames', 'top' );
		add_rewrite_rule( "^{$base}/surname/([^/]+)/?$", 'index.php?gramps_view=surname&gramps_surname=$matches[1]', 'top' );
		add_rewrite_rule( "^{$base}/media/([A-Za-z0-9]+)/([a-z0-9-]+)/?$", 'index.php?gramps_view=media&gramps_id=$matches[1]&gramps_variant=$matches[2]', 'top' );
	}

	/** Called after the base slug changes. */
	public static function schedule_flush(): void {
		update_option( self::FLUSH_FLAG, 1 );
	}

	/**
	 * Flush after the base slug changed, or after an update that added rules (uploading
	 * a new version of the plugin does not run its activation hook).
	 */
	public function maybe_flush(): void {
		if ( get_option( self::FLUSH_FLAG ) || (int) get_option( self::RULES_VERSION_OPTION ) !== self::RULES_VERSION ) {
			delete_option( self::FLUSH_FLAG );
			update_option( self::RULES_VERSION_OPTION, self::RULES_VERSION );
			flush_rewrite_rules();
		}
	}

	/**
	 * @param string[] $vars
	 * @return string[]
	 */
	public function query_vars( array $vars ): array {
		return array_merge( $vars, array( 'gramps_view', 'gramps_id', 'gramps_surname', 'gramps_variant' ) );
	}

	public static function base(): string {
		return (string) Settings::get( 'base_slug' );
	}

	public static function url( string $path = '' ): string {
		return home_url( user_trailingslashit( self::base() . ( '' !== $path ? '/' . $path : '' ) ) );
	}

	public static function person_url( string $gramps_id ): string {
		return self::url( 'person/' . rawurlencode( $gramps_id ) );
	}

	public static function family_url( string $gramps_id ): string {
		return self::url( 'family/' . rawurlencode( $gramps_id ) );
	}

	public static function tree_url( string $gramps_id, string $type = 'ancestors' ): string {
		$url = self::url( 'tree/' . rawurlencode( $gramps_id ) );
		return 'descendants' === $type ? add_query_arg( 'type', 'descendants', $url ) : $url;
	}

	public static function search_url( string $query = '' ): string {
		$url = self::url( 'search' );
		return '' !== $query ? add_query_arg( 'gq', rawurlencode( $query ), $url ) : $url;
	}

	public static function surname_url( string $surname ): string {
		return self::url( 'surname/' . rawurlencode( $surname ) );
	}

	public function dispatch(): void {
		$view = (string) get_query_var( 'gramps_view' );
		if ( '' === $view ) {
			return;
		}
		if ( 'media' === $view ) {
			MediaProxy::serve(
				(string) get_query_var( 'gramps_id' ),
				(string) get_query_var( 'gramps_variant' ),
				sanitize_text_field( wp_unslash( $_GET['a'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- covered by the signature.
				sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed URL.
			);
		}
		$tree = Plugin::instance()->tree();
		try {
			$this->page = $this->build( $view, $tree );
		} catch ( ApiException $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Gramps for WordPress: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			$this->page = array(
				__( 'Family tree', 'gramps-wp' ),
				View::render( 'error', array( 'message' => __( 'The family tree is not available right now. Please try again later.', 'gramps-wp' ) ) ),
				503,
			);
		}

		[ $title, $html, $status ] = $this->page;
		status_header( $status );
		if ( 200 !== $status ) {
			nocache_headers();
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
		}
		add_filter(
			'pre_get_document_title',
			// WordPress prints a title from this filter without escaping it; names come from Gramps.
			static fn() => esc_html( $title . ' – ' . get_bloginfo( 'name' ) )
		);
		wp_enqueue_style( 'gramps-wp' );

		$wrapper = View::locate( 'page' );
		if ( $wrapper ) {
			$gramps_title = $title;
			$gramps_html  = $html;
			include $wrapper;
			exit;
		}
	}

	/**
	 * @return array{0:string,1:string,2:int} Title, HTML, HTTP status.
	 */
	private function build( string $view, Tree $tree ): array {
		$id = Tree::clean_id( (string) get_query_var( 'gramps_id' ) );
		switch ( $view ) {
			case 'person':
				$person = $tree->person( $id );
				if ( ! $person ) {
					return $this->not_found();
				}
				return array( $person->name(), View::render( 'person', compact( 'person' ) ), 200 );

			case 'family':
				$family = $tree->family( $id );
				if ( ! $family ) {
					return $this->not_found();
				}
				return array( $family->title(), View::render( 'family', compact( 'family' ) ), 200 );

			case 'tree':
				$type        = sanitize_key( wp_unslash( $_GET['type'] ?? '' ) ) === 'descendants' ? 'descendants' : 'ancestors'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$generations = (int) Settings::get( 'tree_generations' );
				$root        = 'descendants' === $type ? $tree->descendants( $id, $generations ) : $tree->ancestors( $id, $generations );
				if ( ! $root ) {
					return $this->not_found();
				}
				$title = 'descendants' === $type
					/* translators: %s: person name */
					? sprintf( __( 'Descendants of %s', 'gramps-wp' ), $root['person']->name() )
					/* translators: %s: person name */
					: sprintf( __( 'Ancestors of %s', 'gramps-wp' ), $root['person']->name() );
				return array( $title, View::render( 'chart', compact( 'root', 'type', 'title' ) ), 200 );

			case 'search':
				$query  = sanitize_text_field( wp_unslash( $_GET['gq'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$page   = max( 1, absint( $_GET['gp'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$result = '' !== $query ? $tree->search( $query, $page ) : null;
				if ( $result && $page > 1 && $page > $result->pages() ) {
					return $this->not_found();
				}
				return array( __( 'Search the family tree', 'gramps-wp' ), View::render( 'search', compact( 'query', 'result' ) ), 200 );

			case 'surnames':
				$surnames = $tree->surnames();
				return array( __( 'Surnames', 'gramps-wp' ), View::render( 'surnames', compact( 'surnames' ) ), 200 );

			case 'surname':
				$surname = sanitize_text_field( rawurldecode( (string) get_query_var( 'gramps_surname' ) ) );
				$page    = max( 1, absint( $_GET['gp'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$result  = $tree->people_with_surname( $surname, $page );
				if ( ( ! $result->people && 1 === $page ) || ( $page > 1 && $page > $result->pages() ) ) {
					return $this->not_found();
				}
				return array( $surname, View::render( 'surname', compact( 'surname', 'result' ) ), 200 );

			default:
				$home = (string) Settings::get( 'home_person' );
				if ( '' !== $home ) {
					wp_safe_redirect( self::person_url( $home ) );
					exit;
				}
				$surnames = $tree->surnames();
				return array( __( 'Family tree', 'gramps-wp' ), View::render( 'home', compact( 'surnames' ) ), 200 );
		}
	}

	/**
	 * @return array{0:string,1:string,2:int}
	 */
	private function not_found(): array {
		return array(
			__( 'Not found', 'gramps-wp' ),
			View::render( 'error', array( 'message' => __( 'This person or family is not in the tree, or is not shown publicly.', 'gramps-wp' ) ) ),
			404,
		);
	}
}
