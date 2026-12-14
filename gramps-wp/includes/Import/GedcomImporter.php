<?php
/**
 * Reads a GEDCOM 5.5 / 5.5.1 file into a ParsedTree.
 *
 * The file is read line by line, one level-0 record at a time.
 *
 * Character sets: UTF-8 (with or without BOM) and plain ASCII are supported. Lines that
 * are not valid UTF-8 are read as Windows-1252 ("ANSI"). ANSEL, the old GEDCOM default,
 * is not converted: letters with accents from an ANSEL file will come out wrong, so
 * export as UTF-8 instead.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Import;

defined( 'ABSPATH' ) || exit;

final class GedcomImporter {

	/** GEDCOM event tags and the Gramps event type each one becomes. */
	private const EVENT_TYPES = array(
		'BIRT' => 'Birth',
		'CHR'  => 'Christening',
		'BAPM' => 'Baptism',
		'BLES' => 'Blessing',
		'CONF' => 'Confirmation',
		'FCOM' => 'First Communion',
		'ADOP' => 'Adopted',
		'DEAT' => 'Death',
		'BURI' => 'Burial',
		'CREM' => 'Cremation',
		'PROB' => 'Probate',
		'WILL' => 'Will',
		'RESI' => 'Residence',
		'OCCU' => 'Occupation',
		'EDUC' => 'Education',
		'GRAD' => 'Graduation',
		'RELI' => 'Religion',
		'RETI' => 'Retirement',
		'CENS' => 'Census',
		'EMIG' => 'Emigration',
		'IMMI' => 'Immigration',
		'NATU' => 'Naturalization',
		'ORDN' => 'Ordination',
		'MARR' => 'Marriage',
		'MARB' => 'Marriage Banns',
		'MARC' => 'Marriage Contract',
		'MARL' => 'Marriage License',
		'MARS' => 'Marriage Settlement',
		'ENGA' => 'Engagement',
		'DIV'  => 'Divorce',
		'DIVF' => 'Divorce Filing',
		'ANUL' => 'Annulment',
		'EVEN' => '',
	);

	private const MONTHS = array(
		'JAN' => 1,
		'FEB' => 2,
		'MAR' => 3,
		'APR' => 4,
		'MAY' => 5,
		'JUN' => 6,
		'JUL' => 7,
		'AUG' => 8,
		'SEP' => 9,
		'OCT' => 10,
		'NOV' => 11,
		'DEC' => 12,
	);

	private const CALENDARS = array(
		'JULIAN'   => 'Julian',
		'HEBREW'   => 'Hebrew',
		'FRENCH R' => 'French Republican',
	);

	private ParsedTree $tree;

	/**
	 * @throws \RuntimeException When the file cannot be read or is not GEDCOM.
	 */
	public function parse( string $path ): ParsedTree {
		$this->tree = new ParsedTree();
		$handle     = is_readable( $path ) ? fopen( $path, 'rb' ) : false;
		if ( false === $handle ) {
			throw new \RuntimeException( __( 'The uploaded file could not be read.', 'gramps-wp' ) );
		}
		try {
			$this->read_records( $handle );
		} finally {
			fclose( $handle );
		}
		$this->tree->finish();
		return $this->tree;
	}

	/**
	 * @param resource $handle
	 */
	private function read_records( $handle ): void {
		$lines = array(); // The current level-0 record as [level, xref, tag, value] lines.
		$first = true;
		while ( false !== ( $raw = fgets( $handle ) ) ) {
			if ( $first ) {
				$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
			}
			// Old Mac files end lines with CR only.
			foreach ( explode( "\r", rtrim( $raw, "\r\n" ) ) as $line ) {
				// Match on raw bytes; values are converted to UTF-8 once CONC lines are joined,
				// because some programs split a multi-byte character across two lines.
				if ( ! preg_match( '/^\s*(\d+)\s+(?:(@[^@]+@)\s+)?(\S+)(?: (.*))?$/s', $line, $m ) ) {
					if ( $first && '' !== trim( $line ) ) {
						throw new \RuntimeException( __( 'This is not a GEDCOM file.', 'gramps-wp' ) );
					}
					continue; // Blank or broken line.
				}
				$level = (int) $m[1];
				$tag   = strtoupper( $m[3] );
				if ( $first ) {
					if ( 0 !== $level || 'HEAD' !== $tag ) {
						throw new \RuntimeException( __( 'This is not a GEDCOM file.', 'gramps-wp' ) );
					}
					$first = false;
				}
				if ( 0 === $level && $lines ) {
					$this->process_record( self::build_record( $lines ) );
					$lines = array();
				}
				$lines[] = array( $level, '' !== $m[2] ? trim( $m[2], '@' ) : '', $tag, $m[4] ?? '' );
			}
		}
		if ( $first ) {
			throw new \RuntimeException( __( 'This is not a GEDCOM file.', 'gramps-wp' ) );
		}
		if ( $lines ) {
			$this->process_record( self::build_record( $lines ) );
		}
	}

	/**
	 * Turn the lines of one record into nested nodes, joining CONC/CONT lines onto their parent's value.
	 *
	 * @param array<int,array{0:int,1:string,2:string,3:string}> $lines
	 * @return array{xref:string,tag:string,value:string,children:array<int,mixed>}
	 */
	private static function build_record( array $lines ): array {
		$i = 0;
		return self::build_node( $lines, $i );
	}

	/**
	 * @param array<int,array{0:int,1:string,2:string,3:string}> $lines
	 * @return array{xref:string,tag:string,value:string,children:array<int,mixed>}
	 */
	private static function build_node( array $lines, int &$i ): array {
		[ $level, $xref, $tag, $value ] = $lines[ $i ];
		$node                           = array(
			'xref'     => $xref,
			'tag'      => $tag,
			'value'    => $value,
			'children' => array(),
		);
		++$i;
		$count = count( $lines );
		while ( $i < $count && $lines[ $i ][0] > $level ) {
			$child_tag = $lines[ $i ][2];
			if ( 'CONC' === $child_tag ) {
				$node['value'] .= $lines[ $i ][3];
				++$i;
			} elseif ( 'CONT' === $child_tag ) {
				$node['value'] .= "\n" . $lines[ $i ][3];
				++$i;
			} else {
				$node['children'][] = self::build_node( $lines, $i );
			}
		}
		$node['value'] = self::to_utf8( $node['value'] );
		return $node;
	}

	private static function to_utf8( string $line ): string {
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $line, 'UTF-8' ) ) {
			return mb_convert_encoding( $line, 'UTF-8', 'Windows-1252' );
		}
		return $line;
	}

	/**
	 * @param array<string,mixed> $record
	 */
	private function process_record( array $record ): void {
		if ( '' === $record['xref'] ) {
			return;
		}
		switch ( $record['tag'] ) {
			case 'INDI':
				$this->read_person( $record );
				break;
			case 'FAM':
				$this->read_family( $record );
				break;
			case 'NOTE':
				$this->tree->notes[ $record['xref'] ] = array(
					'text'    => $record['value'],
					'private' => self::is_restricted( $record ),
				);
				break;
		}
	}

	/**
	 * @param array<string,mixed> $record
	 */
	private function read_person( array $record ): void {
		$id     = $record['xref'];
		$person = array(
			'gramps_id' => $id,
			'private'   => self::is_restricted( $record ),
		);
		$names  = array();
		foreach ( $record['children'] as $child ) {
			$tag = $child['tag'];
			if ( 'NAME' === $tag ) {
				$name = self::name_parts( $child );
				if ( ! isset( $person['given'] ) ) {
					[ $person['given'], $person['surname'], $person['suffix'] ] = $name;
				} else {
					$names[] = ParsedTree::format_name( ...$name );
				}
			} elseif ( 'SEX' === $tag ) {
				$sex              = strtoupper( substr( trim( $child['value'] ), 0, 1 ) );
				$person['gender'] = in_array( $sex, array( 'M', 'F' ), true ) ? $sex : 'U';
			} elseif ( 'FAMC' === $tag ) {
				$person['parent_family'] ??= self::pointer( $child['value'] );
			} elseif ( 'FAMS' === $tag ) {
				$person['families'][] = self::pointer( $child['value'] );
			} elseif ( 'NOTE' === $tag ) {
				$person['notes'][] = $this->note( $child, $id );
			} elseif ( isset( self::EVENT_TYPES[ $tag ] ) ) {
				$event                  = $this->event( $child, $id );
				$person['event_refs'][] = array( $event, 'Primary', false );
			}
		}
		$person['alternate_names'] = array_values( array_filter( $names ) );
		$person['families']        = array_values( array_filter( $person['families'] ?? array() ) );
		$person['notes']           = array_values( array_filter( $person['notes'] ?? array() ) );
		$this->tree->people[ $id ] = ParsedTree::person( $person );
	}

	/**
	 * @param array<string,mixed> $record
	 */
	private function read_family( array $record ): void {
		$id      = $record['xref'];
		$family  = array(
			'gramps_id' => $id,
			'private'   => self::is_restricted( $record ),
			'children'  => array(),
		);
		$married = false;
		foreach ( $record['children'] as $child ) {
			$tag = $child['tag'];
			if ( 'HUSB' === $tag ) {
				$family['father'] = self::pointer( $child['value'] );
			} elseif ( 'WIFE' === $tag ) {
				$family['mother'] = self::pointer( $child['value'] );
			} elseif ( 'CHIL' === $tag ) {
				$family['children'][] = self::pointer( $child['value'] );
			} elseif ( 'NOTE' === $tag ) {
				$family['notes'][] = $this->note( $child, $id );
			} elseif ( isset( self::EVENT_TYPES[ $tag ] ) ) {
				$married                = $married || 'MARR' === $tag;
				$family['event_refs'][] = array( $this->event( $child, $id ), 'Family', false );
			}
		}
		$family['children']          = array_values( array_filter( $family['children'] ) );
		$family['notes']             = array_values( array_filter( $family['notes'] ?? array() ) );
		$family['relationship']      = $married ? 'Married' : 'Unknown';
		$this->tree->families[ $id ] = ParsedTree::family( $family );
	}

	/**
	 * Store an event sub-record and return its handle.
	 *
	 * @param array<string,mixed> $node
	 */
	private function event( array $node, string $owner ): string {
		$type        = self::EVENT_TYPES[ $node['tag'] ];
		$value       = trim( $node['value'] );
		$description = 'Y' === strtoupper( $value ) ? '' : $value;
		$date        = '';
		$place       = '';
		$subtype     = '';
		foreach ( $node['children'] as $child ) {
			switch ( $child['tag'] ) {
				case 'DATE':
					$date = self::date_text( $child['value'] );
					break;
				case 'PLAC':
					$place = trim( $child['value'] );
					break;
				case 'TYPE':
					$subtype = trim( $child['value'] );
					break;
			}
		}
		if ( '' === $type ) {
			$type = '' !== $subtype ? $subtype : __( 'Event', 'gramps-wp' );
		} elseif ( '' === $description ) {
			$description = $subtype;
		}
		if ( '' !== $place ) {
			$this->tree->places[ $place ] = $place;
		}
		$handle                        = $owner . '-E' . count( $this->tree->events );
		$this->tree->events[ $handle ] = array(
			'type'        => $type,
			'date'        => $date,
			'place'       => $place,
			'description' => $description,
			'private'     => self::is_restricted( $node ),
		);
		return $handle;
	}

	/**
	 * The handle of a note: a pointer to a NOTE record, or a new note for inline text.
	 *
	 * @param array<string,mixed> $node
	 */
	private function note( array $node, string $owner ): string {
		$pointer = self::pointer( $node['value'] );
		if ( '' !== $pointer ) {
			return $pointer;
		}
		$handle                       = $owner . '-N' . count( $this->tree->notes );
		$this->tree->notes[ $handle ] = array(
			'text'    => $node['value'],
			'private' => self::is_restricted( $node ),
		);
		return $handle;
	}

	/** "@I12@" => "I12"; '' for anything that is not a pointer. */
	private static function pointer( string $value ): string {
		return preg_match( '/^\s*@([^@#][^@]*)@\s*$/', $value, $m ) ? $m[1] : '';
	}

	/**
	 * @param array<string,mixed> $node
	 */
	private static function is_restricted( array $node ): bool {
		foreach ( $node['children'] as $child ) {
			if ( 'RESN' === $child['tag'] && in_array( strtolower( trim( $child['value'] ) ), array( 'privacy', 'confidential' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Given name, surname and suffix from "Given /Surname/ Suffix" and its GIVN/SURN/NSFX/SPFX parts.
	 *
	 * @param array<string,mixed> $node
	 * @return array{0:string,1:string,2:string}
	 */
	private static function name_parts( array $node ): array {
		$value = trim( $node['value'] );
		if ( preg_match( '#^([^/]*)/([^/]*)/?(.*)$#', $value, $m ) ) {
			$given   = trim( $m[1] );
			$surname = trim( $m[2] );
			$suffix  = trim( $m[3] );
		} else {
			$given   = $value;
			$surname = '';
			$suffix  = '';
		}
		$prefix = '';
		foreach ( $node['children'] as $child ) {
			$v = trim( $child['value'] );
			if ( '' === $v ) {
				continue;
			}
			switch ( $child['tag'] ) {
				case 'GIVN':
					$given = $v;
					break;
				case 'SURN':
					$surname = $v;
					break;
				case 'NSFX':
					$suffix = $v;
					break;
				case 'SPFX':
					$prefix = $v;
					break;
			}
		}
		if ( '' !== $prefix && ! str_starts_with( $surname, $prefix ) ) {
			$surname = $prefix . ' ' . $surname;
		}
		return array( preg_replace( '/\s+/', ' ', $given ), preg_replace( '/\s+/', ' ', $surname ), $suffix );
	}

	/**
	 * A GEDCOM date as display text, in the style Gramps Web uses:
	 * "21 JUN 1855" => "1855-06-21", "ABT 1855" => "about 1855", "BET 1850 AND 1860" => "between 1850 and 1860".
	 * Dates that cannot be read are returned unchanged.
	 */
	public static function date_text( string $raw ): string {
		$raw = trim( preg_replace( '/\s+/', ' ', $raw ) );
		if ( '' === $raw ) {
			return '';
		}
		$text     = strtoupper( $raw );
		$calendar = '';
		if ( preg_match( '/@#D([A-Z ]+?)@/', $text, $m ) ) {
			$calendar = self::CALENDARS[ trim( $m[1] ) ] ?? '';
			$text     = trim( preg_replace( '/@#D[A-Z ]+?@\s*/', '', $text ) );
		}
		// Interpreted dates and date phrases: keep the date, or the phrase when there is no date.
		if ( preg_match( '/^INT (.+?)\s*\(.*\)$/', $text, $m ) ) {
			$text = $m[1];
		} elseif ( preg_match( '/^\((.*)\)$/', $raw, $m ) ) {
			return trim( $m[1] );
		}

		$quality = '';
		if ( preg_match( '/^(EST|CAL) (.+)$/', $text, $m ) ) {
			$quality = 'EST' === $m[1] ? 'estimated' : 'calculated';
			$text    = $m[2];
		}

		$out = null;
		if ( preg_match( '/^BET (.+) AND (.+)$/', $text, $m ) ) {
			$a = self::simple_date( $m[1] );
			$b = self::simple_date( $m[2] );
			if ( null !== $a && null !== $b ) {
				/* translators: 1: start date, 2: end date */
				$out = sprintf( __( 'between %1$s and %2$s', 'gramps-wp' ), $a, $b );
			}
		} elseif ( preg_match( '/^FROM (.+) TO (.+)$/', $text, $m ) ) {
			$a = self::simple_date( $m[1] );
			$b = self::simple_date( $m[2] );
			if ( null !== $a && null !== $b ) {
				/* translators: 1: start date, 2: end date */
				$out = sprintf( __( 'from %1$s to %2$s', 'gramps-wp' ), $a, $b );
			}
		} elseif ( preg_match( '/^(ABT|BEF|AFT|FROM|TO) (.+)$/', $text, $m ) ) {
			$d = self::simple_date( $m[2] );
			if ( null !== $d ) {
				$modifier = array(
					'ABT'  => 'about',
					'BEF'  => 'before',
					'AFT'  => 'after',
					'FROM' => 'from',
					'TO'   => 'to',
				)[ $m[1] ];
				$out      = DateFormat::with_modifier( $modifier, $d );
			}
		} else {
			$out = self::simple_date( $text );
		}
		if ( null === $out ) {
			return $raw;
		}
		$out = DateFormat::with_quality( $quality, $out );
		return '' !== $calendar ? $out . ' (' . $calendar . ')' : $out;
	}

	/**
	 * "21 JUN 1855" => "1855-06-21", "JUN 1855" => "1855-06", "1855" => "1855"; null if unreadable.
	 */
	private static function simple_date( string $text ): ?string {
		$text = trim( preg_replace( '/@#D[A-Z ]+?@\s*/', '', $text ) );
		if ( ! preg_match( '/^(?:(?:(\d{1,2}) )?([A-Z]{3}) )?(\d{1,4})(?:\/\d{1,2})?( B\.?C\.?)?$/', $text, $m ) ) {
			return null;
		}
		$year = str_pad( $m[3], 4, '0', STR_PAD_LEFT );
		$out  = $year;
		if ( '' !== $m[2] ) {
			if ( ! isset( self::MONTHS[ $m[2] ] ) ) {
				return null;
			}
			$out .= sprintf( '-%02d', self::MONTHS[ $m[2] ] );
			if ( '' !== $m[1] ) {
				$out .= sprintf( '-%02d', (int) $m[1] );
			}
		}
		return ! empty( $m[4] ) ? $out . ' BC' : $out;
	}
}
