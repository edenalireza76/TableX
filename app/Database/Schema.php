<?php
/**
 * Database schema (InnoDB, utf8mb4 where the site supports it).
 *
 * Design notes:
 * - Content (rows, content settings) and design (scope=design settings) are
 *   stored separately so a sync can replace content without touching design.
 * - Rows are stored one per record, cells as JSON with \u-escaped Unicode, so
 *   Persian text and emoji survive even on legacy utf8 (3-byte) tables.
 * - Imports land in a row of tablex_tables with status=staging and only become
 *   visible after validation (status=published).
 *
 * @package TableX
 */

namespace TableX\Database;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$p       = $wpdb->prefix;
		$collate = $wpdb->get_charset_collate();
		$engine  = 'ENGINE=InnoDB';

		$sql = array();

		$sql[] = "CREATE TABLE {$p}tablex_tables (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  title text NOT NULL,
  description longtext NOT NULL,
  caption text NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'draft',
  row_count int(10) unsigned NOT NULL DEFAULT 0,
  col_count int(10) unsigned NOT NULL DEFAULT 0,
  content_checksum char(64) NOT NULL DEFAULT '',
  author_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY status (status)
) {$engine} {$collate};";

		$sql[] = "CREATE TABLE {$p}tablex_rows (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  table_id bigint(20) unsigned NOT NULL,
  row_index int(10) unsigned NOT NULL,
  cells longtext NOT NULL,
  row_hash char(64) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY table_row (table_id,row_index)
) {$engine} {$collate};";

		$sql[] = "CREATE TABLE {$p}tablex_table_settings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  table_id bigint(20) unsigned NOT NULL,
  scope varchar(20) NOT NULL DEFAULT 'content',
  setting_key varchar(100) NOT NULL,
  setting_value longtext NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY table_scope_key (table_id,scope,setting_key)
) {$engine} {$collate};";

		$sql[] = "CREATE TABLE {$p}tablex_sources (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  table_id bigint(20) unsigned NOT NULL,
  source_type varchar(40) NOT NULL,
  source_id varchar(191) NOT NULL,
  source_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  sync_mode varchar(20) NOT NULL DEFAULT 'none',
  status varchar(20) NOT NULL DEFAULT 'linked',
  last_source_checksum char(64) NOT NULL DEFAULT '',
  last_target_checksum char(64) NOT NULL DEFAULT '',
  source_version varchar(40) NOT NULL DEFAULT '',
  last_synced_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source (source_type,source_id),
  KEY table_id (table_id)
) {$engine} {$collate};";

		$sql[] = "CREATE TABLE {$p}tablex_import_jobs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source_type varchar(40) NOT NULL,
  source_id varchar(191) NOT NULL,
  mode varchar(20) NOT NULL DEFAULT 'import',
  sync_mode varchar(20) NOT NULL DEFAULT 'none',
  status varchar(20) NOT NULL DEFAULT 'pending',
  stage varchar(20) NOT NULL DEFAULT 'init',
  result varchar(20) NOT NULL DEFAULT '',
  target_table_id bigint(20) unsigned NOT NULL DEFAULT 0,
  staging_table_id bigint(20) unsigned NOT NULL DEFAULT 0,
  total_rows int(10) unsigned NOT NULL DEFAULT 0,
  processed_rows int(10) unsigned NOT NULL DEFAULT 0,
  batch_size int(10) unsigned NOT NULL DEFAULT 200,
  restarts tinyint(3) unsigned NOT NULL DEFAULT 0,
  source_checksum char(64) NOT NULL DEFAULT '',
  report longtext NOT NULL,
  error_message text NOT NULL,
  locked_until datetime DEFAULT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY source (source_type,source_id),
  KEY status (status)
) {$engine} {$collate};";

		$sql[] = "CREATE TABLE {$p}tablex_revisions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  table_id bigint(20) unsigned NOT NULL,
  reason varchar(40) NOT NULL DEFAULT '',
  checksum char(64) NOT NULL DEFAULT '',
  snapshot longtext NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY table_id (table_id)
) {$engine} {$collate};";

		$sql[] = "CREATE TABLE {$p}tablex_sync_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  table_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source_record_id bigint(20) unsigned NOT NULL DEFAULT 0,
  event varchar(40) NOT NULL,
  level varchar(10) NOT NULL DEFAULT 'info',
  message text NOT NULL,
  context longtext NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY table_id (table_id)
) {$engine} {$collate};";

		$sql[] = "CREATE TABLE {$p}tablex_design_presets (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  slug varchar(191) NOT NULL,
  config longtext NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) {$engine} {$collate};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( 'tablex_db_version', TABLEX_DB_VERSION );
	}
}
