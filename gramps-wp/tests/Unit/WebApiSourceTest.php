<?php
/**
 * Maps real Gramps Web responses (recorded from the example tree) to the plugin's models.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Tests\Unit;

use GrampsWP\Api\Client;
use GrampsWP\Data\WebApiSource;
use PHPUnit\Framework\TestCase;

final class WebApiSourceTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['gwp_test_options']    = array();
		$GLOBALS['gwp_test_transients'] = array( 'gramps_wp_access_read' => 'token' );
		$GLOBALS['gwp_test_http']       = array();
		$GLOBALS['gwp_test_requests']   = array();
	}

	private static function fixture( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/' . $name );
	}

	private static function ok( string $body, int $total = 0 ): array {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => $body,
			'headers'  => $total ? array( 'x-total-count' => (string) $total ) : array(),
		);
	}

	private function source(): WebApiSource {
		return new WebApiSource( new Client( 'http://gramps.test/', 'guest', 'guest' ) );
	}

	public function test_person_from_example_tree(): void {
		$GLOBALS['gwp_test_http'][] = self::ok( self::fixture( 'api-person-I0044.json' ) );
		$p                          = $this->source()->get_person( 'I0044' );

		$this->assertStringContainsString( 'gramps_id=I0044', $GLOBALS['gwp_test_requests'][0]['url'] );
		$this->assertSame( 'Bearer token', $GLOBALS['gwp_test_requests'][0]['headers']['Authorization'] );

		$this->assertSame( 'GNUJQCL9MD64AM56OH', $p->handle );
		$this->assertSame( 'Lewis Anderson', $p->given );
		$this->assertSame( 'Sr', $p->suffix );
		$this->assertSame( 'M', $p->gender );
		$this->assertTrue( $p->complete );
		$this->assertSame( '1855-06-21', $p->birth->date );
		$this->assertSame( 'Great Falls, MT, USA', $p->birth->place );
		$this->assertSame( 1911, $p->death->year() );
		$this->assertSame( '1855–1911', $p->lifespan() );
		$this->assertCount( 3, $p->events );
		$this->assertNotEmpty( $p->notes );
		$this->assertContains( 'Garner, Louis', $p->alternate_names );

		$this->assertSame( 'F0018', $p->parent_family->gramps_id );
		$this->assertNotNull( $p->parent_family->father );
		$this->assertSame( 'F0017', $p->families[0]->gramps_id );
		$this->assertSame( '1875-04-01', $p->families[0]->marriage()->date );
		$this->assertSame( 'Martel', $p->families[0]->spouse_of( $p->handle )->surname );
		$this->assertGreaterThan( 0, count( $p->families[0]->children ) );
		$this->assertNotEmpty( $p->birth_year_hints );
	}

	public function test_family_from_example_tree(): void {
		$GLOBALS['gwp_test_http'][] = self::ok( self::fixture( 'api-family-F0017.json' ) );
		$f                          = $this->source()->get_family( 'F0017' );
		$this->assertSame( 'I0044', $f->father->gramps_id );
		$this->assertSame( 'Married', $f->relationship );
		$this->assertTrue( $f->complete );
		$this->assertSame( 'Paragould, Greene, AR, USA', $f->marriage()->place );
	}

	public function test_search_returns_summary_people_and_total(): void {
		$GLOBALS['gwp_test_http'][] = self::ok( self::fixture( 'api-search-garner.json' ), 71 );
		$result                     = $this->source()->search( 'Garner', 1, 3 );
		$url                        = $GLOBALS['gwp_test_requests'][0]['url'];
		$this->assertStringContainsString( 'type=person', $url );
		$this->assertStringContainsString( 'pagesize=3', $url );
		$this->assertSame( 71, $result->total );
		$this->assertSame( 24, $result->pages() );
		$this->assertCount( 3, $result->people );
		$this->assertFalse( $result->people[0]->complete );
	}

	public function test_surnames_count_every_surname_of_every_name(): void {
		$sn = static fn( string ...$names ) => array_map( static fn( $n ) => array( 'surname' => $n ), $names );
		$GLOBALS['gwp_test_http'][] = self::ok(
			(string) wp_json_encode(
				array(
					array(
						'primary_name'    => array( 'surname_list' => $sn( 'Christiansen', 'Sandholm' ) ),
						'alternate_names' => array( array( 'surname_list' => $sn( 'Sandholm', 'Pless' ) ) ),
					),
					array( 'primary_name' => array( 'surname_list' => $sn( 'Pless' ) ) ),
					array( 'primary_name' => array( 'surname_list' => $sn( '' ) ) ),
				)
			),
			3
		);

		$this->assertSame(
			array( 'Christiansen' => 1, 'Pless' => 2, 'Sandholm' => 1 ),
			$this->source()->surnames()
		);
	}

	public function test_surname_page_matches_each_single_surname(): void {
		$GLOBALS['gwp_test_http'][] = self::ok( '[]' );
		$this->source()->people_with_surname( 'Sandholm', 1, 50 );

		parse_str( (string) parse_url( $GLOBALS['gwp_test_requests'][0]['url'], PHP_URL_QUERY ), $query ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- test code, no WordPress loaded.
		$rule = json_decode( $query['rules'], true )['rules'][0];
		$this->assertSame( 'HasNameOf', $rule['name'] );
		$this->assertSame( '^Sandholm$', $rule['values'][7] );
		$this->assertSame( '', $rule['values'][1] );
		$this->assertTrue( $rule['regex'] );
	}

	public function test_missing_person_is_null(): void {
		$GLOBALS['gwp_test_http'][] = array(
			'response' => array( 'code' => 404 ),
			'body'     => '{"code":404}',
			'headers'  => array(),
		);
		$this->assertNull( $this->source()->get_person( 'I9999' ) );
	}

	public function test_expired_token_is_refreshed_and_request_retried(): void {
		$GLOBALS['gwp_test_options']['gramps_wp_refresh_read'] = \GrampsWP\Crypto::encrypt( 'refresh-1' );
		$GLOBALS['gwp_test_http']                               = array(
			array(
				'response' => array( 'code' => 401 ),
				'body'     => '{}',
				'headers'  => array(),
			),
			self::ok( '{"access_token":"token-2"}' ),
			self::ok( self::fixture( 'api-person-I0044.json' ) ),
		);
		$p = $this->source()->get_person( 'I0044' );

		$this->assertSame( 'I0044', $p->gramps_id );
		$requests = $GLOBALS['gwp_test_requests'];
		$this->assertCount( 3, $requests );
		$this->assertStringEndsWith( '/api/token/refresh/', $requests[1]['url'] );
		$this->assertSame( 'Bearer refresh-1', $requests[1]['headers']['Authorization'] );
		$this->assertSame( 'Bearer token-2', $requests[2]['headers']['Authorization'] );
		$this->assertSame( 'token-2', $GLOBALS['gwp_test_transients']['gramps_wp_access_read'] );
	}

	public function test_falls_back_to_password_login_when_refresh_fails(): void {
		$GLOBALS['gwp_test_transients'] = array();
		$GLOBALS['gwp_test_http']       = array(
			self::ok( '{"access_token":"a","refresh_token":"r"}' ),
			self::ok( self::fixture( 'api-person-I0044.json' ) ),
		);
		$this->source()->get_person( 'I0044' );
		$login = $GLOBALS['gwp_test_requests'][0];
		$this->assertStringEndsWith( '/api/token/', $login['url'] );
		$this->assertSame( array( 'username' => 'guest', 'password' => 'guest' ), json_decode( $login['body'], true ) );
		$this->assertSame( 'r', \GrampsWP\Crypto::decrypt( $GLOBALS['gwp_test_options']['gramps_wp_refresh_read'] ) );
	}

	public function test_server_error_becomes_exception(): void {
		$GLOBALS['gwp_test_http'][] = array(
			'response' => array( 'code' => 500 ),
			'body'     => '{"error":{"message":"boom"}}',
			'headers'  => array(),
		);
		$this->expectException( \GrampsWP\Api\ApiException::class );
		$this->expectExceptionMessage( 'boom' );
		$this->source()->get_person( 'I0044' );
	}

	public function test_editing_without_editor_account_is_refused(): void {
		$this->expectException( \GrampsWP\Api\ApiException::class );
		$this->source()->update_person( 'h', array( 'given' => 'X' ) );
	}

	public function test_date_conversion(): void {
		$d = WebApiSource::date_to_api( '1855-06-21' );
		$this->assertSame( array( 21, 6, 1855, false ), $d['dateval'] );
		$this->assertSame( 2398756, $d['sortval'], 'Same sort value Gramps stores for this date.' );
		$this->assertSame( array( 0, 0, 1900, false ), WebApiSource::date_to_api( '1900' )['dateval'] );
		$this->assertSame( array( 0, 0, 0, false ), WebApiSource::date_to_api( '' )['dateval'] );
	}

	public function test_bad_dates_are_rejected(): void {
		$this->expectException( \InvalidArgumentException::class );
		WebApiSource::date_to_api( '1855-02-30' );
	}

	private function editing_source(): WebApiSource {
		$GLOBALS['gwp_test_transients']['gramps_wp_access_edit'] = 'token';
		return new WebApiSource(
			new Client( 'http://gramps.test/', 'guest', 'guest' ),
			new Client( 'http://gramps.test/', 'owner', 'owner', 'edit' )
		);
	}

	public function test_private_birth_reference_marks_birth_private(): void {
		$object                                  = json_decode( self::fixture( 'api-person-I0044.json' ), true );
		$index                                   = $object[0]['birth_ref_index'];
		$object[0]['event_ref_list'][ $index ]['private'] = true;
		$GLOBALS['gwp_test_http'][]              = self::ok( (string) json_encode( $object ) );
		$p                                       = $this->source()->get_person( 'I0044' );
		$this->assertTrue( $p->birth->private );
		$this->assertFalse( $p->death->private );
		$this->assertStringContainsString( 'event_ref_list', $GLOBALS['gwp_test_requests'][0]['url'] );
	}

	public function test_privately_marked_event_object_is_private(): void {
		$object                                = json_decode( self::fixture( 'api-person-I0044.json' ), true );
		$object[0]['extended']['events']       = array_fill( 0, count( $object[0]['event_ref_list'] ), array( 'private' => false ) );
		$object[0]['extended']['events'][0]['private'] = true;
		$GLOBALS['gwp_test_http'][]            = self::ok( (string) json_encode( $object ) );
		$p                                     = $this->source()->get_person( 'I0044' );
		$this->assertTrue( $p->events[0]->private );
		$this->assertFalse( $p->events[1]->private );
	}

	public function test_bad_date_is_rejected_before_anything_is_written(): void {
		try {
			$this->editing_source()->create_person(
				array(
					'given'      => 'X',
					'birth_date' => '1850-13',
				)
			);
			$this->fail( 'Expected an exception.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertSame( array(), $GLOBALS['gwp_test_requests'], 'No request was sent.' );
		}
	}

	public function test_unknown_family_is_rejected_before_the_person_is_created(): void {
		$GLOBALS['gwp_test_http'][] = self::ok( '[]' );
		try {
			$this->editing_source()->create_person(
				array(
					'given'         => 'X',
					'parent_family' => 'F9999',
				)
			);
			$this->fail( 'Expected an exception.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertCount( 1, $GLOBALS['gwp_test_requests'] );
			$this->assertSame( 'GET', $GLOBALS['gwp_test_requests'][0]['method'] );
		}
	}

	public function test_surname_with_several_parts_is_not_edited(): void {
		$raw                        = array(
			'handle'       => 'h',
			'primary_name' => array(
				'surname_list' => array(
					array( 'surname' => 'Christiansen' ),
					array(
						'surname' => 'Sandholm',
						'primary' => true,
					),
				),
			),
		);
		$GLOBALS['gwp_test_http'][] = self::ok( (string) json_encode( $raw ) );
		$this->expectException( \InvalidArgumentException::class );
		$this->editing_source()->update_person( 'h', array( 'surname' => 'Christiansen Sandholm' ) );
	}

	private static function too_many(): array {
		return array(
			'response' => array( 'code' => 429 ),
			'body'     => '{"message":"Too Many Requests"}',
			'headers'  => array(),
		);
	}

	/** A reading client that records waits instead of sleeping. */
	private static function patient_client(): Client {
		$client = new class( 'http://gramps.test/', 'guest', 'guest' ) extends Client {
			/** @var float[] */
			public array $waits = array();
			protected function pause( float $seconds ): void {
				$this->waits[] = $seconds;
			}
		};
		return $client;
	}

	public function test_login_is_retried_after_too_many_requests(): void {
		$GLOBALS['gwp_test_transients'] = array();
		$GLOBALS['gwp_test_http']       = array(
			self::too_many(),
			self::ok( '{"access_token":"a","refresh_token":"r"}' ),
			self::ok( self::fixture( 'api-person-I0044.json' ) ),
		);
		$client = self::patient_client();
		$this->assertSame( 'I0044', ( new WebApiSource( $client ) )->get_person( 'I0044' )->gramps_id );
		$this->assertSame( array( 1.1 ), $client->waits );
	}

	public function test_refresh_token_is_kept_when_refresh_is_rate_limited(): void {
		$GLOBALS['gwp_test_transients']                     = array();
		$GLOBALS['gwp_test_options']['gramps_wp_refresh_read'] = \GrampsWP\Crypto::encrypt( 'refresh-1' );
		$GLOBALS['gwp_test_http']                           = array(
			self::too_many(),
			self::too_many(),
			self::too_many(),
			self::too_many(),
			self::ok( '{"access_token":"a"}' ),
			self::ok( self::fixture( 'api-person-I0044.json' ) ),
		);
		$client = self::patient_client();
		( new WebApiSource( $client ) )->get_person( 'I0044' );
		$this->assertCount( 3, $client->waits );
		$this->assertArrayHasKey( 'gramps_wp_refresh_read', $GLOBALS['gwp_test_options'], 'A rate-limited refresh does not throw the refresh token away.' );
		$this->assertStringEndsWith( '/api/token/', $GLOBALS['gwp_test_requests'][4]['url'] );
	}

	public function test_login_gives_up_after_three_retries(): void {
		$GLOBALS['gwp_test_transients'] = array();
		$GLOBALS['gwp_test_http']       = array( self::too_many(), self::too_many(), self::too_many(), self::too_many() );
		try {
			( new WebApiSource( self::patient_client() ) )->get_person( 'I0044' );
			$this->fail( 'Expected an exception.' );
		} catch ( \GrampsWP\Api\ApiException $e ) {
			$this->assertSame( 429, $e->status );
			$this->assertCount( 4, $GLOBALS['gwp_test_requests'] );
		}
	}

	public function test_refused_login_names_the_account(): void {
		$GLOBALS['gwp_test_transients'] = array();
		$GLOBALS['gwp_test_http']       = array(
			array(
				'response' => array( 'code' => 403 ),
				'body'     => '{"error":{"message":"Invalid username or password"}}',
				'headers'  => array(),
			),
		);
		try {
			$this->source()->get_person( 'I0044' );
			$this->fail( 'Expected an exception.' );
		} catch ( \GrampsWP\Api\ApiException $e ) {
			$this->assertStringContainsString( 'reading account', $e->admin_message() );
		}
	}

	public function test_person_media_with_portrait_crop(): void {
		$object                          = json_decode( self::fixture( 'api-person-I0044.json' ), true );
		$object[0]['extended']['media']  = array(
			array(
				'handle'    => '238CGQ939HG18SS5MG',
				'gramps_id' => 'O0010',
				'mime'      => 'image/jpeg',
				'desc'      => 'Expedition 1897',
				'private'   => false,
			),
			array(
				'handle'    => 'B1AUFQV7H8R9NR4SZM',
				'gramps_id' => 'O0008',
				'mime'      => 'image/jpeg',
				'desc'      => 'Portrait',
				'private'   => true,
			),
		);
		$GLOBALS['gwp_test_http'][]      = self::ok( (string) json_encode( $object ) );
		$p                               = $this->source()->get_person( 'I0044' );

		$this->assertStringContainsString( 'media_list', $GLOBALS['gwp_test_requests'][0]['url'] );
		$this->assertCount( 2, $p->media );
		// In media_list order, matched by handle (not by position in extended.media).
		$this->assertSame( 'O0008', $p->media[0]->gramps_id );
		$this->assertTrue( $p->media[0]->private, 'The media object is private.' );
		$this->assertFalse( $p->media[0]->is_cropped() );
		$this->assertSame( 'O0010', $p->media[1]->gramps_id );
		$this->assertSame( array( 51, 19, 59, 33 ), $p->media[1]->rect );
		$this->assertTrue( $p->media[1]->is_cropped() );
	}

	public function test_media_paths(): void {
		$this->assertSame( '/api/media/abc/thumbnail/300', WebApiSource::media_path( 'abc', 'thumb' ) );
		$this->assertSame( '/api/media/abc/thumbnail/1200', WebApiSource::media_path( 'abc', 'large' ) );
		$this->assertSame( '/api/media/abc/file', WebApiSource::media_path( 'abc', 'file' ) );
		$this->assertSame( '/api/media/abc/cropped/51/19/59/33/thumbnail/300', WebApiSource::media_path( 'abc', 'crop-51-19-59-33' ) );
		$this->assertNull( WebApiSource::media_path( 'abc', 'crop-60-19-59-33' ), 'Left must be left of right.' );
		$this->assertNull( WebApiSource::media_path( 'abc', 'crop-0-0-100-101' ) );
		$this->assertNull( WebApiSource::media_path( 'abc', 'original' ) );
	}

	public function test_media_file_is_fetched_as_bytes(): void {
		$GLOBALS['gwp_test_http'][] = array(
			'response' => array( 'code' => 200 ),
			'body'     => "\xFF\xD8 jpeg bytes",
			'headers'  => array( 'content-type' => 'image/JPEG; charset=binary' ),
		);
		[ $bytes, $type ] = $this->source()->media_file( 'abc', 'thumb' );
		$this->assertSame( "\xFF\xD8 jpeg bytes", $bytes );
		$this->assertSame( 'image/jpeg', $type );
		$request = $GLOBALS['gwp_test_requests'][0];
		$this->assertStringEndsWith( '/api/media/abc/thumbnail/300', $request['url'] );
		$this->assertSame( '*/*', $request['headers']['Accept'] );
		$this->assertSame( 'Bearer token', $request['headers']['Authorization'] );
	}

	public function test_missing_media_file_is_an_error(): void {
		$GLOBALS['gwp_test_http'][] = array(
			'response' => array( 'code' => 404 ),
			'body'     => '{"error":{"message":"Media file not found"}}',
			'headers'  => array(),
		);
		try {
			$this->source()->media_file( 'abc', 'file' );
			$this->fail( 'Expected an exception.' );
		} catch ( \GrampsWP\Api\ApiException $e ) {
			$this->assertSame( 404, $e->status );
		}
	}
}
