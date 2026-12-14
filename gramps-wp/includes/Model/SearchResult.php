<?php
/**
 * One page of people search results.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Model;

defined( 'ABSPATH' ) || exit;

final class SearchResult {

	/**
	 * @param Person[] $people
	 */
	public function __construct(
		public array $people,
		public int $total,
		public int $page,
		public int $per_page,
	) {}

	public function pages(): int {
		return (int) max( 1, ceil( $this->total / max( 1, $this->per_page ) ) );
	}
}
