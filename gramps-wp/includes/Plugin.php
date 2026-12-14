<?php
/**
 * Wires the plugin together and builds its services on first use.
 *
 * @package GrampsWP
 */

namespace GrampsWP;

use GrampsWP\Api\Client;
use GrampsWP\Data\CachedSource;
use GrampsWP\Data\DataSource;
use GrampsWP\Data\LocalSource;
use GrampsWP\Data\WebApiSource;
use GrampsWP\Import\Schema;
use GrampsWP\Privacy\PrivacyFilter;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?self $instance = null;

	private ?DataSource $source = null;
	private ?Tree $tree         = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	private function boot(): void {
		load_plugin_textdomain( 'gramps-wp', false, dirname( plugin_basename( GRAMPS_WP_FILE ) ) . '/languages' );

		( new Front\Router() )->register();
		( new Shortcodes() )->register();
		( new Blocks() )->register();
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );

		if ( is_admin() ) {
			( new Admin\Admin() )->register();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Import\Cli::register();
		}
	}

	public function register_assets(): void {
		wp_register_style( 'gramps-wp', GRAMPS_WP_URL . 'assets/front.css', array(), GRAMPS_WP_VERSION );
	}

	/** Tree data for the current visitor, with privacy applied. */
	public function tree(): Tree {
		if ( null === $this->tree ) {
			$this->tree = new Tree(
				$this->source(),
				PrivacyFilter::for_current_user( (int) Settings::get( 'living_years' ) )
			);
		}
		return $this->tree;
	}

	/** The configured data source, cached. Not privacy-filtered. */
	public function source(): DataSource {
		if ( null === $this->source ) {
			$inner        = Settings::is_api_mode() ? $this->web_source() : new LocalSource();
			$this->source = new CachedSource( $inner, (int) Settings::get( 'cache_ttl' ) );
		}
		return $this->source;
	}

	/** The Gramps Web source without cache, for editing and the connection test. */
	public function web_source(): WebApiSource {
		$url    = (string) Settings::get( 'api_url' );
		$reader = new Client( $url, (string) Settings::get( 'api_username' ), Settings::api_password(), 'read' );
		$editor = null;
		if ( '' !== (string) Settings::get( 'edit_username' ) ) {
			$editor = new Client( $url, (string) Settings::get( 'edit_username' ), Settings::edit_password(), 'edit' );
		}
		return new WebApiSource( $reader, $editor );
	}

	/**
	 * The Gramps Web source with the editor account for reading too, so admins see
	 * private records. Only for the admin editing screens.
	 */
	public function editor_source(): WebApiSource {
		$editor = new Client( (string) Settings::get( 'api_url' ), (string) Settings::get( 'edit_username' ), Settings::edit_password(), 'edit' );
		return new WebApiSource( $editor, $editor );
	}

	/** True when tree editing is available: API mode with an editor account. */
	public function can_edit(): bool {
		return Settings::is_api_mode() && '' !== (string) Settings::get( 'edit_username' );
	}

	public static function activate(): void {
		Schema::install();

		$admin = get_role( 'administrator' );
		$admin?->add_cap( 'gramps_view_living' );
		$admin?->add_cap( 'gramps_edit' );
		get_role( 'editor' )?->add_cap( 'gramps_view_living' );

		( new Front\Router() )->add_rules();
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
