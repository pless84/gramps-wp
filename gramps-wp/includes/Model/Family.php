<?php
/**
 * A family: two partners (either may be missing) and their children, all as summary people.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Model;

defined( 'ABSPATH' ) || exit;

final class Family {

	/** @var Person[] */
	public array $children = array();

	/** @var Event[] */
	public array $events = array();

	/** @var string[] */
	public array $notes = array();

	public function __construct(
		public string $handle,
		public string $gramps_id,
		public ?Person $father = null,
		public ?Person $mother = null,
		public string $relationship = '',
		public bool $private = false,
		public bool $complete = false,
	) {}

	/**
	 * The partner of the given person in this family.
	 */
	public function spouse_of( string $handle ): ?Person {
		if ( $this->father && $this->father->handle === $handle ) {
			return $this->mother;
		}
		if ( $this->mother && $this->mother->handle === $handle ) {
			return $this->father;
		}
		return null;
	}

	public function marriage(): ?Event {
		foreach ( $this->events as $event ) {
			if ( 'Marriage' === $event->type ) {
				return $event;
			}
		}
		return null;
	}

	public function title(): string {
		$names = array_filter( array( $this->father?->name(), $this->mother?->name() ) );
		return $names ? implode( ' & ', $names ) : __( 'Unknown family', 'gramps-wp' );
	}
}
