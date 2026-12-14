<?php
/**
 * Date wording shared by the importers, matching how Gramps Web shows dates.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Import;

defined( 'ABSPATH' ) || exit;

final class DateFormat {

	/**
	 * "about 1855", "before 1855", ... for a single date with a Gramps modifier ('' for none).
	 */
	public static function with_modifier( string $modifier, string $date ): string {
		switch ( strtolower( $modifier ) ) {
			case 'about':
				/* translators: %s: a date */
				return sprintf( __( 'about %s', 'gramps-wp' ), $date );
			case 'before':
				/* translators: %s: a date */
				return sprintf( __( 'before %s', 'gramps-wp' ), $date );
			case 'after':
				/* translators: %s: a date */
				return sprintf( __( 'after %s', 'gramps-wp' ), $date );
			case 'from':
				/* translators: %s: a date */
				return sprintf( __( 'from %s', 'gramps-wp' ), $date );
			case 'to':
				/* translators: %s: a date */
				return sprintf( __( 'to %s', 'gramps-wp' ), $date );
			default:
				return $date;
		}
	}

	/**
	 * "estimated about 1855", "calculated 1855" for a Gramps quality ('' or 'regular' for none).
	 */
	public static function with_quality( string $quality, string $text ): string {
		switch ( strtolower( $quality ) ) {
			case 'estimated':
				/* translators: %s: a date, possibly with "about" or "between" */
				return sprintf( __( 'estimated %s', 'gramps-wp' ), $text );
			case 'calculated':
				/* translators: %s: a date, possibly with "about" or "between" */
				return sprintf( __( 'calculated %s', 'gramps-wp' ), $text );
			default:
				return $text;
		}
	}
}
