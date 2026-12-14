<?php
/**
 * Passes media files from Gramps Web to visitors.
 *
 * Gramps Web only serves files to logged-in accounts, so WordPress fetches them with the
 * reading account and sends them on; the Gramps token never reaches the browser. URLs are
 * signed, so only files the plugin put on a page can be fetched, and copies are kept in a
 * cache folder that the web server is told not to serve directly (file names are secret too).
 *
 * @package GrampsWP
 */

namespace GrampsWP\Front;

use GrampsWP\Api\ApiException;
use GrampsWP\Data\CachedSource;
use GrampsWP\Data\WebApiSource;
use GrampsWP\Model\Media;
use GrampsWP\Plugin;
use GrampsWP\Settings;

defined( 'ABSPATH' ) || exit;

final class MediaProxy {

	private const CACHE_DIR = 'gramps-wp-media';

	/** How long browsers may keep a file. */
	private const BROWSER_TTL = DAY_IN_SECONDS;

	/** File name extensions for downloads, by type. */
	private const EXTENSIONS = array(
		'image/jpeg'      => '.jpg',
		'image/png'       => '.png',
		'image/gif'       => '.gif',
		'image/webp'      => '.webp',
		'image/avif'      => '.avif',
		'application/pdf' => '.pdf',
	);

	/**
	 * URL of one rendition (see WebApiSource::media_path for the variants).
	 *
	 * The signature covers the handle, the variant, who may see the item (Media::$audience)
	 * and a period that ends when the cache is cleared or after one to two weeks, so a copied
	 * link stops working once the tree or its privacy may have changed.
	 */
	public static function url( Media $media, string $variant ): string {
		$args = array( 's' => self::sign( $media->handle, $variant, $media->audience, self::period() ) );
		if ( '' !== $media->audience ) {
			$args['a'] = $media->audience;
		}
		return add_query_arg( $args, Router::url( 'media/' . rawurlencode( $media->handle ) . '/' . $variant ) );
	}

	/** The small picture for a person's page: the person's part of the image when one is set. */
	public static function portrait_variant( Media $media ): string {
		if ( $media->is_cropped() ) {
			$crop = 'crop-' . implode( '-', $media->rect );
			// A rectangle Gramps Web would refuse (empty or out of range) falls back to the whole image.
			if ( null !== WebApiSource::media_path( $media->handle, $crop ) ) {
				return $crop;
			}
		}
		return 'thumb';
	}

	public static function sign( string $handle, string $variant, string $audience, int $period ): string {
		$generation = (int) get_option( CachedSource::GENERATION_OPTION, 0 );
		$message    = implode( '|', array( $handle, $variant, $audience, $generation, $period ) );
		return substr( hash_hmac( 'sha256', $message, wp_salt( 'auth' ) ), 0, 24 );
	}

	/** The current signing period: one week. URLs from this and the previous one are accepted. */
	private static function period(): int {
		return intdiv( time(), WEEK_IN_SECONDS );
	}

	/**
	 * Send the file and end the request.
	 */
	public static function serve( string $handle, string $variant, string $audience, string $signature ): never {
		$period = self::period();
		if ( Settings::MODE_API !== Settings::get( 'mode' )
			|| ! preg_match( '/^[A-Za-z0-9]+$/', $handle )
			|| ! in_array( $audience, array( '', 'l', 'p', 'lp' ), true )
			|| null === WebApiSource::media_path( $handle, $variant )
			|| ! ( hash_equals( self::sign( $handle, $variant, $audience, $period ), $signature )
				|| hash_equals( self::sign( $handle, $variant, $audience, $period - 1 ), $signature ) )
		) {
			self::fail( 404 );
		}
		// The page showed this item only to viewers allowed to see living people or private records.
		if ( ( str_contains( $audience, 'l' ) && ! current_user_can( 'gramps_view_living' ) )
			|| ( str_contains( $audience, 'p' ) && ! current_user_can( 'gramps_edit' ) )
		) {
			self::fail( 404 );
		}

		$file = self::cached( $handle, $variant );
		if ( null === $file ) {
			try {
				$file = Plugin::instance()->web_source()->media_file( $handle, $variant );
			} catch ( ApiException $e ) {
				self::fail( in_array( $e->status, array( 403, 404 ), true ) ? 404 : 502 );
			}
			self::store( $handle, $variant, $file );
		}
		[ $bytes, $type ] = $file;

		$inline = in_array( $type, Media::INLINE_TYPES, true );
		// WordPress may already have sent no-cache headers (for logged-in users); start clean.
		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		header_remove( 'Last-Modified' );
		status_header( 200 );
		header( 'Content-Type: ' . ( $inline ? $type : 'application/octet-stream' ) );
		header(
			$inline
				? 'Content-Disposition: inline'
				: 'Content-Disposition: attachment; filename="gramps-' . $handle . ( self::EXTENSIONS[ $type ] ?? '' ) . '"'
		);
		// Never let a file run as a page on this site, whatever it contains.
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'X-Robots-Tag: noindex' );
		header(
			'' === $audience
				? 'Cache-Control: public, max-age=' . self::BROWSER_TTL
				: 'Cache-Control: private, no-store'
		);
		header( 'Content-Length: ' . strlen( $bytes ) );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file with a safe type and headers.
		exit;
	}

	/** Delete the cached files (after edits, or when the cache is cleared). */
	public static function purge(): void {
		foreach ( (array) glob( self::dir() . '/*.bin*' ) as $file ) {
			wp_delete_file( (string) $file );
		}
	}

	private static function fail( int $status ): never {
		status_header( $status );
		nocache_headers();
		exit;
	}

	/**
	 * A cache file holds the content type on its first line, then the bytes.
	 *
	 * @return array{0:string,1:string}|null
	 */
	private static function cached( string $handle, string $variant ): ?array {
		$ttl  = (int) Settings::get( 'cache_ttl' );
		$file = self::dir() . '/' . self::file_key( $handle, $variant ) . '.bin';
		if ( $ttl <= 0 || ! is_readable( $file ) || filemtime( $file ) + $ttl < time() ) {
			return null;
		}
		$data = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local cache file.
		$eol  = strpos( $data, "\n" );
		if ( false === $eol ) {
			return null;
		}
		return array( substr( $data, $eol + 1 ), substr( $data, 0, $eol ) );
	}

	/**
	 * Written to a temporary file and renamed, so a reader never sees a half-written file.
	 *
	 * @param array{0:string,1:string} $file
	 */
	private static function store( string $handle, string $variant, array $file ): void {
		if ( (int) Settings::get( 'cache_ttl' ) <= 0 || ! self::prepare_dir() ) {
			return;
		}
		$target = self::dir() . '/' . self::file_key( $handle, $variant ) . '.bin';
		$tmp    = $target . '.' . wp_generate_password( 12, false ) . '.tmp';
		// phpcs:disable WordPress.WP.AlternativeFunctions -- local cache file.
		if ( false === file_put_contents( $tmp, $file[1] . "\n" . $file[0] ) || ! rename( $tmp, $target ) ) {
			wp_delete_file( $tmp );
		}
		// phpcs:enable
	}

	/** A file name nobody can work out without the site's secret salt. */
	private static function file_key( string $handle, string $variant ): string {
		return hash_hmac( 'sha256', 'file|' . $handle . '|' . $variant, wp_salt( 'auth' ) );
	}

	private static function dir(): string {
		return wp_upload_dir( null, false )['basedir'] . '/' . self::CACHE_DIR;
	}

	/** Create the cache folder with files that keep the web server from listing or serving it. */
	private static function prepare_dir(): bool {
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- protection files.
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n" );
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		// phpcs:enable
		return true;
	}
}
