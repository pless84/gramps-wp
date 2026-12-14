<?php
/**
 * A family tree as read from a file, before it is written to the database.
 *
 * Both importers (Gramps XML and GEDCOM) fill this same structure, so everything
 * after parsing is shared. It is plain arrays keyed by handle, to keep memory low.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Import;

defined( 'ABSPATH' ) || exit;

final class ParsedTree {

	/** Event types that stand in for a birth when there is none (same as Gramps' get_birth_or_fallback). */
	private const BIRTH_FALLBACK = array( 'Baptism', 'Christening' );

	/** Event types that stand in for a death when there is none (same as Gramps' get_death_or_fallback). */
	private const DEATH_FALLBACK = array( 'Burial', 'Cremation', 'Cause Of Death' );

	/**
	 * @var array<string,array{type:string,date:string,place:string,description:string,private:bool}>
	 *      "place" is a key of $places ('' when there is none).
	 */
	public array $events = array();

	/** @var array<string,string> Place handle => display name ("City, County, State, Country"). */
	public array $places = array();

	/** @var array<string,array{text:string,private:bool}> */
	public array $notes = array();

	/**
	 * @var array<string,array{
	 *     gramps_id:string, given:string, surname:string, suffix:string, gender:string, private:bool,
	 *     event_refs:array<int,array{0:string,1:string,2:bool}>, birth:?string, death:?string,
	 *     parent_family:?string, families:string[], notes:string[], alternate_names:string[]
	 * }> "event_refs" are [event handle, role, private]; "birth"/"death" are event handles.
	 */
	public array $people = array();

	/**
	 * @var array<string,array{
	 *     gramps_id:string, father:?string, mother:?string, children:string[],
	 *     event_refs:array<int,array{0:string,1:string,2:bool}>, relationship:string, private:bool, notes:string[]
	 * }>
	 */
	public array $families = array();

	/**
	 * A person record with every key present.
	 *
	 * @param array<string,mixed> $fields
	 * @return array<string,mixed>
	 */
	public static function person( array $fields ): array {
		return $fields + array(
			'gramps_id'       => '',
			'given'           => '',
			'surname'         => '',
			'suffix'          => '',
			'gender'          => 'U',
			'private'         => false,
			'event_refs'      => array(),
			'birth'           => null,
			'death'           => null,
			'parent_family'   => null,
			'families'        => array(),
			'notes'           => array(),
			'alternate_names' => array(),
		);
	}

	/**
	 * A family record with every key present.
	 *
	 * @param array<string,mixed> $fields
	 * @return array<string,mixed>
	 */
	public static function family( array $fields ): array {
		return $fields + array(
			'gramps_id'    => '',
			'father'       => null,
			'mother'       => null,
			'children'     => array(),
			'event_refs'   => array(),
			'relationship' => '',
			'private'      => false,
			'notes'        => array(),
		);
	}

	/**
	 * "Given Surname Suffix", the way alternate names are shown.
	 */
	public static function format_name( string $given, string $surname, string $suffix ): string {
		return trim( preg_replace( '/\s+/', ' ', $given . ' ' . $surname . ' ' . $suffix ) );
	}

	/**
	 * Tidy up after parsing: drop references to records that are not in the file,
	 * make person <-> family links agree in both directions, and pick each person's
	 * birth and death event.
	 */
	public function finish(): void {
		foreach ( $this->families as $fh => &$family ) {
			foreach ( array( 'father', 'mother' ) as $role ) {
				$ph = $family[ $role ];
				if ( null === $ph ) {
					continue;
				}
				if ( ! isset( $this->people[ $ph ] ) ) {
					$family[ $role ] = null;
				} elseif ( ! in_array( $fh, $this->people[ $ph ]['families'], true ) ) {
					$this->people[ $ph ]['families'][] = $fh;
				}
			}
			$family['children'] = array_values( array_unique( array_filter( $family['children'], fn( $c ) => isset( $this->people[ $c ] ) ) ) );
			foreach ( $family['children'] as $ch ) {
				if ( null === $this->people[ $ch ]['parent_family'] ) {
					$this->people[ $ch ]['parent_family'] = $fh;
				}
			}
			$family['event_refs'] = array_values( array_filter( $family['event_refs'], fn( $r ) => isset( $this->events[ $r[0] ] ) ) );
		}
		unset( $family );

		foreach ( $this->people as $ph => &$person ) {
			$person['families'] = array_values( array_unique( array_filter( $person['families'], fn( $f ) => isset( $this->families[ $f ] ) ) ) );
			if ( null !== $person['parent_family'] ) {
				$pf = $person['parent_family'];
				if ( ! isset( $this->families[ $pf ] ) ) {
					$person['parent_family'] = null;
				} elseif ( ! in_array( $ph, $this->families[ $pf ]['children'], true ) ) {
					$this->families[ $pf ]['children'][] = $ph;
				}
			}
			$person['event_refs'] = array_values( array_filter( $person['event_refs'], fn( $r ) => isset( $this->events[ $r[0] ] ) ) );
			$person['birth']      = $this->vital_event( $person['event_refs'], 'Birth', self::BIRTH_FALLBACK );
			$person['death']      = $this->vital_event( $person['event_refs'], 'Death', self::DEATH_FALLBACK );
		}
		unset( $person );
	}

	/**
	 * The first event of $type in which the person has the Primary role, else the first fallback one.
	 *
	 * @param array<int,array{0:string,1:string,2:bool}> $refs
	 * @param string[]                                    $fallback
	 */
	private function vital_event( array $refs, string $type, array $fallback ): ?string {
		$second = null;
		foreach ( $refs as [ $handle, $role ] ) {
			if ( 'Primary' !== $role ) {
				continue;
			}
			$event_type = $this->events[ $handle ]['type'];
			if ( $type === $event_type ) {
				return $handle;
			}
			if ( null === $second && in_array( $event_type, $fallback, true ) ) {
				$second = $handle;
			}
		}
		return $second;
	}

	/**
	 * Display-ready event arrays (as GrampsWP\Model\Event::from_array() reads them) for a list of references.
	 *
	 * @param array<int,array{0:string,1:string,2:bool}> $refs
	 * @return array<int,array<string,mixed>>
	 */
	public function resolve_events( array $refs ): array {
		$out = array();
		foreach ( $refs as [ $handle, $role, $private ] ) {
			$event = $this->resolve_event( $handle, $role, $private );
			if ( $event ) {
				$out[] = $event;
			}
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function resolve_event( ?string $handle, string $role = 'Primary', bool $ref_private = false ): ?array {
		if ( null === $handle || ! isset( $this->events[ $handle ] ) ) {
			return null;
		}
		$e = $this->events[ $handle ];
		return array(
			'type'        => $e['type'],
			'date'        => $e['date'],
			'place'       => '' !== $e['place'] ? ( $this->places[ $e['place'] ] ?? '' ) : '',
			'description' => $e['description'],
			'role'        => $role,
			'private'     => $ref_private || $e['private'],
		);
	}

	/**
	 * Texts of the non-private notes among $handles.
	 *
	 * @param string[] $handles
	 * @return string[]
	 */
	public function resolve_notes( array $handles ): array {
		$out = array();
		foreach ( $handles as $handle ) {
			$note = $this->notes[ $handle ] ?? null;
			if ( $note && ! $note['private'] ) {
				$text = trim( $note['text'] );
				if ( '' !== $text ) {
					$out[] = $text;
				}
			}
		}
		return $out;
	}
}
