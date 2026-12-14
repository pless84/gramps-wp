<?php
/**
 * One event (birth, marriage, ...), with its place already resolved to a name.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Model;

defined( 'ABSPATH' ) || exit;

final class Event {

	/** Event types that prove a person has died. (Not "Will": wills are written during life.) */
	public const DEATH_TYPES = array( 'Death', 'Burial', 'Cremation', 'Probate', 'Cause Of Death' );

	/** Event types that stand in for a birth date when there is none. */
	public const BIRTH_TYPES = array( 'Birth', 'Baptism', 'Christening' );

	public function __construct(
		public string $type,
		public string $date = '',
		public string $place = '',
		public string $description = '',
		public string $role = 'Primary',
		public bool $private = false,
		public string $handle = '',
	) {}

	/**
	 * The year in the date text, if there is one. Gramps' default date format is YYYY-MM-DD,
	 * and qualified dates ("about 1850", "between 1850 and 1860") still contain a 4-digit year.
	 */
	public function year(): ?int {
		return self::year_of( $this->date );
	}

	public static function year_of( string $date ): ?int {
		return preg_match( '/(?<!\d)(\d{4})(?!\d)/', $date, $m ) ? (int) $m[1] : null;
	}

	/**
	 * @param array<string,mixed> $a
	 */
	public static function from_array( array $a ): self {
		return new self(
			(string) ( $a['type'] ?? '' ),
			(string) ( $a['date'] ?? '' ),
			(string) ( $a['place'] ?? '' ),
			(string) ( $a['description'] ?? '' ),
			(string) ( $a['role'] ?? 'Primary' ),
			! empty( $a['private'] ),
			(string) ( $a['handle'] ?? '' ),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}
}
