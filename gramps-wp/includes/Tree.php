<?php
/**
 * What templates, shortcodes and blocks use to read the tree: the data source with
 * the privacy filter applied, plus pedigree and descendant charts built on top of it.
 *
 * @package GrampsWP
 */

namespace GrampsWP;

use GrampsWP\Data\DataSource;
use GrampsWP\Model\Family;
use GrampsWP\Model\Person;
use GrampsWP\Model\SearchResult;
use GrampsWP\Privacy\PrivacyFilter;

defined( 'ABSPATH' ) || exit;

final class Tree {

	public const MAX_DESCENDANTS = 200;

	public function __construct(
		private DataSource $source,
		private PrivacyFilter $privacy,
	) {}

	public function source(): DataSource {
		return $this->source;
	}

	public function person( string $gramps_id ): ?Person {
		return $this->privacy->person( $this->source->get_person( self::clean_id( $gramps_id ) ) );
	}

	public function family( string $gramps_id ): ?Family {
		$family = $this->source->get_family( self::clean_id( $gramps_id ) );
		if ( null === $family ) {
			return null;
		}
		// Load the partners in full so the privacy decision can use their events and relatives.
		$handles  = array_filter( array( $family->father?->handle, $family->mother?->handle ) );
		$partners = $handles ? $this->source->get_people_by_handle( $handles ) : array();
		if ( $family->father && isset( $partners[ $family->father->handle ] ) ) {
			$family->father = $partners[ $family->father->handle ];
		}
		if ( $family->mother && isset( $partners[ $family->mother->handle ] ) ) {
			$family->mother = $partners[ $family->mother->handle ];
		}
		return $this->privacy->family( $family );
	}

	/**
	 * Search matches real names, so people shown as "Living ..." are left out: listing them
	 * would confirm a living person's first name to anyone who guesses it.
	 */
	public function search( string $query, int $page = 1, int $per_page = 25 ): SearchResult {
		return $this->filter_result( $this->source->search( $query, $page, $per_page ), static fn( Person $p ) => ! $p->masked );
	}

	/**
	 * Gramps Web lists people under every surname they have, alternate names included.
	 * Someone shown as "Living ..." stays off a page for a surname they aren't shown with,
	 * so a living person's earlier or other surnames are not revealed.
	 */
	public function people_with_surname( string $surname, int $page = 1, int $per_page = 50 ): SearchResult {
		$wanted = ' ' . mb_strtolower( trim( $surname ) ) . ' ';
		return $this->filter_result(
			$this->source->people_with_surname( $surname, $page, $per_page ),
			// Whole words of the shown surname: "Andersen" and "Juul Andersen" both match "Juul Andersen".
			static fn( Person $p ) => ! $p->masked || str_contains( ' ' . mb_strtolower( (string) preg_replace( '/\s+/u', ' ', trim( $p->surname ) ) ) . ' ', $wanted )
		);
	}

	/**
	 * @return array<string,int>
	 */
	public function surnames(): array {
		return $this->source->surnames();
	}

	/**
	 * Pedigree: the person and their ancestors, as a nested array.
	 * Loads one generation per request.
	 *
	 * @return array{person:Person,father:?array,mother:?array}|null
	 */
	public function ancestors( string $gramps_id, int $generations ): ?array {
		$root = $this->source->get_person( self::clean_id( $gramps_id ) );
		if ( null === $root || null === $this->privacy->person( $root ) ) {
			return null;
		}
		$known = array( $root->handle => $root );
		$level = array( $root );
		for ( $g = 1; $g < $generations && $level; $g++ ) {
			$handles = array();
			foreach ( $level as $person ) {
				// Follow only the parent family this visitor may see (not a private one).
				array_push( $handles, ...( $this->privacy->person( $person )?->parent_handles() ?? array() ) );
			}
			$loaded = $handles ? $this->source->get_people_by_handle( $handles ) : array();
			$known += $loaded;
			$level  = array_values( $loaded );
		}
		return $this->ancestor_node( $root, $known, $generations );
	}

	/**
	 * @param array<string,Person> $known
	 * @return array{person:Person,father:?array,mother:?array}|null
	 */
	private function ancestor_node( Person $person, array $known, int $depth ): ?array {
		$visible = $this->privacy->person( $person );
		if ( null === $visible ) {
			return null;
		}
		$node = array(
			'person' => $visible,
			'father' => null,
			'mother' => null,
		);
		if ( $depth > 1 ) {
			foreach ( array( 'father', 'mother' ) as $role ) {
				$handle = $visible->parent_family?->{$role}?->handle;
				if ( $handle && isset( $known[ $handle ] ) ) {
					$node[ $role ] = $this->ancestor_node( $known[ $handle ], $known, $depth - 1 );
				}
			}
		}
		return $node;
	}

	/**
	 * Descendants: the person, their partners and children, recursively.
	 * Stops after MAX_DESCENDANTS people so a huge tree can't stall the page.
	 *
	 * @return array{person:Person,families:array<int,array{spouse:?Person,children:array}>}|null
	 */
	public function descendants( string $gramps_id, int $generations ): ?array {
		$root = $this->source->get_person( self::clean_id( $gramps_id ) );
		if ( null === $root || null === $this->privacy->person( $root ) ) {
			return null;
		}
		$known = array( $root->handle => $root );
		$level = array( $root );
		for ( $g = 1; $g < $generations && $level && count( $known ) < self::MAX_DESCENDANTS; $g++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall.NotAllowed, Squiz.PHP.DisallowSizeFunctionsInLoops.Found -- $known grows inside the loop.
			$handles = array();
			foreach ( $level as $person ) {
				array_push( $handles, ...$person->child_handles() );
			}
			$handles = array_slice( array_diff( $handles, array_keys( $known ) ), 0, self::MAX_DESCENDANTS - count( $known ) );
			$loaded  = $handles ? $this->source->get_people_by_handle( $handles ) : array();
			$known  += $loaded;
			$level   = array_values( $loaded );
		}
		return $this->descendant_node( $root, $known, $generations );
	}

	/**
	 * @param array<string,Person> $known
	 */
	private function descendant_node( Person $person, array $known, int $depth ): ?array {
		$visible = $this->privacy->person( $person );
		if ( null === $visible ) {
			return null;
		}
		$node = array(
			'person'   => $visible,
			'families' => array(),
		);
		foreach ( $visible->families as $family ) {
			$children = array();
			foreach ( $family->children as $child ) {
				if ( $depth > 1 && isset( $known[ $child->handle ] ) ) {
					$sub = $this->descendant_node( $known[ $child->handle ], $known, $depth - 1 );
				} else {
					$sub = array(
						'person'   => $child,
						'families' => array(),
					);
				}
				if ( $sub ) {
					$children[] = $sub;
				}
			}
			$node['families'][] = array(
				'family'   => $family,
				'spouse'   => $family->spouse_of( $person->handle ),
				'children' => $children,
			);
		}
		return $node;
	}

	/**
	 * @param (callable(Person):bool)|null $keep Extra test for people the visitor may see.
	 */
	private function filter_result( SearchResult $result, ?callable $keep = null ): SearchResult {
		// List entries only carry the person's own dates. Whoever would be masked on that basis is
		// loaded in full (one request), so relatives' dates count as they do on the person's page.
		$recheck = array();
		foreach ( $result->people as $person ) {
			if ( ! $person->complete && $this->privacy->person( $person )?->masked ) {
				$recheck[] = $person->handle;
			}
		}
		$full = $recheck ? $this->source->get_people_by_handle( $recheck ) : array();

		$people  = array();
		$dropped = 0;
		foreach ( $result->people as $person ) {
			$visible = $this->privacy->person( $full[ $person->handle ] ?? $person );
			if ( $visible && ( null === $keep || $keep( $visible ) ) ) {
				$people[] = $visible;
			} else {
				++$dropped;
			}
		}
		return new SearchResult( $people, max( 0, $result->total - $dropped ), $result->page, $result->per_page );
	}

	/** Gramps IDs are letters, digits, underscores and dashes, e.g. I0044 or F0017. */
	public static function clean_id( string $id ): string {
		return substr( preg_replace( '/[^A-Za-z0-9_-]/', '', $id ) ?? '', 0, 50 );
	}
}
