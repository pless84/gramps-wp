<?php
/**
 * Caches a data source's answers in transients.
 *
 * Every key contains a "generation" number; changing the tree (an edit or an import)
 * bumps it, which makes all earlier entries unreachable at once. They then expire on their own.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Data;

use GrampsWP\Model\Family;
use GrampsWP\Model\Person;
use GrampsWP\Model\SearchResult;

defined( 'ABSPATH' ) || exit;

class CachedSource implements DataSource {

	public const GENERATION_OPTION = 'gramps_wp_cache_generation';

	/** @var array<string,mixed> Per-request memo, so one page doesn't read the same transient twice. */
	private array $memo = array();

	public function __construct(
		private DataSource $inner,
		private int $ttl,
	) {}

	public function inner(): DataSource {
		return $this->inner;
	}

	public static function flush(): void {
		update_option( self::GENERATION_OPTION, (int) get_option( self::GENERATION_OPTION, 0 ) + 1, true );
		\GrampsWP\Front\MediaProxy::purge();
	}

	public function get_person( string $gramps_id ): ?Person {
		return $this->remember( 'p:' . $gramps_id, fn() => $this->inner->get_person( $gramps_id ) );
	}

	public function get_people_by_handle( array $handles ): array {
		$out     = array();
		$missing = array();
		foreach ( array_unique( $handles ) as $handle ) {
			$hit = $this->read( 'h:' . $handle );
			if ( $hit instanceof Person ) {
				$out[ $handle ] = $hit;
			} else {
				$missing[] = $handle;
			}
		}
		if ( $missing ) {
			foreach ( $this->inner->get_people_by_handle( $missing ) as $handle => $person ) {
				$this->write( 'h:' . $handle, $person );
				$out[ $handle ] = $person;
			}
		}
		return $out;
	}

	public function get_family( string $gramps_id ): ?Family {
		return $this->remember( 'f:' . $gramps_id, fn() => $this->inner->get_family( $gramps_id ) );
	}

	public function search( string $query, int $page, int $per_page ): SearchResult {
		return $this->remember( 's:' . md5( wp_json_encode( array( $query, $page, $per_page ) ) ), fn() => $this->inner->search( $query, $page, $per_page ) );
	}

	public function people_with_surname( string $surname, int $page, int $per_page ): SearchResult {
		return $this->remember( 'n:' . md5( wp_json_encode( array( $surname, $page, $per_page ) ) ), fn() => $this->inner->people_with_surname( $surname, $page, $per_page ) );
	}

	public function surnames(): array {
		return $this->remember( 'surnames', fn() => $this->inner->surnames() );
	}

	/**
	 * @template T
	 * @param callable():T $load
	 * @return T
	 */
	private function remember( string $key, callable $load ): mixed {
		$hit = $this->read( $key );
		if ( null !== $hit ) {
			return 'null' === $hit ? null : $hit;
		}
		$value = $load();
		// Remember "not found" too, so a bad link doesn't hit the server every time.
		$this->write( $key, $value ?? 'null' );
		return $value;
	}

	private function read( string $key ): mixed {
		$full = $this->key( $key );
		if ( array_key_exists( $full, $this->memo ) ) {
			return $this->memo[ $full ];
		}
		if ( $this->ttl <= 0 ) {
			return null;
		}
		$value = get_transient( $full );
		if ( false === $value ) {
			return null;
		}
		$this->memo[ $full ] = $value;
		return $value;
	}

	private function write( string $key, mixed $value ): void {
		$full                = $this->key( $key );
		$this->memo[ $full ] = $value;
		if ( $this->ttl > 0 ) {
			set_transient( $full, $value, $this->ttl );
		}
	}

	private function key( string $key ): string {
		// Transient names are limited to 172 characters.
		return 'gwp_' . (int) get_option( self::GENERATION_OPTION, 0 ) . '_' . md5( $key );
	}
}
