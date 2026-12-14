<?php
/**
 * @package GrampsWP
 */

namespace GrampsWP\Tests\Unit;

use GrampsWP\Data\DataSource;
use GrampsWP\Model\Event;
use GrampsWP\Model\Family;
use GrampsWP\Model\Person;
use GrampsWP\Model\SearchResult;
use GrampsWP\Privacy\PrivacyFilter;
use GrampsWP\Tree;
use PHPUnit\Framework\TestCase;

final class TreeTest extends TestCase {

	/**
	 * @param Person[]             $people Returned by every list call.
	 * @param array<string,Person> $full   Returned by get_people_by_handle.
	 */
	private static function tree( array $people, array $full = array() ): Tree {
		$source = new class( $people, $full ) implements DataSource {
			/**
			 * @param Person[]             $people
			 * @param array<string,Person> $full
			 */
			public function __construct( private array $people, private array $full ) {}
			public function get_person( string $gramps_id ): ?Person {
				return null;
			}
			public function get_people_by_handle( array $handles ): array {
				return array_intersect_key( $this->full, array_flip( $handles ) );
			}
			public function get_family( string $gramps_id ): ?Family {
				return null;
			}
			public function search( string $query, int $page, int $per_page ): SearchResult {
				return new SearchResult( $this->people, count( $this->people ), $page, $per_page );
			}
			public function people_with_surname( string $surname, int $page, int $per_page ): SearchResult {
				return new SearchResult( $this->people, count( $this->people ), $page, $per_page );
			}
			public function surnames(): array {
				return array();
			}
		};
		return new Tree( $source, new PrivacyFilter( false, false, 100, 2026 ) );
	}

	private static function person( string $id, string $surname, string $born ): Person {
		return new Person( 'h' . $id, $id, 'Anna', $surname, '', 'F', new Event( 'Birth', $born ) );
	}

	public function test_living_person_stays_off_pages_for_their_other_surnames(): void {
		$tree = self::tree(
			array(
				self::person( 'I1', 'Andersen', '1990' ),      // Living, listed here only through an alternate name.
				self::person( 'I2', 'Juul Andersen', '1985' ), // Living, Andersen is part of the surname shown.
				self::person( 'I3', 'Hansen', '1850' ),        // Dead: shown with any of their surnames.
			)
		);
		$result = $tree->people_with_surname( 'Hansen' );
		$this->assertSame( array( 'I3' ), array_map( static fn( Person $p ) => $p->gramps_id, $result->people ) );
		$this->assertSame( 1, $result->total );

		$result = $tree->people_with_surname( 'andersen' );
		$this->assertSame( array( 'I1', 'I2', 'I3' ), array_map( static fn( Person $p ) => $p->gramps_id, $result->people ) );
		$this->assertTrue( $result->people[0]->masked );

		$result = $tree->people_with_surname( 'Juul Andersen' );
		$this->assertSame( array( 'I2', 'I3' ), array_map( static fn( Person $p ) => $p->gramps_id, $result->people ) );
	}

	public function test_search_leaves_out_people_who_may_be_living(): void {
		$tree   = self::tree( array( self::person( 'I1', 'Pless', '1990' ), self::person( 'I2', 'Pless', '1850' ) ) );
		$result = $tree->search( 'Anna Pless' );
		$this->assertSame( array( 'I2' ), array_map( static fn( Person $p ) => $p->gramps_id, $result->people ) );
		$this->assertSame( 1, $result->total );
	}

	public function test_list_entry_without_dates_is_rechecked_with_relatives_dates(): void {
		$summary                 = new Person( 'h1', 'I1', 'Christian', 'Pless' );
		$full                    = new Person( 'h1', 'I1', 'Christian', 'Pless' );
		$full->complete          = true;
		$full->birth_year_hints  = array( 1840 );
		$result                  = self::tree( array( $summary ), array( 'h1' => $full ) )->search( 'Christian' );
		$this->assertCount( 1, $result->people );
		$this->assertFalse( $result->people[0]->masked );
	}
}
