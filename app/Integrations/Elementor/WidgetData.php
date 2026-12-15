<?php
/**
 * Elementor-independent helpers for the widgets (unit-testable without Elementor).
 *
 * @package TableX
 */

namespace TableX\Integrations\Elementor;

use TableX\Models\TableSource;
use TableX\Services\Design\DesignSchema;
use TableX\Sources\TablePress\TablePressAdapter;

defined( 'ABSPATH' ) || exit;

final class WidgetData {

	/**
	 * Widget settings → design override (only fields the user actually set).
	 *
	 * @param array<string, mixed> $s
	 * @return array{preset:string, tokens:array<string, mixed>}
	 */
	public static function override_from_settings( array $s ): array {
		$tokens = array();
		foreach ( DesignSchema::tokens() as $key => $def ) {
			$v = $s[ 'tbx_' . $key ] ?? null;
			if ( 'range' === $def['type'] && is_array( $v ) ) {
				$v = $v['size'] ?? '';
			}
			if ( null === $v || '' === $v ) {
				continue;
			}
			if ( 'bool' === $def['type'] ) {
				$v = 'yes' === $v;
			}
			$tokens[ $key ] = $v;
		}
		return array(
			'preset' => (string) ( $s['tbx_preset'] ?? '' ),
			'tokens' => DesignSchema::sanitize( $tokens ),
		);
	}

	/**
	 * Parse inline data: TSV (spreadsheet paste), "|"-separated or CSV lines.
	 *
	 * @return array<int, string[]>
	 */
	public static function parse_inline( string $text ): array {
		$text  = str_replace( array( "\r\n", "\r" ), "\n", trim( $text ) );
		if ( '' === $text ) {
			return array();
		}
		$lines = explode( "\n", $text );
		$delim = false !== strpos( $text, "\t" ) ? "\t" : ( false !== strpos( $text, '|' ) ? '|' : ',' );
		$rows  = array();
		$width = 0;
		foreach ( $lines as $line ) {
			$cells = ',' === $delim ? str_getcsv( $line, ',', '"', '' ) : explode( $delim, $line );
			$cells = array_map( 'trim', array_map( 'strval', $cells ) );
			$width = max( $width, count( $cells ) );
			$rows[] = $cells;
		}
		foreach ( $rows as $i => $r ) {
			$rows[ $i ] = array_pad( $r, $width, '' );
		}
		return $rows;
	}

	/**
	 * Map a TablePress table ID to its TableX table (0 if not imported).
	 */
	public static function tablex_id_for( string $tablepress_id ): int {
		$tablepress_id = preg_replace( '/[^A-Za-z0-9_-]/', '', $tablepress_id );
		if ( '' === $tablepress_id ) {
			return 0;
		}
		$link = TableSource::for_source( TablePressAdapter::TYPE, $tablepress_id );
		return $link ? (int) $link->table_id : 0;
	}

}
