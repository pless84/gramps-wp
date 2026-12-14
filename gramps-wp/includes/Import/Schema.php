<?php
/**
 * The database tables that hold an imported tree.
 *
 * @package GrampsWP
 */

namespace GrampsWP\Import;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public const TABLES = array( 'people', 'families' );

	/** Full table name, e.g. wp_gramps_people (or wp_gramps_people_tmp while importing). */
	public static function table( string $name, bool $tmp = false ): string {
		global $wpdb;
		return $wpdb->prefix . 'gramps_' . $name . ( $tmp ? '_tmp' : '' );
	}

	/** Create or update the live tables. */
	public static function install(): void {
		self::create( false );
	}

	/** Create or update the "_tmp" tables an import writes into. */
	public static function install_tmp(): void {
		self::create( true );
	}

	/** Remove the tables, including any left over from a failed import. */
	public static function drop(): void {
		self::drop_tmp();
		self::drop_tables( array_map( static fn( $t ) => self::table( $t ), self::TABLES ) );
		self::drop_tables( array_map( static fn( $t ) => self::table( $t ) . '_old', self::TABLES ) );
	}

	public static function drop_tmp(): void {
		self::drop_tables( array_map( static fn( $t ) => self::table( $t, true ), self::TABLES ) );
	}

	/** Whether the live tables exist (they do after activation or the first import). */
	public static function exists(): bool {
		global $wpdb;
		$name = self::table( 'people' );
		return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
	}

	/**
	 * Replace the live tables with the "_tmp" ones in a single RENAME, so readers
	 * see either the old tree or the new one, never a mix.
	 */
	public static function swap(): void {
		global $wpdb;
		self::create( false ); // RENAME needs both sides to exist.
		self::drop_tables( array_map( static fn( $t ) => self::table( $t ) . '_old', self::TABLES ) );
		$renames = array();
		foreach ( self::TABLES as $t ) {
			$live      = self::table( $t );
			$renames[] = "`$live` TO `{$live}_old`";
			$renames[] = '`' . self::table( $t, true ) . "` TO `$live`";
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only.
		if ( false === $wpdb->query( 'RENAME TABLE ' . implode( ', ', $renames ) ) ) {
			throw new \RuntimeException( __( 'The imported tree could not be put in place. Please try again.', 'gramps-wp' ) );
		}
		self::drop_tables( array_map( static fn( $t ) => self::table( $t ) . '_old', self::TABLES ) );
	}

	private static function create( bool $tmp ): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$people  = self::table( 'people', $tmp );
		$fams    = self::table( 'families', $tmp );

		// dbDelta is picky: two spaces after PRIMARY KEY, one field per line.
		dbDelta(
			"CREATE TABLE $people (
  handle varchar(50) NOT NULL,
  gramps_id varchar(50) NOT NULL,
  given varchar(255) NOT NULL DEFAULT '',
  surname varchar(191) NOT NULL DEFAULT '',
  suffix varchar(50) NOT NULL DEFAULT '',
  gender char(1) NOT NULL DEFAULT 'U',
  birth_year smallint(6) NULL,
  death_year smallint(6) NULL,
  private tinyint(1) NOT NULL DEFAULT 0,
  sort_name varchar(191) NOT NULL DEFAULT '',
  data longtext NOT NULL,
  PRIMARY KEY  (handle),
  UNIQUE KEY gramps_id (gramps_id),
  KEY surname (surname),
  KEY sort_name (sort_name)
) $charset;
CREATE TABLE $fams (
  handle varchar(50) NOT NULL,
  gramps_id varchar(50) NOT NULL,
  father varchar(50) NULL,
  mother varchar(50) NULL,
  relationship varchar(50) NOT NULL DEFAULT '',
  private tinyint(1) NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  PRIMARY KEY  (handle),
  UNIQUE KEY gramps_id (gramps_id)
) $charset;"
		);
	}

	/**
	 * @param string[] $tables
	 */
	private static function drop_tables( array $tables ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names only.
		$wpdb->query( 'DROP TABLE IF EXISTS `' . implode( '`, `', $tables ) . '`' );
	}
}
