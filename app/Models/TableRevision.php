<?php
/**
 * Snapshot of a table's content taken before a sync overwrites it.
 *
 * @package TableX
 */

namespace TableX\Models;

use TableX\Services\Import\CanonicalSerializer;

defined( 'ABSPATH' ) || exit;

final class TableRevision extends Model {

	protected static string $table = 'tablex_revisions';

	protected static array $columns = array(
		'id'         => 'int',
		'table_id'   => 'int',
		'reason'     => 'string',
		'checksum'   => 'string',
		'snapshot'   => 'string',
		'created_by' => 'int',
		'created_at' => 'string',
	);

	/**
	 * Keep only the newest N revisions of a table (filter `tablex_revisions_keep`).
	 */
	public static function prune( int $table_id ): void {
		global $wpdb;
		$keep = max( 1, (int) apply_filters( 'tablex_revisions_keep', (int) get_option( 'tablex_revisions_keep', 25 ), $table_id ) );
		$t    = self::table_name();
		$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE table_id = %d ORDER BY id DESC LIMIT 1000 OFFSET %d', $t, $table_id, $keep ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( $ids ) {
			self::delete_where( array( 'id' => array_map( 'intval', $ids ) ) );
		}
	}

	/**
	 * Revision list without the (potentially large) snapshot column.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_for( int $table_id ): array {
		global $wpdb;
		$t    = self::table_name();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, reason, checksum, created_by, created_at, LENGTH(snapshot) AS bytes FROM %i WHERE table_id = %d ORDER BY id DESC', $t, $table_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return array_map(
			static function ( $r ) {
				$user = get_userdata( (int) $r['created_by'] );
				return array(
					'id'         => (int) $r['id'],
					'reason'     => (string) $r['reason'],
					'checksum'   => (string) $r['checksum'],
					'author'     => $user ? $user->display_name : '',
					'created_at' => (string) $r['created_at'],
					'bytes'      => (int) $r['bytes'],
				);
			},
			(array) $rows
		);
	}

	public static function snapshot( int $table_id, string $reason ): void {
		if ( ! apply_filters( 'tablex_store_revisions', true, $table_id, $reason ) ) {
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
			'caption'     => $table->caption,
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
