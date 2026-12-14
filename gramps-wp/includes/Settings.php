<?php
/**
 * Plugin settings, stored in one option.
 *
 * @package GrampsWP
 */

namespace GrampsWP;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'gramps_wp_settings';

	public const MODE_API    = 'api';
	public const MODE_IMPORT = 'import';

	/** @var array<string,mixed> */
	private const DEFAULTS = array(
		'mode'             => self::MODE_API,
		'api_url'          => '',
		'api_username'     => '',
		'api_password'     => '', // Encrypted, see Crypto.
		'edit_username'    => '',
		'edit_password'    => '', // Encrypted, see Crypto.
		'base_slug'        => 'family-tree',
		'cache_ttl'        => 3600,
		'living_years'     => 100,
		'tree_generations' => 4,
		'home_person'      => '',
	);

	/**
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::DEFAULTS, is_array( $saved ) ? $saved : array() );
	}

	public static function get( string $key ): mixed {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * @param array<string,mixed> $values
	 */
	public static function update( array $values ): void {
		update_option( self::OPTION, array_merge( self::all(), $values ) );
	}

	public static function mode(): string {
		return self::get( 'mode' ) === self::MODE_IMPORT ? self::MODE_IMPORT : self::MODE_API;
	}

	public static function is_api_mode(): bool {
		return self::mode() === self::MODE_API;
	}

	public static function api_password(): string {
		return Crypto::decrypt( (string) self::get( 'api_password' ) );
	}

	public static function edit_password(): string {
		return Crypto::decrypt( (string) self::get( 'edit_password' ) );
	}

	/**
	 * Clean user input from the settings form.
	 *
	 * @param array<string,mixed> $input  Raw input.
	 * @param array<string,mixed> $current Current settings.
	 * @return array<string,mixed>
	 */
	private static function host_of( string $url ): string {
		$parts = wp_parse_url( $url );
		return strtolower( ( $parts['host'] ?? '' ) . ':' . ( $parts['port'] ?? '' ) );
	}

	public static function sanitize( array $input, array $current ): array {
		$out                  = $current;
		$out['mode']          = ( $input['mode'] ?? '' ) === self::MODE_IMPORT ? self::MODE_IMPORT : self::MODE_API;
		$out['api_url']       = untrailingslashit( esc_url_raw( trim( (string) ( $input['api_url'] ?? '' ) ) ) );
		$out['api_username']  = sanitize_text_field( (string) ( $input['api_username'] ?? '' ) );
		$out['edit_username'] = sanitize_text_field( (string) ( $input['edit_username'] ?? '' ) );
		// Stored passwords belong to one server: never send them to a new host.
		if ( self::host_of( (string) ( $current['api_url'] ?? '' ) ) !== self::host_of( $out['api_url'] ) ) {
			$out['api_password']  = '';
			$out['edit_password'] = '';
		}
		// An empty password field keeps the stored password.
		foreach ( array( 'api_password', 'edit_password' ) as $key ) {
			$password = (string) ( $input[ $key ] ?? '' );
			if ( '' === $password ) {
				continue;
			}
			// WordPress can run this callback twice on the first save; don't encrypt twice.
			$out[ $key ] = '' !== Crypto::decrypt( $password ) ? $password : Crypto::encrypt( $password );
		}
		if ( '' === $out['edit_username'] ) {
			$out['edit_password'] = '';
		}
		$slug                    = sanitize_title( (string) ( $input['base_slug'] ?? '' ) );
		$out['base_slug']        = '' !== $slug ? $slug : self::DEFAULTS['base_slug'];
		$out['cache_ttl']        = max( 0, min( WEEK_IN_SECONDS, (int) ( $input['cache_ttl'] ?? 3600 ) ) );
		$out['living_years']     = max( 1, min( 150, (int) ( $input['living_years'] ?? 100 ) ) );
		$out['tree_generations'] = max( 2, min( 6, (int) ( $input['tree_generations'] ?? 4 ) ) );
		$out['home_person']      = strtoupper( sanitize_text_field( (string) ( $input['home_person'] ?? '' ) ) );
		return $out;
	}
}
