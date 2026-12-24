<?php
/**
 * Table rows. Cells are JSON with escaped Unicode (ASCII-safe storage).
 *
 * @package TableX
 */

namespace TableX\Models;

use TableX\Database\Transaction;
use TableX\Services\Import\CanonicalSerializer;

defined( 'ABSPATH' ) || exit;

final class TableRow extends Model {

	protected static string $table = 'tablex_rows';

	protected static array $columns = array(
		'id'        => 'int',
		'table_id'  => 'int',
		'row_index' => 'int',
		'cells'     => 'string',
		'row_hash'  => 'string',
	);

	/**
	 * Encode cells. Default json_encode flags escape non-ASCII as \uXXXX, so the
	 * stored value is pure ASCII and byte-exact on decode.
	 *
	 * @param string[] $cells
	 */
	public static function encode_cells( array $cells ): string {
		$json = json_encode( array_values( $cells ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- wp_json_encode may alter invalid UTF-8; validation must see the real result.
		if ( false === $json ) {
			throw new \RuntimeException( esc_html( 'Row cells could not be JSON-encoded (invalid UTF-8?): ' . json_last_error_msg() ) );
		}
		return $json;
	}

	/**
	 * @return string[]
	 */
	public static function decode_cells( string $json ): array {
		$cells = json_decode( $json, true );
		return is_array( $cells ) ? array_map( 'strval', $cells ) : array();
	}

	/**
	 * Idempotent batch upsert of consecutive rows starting at $offset.
	 *
	 * @param array<int, string[]> $rows
	 */
	public static function upsert_batch( int $table_id, int $offset, array $rows ): void {
		global $wpdb;
		if ( ! $rows ) {
			return;
		}
		$placeholders = array();
		$params       = array();
		$index        = $offset;
		foreach ( $rows as $cells ) {
			$placeholders[] = '(%d,%d,%s,%s)';
			$params[]       = $table_id;
			$params[]       = $index++;
			$params[]       = self::encode_cells( $cells );
			$params[]       = CanonicalSerializer::row_hash( $cells );
		}
		$sql    = 'INSERT INTO ' . self::table_name() . ' (table_id,row_index,cells,row_hash) VALUES ' . implode( ',', $placeholders )
			. ' ON DUPLICATE KEY UPDATE cells = VALUES(cells), row_hash = VALUES(row_hash)';
		$result = $wpdb->query( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		Transaction::assert_ok( $result, 'upsert rows' );
	}

	/**
	 * Load the full matrix of a table, ordered by row_index.
	 *
	 * @return array<int, string[]> keyed by row_index
	 */
	public static function matrix( int $table_id ): array {
		global $wpdb;
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT row_index, cells FROM ' . self::table_name() . ' WHERE table_id = %d ORDER BY row_index ASC', $table_id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		$matrix = array();
		foreach ( (array) $rows as $row ) {
			$matrix[ (int) $row['row_index'] ] = self::decode_cells( (string) $row['cells'] );
		}
		return $matrix;
	}

	/**
	 * Stored row hashes, keyed by row_index (lets the editor write only changed rows).
	 *
	 * @return array<int, string>
	 */
	public static function hashes( int $table_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT row_index, row_hash FROM ' . self::table_name() . ' WHERE table_id = %d', $table_id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['row_index'] ] = (string) $row['row_hash'];
		}
		return $out;
	}

	/**
	 * Remove rows with row_index >= $from (table shrank).
	 */
	public static function delete_from( int $table_id, int $from ): void {
		global $wpdb;
		$result = $wpdb->query(
			$wpdb->prepare( 'DELETE FROM ' . self::table_name() . ' WHERE table_id = %d AND row_index >= %d', $table_id, $from ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		Transaction::assert_ok( $result, 'trim rows' );
	}

	/**
	 * Copy all rows of one table into another (duplicate).
	 */
	public static function copy_all( int $from_table_id, int $to_table_id ): void {
		global $wpdb;
		$t      = self::table_name();
		$result = $wpdb->query(
			$wpdb->prepare( "INSERT INTO {$t} (table_id,row_index,cells,row_hash) SELECT %d,row_index,cells,row_hash FROM {$t} WHERE table_id = %d", $to_table_id, $from_table_id ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
		Transaction::assert_ok( $result, 'copy rows' );
	}

	/**
	 * Move all rows from one table to another (used for staging → target swap).
	 */
	public static function reassign( int $from_table_id, int $to_table_id ): void {
		global $wpdb;
		$result = $wpdb->update( self::table_name(), array( 'table_id' => $to_table_id ), array( 'table_id' => $from_table_id ), array( '%d' ), array( '%d' ) );
		Transaction::assert_ok( $result, 'reassign rows' );
	}
}
