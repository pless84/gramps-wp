<?php
/**
 * @package GrampsWP
 */

namespace GrampsWP\Tests\Unit;

use GrampsWP\Crypto;
use PHPUnit\Framework\TestCase;

final class CryptoTest extends TestCase {

	public function test_round_trip(): void {
		$stored = Crypto::encrypt( 'hunter2' );
		$this->assertStringNotContainsString( 'hunter2', $stored );
		$this->assertSame( 'hunter2', Crypto::decrypt( $stored ) );
	}

	public function test_garbage_decrypts_to_empty(): void {
		$this->assertSame( '', Crypto::decrypt( 'hunter2' ) );
		$this->assertSame( '', Crypto::decrypt( 'gwp1:AAAA' ) );
		$this->assertSame( '', Crypto::encrypt( '' ) );
	}
}
