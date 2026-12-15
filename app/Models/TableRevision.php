<?php
/**
 * Snapshot of a table's content taken before a sync overwrites it.
 *
 * @package Tablix
 */

namespace Tablix\Models;

use Tablix\Services\Import\CanonicalSerializer;

defined( 'ABSPATH' ) || exit;

final class TableRevision extends Model {

	protected static string $table = 'tablix_revisions';

	protected static array $columns = array(
		'id'         => 'int',
		'table_id'   => 'int',
		'reason'     => 'string',
		'checksum'   => 'string',
		'snapshot'   => 'string',
		'created_by' => 'int',
		'created_at' => 'string',
	);

	public static function snapshot( int $table_id, string $reason ): void {
		if ( ! apply_filters( 'tablix_store_revisions', true, $table_id, $reason ) ) {
			return;
		}
		$table = Table::find( $table_id );
		if ( ! $table ) {
			return;
		}
		$matrix = array_values( TableRow::matrix( $table_id ) );
		$data   = array(
			'title'       => $table->title,
			'description' => $table->description,
			'rows'        => $matrix,
			'content'     => TableSetting::get_scope( $table_id, TableSetting::SCOPE_CONTENT ),
			'source'      => TableSetting::get_scope( $table_id, TableSetting::SCOPE_SOURCE ),
		);
		self::create(
			array(
				'table_id'   => $table_id,
				'reason'     => $reason,
				'checksum'   => CanonicalSerializer::content_checksum( $matrix ),
				'snapshot'   => (string) json_encode( $data ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
				'created_by' => get_current_user_id(),
				'created_at' => self::now(),
			)
		);
	}
}
