<?php
/**
 * Admin menu: Family tree → Settings, Import, People (when editing is set up).
 *
 * @package GrampsWP
 */

namespace GrampsWP\Admin;

use GrampsWP\Plugin;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public const SLUG = 'gramps-wp';

	public function register(): void {
		$settings = new SettingsPage();
		$import   = new ImportPage();
		$editor   = new PersonEditor();

		$settings->register();
		$import->register();
		$editor->register();

		add_action(
			'admin_menu',
			static function () use ( $settings, $import, $editor ) {
				add_menu_page( __( 'Family tree', 'gramps-wp' ), __( 'Family tree', 'gramps-wp' ), 'manage_options', self::SLUG, array( $settings, 'render' ), 'dashicons-groups', 30 );
				add_submenu_page( self::SLUG, __( 'Family tree settings', 'gramps-wp' ), __( 'Settings', 'gramps-wp' ), 'manage_options', self::SLUG, array( $settings, 'render' ) );
				add_submenu_page( self::SLUG, __( 'Import a family tree', 'gramps-wp' ), __( 'Import', 'gramps-wp' ), 'manage_options', ImportPage::SLUG, array( $import, 'render' ) );
				if ( Plugin::instance()->can_edit() ) {
					add_submenu_page( self::SLUG, __( 'People', 'gramps-wp' ), __( 'People', 'gramps-wp' ), 'gramps_edit', PersonEditor::LIST_SLUG, array( $editor, 'render_list' ) );
					add_submenu_page( self::SLUG, __( 'Add person', 'gramps-wp' ), __( 'Add person', 'gramps-wp' ), 'gramps_edit', PersonEditor::EDIT_SLUG, array( $editor, 'render_form' ) );
				}
			}
		);
		add_action( 'admin_notices', array( self::class, 'show_flash' ) );
	}

	/** Remember a notice for the current user's next admin page. */
	public static function flash( string $message, string $type = 'success' ): void {
		set_transient( 'gramps_wp_flash_' . get_current_user_id(), array( $message, $type ), MINUTE_IN_SECONDS );
	}

	public static function show_flash(): void {
		$key   = 'gramps_wp_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( ! is_array( $flash ) ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( 'error' === $flash[1] ? 'error' : 'success' ),
			esc_html( $flash[0] )
		);
	}
}
