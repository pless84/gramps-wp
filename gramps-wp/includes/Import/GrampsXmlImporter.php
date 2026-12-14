<?php
/**
 * Reads a Gramps XML file (.gramps, gzip-compressed or plain) into a ParsedTree.
 *
 * The file is streamed with XMLReader; only one top-level object (person, family,
 * event, ...) is expanded into DOM at a time, so large trees need little memory.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Import;

use DOMElement;
use XMLReader;

defined( 'ABSPATH' ) || exit;

final class GrampsXmlImporter {

	private const NS_PREFIX = 'http://gramps-project.org/xml/1.';

	/** Top-level objects we read; everything else (sources, citations, media, ...) is skipped. */
	private const OBJECTS = array( 'event', 'person', 'family', 'note', 'placeobj' );

	/** @var array<string,array{name:string,parent:?string}> Raw places, resolved into full titles at the end. */
	private array $raw_places = array();

	private ParsedTree $tree;

	/**
	 * @throws \RuntimeException When the file cannot be read or is not Gramps XML.
	 */
	public function parse( string $path ): ParsedTree {
		$this->tree       = new ParsedTree();
		$this->raw_places = array();

		if ( ! is_readable( $path ) ) {
			throw new \RuntimeException( __( 'The uploaded file could not be read.', 'gramps-wp' ) );
		}

		$previous = libxml_use_internal_errors( true );
		libxml_clear_errors();
		$reader = new XMLReader();
		// compress.zlib:// reads gzip files and passes plain files through unchanged.
		if ( ! $reader->open( 'compress.zlib://' . $path, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE ) ) {
			libxml_use_internal_errors( $previous );
			throw new \RuntimeException( __( 'The uploaded file could not be read.', 'gramps-wp' ) );
		}

		try {
			$this->read_all( $reader );
		} finally {
			$reader->close();
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}

		foreach ( $this->raw_places as $handle => $unused ) {
			$this->tree->places[ $handle ] = $this->place_title( $handle );
		}
		$this->raw_places = array();
		$this->tree->finish();
		return $this->tree;
	}

	private function read_all( XMLReader $reader ): void {
		$seen_root = false;
		$ok        = $reader->read();
		while ( $ok ) {
			if ( XMLReader::ELEMENT !== $reader->nodeType ) {
				$ok = $reader->read();
				continue;
			}
			if ( ! $seen_root ) {
				if ( 'database' !== $reader->localName || ! str_starts_with( (string) $reader->namespaceURI, self::NS_PREFIX ) ) {
					throw new \RuntimeException( __( 'This is not a Gramps XML file. Export your tree from Gramps as "Gramps XML (family tree)".', 'gramps-wp' ) );
				}
				$seen_root = true;
				$ok        = $reader->read();
				continue;
			}
			// Objects sit at depth 2: <database><people><person>.
			if ( 2 === $reader->depth && in_array( $reader->localName, self::OBJECTS, true ) ) {
				$node = $reader->expand();
				if ( $node instanceof DOMElement ) {
					$this->{'read_' . $reader->localName}( $node );
				}
				$ok = $reader->next();
				continue;
			}
			if ( 1 === $reader->depth && ! in_array( $reader->localName, array( 'events', 'people', 'families', 'notes', 'places' ), true ) ) {
				$ok = $reader->next();
				continue;
			}
			$ok = $reader->read();
		}

		$error = libxml_get_last_error();
		if ( ! $seen_root || ( $error && $error->level >= LIBXML_ERR_ERROR ) ) {
			throw new \RuntimeException(
				$seen_root
					/* translators: %s: technical error message from the XML parser */
					? sprintf( __( 'The Gramps XML file is damaged: %s', 'gramps-wp' ), trim( $error->message ) )
					: __( 'This is not a Gramps XML file. Export your tree from Gramps as "Gramps XML (family tree)".', 'gramps-wp' )
			);
		}
	}

	/* ------------------------------------------------------------- objects */

	private function read_event( DOMElement $el ): void {
		$event = array(
			'type'        => '',
			'date'        => '',
			'place'       => '',
			'description' => '',
			'private'     => '1' === $el->getAttribute( 'priv' ),
		);
		foreach ( self::children( $el ) as $child ) {
			switch ( $child->localName ) {
				case 'type':
					$event['type'] = trim( $child->textContent );
					break;
				case 'description':
					$event['description'] = trim( $child->textContent );
					break;
				case 'place':
					$event['place'] = $child->getAttribute( 'hlink' );
					break;
				case 'dateval':
				case 'daterange':
				case 'datespan':
				case 'datestr':
					$event['date'] = self::date_text( $child );
					break;
			}
		}
		$this->tree->events[ $el->getAttribute( 'handle' ) ] = $event;
	}

	private function read_person( DOMElement $el ): void {
		$person = array(
			'gramps_id' => $el->getAttribute( 'id' ),
			'private'   => '1' === $el->getAttribute( 'priv' ),
		);
		$names  = array();
		foreach ( self::children( $el ) as $child ) {
			switch ( $child->localName ) {
				case 'gender':
					$g                = strtoupper( trim( $child->textContent ) );
					$person['gender'] = in_array( $g, array( 'M', 'F' ), true ) ? $g : 'U';
					break;
				case 'name':
					$name = self::name_parts( $child );
					if ( '1' !== $child->getAttribute( 'alt' ) && ! isset( $person['given'] ) ) {
						$person['given']   = $name[0];
						$person['surname'] = $name[1];
						$person['suffix']  = $name[2];
					} else {
						$names[] = ParsedTree::format_name( ...$name );
					}
					break;
				case 'eventref':
					$person['event_refs'][] = array(
						$child->getAttribute( 'hlink' ),
						$child->getAttribute( 'role' ) ?: 'Primary',
						'1' === $child->getAttribute( 'priv' ),
					);
					break;
				case 'childof':
					$person['parent_family'] ??= $child->getAttribute( 'hlink' );
					break;
				case 'parentin':
					$person['families'][] = $child->getAttribute( 'hlink' );
					break;
				case 'noteref':
					$person['notes'][] = $child->getAttribute( 'hlink' );
					break;
			}
		}
		$person['alternate_names']                           = array_values( array_filter( $names ) );
		$this->tree->people[ $el->getAttribute( 'handle' ) ] = ParsedTree::person( $person );
	}

	private function read_family( DOMElement $el ): void {
		$family = array(
			'gramps_id' => $el->getAttribute( 'id' ),
			'private'   => '1' === $el->getAttribute( 'priv' ),
		);
		foreach ( self::children( $el ) as $child ) {
			switch ( $child->localName ) {
				case 'rel':
					$family['relationship'] = $child->getAttribute( 'type' );
					break;
				case 'father':
				case 'mother':
					$family[ $child->localName ] = $child->getAttribute( 'hlink' ) ?: null;
					break;
				case 'eventref':
					$family['event_refs'][] = array(
						$child->getAttribute( 'hlink' ),
						$child->getAttribute( 'role' ) ?: 'Family',
						'1' === $child->getAttribute( 'priv' ),
					);
					break;
				case 'childref':
					$family['children'][] = $child->getAttribute( 'hlink' );
					break;
				case 'noteref':
					$family['notes'][] = $child->getAttribute( 'hlink' );
					break;
			}
		}
		$this->tree->families[ $el->getAttribute( 'handle' ) ] = ParsedTree::family( $family );
	}

	private function read_note( DOMElement $el ): void {
		$text = '';
		foreach ( self::children( $el ) as $child ) {
			if ( 'text' === $child->localName ) {
				$text = $child->textContent;
				break;
			}
		}
		$this->tree->notes[ $el->getAttribute( 'handle' ) ] = array(
			'text'    => $text,
			'private' => '1' === $el->getAttribute( 'priv' ),
		);
	}

	private function read_placeobj( DOMElement $el ): void {
		$name   = null;
		$title  = '';
		$parent = null;
		foreach ( self::children( $el ) as $child ) {
			switch ( $child->localName ) {
				case 'pname':
					// The first name is the place's primary name.
					$name ??= trim( $child->getAttribute( 'value' ) );
					break;
				case 'ptitle':
					$title = trim( $child->textContent );
					break;
				case 'placeref':
					$parent ??= $child->getAttribute( 'hlink' );
					break;
			}
		}
		$this->raw_places[ $el->getAttribute( 'handle' ) ] = array(
			// Files from Gramps before 4.1 only have a title.
			'name'   => $name ?? $title,
			'parent' => null !== $name ? $parent : null,
		);
	}

	/**
	 * "City, County, State, Country", following the enclosing places.
	 */
	private function place_title( string $handle ): string {
		$parts = array();
		$seen  = array();
		while ( null !== $handle && isset( $this->raw_places[ $handle ] ) && ! isset( $seen[ $handle ] ) ) {
			$seen[ $handle ] = true;
			if ( '' !== $this->raw_places[ $handle ]['name'] ) {
				$parts[] = $this->raw_places[ $handle ]['name'];
			}
			$handle = $this->raw_places[ $handle ]['parent'];
		}
		return implode( ', ', $parts );
	}

	/* ------------------------------------------------------------- helpers */

	/**
	 * @return \Generator<DOMElement>
	 */
	private static function children( DOMElement $el ): \Generator {
		for ( $child = $el->firstChild; null !== $child; $child = $child->nextSibling ) {
			if ( $child instanceof DOMElement ) {
				yield $child;
			}
		}
	}

	/**
	 * Given name, primary surname and suffix of a <name>.
	 *
	 * @return array{0:string,1:string,2:string}
	 */
	private static function name_parts( DOMElement $name ): array {
		$given    = '';
		$suffix   = '';
		$surnames = array();
		$primary  = null;
		foreach ( self::children( $name ) as $child ) {
			switch ( $child->localName ) {
				case 'first':
					$given = trim( $child->textContent );
					break;
				case 'suffix':
					$suffix = trim( $child->textContent );
					break;
				case 'surname':
					$surname = trim( $child->textContent );
					$prefix  = trim( $child->getAttribute( 'prefix' ) );
					$full    = '' !== $prefix ? $prefix . ' ' . $surname : $surname;
					// A surname is primary unless marked prim="0".
					if ( null === $primary && '0' !== $child->getAttribute( 'prim' ) ) {
						$primary = $full;
					}
					$surnames[] = $full;
					break;
			}
		}
		return array( $given, $primary ?? ( $surnames[0] ?? '' ), $suffix );
	}

	/**
	 * A Gramps date element as display text, in the style Gramps Web uses:
	 * "1855-06-21", "about 1855", "between 1850 and 1860", "estimated from 1800 to 1805 (Julian)".
	 */
	public static function date_text( DOMElement $el ): string {
		if ( 'datestr' === $el->localName ) {
			return trim( $el->getAttribute( 'val' ) );
		}
		switch ( $el->localName ) {
			case 'daterange':
				/* translators: 1: start date, 2: end date */
				$text = sprintf( __( 'between %1$s and %2$s', 'gramps-wp' ), $el->getAttribute( 'start' ), $el->getAttribute( 'stop' ) );
				break;
			case 'datespan':
				/* translators: 1: start date, 2: end date */
				$text = sprintf( __( 'from %1$s to %2$s', 'gramps-wp' ), $el->getAttribute( 'start' ), $el->getAttribute( 'stop' ) );
				break;
			default:
				$text = DateFormat::with_modifier( $el->getAttribute( 'type' ), $el->getAttribute( 'val' ) );
		}
		$text = DateFormat::with_quality( $el->getAttribute( 'quality' ), $text );
		$cal  = $el->getAttribute( 'cformat' );
		if ( '' !== $cal && 'Gregorian' !== $cal ) {
			$text .= ' (' . $cal . ')';
		}
		return $text;
	}
}
