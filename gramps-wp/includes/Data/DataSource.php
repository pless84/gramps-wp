<?php
/**
 * Where tree data comes from: a Gramps Web server or the imported tables.
 *
 * Methods return unfiltered data; privacy is applied later by GrampsWP\Tree.
 * On a connection or server failure they throw GrampsWP\Api\ApiException.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Data;

use GrampsWP\Model\Family;
use GrampsWP\Model\Person;
use GrampsWP\Model\SearchResult;

defined( 'ABSPATH' ) || exit;

interface DataSource {

	/** A complete person, or null if there is no such Gramps ID. */
	public function get_person( string $gramps_id ): ?Person;

	/**
	 * Complete people, keyed by handle. Unknown handles are left out.
	 *
	 * @param string[] $handles
	 * @return array<string,Person>
	 */
	public function get_people_by_handle( array $handles ): array;

	/** A complete family, or null if there is no such Gramps ID. */
	public function get_family( string $gramps_id ): ?Family;

	/** Search people by name. Returns summary people. */
	public function search( string $query, int $page, int $per_page ): SearchResult;

	/** People whose primary surname is exactly $surname. Returns summary people. */
	public function people_with_surname( string $surname, int $page, int $per_page ): SearchResult;

	/**
	 * All primary surnames with the number of people, sorted by surname.
	 *
	 * @return array<string,int>
	 */
	public function surnames(): array;
}
