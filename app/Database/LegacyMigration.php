<?php
/**
 * One-time migration from the pre-release name "Tablix" (tables wp_tablix_*,
 * options tablix_*) to TableX. Safe to run repeatedly; never touches TablePress.
 *
 * @package TableX
 */

namespace TableX\Database;

defined( 'ABSPATH' ) || exit;

final class LegacyMigration {

	private const DONE_OPTION = 'tablex_legacy_migrated';

	private const TABLES = array( 'tables', 'rows', 'table_settings', 'sources', 'import_jobs', 'revisions', 'sync_log', 'design_presets' );

	private const OPTIONS = array( 'db_version', 'design_defaults', 'tablepress_shortcode_compat', 'remove_data_on_uninstall', 'revisions_keep', 'render_salt' );

	public static function maybe_run(): void {
		if ( get_option( self::DONE_OPTION ) ) {
			return;
		}
		global $wpdb;
		$old = $wpdb->prefix . 'tablix_tables';
		if ( $old !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) ) {
			update_option( self::DONE_OPTION, 1, false );
			return;
		}
		self::run();
	}

	private static function run(): void {
		global $wpdb;
		foreach ( self::TABLES as $name ) {
			$from = $wpdb->prefix . 'tablix_' . $name;
			$to   = $wpdb->prefix . 'tablex_' . $name;
			if ( $from !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $from ) ) ) ) {
				continue;
			}
			if ( $to === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $to ) ) ) ) {
				// A fresh, empty TableX table may exist from activation: replace it with the legacy data.
				$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$to}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				if ( $rows > 0 ) {
					continue; // Never overwrite real TableX data.
				}
				$wpdb->query( "DROP TABLE `{$to}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
			}
			$wpdb->query( "RENAME TABLE `{$from}` TO `{$to}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		foreach ( self::OPTIONS as $name ) {
			$value = get_option( 'tablix_' . $name, null );
			if ( null !== $value ) {
				if ( false === get_option( 'tablex_' . $name, false ) ) {
					update_option( 'tablex_' . $name, $value );
				}
				delete_option( 'tablix_' . $name );
			}
		}
		update_option( self::DONE_OPTION, 1, false );
	}
}
