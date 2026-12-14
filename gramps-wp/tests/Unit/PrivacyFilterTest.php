<?php
/**
 * @package GrampsWP
 */

namespace GrampsWP\Tests\Unit;

use GrampsWP\Model\Event;
use GrampsWP\Model\Family;
use GrampsWP\Model\Person;
use GrampsWP\Privacy\PrivacyFilter;
use PHPUnit\Framework\TestCase;

final class PrivacyFilterTest extends TestCase {

	private function visitor(): PrivacyFilter {
		return new PrivacyFilter( false, false, 100, 2026 );
	}

	private function person( ?string $birth = null, ?string $death = null ): Person {
		return new Person(
			'h1',
			'I1',
			'Ada',
			'Smith',
			'',
			'F',
			$birth ? new Event( 'Birth', $birth, 'Leeds' ) : null,
			$death ? new Event( 'Death', $death ) : null,
		);
	}

	public function test_dead_person_is_not_living(): void {
		$this->assertFalse( $this->visitor()->is_living( $this->person( '1990-01-01', '2000-01-01' ) ) );
	}

	public function test_burial_without_death_counts_as_dead(): void {
		$p           = $this->person( '1990-01-01' );
		$p->events[] = new Event( 'Burial', '2001' );
		$this->assertFalse( $this->visitor()->is_living( $p ) );
	}

	public function test_born_within_threshold_is_living(): void {
		$this->assertTrue( $this->visitor()->is_living( $this->person( '1930-05-01' ) ) );
	}

	public function test_born_before_threshold_is_not_living(): void {
		$this->assertFalse( $this->visitor()->is_living( $this->person( '1925-05-01' ) ) );
	}

	public function test_qualified_date_uses_its_year(): void {
		$this->assertFalse( $this->visitor()->is_living( $this->person( 'about 1850' ) ) );
	}

	public function test_no_dates_at_all_counts_as_living(): void {
		$this->assertTrue( $this->visitor()->is_living( $this->person() ) );
	}

	public function test_baptism_stands_in_for_birth(): void {
		$p           = $this->person();
		$p->events[] = new Event( 'Baptism', '1801-02-03' );
		$this->assertFalse( $this->visitor()->is_living( $p ) );
	}

	public function test_relative_hints_use_most_recent_estimate(): void {
		$p                   = $this->person();
		$p->birth_year_hints = array( 1850, 1940 );
		$this->assertTrue( $this->visitor()->is_living( $p ) );
		$p->birth_year_hints = array( 1850, 1880 );
		$this->assertFalse( $this->visitor()->is_living( $p ) );
	}

	public function test_living_person_is_masked_for_visitors(): void {
		$p        = $this->person( '1990-01-01' );
		$p->notes = array( 'secret' );
		$out      = $this->visitor()->person( $p );
		$this->assertTrue( $out->masked );
		$this->assertSame( 'Living', $out->given );
		$this->assertSame( 'Smith', $out->surname );
		$this->assertNull( $out->birth );
		$this->assertSame( array(), $out->notes );
		// The original is untouched (it may sit in the cache).
		$this->assertSame( 'Ada', $p->given );
	}

	public function test_users_with_capability_see_living_people(): void {
		$out = ( new PrivacyFilter( true, false, 100, 2026 ) )->person( $this->person( '1990-01-01' ) );
		$this->assertFalse( $out->masked );
		$this->assertSame( 'Ada', $out->given );
	}

	public function test_private_person_is_hidden(): void {
		$p          = $this->person( '1800' , '1870' );
		$p->private = true;
		$this->assertNull( $this->visitor()->person( $p ) );
		$this->assertNotNull( ( new PrivacyFilter( true, true, 100, 2026 ) )->person( $p ) );
	}

	public function test_private_events_are_removed(): void {
		$p           = $this->person( '1800', '1870' );
		$p->events[] = new Event( 'Occupation', '1830', '', 'Spy', 'Primary', true );
		$p->events[] = new Event( 'Residence', '1840' );
		$out         = $this->visitor()->person( $p );
		$this->assertCount( 1, $out->events );
		$this->assertSame( 'Residence', $out->events[0]->type );
	}

	public function test_relatives_inside_families_are_filtered(): void {
		$p                  = $this->person( '1850', '1920' );
		$family             = new Family( 'f1', 'F1', $p, null );
		$living_child       = new Person( 'c1', 'I2', 'Bob', 'Smith', '', 'M', new Event( 'Birth', '1990' ) );
		$private_child      = new Person( 'c2', 'I3', 'Cy', 'Smith', '', 'M', new Event( 'Birth', '1880' ), new Event( 'Death', '1950' ), true );
		$family->children   = array( $living_child, $private_child );
		$family->events     = array( new Event( 'Marriage', '1875' ) );
		$p->families        = array( $family );
		$out                = $this->visitor()->person( $p );
		$this->assertCount( 1, $out->families[0]->children );
		$this->assertTrue( $out->families[0]->children[0]->masked );
		$this->assertSame( array(), $out->families[0]->children[0]->events );
		$this->assertCount( 1, $out->families[0]->events, 'Marriage of two dead people stays visible.' );
	}

	public function test_family_events_hidden_when_a_partner_may_be_living(): void {
		$family         = new Family( 'f1', 'F1', $this->person( '1990' ), $this->person( '1850', '1900' ) );
		$family->events = array( new Event( 'Marriage', '2015' ) );
		$this->assertSame( array(), $this->visitor()->family( $family )->events );
	}

	public function test_will_does_not_prove_death(): void {
		$p           = $this->person( '1970-01-01' );
		$p->events[] = new Event( 'Will', '2010' );
		$this->assertTrue( $this->visitor()->is_living( $p ) );
	}

	public function test_private_birth_and_death_are_hidden_from_visitors(): void {
		$p                 = $this->person( '1850-01-01', '1920-01-01' );
		$p->birth->private = true;
		$p->death->private = true;
		$shown             = $this->visitor()->person( $p );
		$this->assertNull( $shown->birth );
		$this->assertNull( $shown->death );
		$this->assertFalse( $shown->masked, 'A private death still proves the person is dead.' );
		$this->assertNotNull( $p->birth, 'The original is not changed.' );

		$editor = new PrivacyFilter( true, true, 100, 2026 );
		$this->assertNotNull( $editor->person( $p )->birth );
	}

	public function test_private_birth_of_a_relative_is_hidden(): void {
		$child                 = $this->person( '1880-01-01', '1950-01-01' );
		$child->birth->private = true;
		$family                = new Family( 'f1', 'F1', null, null );
		$family->children[]    = $child;
		$this->assertNull( $this->visitor()->family( $family )->children[0]->birth );
	}

	public function test_private_media_is_hidden_and_living_people_have_none(): void {
		$dead        = $this->person( '1850-01-01', '1920-01-01' );
		$dead->media = array( new \GrampsWP\Model\Media( 'm1' ), new \GrampsWP\Model\Media( 'm2', private: true ) );
		$shown       = $this->visitor()->person( $dead );
		$this->assertSame( array( 'm1' ), array_map( static fn( $m ) => $m->handle, $shown->media ) );

		$living        = $this->person( '1990-01-01' );
		$living->media = array( new \GrampsWP\Model\Media( 'm3' ) );
		$this->assertSame( array(), $this->visitor()->person( $living )->media );
		$this->assertCount( 1, ( new PrivacyFilter( true, false, 100, 2026 ) )->person( $living )->media );
	}

	public function test_media_records_who_may_see_it(): void {
		$dead        = $this->person( '1850-01-01', '1920-01-01' );
		$dead->media = array( new \GrampsWP\Model\Media( 'm1' ), new \GrampsWP\Model\Media( 'm2', private: true ) );
		$editor      = new PrivacyFilter( true, true, 100, 2026 );
		$this->assertSame( array( '', 'p' ), array_map( static fn( $m ) => $m->audience, $editor->person( $dead )->media ) );
		$this->assertSame( '', $dead->media[0]->audience, 'The original media objects are not changed.' );

		$living        = $this->person( '1990-01-01' );
		$living->media = array( new \GrampsWP\Model\Media( 'm3' ), new \GrampsWP\Model\Media( 'm4', private: true ) );
		$this->assertSame( array( 'l', 'lp' ), array_map( static fn( $m ) => $m->audience, $editor->person( $living )->media ) );
	}
}
