<?php
/**
 * @package GrampsWP
 */

namespace GrampsWP\Tests\Unit;

use GrampsWP\Front\MediaProxy;
use GrampsWP\Model\Media;
use PHPUnit\Framework\TestCase;

final class MediaProxyTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['gwp_test_options'] = array();
	}

	public function test_portrait_uses_the_crop_when_gramps_web_accepts_it(): void {
		$this->assertSame( 'crop-51-19-59-33', MediaProxy::portrait_variant( new Media( 'h', rect: array( 51, 19, 59, 33 ) ) ) );
		$this->assertSame( 'thumb', MediaProxy::portrait_variant( new Media( 'h' ) ) );
		$this->assertSame( 'thumb', MediaProxy::portrait_variant( new Media( 'h', rect: array( 0, 0, 100, 100 ) ) ) );
		// An empty or out-of-range rectangle would give a broken image.
		$this->assertSame( 'thumb', MediaProxy::portrait_variant( new Media( 'h', rect: array( 10, 10, 10, 20 ) ) ) );
		$this->assertSame( 'thumb', MediaProxy::portrait_variant( new Media( 'h', rect: array( 10, 10, 120, 20 ) ) ) );
	}

	public function test_signature_covers_audience_period_and_cache_generation(): void {
		$base = MediaProxy::sign( 'h', 'thumb', '', 100 );
		$this->assertSame( $base, MediaProxy::sign( 'h', 'thumb', '', 100 ) );
		$this->assertNotSame( $base, MediaProxy::sign( 'h', 'large', '', 100 ) );
		$this->assertNotSame( $base, MediaProxy::sign( 'h', 'thumb', 'l', 100 ), 'A restricted link cannot be turned into a public one.' );
		$this->assertNotSame( $base, MediaProxy::sign( 'h', 'thumb', '', 101 ) );
		$GLOBALS['gwp_test_options']['gramps_wp_cache_generation'] = 1;
		$this->assertNotSame( $base, MediaProxy::sign( 'h', 'thumb', '', 100 ), 'Clearing the cache ends old links.' );
	}
}
