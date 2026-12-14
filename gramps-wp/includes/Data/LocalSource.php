<?php
/**
 * Reads a tree imported from a Gramps XML or GEDCOM file (see GrampsWP\Import\Importer).
 *
 * Each person row carries its events, notes and links as JSON, so a person page needs
 * three queries: the person, their families, and everyone in those families.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Data;

use GrampsWP\Import\Schema;
use GrampsWP\Model\Event;
use GrampsWP\Model\Family;
use GrampsWP\Model\Person;
use GrampsWP\Model\SearchResult;

defined( 'ABSPATH' ) || exit;

class LocalSource implements DataSource {

	private const SUMMARY_COLUMNS = 'handle, gramps_id, given, surname, suffix, gender, private, data';

	private ?bool $ready = null;

	public function get_person( string $gramps_id ): ?Person {
		if ( ! $this->ready() ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			$wpdb->prepare( 'SELECT * FROM `' . Schema::table( 'people' ) . '` WHERE gramps_id = %s', $gramps_id ),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		return $this->complete_people( array( $row ) )[ $row['handle'] ] ?? null;
	}

	public function get_people_by_handle( array $handles ): array {
		$handles = array_values( array_unique( array_filter( array_map( 'strval', $handles ) ) ) );
		if ( ! $handles || ! $this->ready() ) {
			return array();
		}
		return $this->complete_people( $this->rows( 'people', 'handle', $handles, '*' ) );
	}

	public function get_family( string $gramps_id ): ?Family {
		if ( ! $this->ready() ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
			$wpdb->prepare( 'SELECT * FROM `' . Schema::table( 'families' ) . '` WHERE gramps_id = %s', $gramps_id ),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		$people = $this->summaries( self::member_handles( array( $row ) ) );
		$family = self::family_from_row( $row, $people );
		$data   = self::data( $row );

		$family->complete = true;
		$family->notes    = array_values( array_map( 'strval', (array) ( $data['notes'] ?? array() ) ) );
		return $family;
	}

	public function search( string $query, int $page, int $per_page ): SearchResult {
		$page     = max( 1, $page );
		$per_page = max( 1, $per_page );
		$query    = trim( preg_replace( '/\s+/', ' ', $query ) );
		if ( '' === $query || ! $this->ready() ) {
			return new SearchResult( array(), 0, $page, $per_page );
		}
		global $wpdb;
		$like  = '%' . $wpdb->esc_like( $query ) . '%';
		$where = $wpdb->prepare( "given LIKE %s OR surname LIKE %s OR CONCAT(given, ' ', surname) LIKE %s", $like, $like, $like );
		return $this->page_of_people( $where, $page, $per_page );
	}

	public function people_with_surname( string $surname, int $page, int $per_page ): SearchResult {
		$page     = max( 1, $page );
		$per_page = max( 1, $per_page );
		if ( ! $this->ready() ) {
			return new SearchResult( array(), 0, $page, $per_page );
		}
		global $wpdb;
		return $this->page_of_people( $wpdb->prepare( 'surname = %s', $surname ), $page, $per_page );
	}

	public function surnames(): array {
		if ( ! $this->ready() ) {
			return array();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		$rows   = $wpdb->get_results( 'SELECT surname, COUNT(*) AS n FROM `' . Schema::table( 'people' ) . "` WHERE surname <> '' AND private = 0 GROUP BY surname", ARRAY_A );
		$counts = array();
		foreach ( (array) $rows as $row ) {
			// Surnames that differ only in case are grouped by MySQL; keep the first spelling.
			$counts[ (string) $row['surname'] ] = ( $counts[ (string) $row['surname'] ] ?? 0 ) + (int) $row['n'];
		}
		uksort( $counts, 'strnatcasecmp' );
		return $counts;
	}

	/* ---------------------------------------------------------------- helpers */

	/** Whether an import has created the tables. */
	private function ready(): bool {
		return $this->ready ??= Schema::exists();
	}

	/**
	 * One page of summary people matching a prepared WHERE clause, ordered by name.
	 */
	private function page_of_people( string $where, int $page, int $per_page ): SearchResult {
		global $wpdb;
		$table = Schema::table( 'people' );
		// Lists never include private people (as with a Guest account in API mode); their own pages still work for admins.
		$where = "private = 0 AND ( $where )";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and a prepared WHERE.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$table` WHERE $where" );
		$rows  = $total ? $wpdb->get_results(
			$wpdb->prepare( 'SELECT ' . self::SUMMARY_COLUMNS . " FROM `$table` WHERE $where ORDER BY sort_name, gramps_id LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ),
			ARRAY_A
		) : array();
		// phpcs:enable
		$people = array_map( array( self::class, 'summary_from_row' ), (array) $rows );
		return new SearchResult( $people, $total, $page, $per_page );
	}

	/**
	 * Rows whose $column is one of $values.
	 *
	 * @param string[] $values
	 * @return array<int,array<string,mixed>>
	 */
	private function rows( string $table, string $column, array $values, string $columns = self::SUMMARY_COLUMNS ): array {
		global $wpdb;
		$values = array_values( array_unique( array_filter( $values ) ) );
		$out    = array();
		foreach ( array_chunk( $values, 500 ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders -- table/column names are ours.
			$sql = $wpdb->prepare( "SELECT $columns FROM `" . Schema::table( $table ) . "` WHERE `$column` IN ($placeholders)", $chunk );
			$out = array_merge( $out, (array) $wpdb->get_results( $sql, ARRAY_A ) );
		}
		return $out;
	}

	/**
	 * Summary people for the given handles, keyed by handle.
	 *
	 * @param string[] $handles
	 * @return array<string,Person>
	 */
	private function summaries( array $handles ): array {
		$out = array();
		foreach ( $this->rows( 'people', 'handle', $handles ) as $row ) {
			$out[ $row['handle'] ] = self::summary_from_row( $row );
		}
		return $out;
	}

	/**
	 * Complete people for full person rows: one query for all their families, one for all relatives.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 * @return array<string,Person>
	 */
	private function complete_people( array $rows ): array {
		$data           = array();
		$family_handles = array();
		foreach ( $rows as $row ) {
			$d                      = self::data( $row );
			$data[ $row['handle'] ] = $d;
			$family_handles[]       = (string) ( $d['parent_family'] ?? '' );
			foreach ( (array) ( $d['families'] ?? array() ) as $fh ) {
				$family_handles[] = (string) $fh;
			}
		}
		$family_rows = array();
		foreach ( $this->rows( 'families', 'handle', $family_handles, '*' ) as $f ) {
			$family_rows[ $f['handle'] ] = $f;
		}
		$people = $this->summaries( self::member_handles( $family_rows ) );

		$out = array();
		foreach ( $rows as $row ) {
			$d      = $data[ $row['handle'] ];
			$person = self::summary_from_row( $row );

			$person->complete        = true;
			$person->events          = array_map( array( Event::class, 'from_array' ), array_values( (array) ( $d['events'] ?? array() ) ) );
			$person->notes           = array_values( array_map( 'strval', (array) ( $d['notes'] ?? array() ) ) );
			$person->alternate_names = array_values( array_map( 'strval', (array) ( $d['alternate_names'] ?? array() ) ) );

			$pf = (string) ( $d['parent_family'] ?? '' );
			if ( isset( $family_rows[ $pf ] ) ) {
				$person->parent_family = self::family_from_row( $family_rows[ $pf ], $people );
				foreach ( array( $person->parent_family->father, $person->parent_family->mother ) as $parent ) {
					$year = $parent?->birth?->year();
					if ( null !== $year ) {
						$person->birth_year_hints[] = $year + 25;
					}
				}
			}
			foreach ( (array) ( $d['families'] ?? array() ) as $fh ) {
				if ( ! isset( $family_rows[ $fh ] ) ) {
					continue;
				}
				$family             = self::family_from_row( $family_rows[ $fh ], $people );
				$person->families[] = $family;
				$spouse_year        = $family->spouse_of( $person->handle )?->birth?->year();
				if ( null !== $spouse_year ) {
					// A partner may be much younger: lean towards "living".
					$person->birth_year_hints[] = $spouse_year + 20;
				}
				foreach ( $family->children as $child ) {
					$year = $child->birth?->year();
					if ( null !== $year ) {
						$person->birth_year_hints[] = $year - 25;
					}
				}
			}
			$out[ $person->handle ] = $person;
		}
		return $out;
	}

	/**
	 * Handles of the partners and children of some families.
	 *
	 * @param iterable<array<string,mixed>> $family_rows
	 * @return string[]
	 */
	private static function member_handles( iterable $family_rows ): array {
		$out = array();
		foreach ( $family_rows as $row ) {
			$out[] = (string) $row['father'];
			$out[] = (string) $row['mother'];
			foreach ( (array) ( self::data( $row )['children'] ?? array() ) as $ch ) {
				$out[] = (string) $ch;
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * A family with summary partners and children (as WebApiSource::family_from_profile() builds it).
	 *
	 * @param array<string,mixed>  $row
	 * @param array<string,Person> $people Summary people by handle.
	 */
	private static function family_from_row( array $row, array $people ): Family {
		$data            = self::data( $row );
		$family          = new Family(
			(string) $row['handle'],
			(string) $row['gramps_id'],
			$people[ (string) $row['father'] ] ?? null,
			$people[ (string) $row['mother'] ] ?? null,
			(string) $row['relationship'],
		);
		$family->private = ! empty( $row['private'] );
		foreach ( (array) ( $data['children'] ?? array() ) as $ch ) {
			if ( isset( $people[ $ch ] ) ) {
				$family->children[] = $people[ $ch ];
			}
		}
		foreach ( (array) ( $data['events'] ?? array() ) as $e ) {
			$family->events[] = Event::from_array( (array) $e );
		}
		return $family;
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private static function summary_from_row( array $row ): Person {
		$data = self::data( $row );
		return new Person(
			(string) $row['handle'],
			(string) $row['gramps_id'],
			(string) $row['given'],
			(string) $row['surname'],
			(string) $row['suffix'],
			in_array( $row['gender'], array( 'M', 'F' ), true ) ? $row['gender'] : 'U',
			empty( $data['birth'] ) ? null : Event::from_array( (array) $data['birth'] ),
			empty( $data['death'] ) ? null : Event::from_array( (array) $data['death'] ),
			! empty( $row['private'] ),
		);
	}

	/**
	 * The decoded JSON "data" column.
	 *
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function data( array $row ): array {
		return (array) json_decode( (string) $row['data'], true );
	}
}
