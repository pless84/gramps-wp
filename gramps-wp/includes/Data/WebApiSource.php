<?php
/**
 * Reads (and, with an editor account, changes) the tree on a Gramps Web server.
 *
 * Reading uses the person/family "profile" the server builds, which already has
 * dates formatted and places resolved to names, and includes parents, spouses and
 * children, so a person page needs one request.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Data;

use GrampsWP\Api\ApiException;
use GrampsWP\Api\Client;
use GrampsWP\Model\Event;
use GrampsWP\Model\Family;
use GrampsWP\Model\Media;
use GrampsWP\Model\Person;
use GrampsWP\Model\SearchResult;

defined( 'ABSPATH' ) || exit;

class WebApiSource implements EditableSource {

	private const GENDER_FROM_API = array(
		0 => 'F',
		1 => 'M',
		2 => 'U',
	);

	/**
	 * @param Client      $reader Account used for everything the public sees (should have the Guest role).
	 * @param Client|null $editor Account used for changes (Editor role or higher); null when editing is not set up.
	 */
	public function __construct(
		private Client $reader,
		private ?Client $editor = null,
	) {}

	public function can_edit(): bool {
		return null !== $this->editor && $this->editor->is_configured();
	}

	/* ---------------------------------------------------------------- reading */

	public function get_person( string $gramps_id ): ?Person {
		try {
			[ $data ] = $this->reader->request(
				'GET',
				'/api/people/',
				array(
					'gramps_id' => $gramps_id,
					'extend'    => 'note_list,event_ref_list,media_list',
					'profile'   => 'all',
				)
			);
		} catch ( ApiException $e ) {
			if ( 404 === $e->status ) {
				return null;
			}
			throw $e;
		}
		return empty( $data[0] ) ? null : self::person_from_object( $data[0] );
	}

	public function get_people_by_handle( array $handles ): array {
		$handles = array_values( array_unique( array_filter( $handles ) ) );
		$out     = array();
		foreach ( array_chunk( $handles, 50 ) as $chunk ) {
			[ $data ] = $this->reader->request(
				'GET',
				'/api/people/',
				array(
					'handles' => implode( ',', $chunk ),
					'extend'  => 'event_ref_list',
					'profile' => 'all',
				)
			);
			foreach ( (array) $data as $object ) {
				$person                 = self::person_from_object( $object );
				$out[ $person->handle ] = $person;
			}
		}
		return $out;
	}

	public function get_family( string $gramps_id ): ?Family {
		try {
			[ $data ] = $this->reader->request(
				'GET',
				'/api/families/',
				array(
					'gramps_id' => $gramps_id,
					'extend'    => 'note_list,event_ref_list',
					'profile'   => 'all',
				)
			);
		} catch ( ApiException $e ) {
			if ( 404 === $e->status ) {
				return null;
			}
			throw $e;
		}
		if ( empty( $data[0] ) ) {
			return null;
		}
		$object           = $data[0];
		$family           = self::family_from_profile( (array) ( $object['profile'] ?? array() ) );
		$family->private  = ! empty( $object['private'] );
		$family->complete = true;
		foreach ( $family->events as $i => $event ) {
			$event->private = self::event_is_private( $object, $i );
		}
		$family->notes = self::notes_from_extended( $object );
		return $family;
	}

	public function search( string $query, int $page, int $per_page ): SearchResult {
		[ $data, $total ] = $this->reader->request(
			'GET',
			'/api/search/',
			array(
				'query'    => $query,
				'type'     => 'person',
				'profile'  => 'self',
				'page'     => max( 1, $page ),
				'pagesize' => $per_page,
			)
		);
		$people           = array();
		foreach ( (array) $data as $hit ) {
			$object = (array) ( $hit['object'] ?? array() );
			if ( ! empty( $object['profile'] ) ) {
				$people[] = self::person_from_object( $object, false );
			}
		}
		return new SearchResult( $people, $total, $page, $per_page );
	}

	public function people_with_surname( string $surname, int $page, int $per_page ): SearchResult {
		// HasNameOf values: given, full surname, title, suffix, call, nick, prefix,
		// single surname, connector, patronymic, family nick. "regex" makes them regular expressions.
		// Index 7 is tested against each surname of every name, so someone named
		// "Christiansen Sandholm" is found under both, the same way surnames() counts them.
		$rule             = array(
			'rules' => array(
				array(
					'name'   => 'HasNameOf',
					'values' => array( '', '', '', '', '', '', '', '^' . preg_quote( $surname, '/' ) . '$', '', '', '' ),
					'regex'  => true,
				),
			),
		);
		[ $data, $total ] = $this->reader->request(
			'GET',
			'/api/people/',
			array(
				'rules'    => wp_json_encode( $rule ),
				'profile'  => 'self',
				'sort'     => 'name',
				'page'     => max( 1, $page ),
				'pagesize' => $per_page,
			)
		);
		$people           = array_map( static fn( $o ) => self::person_from_object( (array) $o, false ), (array) $data );
		return new SearchResult( $people, $total, $page, $per_page );
	}

	public function surnames(): array {
		$counts = array();
		$page   = 1;
		do {
			[ $data, $total ] = $this->reader->request(
				'GET',
				'/api/people/',
				array(
					'keys'     => 'primary_name,alternate_names',
					'page'     => $page,
					'pagesize' => 1000,
				)
			);
			foreach ( (array) $data as $object ) {
				foreach ( self::all_surnames( (array) $object ) as $surname ) {
					$counts[ $surname ] = ( $counts[ $surname ] ?? 0 ) + 1;
				}
			}
			++$page;
		} while ( ( $page - 1 ) * 1000 < $total && ! empty( $data ) );
		uksort( $counts, 'strnatcasecmp' );
		return $counts;
	}

	/**
	 * Name, URL and the number of people in the tree, for the settings page's connection test.
	 *
	 * @return array{tree:string,people:int}
	 */
	public function server_info(): array {
		[ $data ] = $this->reader->request( 'GET', '/api/metadata/' );
		return array(
			'tree'   => (string) ( $data['database']['name'] ?? '' ),
			'people' => (int) ( $data['object_counts']['people'] ?? 0 ),
		);
	}

	/**
	 * Gramps Web path of one rendition of a media file. Variants:
	 * "thumb" (300 px), "large" (1200 px), "file" (the original) and
	 * "crop-L-T-R-B" (a 300 px thumbnail of that part, in percent).
	 */
	public static function media_path( string $handle, string $variant ): ?string {
		$base = '/api/media/' . rawurlencode( $handle );
		if ( 'thumb' === $variant ) {
			return $base . '/thumbnail/300';
		}
		if ( 'large' === $variant ) {
			return $base . '/thumbnail/1200';
		}
		if ( 'file' === $variant ) {
			return $base . '/file';
		}
		if ( preg_match( '/^crop-(\d{1,3})-(\d{1,3})-(\d{1,3})-(\d{1,3})$/', $variant, $m ) ) {
			[ , $l, $t, $r, $b ] = array_map( 'intval', $m );
			if ( $r <= 100 && $b <= 100 && $l < $r && $t < $b ) {
				return "{$base}/cropped/{$l}/{$t}/{$r}/{$b}/thumbnail/300";
			}
		}
		return null;
	}

	/**
	 * One rendition of a media file, read with the reading account.
	 *
	 * @return array{0:string,1:string} [bytes, content type]
	 * @throws ApiException
	 */
	public function media_file( string $handle, string $variant ): array {
		$path = self::media_path( $handle, $variant );
		if ( null === $path ) {
			throw new ApiException( 'Unknown media variant.', 404 );
		}
		return $this->reader->fetch_file( $path );
	}

	/**
	 * The Gramps Web role of the reading account: 0 Guest, 1 Member, 2 Contributor,
	 * 3 Editor, 4 Owner, 5 Admin. From Member up, the account also sees private records.
	 */
	public function reader_role(): int {
		[ $data ] = $this->reader->request( 'GET', '/api/users/-/' );
		return (int) ( $data['role'] ?? 0 );
	}

	/* ---------------------------------------------------------------- mapping */

	/**
	 * @param array<string,mixed> $object A person from /api/people/ with profile=all (or self).
	 */
	public static function person_from_object( array $object, bool $complete = true ): Person {
		$p      = (array) ( $object['profile'] ?? array() );
		$person = self::summary_from_profile( $p + array( 'handle' => $object['handle'] ?? '' ) );
		if ( null === $person ) {
			$person = new Person( (string) ( $object['handle'] ?? '' ), (string) ( $object['gramps_id'] ?? '' ) );
		}
		$person->private        = ! empty( $object['private'] );
		$person->complete       = $complete;
		$person->simple_surname = self::is_simple_surname( (array) ( $object['primary_name'] ?? array() ) );
		if ( isset( $object['gender'] ) && 'U' === $person->gender ) {
			$person->gender = self::GENDER_FROM_API[ (int) $object['gender'] ] ?? 'U';
		}
		if ( ! $complete ) {
			return $person;
		}

		foreach ( (array) ( $p['events'] ?? array() ) as $i => $e ) {
			$event = self::event_from_profile( (array) $e );
			if ( $event ) {
				$event->private   = self::event_is_private( $object, $i );
				$person->events[] = $event;
			}
		}
		foreach ( array(
			'birth' => 'birth_ref_index',
			'death' => 'death_ref_index',
		) as $field => $index_key ) {
			$index = (int) ( $object[ $index_key ] ?? -1 );
			if ( $person->{$field} && $index >= 0 && self::event_is_private( $object, $index ) ) {
				$person->{$field}->private = true;
			}
		}
		$person->media           = self::media_from_object( $object );
		$person->alternate_names = array_values( array_filter( array_map( 'strval', (array) ( $p['alternate_names_display'] ?? array() ) ) ) );
		$person->notes           = self::notes_from_extended( $object );

		if ( ! empty( $p['primary_parent_family'] ) ) {
			$person->parent_family = self::family_from_profile( (array) $p['primary_parent_family'] );
			foreach ( array( $person->parent_family->father, $person->parent_family->mother ) as $parent ) {
				$year = $parent?->birth?->year();
				if ( null !== $year ) {
					$person->birth_year_hints[] = $year + 25;
				}
			}
		}
		foreach ( (array) ( $p['families'] ?? array() ) as $fp ) {
			$family             = self::family_from_profile( (array) $fp );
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
		return $person;
	}

	/**
	 * The media an object refers to, from media_list and (with extend=media_list) extended.media.
	 * A reference whose media object is missing (e.g. removed for this account) is left out.
	 *
	 * @param array<string,mixed> $object
	 * @return Media[]
	 */
	private static function media_from_object( array $object ): array {
		$objects = array();
		foreach ( (array) ( $object['extended']['media'] ?? array() ) as $m ) {
			if ( ! empty( $m['handle'] ) ) {
				$objects[ (string) $m['handle'] ] = (array) $m;
			}
		}
		$out = array();
		foreach ( (array) ( $object['media_list'] ?? array() ) as $ref ) {
			$m = $objects[ (string) ( $ref['ref'] ?? '' ) ] ?? null;
			if ( null === $m ) {
				continue;
			}
			$rect  = array_map( 'intval', (array) ( $ref['rect'] ?? array() ) );
			$out[] = new Media(
				(string) $m['handle'],
				(string) ( $m['gramps_id'] ?? '' ),
				(string) ( $m['mime'] ?? '' ),
				(string) ( $m['desc'] ?? '' ),
				4 === count( $rect ) ? $rect : array(),
				! empty( $ref['private'] ) || ! empty( $m['private'] )
			);
		}
		return $out;
	}

	/**
	 * Whether the $i-th event of a person or family is private: either the reference is
	 * marked private, or the event itself is (seen when the object was read with
	 * extend=event_ref_list). Profiles list events in event_ref_list order.
	 *
	 * @param array<string,mixed> $object
	 */
	private static function event_is_private( array $object, int $i ): bool {
		return ! empty( $object['event_ref_list'][ $i ]['private'] )
			|| ! empty( $object['extended']['events'][ $i ]['private'] );
	}

	/**
	 * @param array<string,mixed> $fp A family profile.
	 */
	public static function family_from_profile( array $fp ): Family {
		$family = new Family(
			(string) ( $fp['handle'] ?? '' ),
			(string) ( $fp['gramps_id'] ?? '' ),
			self::summary_from_profile( (array) ( $fp['father'] ?? array() ) ),
			self::summary_from_profile( (array) ( $fp['mother'] ?? array() ) ),
			(string) ( $fp['relationship'] ?? '' ),
		);
		foreach ( (array) ( $fp['children'] ?? array() ) as $cp ) {
			$child = self::summary_from_profile( (array) $cp );
			if ( $child ) {
				$family->children[] = $child;
			}
		}
		foreach ( (array) ( $fp['events'] ?? array() ) as $e ) {
			$event = self::event_from_profile( (array) $e );
			if ( $event ) {
				$family->events[] = $event;
			}
		}
		return $family;
	}

	/**
	 * @param array<string,mixed> $pp A person profile (may be empty for a missing parent).
	 */
	private static function summary_from_profile( array $pp ): ?Person {
		if ( empty( $pp['handle'] ) ) {
			return null;
		}
		return new Person(
			(string) $pp['handle'],
			(string) ( $pp['gramps_id'] ?? '' ),
			(string) ( $pp['name_given'] ?? '' ),
			(string) ( $pp['name_surname'] ?? '' ),
			(string) ( $pp['name_suffix'] ?? '' ),
			in_array( $pp['sex'] ?? '', array( 'M', 'F' ), true ) ? $pp['sex'] : 'U',
			self::event_from_profile( (array) ( $pp['birth'] ?? array() ) ),
			self::event_from_profile( (array) ( $pp['death'] ?? array() ) ),
		);
	}

	/**
	 * @param array<string,mixed> $e An event profile; empty when the person has no such event.
	 */
	private static function event_from_profile( array $e ): ?Event {
		if ( empty( $e['type'] ) ) {
			return null;
		}
		return new Event(
			(string) $e['type'],
			(string) ( $e['date'] ?? '' ),
			(string) ( $e['place'] ?? '' ),
			(string) ( $e['description'] ?? '' ),
			(string) ( $e['role'] ?? 'Primary' ),
		);
	}

	/**
	 * Texts of the non-private notes in extended.notes.
	 *
	 * @param array<string,mixed> $object
	 * @return string[]
	 */
	private static function notes_from_extended( array $object ): array {
		$notes = array();
		foreach ( (array) ( $object['extended']['notes'] ?? array() ) as $note ) {
			$text = trim( (string) ( $note['text']['string'] ?? '' ) );
			if ( '' !== $text && empty( $note['private'] ) ) {
				$notes[] = $text;
			}
		}
		return $notes;
	}

	/**
	 * @param array<string,mixed> $name A Gramps Name object.
	 */
	/**
	 * Every distinct surname in a person's primary and alternate names.
	 *
	 * @return string[]
	 */
	private static function all_surnames( array $object ): array {
		$names = array_merge( array( $object['primary_name'] ?? array() ), (array) ( $object['alternate_names'] ?? array() ) );
		$found = array();
		foreach ( $names as $name ) {
			foreach ( (array) ( $name['surname_list'] ?? array() ) as $s ) {
				$surname = trim( (string) ( $s['surname'] ?? '' ) );
				if ( '' !== $surname ) {
					$found[ $surname ] = true;
				}
			}
		}
		return array_map( 'strval', array_keys( $found ) );
	}

	/* ---------------------------------------------------------------- editing */

	public function update_person( string $handle, array $changes ): void {
		self::check_dates( $changes );
		$editor  = $this->editor_client();
		[ $raw ] = $editor->request( 'GET', '/api/people/' . rawurlencode( $handle ) );
		$raw     = (array) $raw;
		if ( array_key_exists( 'surname', $changes ) && ! self::is_simple_surname( (array) ( $raw['primary_name'] ?? array() ) ) ) {
			throw new \InvalidArgumentException( __( 'This person\'s surname has several parts. Change it in Gramps Web.', 'gramps-wp' ) );
		}
		$this->apply_person_changes( $editor, $raw, $changes );
	}

	public function create_person( array $fields ): string {
		// Check everything before the first write, so a mistake can't leave a half-made person behind.
		self::check_dates( $fields );
		$editor = $this->editor_client();
		$family = null;
		if ( ! empty( $fields['parent_family'] ) ) {
			[ $found ] = $editor->request( 'GET', '/api/families/', array( 'gramps_id' => (string) $fields['parent_family'] ) );
			if ( empty( $found[0]['handle'] ) ) {
				/* translators: %s: Gramps ID of a family */
				throw new \InvalidArgumentException( sprintf( __( 'There is no family %s.', 'gramps-wp' ), $fields['parent_family'] ) );
			}
			$family = (array) $found[0];
		}

		$person     = array(
			'_class'       => 'Person',
			'gender'       => self::gender_to_api( $fields['gender'] ?? 'U' ),
			'primary_name' => array(
				'_class'       => 'Name',
				'first_name'   => (string) ( $fields['given'] ?? '' ),
				'surname_list' => array(
					array(
						'_class'  => 'Surname',
						'surname' => (string) ( $fields['surname'] ?? '' ),
						'primary' => true,
					),
				),
			),
		);
		[ $result ] = $editor->request( 'POST', '/api/people/', null, $person );
		$created    = self::created_object( (array) $result, 'Person' );

		$rest = array_intersect_key( $fields, array_flip( array( 'birth_date', 'death_date', 'add_note' ) ) );
		$rest = array_filter( $rest, static fn( $v ) => '' !== $v );
		if ( $rest ) {
			$this->apply_person_changes( $editor, $created, $rest );
		}
		if ( $family ) {
			$this->add_child_to_family( $editor, (string) $created['handle'], $family );
		}
		return (string) $created['gramps_id'];
	}

	/**
	 * Whether a name has at most one surname and no prefix ("von") or connector: only then
	 * does the single surname field in the editor map onto it without losing anything.
	 *
	 * @param array<string,mixed> $name
	 */
	private static function is_simple_surname( array $name ): bool {
		$list = (array) ( $name['surname_list'] ?? array() );
		if ( count( $list ) > 1 ) {
			return false;
		}
		return '' === trim( (string) ( $list[0]['prefix'] ?? '' ) ) && '' === trim( (string) ( $list[0]['connector'] ?? '' ) );
	}

	/**
	 * Throws InvalidArgumentException for a birth or death date the editor can't store.
	 *
	 * @param array<string,string> $fields
	 */
	private static function check_dates( array $fields ): void {
		foreach ( array( 'birth_date', 'death_date' ) as $key ) {
			if ( isset( $fields[ $key ] ) ) {
				self::date_to_api( (string) $fields[ $key ] );
			}
		}
	}

	/**
	 * @param array<string,mixed>  $raw     The person as GET /api/people/{handle} returns it.
	 * @param array<string,string> $changes See EditableSource::update_person().
	 */
	private function apply_person_changes( Client $editor, array $raw, array $changes ): void {
		if ( array_key_exists( 'given', $changes ) ) {
			$raw['primary_name']['first_name'] = $changes['given'];
		}
		if ( array_key_exists( 'surname', $changes ) ) {
			$list  = (array) ( $raw['primary_name']['surname_list'] ?? array() );
			$index = 0;
			foreach ( $list as $i => $s ) {
				if ( ! empty( $s['primary'] ) ) {
					$index = $i;
					break;
				}
			}
			$list[ $index ]                      = array_merge(
				array(
					'_class'  => 'Surname',
					'primary' => true,
				),
				(array) ( $list[ $index ] ?? array() ),
				array( 'surname' => $changes['surname'] )
			);
			$raw['primary_name']['surname_list'] = array_values( $list );
		}
		if ( array_key_exists( 'gender', $changes ) ) {
			$raw['gender'] = self::gender_to_api( $changes['gender'] );
		}
		foreach ( array(
			'birth_date' => array( 'birth_ref_index', 'Birth' ),
			'death_date' => array( 'death_ref_index', 'Death' ),
		) as $key => [ $index_key, $type ] ) {
			if ( array_key_exists( $key, $changes ) ) {
				$raw = $this->set_vital_date( $editor, $raw, $index_key, $type, $changes[ $key ] );
			}
		}
		if ( ! empty( $changes['add_note'] ) ) {
			[ $result ]         = $editor->request(
				'POST',
				'/api/notes/',
				null,
				array(
					'_class' => 'Note',
					'text'   => array(
						'_class' => 'StyledText',
						'string' => $changes['add_note'],
					),
				)
			);
			$note               = self::created_object( (array) $result, 'Note' );
			$raw['note_list'][] = $note['handle'];
		}
		$editor->request( 'PUT', '/api/people/' . rawurlencode( (string) $raw['handle'] ), null, $raw );
	}

	/**
	 * Change the date of the person's birth or death event, creating the event if needed.
	 *
	 * @param array<string,mixed> $raw
	 * @return array<string,mixed> The person, possibly with a new event reference.
	 */
	private function set_vital_date( Client $editor, array $raw, string $index_key, string $type, string $date ): array {
		$index = (int) ( $raw[ $index_key ] ?? -1 );
		$ref   = $raw['event_ref_list'][ $index ]['ref'] ?? null;
		if ( $index >= 0 && $ref ) {
			[ $event ]     = $editor->request( 'GET', '/api/events/' . rawurlencode( $ref ) );
			$event         = (array) $event;
			$event['date'] = self::date_to_api( $date );
			$editor->request( 'PUT', '/api/events/' . rawurlencode( $ref ), null, $event );
			return $raw;
		}
		if ( '' === $date ) {
			return $raw;
		}
		[ $result ]              = $editor->request(
			'POST',
			'/api/events/',
			null,
			array(
				'_class' => 'Event',
				'type'   => $type,
				'date'   => self::date_to_api( $date ),
			)
		);
		$event                   = self::created_object( (array) $result, 'Event' );
		$raw['event_ref_list'][] = array(
			'_class' => 'EventRef',
			'ref'    => $event['handle'],
			'role'   => 'Primary',
		);
		$raw[ $index_key ]       = count( $raw['event_ref_list'] ) - 1;
		return $raw;
	}

	/**
	 * @param array<string,mixed> $family The family as GET /api/families/ returns it.
	 */
	private function add_child_to_family( Client $editor, string $child_handle, array $family ): void {
		$family['child_ref_list'][] = array(
			'_class' => 'ChildRef',
			'ref'    => $child_handle,
		);
		$editor->request( 'PUT', '/api/families/' . rawurlencode( (string) $family['handle'] ), null, $family );

		// Gramps keeps the link on both sides; make sure the child points back at the family.
		[ $child ] = $editor->request( 'GET', '/api/people/' . rawurlencode( $child_handle ) );
		$child     = (array) $child;
		if ( ! in_array( $family['handle'], (array) ( $child['parent_family_list'] ?? array() ), true ) ) {
			$child['parent_family_list'][] = $family['handle'];
			$editor->request( 'PUT', '/api/people/' . rawurlencode( $child_handle ), null, $child );
		}
	}

	private function editor_client(): Client {
		if ( ! $this->can_edit() ) {
			throw new ApiException( __( 'Editing is not set up: add a Gramps Web editor account in the plugin settings.', 'gramps-wp' ) );
		}
		return $this->editor;
	}

	/**
	 * Find the object that a POST created in the list of changes the server returns.
	 *
	 * @param array<int,array<string,mixed>> $result
	 * @return array<string,mixed>
	 */
	private static function created_object( array $result, string $class ): array {
		foreach ( $result as $change ) {
			if ( ( $change['_class'] ?? '' ) === $class && 'add' === ( $change['type'] ?? 'add' ) && ! empty( $change['new']['handle'] ) ) {
				return (array) $change['new'];
			}
		}
		/* translators: %s: object type such as Person */
		throw new ApiException( sprintf( __( 'Gramps Web did not confirm the new %s.', 'gramps-wp' ), $class ) );
	}

	private static function gender_to_api( string $gender ): int {
		return match ( $gender ) {
			'F'     => 0,
			'M'     => 1,
			default => 2,
		};
	}

	/**
	 * A Gramps Date object for "YYYY", "YYYY-MM" or "YYYY-MM-DD"; an empty date for ''.
	 *
	 * @return array<string,mixed>
	 * @throws \InvalidArgumentException For any other format.
	 */
	public static function date_to_api( string $date ): array {
		$date = trim( $date );
		if ( '' === $date ) {
			$y = 0;
			$m = 0;
			$d = 0;
		} elseif ( preg_match( '/^(\d{4})(?:-(\d{1,2})(?:-(\d{1,2}))?)?$/', $date, $parts ) ) {
			$y = (int) $parts[1];
			$m = (int) ( $parts[2] ?? 0 );
			$d = (int) ( $parts[3] ?? 0 );
			if ( $m > 12 || $d > 31 || ( $d > 0 && ! checkdate( $m, $d, $y ) ) ) {
				/* translators: %s: the date that was entered */
				throw new \InvalidArgumentException( sprintf( __( '%s is not a valid date.', 'gramps-wp' ), $date ) );
			}
		} else {
			/* translators: %s: the date that was entered */
			throw new \InvalidArgumentException( sprintf( __( 'Write dates as YYYY, YYYY-MM or YYYY-MM-DD (got "%s").', 'gramps-wp' ), $date ) );
		}
		return array(
			'_class'   => 'Date',
			'calendar' => 0,
			'modifier' => 0,
			'quality'  => 0,
			'dateval'  => array( $d, $m, $y, false ),
			'text'     => '',
			'newyear'  => 0,
			'sortval'  => 0 === $y ? 0 : self::sort_value( $y, max( 1, $m ), max( 1, $d ) ),
		);
	}

	/** Gramps sorts dates by the Julian day number of the Gregorian date. */
	private static function sort_value( int $y, int $m, int $d ): int {
		$a = intdiv( 14 - $m, 12 );
		$y = $y + 4800 - $a;
		$m = $m + 12 * $a - 3;
		return $d + intdiv( 153 * $m + 2, 5 ) + 365 * $y + intdiv( $y, 4 ) - intdiv( $y, 100 ) + intdiv( $y, 400 ) - 32045;
	}
}
