<?php
/**
 * Canonical serialization + checksums.
 *
 * Rules (versioned by the domain prefix, change the prefix if rules change):
 * - Matrix: list of rows, list of cells, every cell cast to string. No trimming,
 *   no line-ending or Unicode normalization — those would hide real differences.
 * - Associative arrays are key-sorted recursively; lists keep their order.
 * - JSON with unescaped Unicode/slashes; if JSON fails (invalid UTF-8) a
 *   deterministic serialize() fallback is used so the checksum still differs.
 *
 * @package TableX
 */

namespace TableX\Services\Import;

defined( 'ABSPATH' ) || exit;

final class CanonicalSerializer {

	public const VERSION = 'v1';

	/**
	 * @param array<mixed> $rows
	 * @return array<int, string[]>
	 */
	public static function normalize_matrix( array $rows ): array {
		$out = array();
		foreach ( array_values( $rows ) as $row ) {
			$cells = array();
			foreach ( array_values( (array) $row ) as $cell ) {
				$cells[] = self::cell_to_string( $cell );
			}
			$out[] = $cells;
		}
		return $out;
	}

	/**
	 * @param mixed $cell
	 */
	public static function cell_to_string( $cell ): string {
		if ( null === $cell ) {
			return '';
		}
		if ( is_bool( $cell ) ) {
			return $cell ? '1' : '';
		}
		if ( is_scalar( $cell ) ) {
			return (string) $cell;
		}
		return self::serialize( $cell );
	}

	/**
	 * @param mixed $value
	 */
	public static function serialize( $value ): string {
		$value = self::sort_recursive( $value );
		$json  = json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		if ( false === $json ) {
			return 'php:' . serialize( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		}
		return $json;
	}

	/**
	 * @param mixed $value
	 */
	public static function checksum( $value, string $domain ): string {
		return hash( 'sha256', 'tablex-' . self::VERSION . '|' . $domain . '|' . self::serialize( $value ) );
	}

	/**
	 * @param array<int, string[]> $matrix Normalized matrix.
	 */
	public static function content_checksum( array $matrix ): string {
		$cols = 0;
		foreach ( $matrix as $row ) {
			$cols = max( $cols, count( $row ) );
		}
		return self::checksum(
			array(
				'rows' => count( $matrix ),
				'cols' => $cols,
				'data' => array_values( $matrix ),
			),
			'content'
		);
	}

	/**
	 * @param string[] $cells
	 */
	public static function row_hash( array $cells ): string {
		return self::checksum( array_values( array_map( 'strval', $cells ) ), 'row' );
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private static function sort_recursive( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
		foreach ( $value as $k => $v ) {
			$value[ $k ] = self::sort_recursive( $v );
		}
		if ( ! $is_list ) {
			ksort( $value, SORT_STRING );
		}
		return $value;
	}
}
