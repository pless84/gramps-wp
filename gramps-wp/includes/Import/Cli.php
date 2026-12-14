<?php
/**
 * WP-CLI command: wp gramps import <file> [--format=gramps|gedcom]
 *
 * @package GrampsWP
 */

namespace GrampsWP\Import;

defined( 'ABSPATH' ) || exit;

final class Cli {

	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'gramps import', array( self::class, 'import' ) );
		}
	}

	/**
	 * Import a Gramps XML or GEDCOM file, replacing the imported tree.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to a .gramps (Gramps XML) or .ged (GEDCOM) file.
	 *
	 * [--format=<format>]
	 * : File format. Defaults to the one the file extension suggests.
	 * ---
	 * options:
	 *   - gramps
	 *   - gedcom
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp gramps import family.gramps
	 *     wp gramps import export.txt --format=gedcom
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc_args
	 */
	public static function import( array $args, array $assoc_args ): void {
		$file   = $args[0];
		$format = $assoc_args['format'] ?? Importer::detect_format( $file );
		if ( null === $format ) {
			\WP_CLI::error( __( 'Could not tell the file format from the file name; add --format=gramps or --format=gedcom.', 'gramps-wp' ) );
		}
		if ( ! is_readable( $file ) ) {
			/* translators: %s: file path */
			\WP_CLI::error( sprintf( __( 'Cannot read %s.', 'gramps-wp' ), $file ) );
		}
		$start = microtime( true );
		try {
			$counts = Importer::run( $file, $format );
		} catch ( \RuntimeException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
		\WP_CLI::success(
			sprintf(
				/* translators: 1: number of people, 2: number of families, 3: number of events, 4: seconds */
				__( 'Imported %1$d people, %2$d families and %3$d events in %4$.1f s.', 'gramps-wp' ),
				$counts['people'],
				$counts['families'],
				$counts['events'],
				microtime( true ) - $start
			)
		);
	}
}
