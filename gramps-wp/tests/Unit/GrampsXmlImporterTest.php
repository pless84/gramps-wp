<?php
/**
 * @package GrampsWP
 */

namespace GrampsWP\Tests\Unit;

use GrampsWP\Import\GrampsXmlImporter;
use GrampsWP\Import\Importer;
use GrampsWP\Import\ParsedTree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GrampsXmlImporterTest extends TestCase {

	private const LEWIS = '_GNUJQCL9MD64AM56OH';

	private static ParsedTree $tree;

	public static function setUpBeforeClass(): void {
		self::$tree = ( new GrampsXmlImporter() )->parse( dirname( __DIR__ ) . '/fixtures/example.gramps' );
	}

	public function test_counts(): void {
		$this->assertCount( 2157, self::$tree->people );
		$this->assertCount( 762, self::$tree->families );
	}

	public function test_person(): void {
		$p = self::$tree->people[ self::LEWIS ];
		$this->assertSame( 'I0044', $p['gramps_id'] );
		$this->assertSame( 'Lewis Anderson', $p['given'] );
		$this->assertSame( 'Garner', $p['surname'] );
		$this->assertSame( 'Sr', $p['suffix'] );
		$this->assertSame( 'M', $p['gender'] );
		$this->assertFalse( $p['private'] );
		$this->assertSame( array( 'Louis Garner', 'Louie Garner' ), $p['alternate_names'] );
	}

	public function test_birth_and_death_with_place_hierarchy(): void {
		$p     = self::$tree->people[ self::LEWIS ];
		$birth = self::$tree->resolve_event( $p['birth'] );
		$death = self::$tree->resolve_event( $p['death'] );
		$this->assertSame( 'Birth', $birth['type'] );
		$this->assertSame( '1855-06-21', $birth['date'] );
		$this->assertSame( 'Great Falls, MT, USA', $birth['place'] );
		$this->assertSame( 'Death', $death['type'] );
		$this->assertSame( '1911-06-28', $death['date'] );
		$this->assertSame( 'Twin Falls, Twin Falls, ID, USA', $death['place'] );
	}

	public function test_families(): void {
		$p = self::$tree->people[ self::LEWIS ];
		$this->assertSame( 'F0018', self::$tree->families[ $p['parent_family'] ]['gramps_id'] );
		$this->assertCount( 1, $p['families'] );

		$f = self::$tree->families[ $p['families'][0] ];
		$this->assertSame( 'F0017', $f['gramps_id'] );
		$this->assertSame( self::LEWIS, $f['father'] );
		$this->assertSame( 'Married', $f['relationship'] );
		$this->assertCount( 8, $f['children'] );
		$this->assertSame( '_DPUJQCUYKKDPT78JJV', $f['children'][0] );

		$marriage = self::$tree->resolve_events( $f['event_refs'] )[0];
		$this->assertSame( 'Marriage', $marriage['type'] );
		$this->assertSame( '1875-04-01', $marriage['date'] );
		$this->assertSame( 'Paragould, Greene, AR, USA', $marriage['place'] );
	}

	public function test_notes_are_resolved(): void {
		$notes = self::$tree->resolve_notes( self::$tree->people[ self::LEWIS ]['notes'] );
		$this->assertNotEmpty( $notes );
		$this->assertStringStartsWith( 'We have committed to synergistically', $notes[0] );
	}

	public function test_rows_for_the_database(): void {
		foreach ( Importer::people_rows( self::$tree ) as $row ) {
			if ( self::LEWIS === $row['handle'] ) {
				break;
			}
		}
		$this->assertSame( 'I0044', $row['gramps_id'] );
		$this->assertSame( 1855, $row['birth_year'] );
		$this->assertSame( 1911, $row['death_year'] );
		$this->assertSame( 'garner, lewis anderson', $row['sort_name'] );
		$this->assertSame( '1855-06-21', $row['data']['birth']['date'] );
		$this->assertCount( 3, $row['data']['events'] );
	}

	/**
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function dates(): array {
		return array(
			'plain'      => array( '<dateval val="1855-06-21"/>', '1855-06-21' ),
			'about'      => array( '<dateval val="1855" type="about"/>', 'about 1855' ),
			'before'     => array( '<dateval val="1855" type="before"/>', 'before 1855' ),
			'after'      => array( '<dateval val="1855-06" type="after"/>', 'after 1855-06' ),
			'range'      => array( '<daterange start="1850" stop="1860"/>', 'between 1850 and 1860' ),
			'span'       => array( '<datespan start="1850" stop="1860"/>', 'from 1850 to 1860' ),
			'estimated'  => array( '<dateval val="1855" quality="estimated"/>', 'estimated 1855' ),
			'calculated' => array( '<dateval val="1855" quality="calculated"/>', 'calculated 1855' ),
			'est. about' => array( '<dateval val="1855" type="about" quality="estimated"/>', 'estimated about 1855' ),
			'julian'     => array( '<dateval val="1827-04-24" cformat="Julian"/>', '1827-04-24 (Julian)' ),
			'text'       => array( '<datestr val="Easter 1855"/>', 'Easter 1855' ),
		);
	}

	#[DataProvider( 'dates' )]
	public function test_date_text( string $xml, string $expected ): void {
		$doc = new \DOMDocument();
		$doc->loadXML( $xml );
		$this->assertSame( $expected, GrampsXmlImporter::date_text( $doc->documentElement ) );
	}

	public function test_gzip_file_and_privacy(): void {
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>
<database xmlns="http://gramps-project.org/xml/1.7.1/">
  <events>
    <event handle="_e1" id="E1"><type>Birth</type><dateval val="1900" type="about"/></event>
  </events>
  <people>
    <person handle="_p1" id="I1" priv="1">
      <gender>F</gender>
      <name type="Birth Name"><first>Ada</first><surname prim="0">Other</surname><surname>Main</surname></name>
      <eventref hlink="_e1" role="Primary" priv="1"/>
      <noteref hlink="_n1"/><noteref hlink="_n2"/>
    </person>
  </people>
  <notes>
    <note handle="_n1" id="N1" type="Person Note"><text>Public note</text></note>
    <note handle="_n2" id="N2" priv="1" type="Person Note"><text>Secret</text></note>
  </notes>
</database>';
		$file = tempnam( sys_get_temp_dir(), 'gwp' );
		file_put_contents( $file, gzencode( $xml ) );
		try {
			$tree = ( new GrampsXmlImporter() )->parse( $file );
		} finally {
			unlink( $file );
		}
		$p = $tree->people['_p1'];
		$this->assertTrue( $p['private'] );
		$this->assertSame( 'Main', $p['surname'] );
		$this->assertSame( 'about 1900', $tree->resolve_event( $p['birth'] )['date'] );
		$this->assertTrue( $tree->resolve_events( $p['event_refs'] )[0]['private'] );
		$this->assertSame( array( 'Public note' ), $tree->resolve_notes( $p['notes'] ) );
	}

	public function test_rejects_other_xml(): void {
		$file = tempnam( sys_get_temp_dir(), 'gwp' );
		file_put_contents( $file, '<?xml version="1.0"?><html><body/></html>' );
		try {
			$this->expectException( \RuntimeException::class );
			( new GrampsXmlImporter() )->parse( $file );
		} finally {
			unlink( $file );
		}
	}

	public function test_rejects_broken_xml(): void {
		$file = tempnam( sys_get_temp_dir(), 'gwp' );
		file_put_contents( $file, '<?xml version="1.0"?><database xmlns="http://gramps-project.org/xml/1.7.1/"><people><person handle="x"' );
		try {
			$this->expectException( \RuntimeException::class );
			( new GrampsXmlImporter() )->parse( $file );
		} finally {
			unlink( $file );
		}
	}
}
