<?php
/**
 * Small HTML helpers for templates. Everything returned is escaped.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Front;

use GrampsWP\Model\Event;
use GrampsWP\Model\Person;

defined( 'ABSPATH' ) || exit;

final class Html {

	/** A link to the person's page with their life span, or "Unknown" without a link. */
	public static function person_link( ?Person $person, bool $with_years = true ): string {
		if ( null === $person ) {
			return '<span class="gwp-unknown">' . esc_html__( 'Unknown', 'gramps-wp' ) . '</span>';
		}
		$html  = sprintf(
			'<a class="gwp-person-link gwp-gender-%s" href="%s">%s</a>',
			esc_attr( strtolower( $person->gender ) ),
			esc_url( Router::person_url( $person->gramps_id ) ),
			esc_html( $person->name() )
		);
		$years = $with_years ? $person->lifespan() : '';
		if ( '' !== $years ) {
			$html .= ' <span class="gwp-years">(' . esc_html( $years ) . ')</span>';
		}
		return $html;
	}

	/** "1855-06-21 in Great Falls, MT, USA" */
	public static function event_summary( ?Event $event ): string {
		if ( null === $event ) {
			return '';
		}
		$parts = array();
		if ( '' !== $event->date ) {
			$parts[] = esc_html( $event->date );
		}
		if ( '' !== $event->place ) {
			/* translators: %s: place name */
			$parts[] = esc_html( sprintf( __( 'in %s', 'gramps-wp' ), $event->place ) );
		}
		return implode( ' ', $parts );
	}

	/** Translated label for a Gramps event type ("Birth", "Marriage", custom types as-is). */
	public static function event_type( string $type ): string {
		$labels = array(
			'Birth'            => __( 'Birth', 'gramps-wp' ),
			'Death'            => __( 'Death', 'gramps-wp' ),
			'Baptism'          => __( 'Baptism', 'gramps-wp' ),
			'Christening'      => __( 'Christening', 'gramps-wp' ),
			'Burial'           => __( 'Burial', 'gramps-wp' ),
			'Cremation'        => __( 'Cremation', 'gramps-wp' ),
			'Marriage'         => __( 'Marriage', 'gramps-wp' ),
			'Divorce'          => __( 'Divorce', 'gramps-wp' ),
			'Engagement'       => __( 'Engagement', 'gramps-wp' ),
			'Residence'        => __( 'Residence', 'gramps-wp' ),
			'Occupation'       => __( 'Occupation', 'gramps-wp' ),
			'Education'        => __( 'Education', 'gramps-wp' ),
			'Graduation'       => __( 'Graduation', 'gramps-wp' ),
			'Immigration'      => __( 'Immigration', 'gramps-wp' ),
			'Emigration'       => __( 'Emigration', 'gramps-wp' ),
			'Military Service' => __( 'Military service', 'gramps-wp' ),
			'Census'           => __( 'Census', 'gramps-wp' ),
			'Probate'          => __( 'Probate', 'gramps-wp' ),
		);
		return esc_html( $labels[ $type ] ?? $type );
	}

	/** Note text as paragraphs. */
	public static function note( string $text ): string {
		return wpautop( esc_html( $text ) );
	}

	/**
	 * Previous/next links for a paged list; $url_for( int $page ) returns the page URL.
	 */
	public static function pager( int $page, int $pages, callable $url_for ): string {
		if ( $pages <= 1 ) {
			return '';
		}
		$html = '<nav class="gwp-pager">';
		if ( $page > 1 ) {
			$html .= '<a rel="prev" href="' . esc_url( $url_for( $page - 1 ) ) . '">' . esc_html__( '← Previous', 'gramps-wp' ) . '</a> ';
		}
		/* translators: 1: current page, 2: number of pages */
		$html .= '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'gramps-wp' ), $page, $pages ) ) . '</span>';
		if ( $page < $pages ) {
			$html .= ' <a rel="next" href="' . esc_url( $url_for( $page + 1 ) ) . '">' . esc_html__( 'Next →', 'gramps-wp' ) . '</a>';
		}
		return $html . '</nav>';
	}
}
