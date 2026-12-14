<?php
/**
 * Decides what a visitor may see.
 *
 * Visitors without the gramps_view_living capability:
 * - don't see people, families or events marked private in Gramps, and
 * - see people who may be alive as "Living <surname>", without dates, places, events, notes or media.
 *
 * Someone counts as dead when they have a death-type event (death, burial, ...) or were
 * born more than N years ago. Without a birth date, estimates from relatives are used;
 * with no evidence at all the person is treated as living.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Privacy;

use GrampsWP\Model\Event;
use GrampsWP\Model\Family;
use GrampsWP\Model\Media;
use GrampsWP\Model\Person;

defined( 'ABSPATH' ) || exit;

final class PrivacyFilter {

	public function __construct(
		private bool $show_living,
		private bool $show_private,
		private int $living_years,
		private int $current_year,
	) {}

	public static function for_current_user( int $living_years ): self {
		return new self(
			current_user_can( 'gramps_view_living' ),
			current_user_can( 'gramps_edit' ),
			$living_years,
			(int) gmdate( 'Y' )
		);
	}

	public function is_living( Person $person ): bool {
		if ( $person->death ) {
			return false;
		}
		foreach ( $person->events as $event ) {
			if ( in_array( $event->type, Event::DEATH_TYPES, true ) ) {
				return false;
			}
		}
		$year = $person->birth?->year();
		if ( null === $year ) {
			foreach ( $person->events as $event ) {
				if ( in_array( $event->type, Event::BIRTH_TYPES, true ) && null !== $event->year() ) {
					$year = $event->year();
					break;
				}
			}
		}
		if ( null === $year && $person->birth_year_hints ) {
			// Use the most recent estimate: it is the least likely to call a living person dead.
			$year = max( $person->birth_year_hints );
		}
		if ( null === $year ) {
			return true;
		}
		return ( $this->current_year - $year ) < $this->living_years;
	}

	/**
	 * The person as this visitor may see them, or null if they must not be shown at all.
	 * Relatives inside the person (parents, spouses, children) are filtered too.
	 */
	public function person( ?Person $person ): ?Person {
		if ( null === $person ) {
			return null;
		}
		if ( $person->private && ! $this->show_private ) {
			return null;
		}
		$out = clone $person;
		$this->drop_private_details( $out );
		if ( $out->parent_family ) {
			$out->parent_family = $this->family( $out->parent_family );
		}
		$out->families = array_values( array_filter( array_map( fn( Family $f ) => $this->family( $f ), $out->families ) ) );

		if ( ! $this->show_living && $this->is_living( $person ) ) {
			$this->mask( $out );
		}
		$this->set_media_audience( $out, $person );
		return $out;
	}

	/**
	 * Record on each media item who else may see it, so its URL can carry that and the
	 * media proxy can refuse it to a visitor the page would not have shown it to.
	 */
	private function set_media_audience( Person $out, Person $person ): void {
		$living     = $this->is_living( $person );
		$out->media = array_map(
			static function ( Media $m ) use ( $person, $living ): Media {
				$m           = clone $m;
				$m->audience = ( $living ? 'l' : '' ) . ( $m->private || $person->private ? 'p' : '' );
				return $m;
			},
			$out->media
		);
	}

	public function family( ?Family $family ): ?Family {
		if ( null === $family ) {
			return null;
		}
		if ( $family->private && ! $this->show_private ) {
			return null;
		}
		$out           = clone $family;
		$out->father   = $this->relative( $family->father );
		$out->mother   = $this->relative( $family->mother );
		$out->children = array_values( array_filter( array_map( fn( Person $p ) => $this->relative( $p ), $family->children ) ) );
		if ( ! $this->show_private ) {
			$out->events = array_values( array_filter( $out->events, static fn( Event $e ) => ! $e->private ) );
		}
		// A couple's marriage and other events say too much if either partner may be alive.
		if ( ( $out->father?->masked || $out->mother?->masked ) ) {
			$out->events = array();
			$out->notes  = array();
		}
		return $out;
	}

	/** A summary person inside a family: filtered without touching their (absent) relatives. */
	private function relative( ?Person $person ): ?Person {
		if ( null === $person || ( $person->private && ! $this->show_private ) ) {
			return null;
		}
		$out = clone $person;
		$this->drop_private_details( $out );
		if ( ! $this->show_living && $this->is_living( $person ) ) {
			$this->mask( $out );
		}
		$this->set_media_audience( $out, $person );
		return $out;
	}

	private function drop_private_details( Person $person ): void {
		if ( $this->show_private ) {
			return;
		}
		$person->events = array_values( array_filter( $person->events, static fn( Event $e ) => ! $e->private ) );
		$person->media  = array_values( array_filter( $person->media, static fn( Media $m ) => ! $m->private ) );
		if ( $person->birth?->private ) {
			$person->birth = null;
		}
		if ( $person->death?->private ) {
			$person->death = null;
		}
	}

	private function mask( Person $person ): void {
		$person->given           = __( 'Living', 'gramps-wp' );
		$person->suffix          = '';
		$person->birth           = null;
		$person->death           = null;
		$person->events          = array();
		$person->notes           = array();
		$person->alternate_names = array();
		$person->media           = array();
		$person->masked          = true;
	}
}
