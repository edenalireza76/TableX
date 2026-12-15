<?php
/**
 * Link between a TableX table and its origin (e.g. a TablePress table ID).
 * UNIQUE(source_type, source_id) prevents duplicate imports at DB level.
 *
 * @package TableX
 */

namespace TableX\Models;

defined( 'ABSPATH' ) || exit;

final class TableSource extends Model {

	public const SYNC_NONE   = 'none';   // One-time import.
	public const SYNC_MANUAL = 'manual';
	public const SYNC_AUTO   = 'auto';

	public const STATUS_LINKED   = 'linked';
	public const STATUS_CONFLICT = 'conflict';
	public const STATUS_ORPHANED = 'orphaned'; // Source table was deleted.

	protected static string $table = 'tablex_sources';

	protected static array $columns = array(
		'id'                   => 'int',
		'table_id'             => 'int',
		'source_type'          => 'string',
		'source_id'            => 'string',
		'source_post_id'       => 'int',
		'sync_mode'            => 'string',
		'status'               => 'string',
		'last_source_checksum' => 'string',
		'last_target_checksum' => 'string',
		'source_version'       => 'string',
		'last_synced_at'       => 'string',
		'created_at'           => 'string',
		'updated_at'           => 'string',
	);

	/** @return TableSource|null */
	public static function for_source( string $type, string $source_id ) {
		return self::first(
			array(
				'source_type' => $type,
				'source_id'   => $source_id,
			)
		);
	}

	public static function valid_sync_mode( string $mode ): bool {
		return in_array( $mode, array( self::SYNC_NONE, self::SYNC_MANUAL, self::SYNC_AUTO ), true );
	}
}
