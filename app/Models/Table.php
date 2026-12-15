<?php
/**
 * A Tablix table (metadata). Rows live in TableRow, settings in TableSetting.
 *
 * Status: staging (being imported, invisible), published, quarantine (failed
 * import kept for diagnosis), draft.
 *
 * @package Tablix
 */

namespace Tablix\Models;

use Tablix\Database\Transaction;

defined( 'ABSPATH' ) || exit;

final class Table extends Model {

	public const STATUS_STAGING    = 'staging';
	public const STATUS_PUBLISHED  = 'published';
	public const STATUS_QUARANTINE = 'quarantine';
	public const STATUS_DRAFT      = 'draft';

	protected static string $table = 'tablix_tables';

	protected static array $columns = array(
		'id'               => 'int',
		'uuid'             => 'string',
		'title'            => 'string',
		'description'      => 'string',
		'caption'          => 'string',
		'status'           => 'string',
		'row_count'        => 'int',
		'col_count'        => 'int',
		'content_checksum' => 'string',
		'author_id'        => 'int',
		'created_at'       => 'string',
		'updated_at'       => 'string',
	);

	/**
	 * @param array<string, mixed> $data
	 */
	public static function create_new( array $data ): Table {
		$now = self::now();
		return self::create(
			array_merge(
				array(
					'uuid'             => wp_generate_uuid4(),
					'title'            => '',
					'description'      => '',
					'caption'          => '',
					'status'           => self::STATUS_DRAFT,
					'row_count'        => 0,
					'col_count'        => 0,
					'content_checksum' => '',
					'author_id'        => get_current_user_id(),
					'created_at'       => $now,
					'updated_at'       => $now,
				),
				$data
			)
		);
	}

	/**
	 * Delete the table and everything that belongs to it (rows, settings,
	 * revisions, source links). Never touches the original source plugin.
	 */
	public static function purge( int $table_id ): void {
		Transaction::run(
			static function () use ( $table_id ) {
				TableRow::delete_where( array( 'table_id' => $table_id ) );
				TableSetting::delete_where( array( 'table_id' => $table_id ) );
				TableRevision::delete_where( array( 'table_id' => $table_id ) );
				TableSource::delete_where( array( 'table_id' => $table_id ) );
				self::delete_where( array( 'id' => $table_id ) );
			}
		);
	}
}
