<?php
/**
 * Uninstall routine.
 *
 * Data is kept by default. It is removed only when the site owner opted in via
 * the `tablix_remove_data_on_uninstall` option. TablePress data is never touched.
 *
 * @package Tablix
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! get_option( 'tablix_remove_data_on_uninstall' ) ) {
	return;
}

global $wpdb;

$tablix_tables = array(
	'tablix_rows',
	'tablix_table_settings',
	'tablix_sources',
	'tablix_import_jobs',
	'tablix_revisions',
	'tablix_sync_log',
	'tablix_design_presets',
	'tablix_tables',
);

foreach ( $tablix_tables as $tablix_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$tablix_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

delete_option( 'tablix_db_version' );
delete_option( 'tablix_tablepress_shortcode_compat' );
delete_option( 'tablix_remove_data_on_uninstall' );
