<?php
/**
 * @package GrampsWP
 */

namespace GrampsWP\Tests\Unit;

use GrampsWP\Import\GedcomImporter;
use GrampsWP\Import\ParsedTree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GedcomImporterTest extends TestCase {

	private static ParsedTree $tree;

	public static function setUpBeforeClass(): void {
		self::$tree = ( new GedcomImporter() )->parse( dirname( __DIR__ ) . '/fixtures/sample.ged' );
	}

	public function test_counts(): void {
		$this->assertCount( 6, self::$tree->people );
		$this->assertCount( 2, self::$tree->families );
	}

	public function test_person_name_sex_and_vitals(): void {
		$john = self::$tree->people['I1'];
		$this->assertSame( 'I1', $john['gramps_id'] );
		$this->assertSame( 'John', $john['given'] );
		$this->assertSame( 'Smith', $john['surname'] );
		$this->assertSame( 'Sr', $john['suffix'] );
		$this->assertSame( 'M', $john['gender'] );
		$this->assertFalse( $john['private'] );

		$birth = self::$tree->resolve_event( $john['birth'] );
		$this->assertSame( 'Birth', $birth['type'] );
		$this->assertSame( '1850-03-12', $birth['date'] );
		$this->assertSame( 'Springfield, Sangamon, IL, USA', $birth['place'] );
		$this->assertSame( 'about 1920', self::$tree->resolve_event( $john['death'] )['date'] );
	}

	public function test_family_links(): void {
		$f1 = self::$tree->families['F1'];
		$this->assertSame( 'F1', $f1['gramps_id'] );
		$this->assertSame( 'I1', $f1['father'] );
		$this->assertSame( 'I2', $f1['mother'] );
		$this->assertSame( array( 'I3', 'I4' ), $f1['children'] );
		$this->assertSame( 'Married', $f1['relationship'] );

		$marriage = self::$tree->resolve_events( $f1['event_refs'] )[0];
		$this->assertSame( 'Marriage', $marriage['type'] );
		$this->assertSame( '1875-06-01', $marriage['date'] );
		$this->assertSame( 'Family', $marriage['role'] );

		$william = self::$tree->people['I3'];
		$this->assertSame( 'F1', $william['parent_family'] );
		$this->assertSame( array( 'F2' ), $william['families'] );
		$this->assertSame( array( 'F1' ), self::$tree->people['I1']['families'] );
	}

	public function test_restricted_person_is_private(): void {
		$this->assertTrue( self::$tree->people['I5']['private'] );
	}

	public function test_inline_note_with_conc_and_cont(): void {
		$notes = self::$tree->resolve_notes( self::$tree->people['I3']['notes'] );
		$this->assertSame( array( "William farmed the family land for forty years.\nHe also kept bees." ), $notes );
	}

	public function test_note_record(): void {
		$notes = self::$tree->resolve_notes( self::$tree->people['I2']['notes'] );
		$this->assertSame( array( "Mary kept the family Bible.\nIt is now lost." ), $notes );
	}

	public function test_occupation_description_and_custom_event(): void {
		$events = self::$tree->resolve_events( self::$tree->people['I3']['event_refs'] );
		$this->assertSame( array( 'Birth', 'Occupation' ), array_column( $events, 'type' ) );
		$this->assertSame( 'Farmer', $events[1]['description'] );

		$robert = self::$tree->resolve_events( self::$tree->people['I6']['event_refs'] );
		$this->assertSame( 'Military Service', $robert[1]['type'] );
		$this->assertSame( 'from 1925 to 1929', $robert[1]['date'] );
	}

	public function test_christening_stands_in_for_birth_and_alternate_names(): void {
		$robert = self::$tree->people['I6'];
		$birth  = self::$tree->resolve_event( $robert['birth'] );
		$this->assertSame( 'Christening', $birth['type'] );
		$this->assertSame( '1905-01-05', $birth['date'] );
		$this->assertSame( array( 'Bob Smith' ), $robert['alternate_names'] );
		$this->assertSame( 'Jr', $robert['suffix'] );
	}

	public function test_qualified_dates_in_file(): void {
		$this->assertSame( 'between 1850 and 1855', self::$tree->resolve_event( self::$tree->people['I2']['birth'] )['date'] );
		$this->assertSame( '1878-06', self::$tree->resolve_event( self::$tree->people['I3']['birth'] )['date'] );
		$this->assertSame( 'estimated 1880', self::$tree->resolve_event( self::$tree->people['I4']['birth'] )['date'] );
		$this->assertSame( 'before 1950', self::$tree->resolve_event( self::$tree->people['I4']['death'] )['date'] );
	}

	/**
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function dates(): array {
		return array(
			'full'          => array( '21 JUN 1855', '1855-06-21' ),
			'month'         => array( 'JUN 1855', '1855-06' ),
			'year'          => array( '1855', '1855' ),
			'about'         => array( 'ABT 1855', 'about 1855' ),
			'before'        => array( 'BEF 3 MAR 1900', 'before 1900-03-03' ),
			'after'         => array( 'aft 1900', 'after 1900' ),
			'between'       => array( 'BET 1850 AND 1860', 'between 1850 and 1860' ),
			'span'          => array( 'FROM 1850 TO 1860', 'from 1850 to 1860' ),
			'from only'     => array( 'FROM 1850', 'from 1850' ),
			'estimated'     => array( 'EST 1855', 'estimated 1855' ),
			'calculated'    => array( 'CAL 1855', 'calculated 1855' ),
			'julian'        => array( '@#DJULIAN@ 1 JAN 1700', '1700-01-01 (Julian)' ),
			'interpreted'   => array( 'INT 1855 (about the time of the flood)', '1855' ),
			'phrase'        => array( '(the year of the flood)', 'the year of the flood' ),
			'dual year'     => array( '11 FEB 1731/32', '1731-02-11' ),
			'unreadable'    => array( 'sometime in spring', 'sometime in spring' ),
			'empty'         => array( '', '' ),
		);
	}

	#[DataProvider( 'dates' )]
	public function test_date_text( string $gedcom, string $expected ): void {
		$this->assertSame( $expected, GedcomImporter::date_text( $gedcom ) );
	}

	public function test_rejects_non_gedcom(): void {
		$file = tempnam( sys_get_temp_dir(), 'gwp' );
		file_put_contents( $file, "<html>not a tree</html>\n" );
		try {
			$this->expectException( \RuntimeException::class );
			( new GedcomImporter() )->parse( $file );
		} finally {
			unlink( $file );
		}
	}

	public function test_character_split_across_conc_lines(): void {
		$file = tempnam( sys_get_temp_dir(), 'gwp' );
		// "Søren" with the two bytes of "ø" split over a CONC line.
		file_put_contents( $file, "0 HEAD\n1 CHAR UTF-8\n0 @I1@ INDI\n1 NAME S\xC3\n2 CONC \xB8ren /Hansen/\n0 TRLR\n" );
		try {
			$tree = ( new GedcomImporter() )->parse( $file );
			$this->assertSame( 'Søren', array_values( $tree->people )[0]['given'] );
		} finally {
			unlink( $file );
		}
	}
}
