<?php
/**
 * Audit log for import/sync events.
 *
 * @package Tablix
 */

namespace Tablix\Models;

defined( 'ABSPATH' ) || exit;

final class SyncLog extends Model {

	protected static string $table = 'tablix_sync_log';

	protected static array $columns = array(
		'id'               => 'int',
		'table_id'         => 'int',
		'source_record_id' => 'int',
		'event'            => 'string',
		'level'            => 'string',
		'message'          => 'string',
		'context'          => 'string',
		'created_at'       => 'string',
	);

	/**
	 * @param array<string, mixed> $context
	 */
	public static function log( string $event, string $message, int $table_id = 0, int $source_record_id = 0, string $level = 'info', array $context = array() ): void {
		try {
			self::create(
				array(
					'table_id'         => $table_id,
					'source_record_id' => $source_record_id,
					'event'            => $event,
					'level'            => $level,
					'message'          => $message,
					'context'          => (string) json_encode( $context ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
					'created_at'       => self::now(),
				)
			);
		} catch ( \Throwable $e ) {
			// Logging must never break an import.
			unset( $e );
		}
	}
}
