<?php
/**
 * A data source that can also change the tree (only the Gramps Web API).
 *
 * @package GrampsWP
 */

namespace GrampsWP\Data;

defined( 'ABSPATH' ) || exit;

interface EditableSource extends DataSource {

	/**
	 * Change a person. Only the keys present in $changes are touched:
	 * given, surname, gender (M|F|U), birth_date, death_date (YYYY, YYYY-MM or YYYY-MM-DD, '' to clear),
	 * add_note (text to append as a new note).
	 *
	 * @param array<string,string> $changes
	 */
	public function update_person( string $handle, array $changes ): void;

	/**
	 * Create a person; returns the new Gramps ID. Accepts the same keys as update_person,
	 * plus parent_family (Gramps ID of a family to add the person to as a child).
	 *
	 * @param array<string,string> $fields
	 */
	public function create_person( array $fields ): string;
}
