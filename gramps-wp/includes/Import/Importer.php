<?php
/**
 * Imports a Gramps XML or GEDCOM file into the plugin's tables.
 *
 * The new tree is written to "_tmp" tables and then swapped in with one RENAME,
 * so visitors never see a half-imported tree.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Import;

use GrampsWP\Data\CachedSource;
use GrampsWP\Model\Event;

defined( 'ABSPATH' ) || exit;

final class Importer {

	/** Rows per INSERT statement, and the most bytes one statement may carry. */
	private const BATCH_ROWS  = 250;
	private const BATCH_BYTES = 512 * 1024;

	/** 'gramps' or 'gedcom' from a file name, or null for other files. */
	public static function detect_format( string $filename ): ?string {
		return match ( strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
			'gramps', 'xml' => 'gramps',
			'ged', 'gedcom' => 'gedcom',
			default         => null,
		};
	}

	/**
	 * Read a file into the database, replacing the tree that was there.
	 *
	 * @param string $format 'gramps' or 'gedcom'.
	 * @return array{people:int,families:int,events:int}
	 * @throws \RuntimeException With a message that can be shown to the user.
	 */
	public static function run( string $path, string $format ): array {
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- may be disabled by the host.
		}

		$tree = self::parse( $path, $format );
		if ( ! $tree->people ) {
			throw new \RuntimeException( __( 'The file does not contain any people.', 'gramps-wp' ) );
		}

		Schema::drop_tmp();
		Schema::install_tmp();
		try {
			self::write_people( $tree );
			self::write_families( $tree );
		} catch ( \Throwable $e ) {
			Schema::drop_tmp();
			throw $e;
		}
		Schema::swap();
		CachedSource::flush();

		return array(
			'people'   => count( $tree->people ),
			'families' => count( $tree->families ),
			'events'   => count( $tree->events ),
		);
	}

	/**
	 * @throws \RuntimeException
	 */
	public static function parse( string $path, string $format ): ParsedTree {
		return match ( $format ) {
			'gramps' => ( new GrampsXmlImporter() )->parse( $path ),
			'gedcom' => ( new GedcomImporter() )->parse( $path ),
			default  => throw new \RuntimeException( __( 'Choose a Gramps XML (.gramps) or GEDCOM (.ged) file.', 'gramps-wp' ) ),
		};
	}

	/**
	 * The birth or death event, private when the person's reference to it is private.
	 *
	 * @param array<int,array{0:string,1:string,2:bool}> $refs
	 * @return array<string,mixed>|null
	 */
	private static function resolve_vital( ParsedTree $tree, ?string $handle, array $refs ): ?array {
		foreach ( $refs as [ $ref, $role, $private ] ) {
			if ( $ref === $handle ) {
				return $tree->resolve_event( $handle, $role, $private );
			}
		}
		return $tree->resolve_event( $handle );
	}

	/**
	 * Database rows for the people, in table column order, with "data" still an array.
	 *
	 * @return \Generator<array<string,mixed>>
	 */
	public static function people_rows( ParsedTree $tree ): \Generator {
		$ids = array();
		foreach ( $tree->people as $handle => $p ) {
			$birth  = self::resolve_vital( $tree, $p['birth'], $p['event_refs'] );
			$death  = self::resolve_vital( $tree, $p['death'], $p['event_refs'] );
			$events = $tree->resolve_events( $p['event_refs'] );
			yield array(
				'handle'     => (string) $handle,
				'gramps_id'  => self::unique_id( $p['gramps_id'], (string) $handle, $ids ),
				'given'      => $p['given'],
				'surname'    => $p['surname'],
				'suffix'     => $p['suffix'],
				'gender'     => $p['gender'],
				'birth_year' => $birth ? Event::year_of( $birth['date'] ) : null,
				'death_year' => $death ? Event::year_of( $death['date'] ) : null,
				'private'    => $p['private'] ? 1 : 0,
				'sort_name'  => mb_substr( mb_strtolower( $p['surname'] . ', ' . $p['given'] ), 0, 191 ),
				'data'       => array(
					'events'          => $events,
					'notes'           => $tree->resolve_notes( $p['notes'] ),
					'alternate_names' => $p['alternate_names'],
					'parent_family'   => $p['parent_family'],
					'families'        => $p['families'],
					'birth'           => $birth,
					'death'           => $death,
				),
			);
		}
	}

	/**
	 * Database rows for the families, in table column order, with "data" still an array.
	 *
	 * @return \Generator<array<string,mixed>>
	 */
	public static function family_rows( ParsedTree $tree ): \Generator {
		$ids = array();
		foreach ( $tree->families as $handle => $f ) {
			yield array(
				'handle'       => (string) $handle,
				'gramps_id'    => self::unique_id( $f['gramps_id'], (string) $handle, $ids ),
				'father'       => $f['father'],
				'mother'       => $f['mother'],
				'relationship' => $f['relationship'],
				'private'      => $f['private'] ? 1 : 0,
				'data'         => array(
					'children' => $f['children'],
					'events'   => $tree->resolve_events( $f['event_refs'] ),
					'notes'    => $tree->resolve_notes( $f['notes'] ),
				),
			);
		}
	}

	/**
	 * The Gramps ID, or the handle when the ID is missing or already used (the column is unique).
	 *
	 * @param array<string,true> $seen
	 */
	private static function unique_id( string $id, string $handle, array &$seen ): string {
		if ( '' === $id || isset( $seen[ $id ] ) ) {
			$id = $handle;
		}
		$seen[ $id ] = true;
		return $id;
	}

	private static function write_people( ParsedTree $tree ): void {
		self::write(
			Schema::table( 'people', true ),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s' ),
			self::people_rows( $tree )
		);
	}

	private static function write_families( ParsedTree $tree ): void {
		self::write(
			Schema::table( 'families', true ),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s' ),
			self::family_rows( $tree )
		);
	}

	/**
	 * Insert rows in batched multi-row INSERTs. Null values are written as NULL.
	 *
	 * @param string[]                         $formats One per column.
	 * @param iterable<array<string,mixed>>    $rows
	 */
	private static function write( string $table, array $formats, iterable $rows ): void {
		global $wpdb;
		$columns = null;
		$values  = array();
		$bytes   = 0;
		foreach ( $rows as $row ) {
			$row['data'] = wp_json_encode( $row['data'] );
			$columns   ??= '`' . implode( '`, `', array_keys( $row ) ) . '`';
			$sql         = array();
			$args        = array();
			foreach ( array_values( $row ) as $i => $value ) {
				if ( null === $value ) {
					$sql[] = 'NULL';
				} else {
					$sql[]  = $formats[ $i ];
					$args[] = $value;
				}
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
			$tuple    = $wpdb->prepare( '(' . implode( ', ', $sql ) . ')', $args );
			$values[] = $tuple;
			$bytes   += strlen( $tuple );
			if ( count( $values ) >= self::BATCH_ROWS || $bytes >= self::BATCH_BYTES ) {
				self::insert( $table, $columns, $values );
				$values = array();
				$bytes  = 0;
			}
		}
		if ( $values ) {
			self::insert( $table, (string) $columns, $values );
		}
	}

	/**
	 * @param string[] $values Prepared "(...)" tuples.
	 */
	private static function insert( string $table, string $columns, array $values ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- values were prepared one by one.
		if ( false === $wpdb->query( "INSERT INTO `$table` ($columns) VALUES " . implode( ', ', $values ) ) ) {
			throw new \RuntimeException(
				/* translators: %s: database error message */
				sprintf( __( 'The tree could not be saved to the database: %s', 'gramps-wp' ), $wpdb->last_error )
			);
		}
	}
}
