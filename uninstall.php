<?php
/**
 * Uninstall routine.
 *
 * Data is kept by default. It is removed only when the site owner opted in via
 * Settings → General ("Delete all TableX data when the plugin is deleted").
 * TablePress data is never touched.
 *
 * @package TableX
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! get_option( 'tablex_remove_data_on_uninstall' ) ) {
	return;
}

global $wpdb;

foreach ( array( 'rows', 'table_settings', 'sources', 'import_jobs', 'revisions', 'sync_log', 'design_presets', 'tables' ) as $tablex_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'tablex_' . $tablex_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing the plugin's own tables on uninstall (opt-in).
}

foreach ( array( 'db_version', 'design_defaults', 'tablepress_shortcode_compat', 'remove_data_on_uninstall', 'revisions_keep', 'render_salt', 'convert_line_breaks', 'cell_shortcodes', 'render_cache', 'legacy_migrated' ) as $tablex_option ) {
	delete_option( 'tablex_' . $tablex_option );
}

$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing the plugin's cached renders on uninstall (opt-in).
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_tablex_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_tablex_' ) . '%'
	)
);
wp_clear_scheduled_hook( 'tablex_auto_sync' );
