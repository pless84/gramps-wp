<?php
/**
 * Removes everything the plugin stored: settings, tokens, cache entries, imported tables, capabilities.
 *
 * @package GrampsWP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( array( 'gramps_wp_settings', 'gramps_wp_refresh_read', 'gramps_wp_refresh_edit', 'gramps_wp_cache_generation', 'gramps_wp_flush_rules', 'gramps_wp_rules_version', 'gramps_wp_last_import' ) as $gramps_wp_option ) {
	delete_option( $gramps_wp_option );
}

// Cached answers and access tokens are transients named gwp_* / gramps_wp_*.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_gwp\_%' OR option_name LIKE '\_transient\_timeout\_gwp\_%'
	OR option_name LIKE '\_transient\_gramps\_wp\_%' OR option_name LIKE '\_transient\_timeout\_gramps\_wp\_%'"
);

foreach ( array( 'people', 'families', 'people_tmp', 'families_tmp', 'people_old', 'families_old' ) as $gramps_wp_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}gramps_{$gramps_wp_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

// Cached media files.
$gramps_wp_media_dir = wp_upload_dir( null, false )['basedir'] . '/gramps-wp-media';
foreach ( is_dir( $gramps_wp_media_dir ) ? array_diff( (array) scandir( $gramps_wp_media_dir ), array( '.', '..' ) ) : array() as $gramps_wp_file ) {
	wp_delete_file( $gramps_wp_media_dir . '/' . $gramps_wp_file );
}
@rmdir( $gramps_wp_media_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

foreach ( wp_roles()->role_objects as $gramps_wp_role ) {
	$gramps_wp_role->remove_cap( 'gramps_view_living' );
	$gramps_wp_role->remove_cap( 'gramps_edit' );
}
