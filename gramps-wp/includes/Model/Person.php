<?php
/**
 * A person as the plugin shows them.
 *
 * "Summary" people (complete = false) are the parents, spouses and children that come
 * along with a person or family: they carry a name, sex, birth and death, but no
 * events, notes or relatives of their own.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Model;

defined( 'ABSPATH' ) || exit;

final class Person {

	/** @var Event[] */
	public array $events = array();

	/** @var string[] Note texts (plain). */
	public array $notes = array();

	/** @var string[] Other names, already formatted. */
	public array $alternate_names = array();

	/** The family this person is a child in. */
	public ?Family $parent_family = null;

	/** @var Family[] Families this person is a parent/spouse in. */
	public array $families = array();

	/**
	 * Estimated birth years taken from relatives (parents' birth + 25, children's birth - 25, ...),
	 * used only to decide whether someone without a birth date may still be alive.
	 *
	 * @var int[]
	 */
	public array $birth_year_hints = array();

	/** One surname with no prefix or connector: the only kind the WordPress editor may change. */
	public bool $simple_surname = true;

	/** @var Media[] Photos and documents, in the order Gramps lists them (the first is the portrait). */
	public array $media = array();

	/** Set by the privacy filter: details removed because the person may be living. */
	public bool $masked = false;

	public function __construct(
		public string $handle,
		public string $gramps_id,
		public string $given = '',
		public string $surname = '',
		public string $suffix = '',
		public string $gender = 'U',
		public ?Event $birth = null,
		public ?Event $death = null,
		public bool $private = false,
		public bool $complete = false,
	) {}

	public function name(): string {
		$name = trim( $this->given . ' ' . $this->surname );
		if ( '' !== $this->suffix ) {
			$name .= ' ' . $this->suffix;
		}
		return '' !== $name ? $name : __( 'Unknown', 'gramps-wp' );
	}

	public function lifespan(): string {
		$b = $this->birth?->year();
		$d = $this->death?->year();
		if ( null === $b && null === $d ) {
			return '';
		}
		return ( $b ?? '' ) . '–' . ( $d ?? '' );
	}

	/**
	 * Handles of everyone this person record points to (for batch loading).
	 *
	 * @return string[]
	 */
	public function parent_handles(): array {
		$f = $this->parent_family;
		return array_values( array_filter( array( $f?->father?->handle, $f?->mother?->handle ) ) );
	}

	/**
	 * @return string[]
	 */
	public function child_handles(): array {
		$out = array();
		foreach ( $this->families as $family ) {
			foreach ( $family->children as $child ) {
				$out[] = $child->handle;
			}
		}
		return $out;
	}
}
