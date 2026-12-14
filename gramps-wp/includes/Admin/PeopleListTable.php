<?php
/**
 * Family tree → People: search the tree and open people for editing.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Admin;

use GrampsWP\Front\Router;
use GrampsWP\Model\Person;
use GrampsWP\Plugin;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class PeopleListTable extends \WP_List_Table {

	private const PER_PAGE = 25;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'person',
				'plural'   => 'people',
				'ajax'     => false,
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns(): array {
		return array(
			'name'  => __( 'Name', 'gramps-wp' ),
			'id'    => __( 'ID', 'gramps-wp' ),
			'birth' => __( 'Birth', 'gramps-wp' ),
			'death' => __( 'Death', 'gramps-wp' ),
		);
	}

	public function prepare_items(): void {
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$query                 = sanitize_text_field( wp_unslash( $_REQUEST['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->items           = array();
		if ( '' === $query ) {
			return;
		}
		// Editors see the unfiltered, uncached tree, read with the editor account.
		$result      = Plugin::instance()->editor_source()->search( $query, $this->get_pagenum(), self::PER_PAGE );
		$this->items = $result->people;
		$this->set_pagination_args(
			array(
				'total_items' => $result->total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	public function no_items(): void {
		if ( '' === sanitize_text_field( wp_unslash( $_REQUEST['s'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			esc_html_e( 'Search for a name to find people.', 'gramps-wp' );
		} else {
			esc_html_e( 'Nobody found.', 'gramps-wp' );
		}
	}

	/**
	 * @param Person $item
	 */
	protected function column_name( $item ): string {
		$edit    = add_query_arg(
			array(
				'page' => PersonEditor::EDIT_SLUG,
				'id'   => $item->gramps_id,
			),
			admin_url( 'admin.php' )
		);
		$actions = array(
			'edit' => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'gramps-wp' ) . '</a>',
			'view' => '<a href="' . esc_url( Router::person_url( $item->gramps_id ) ) . '">' . esc_html__( 'View', 'gramps-wp' ) . '</a>',
		);
		return '<strong><a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $item->name() ) . '</a></strong>' . $this->row_actions( $actions );
	}

	/**
	 * @param Person $item
	 * @param string $column_name
	 */
	protected function column_default( $item, $column_name ): string {
		return match ( $column_name ) {
			'id'    => esc_html( $item->gramps_id ),
			'birth' => esc_html( (string) $item->birth?->date ),
			'death' => esc_html( (string) $item->death?->date ),
			default => '',
		};
	}
}
