<?php
/**
 * Compares a source table with what was written to TableX.
 *
 * Checksum equality alone is not trusted: structure (dimensions, row order,
 * row continuity), every cell (strict ===), texts, settings and visibility are
 * compared independently, and content statistics (links, images, HTML, empty,
 * multi-line, non-ASCII, emoji) are computed on both sides.
 *
 * Result:
 * - verified: everything identical, no warnings
 * - warning:  everything identical, but reader/adapter reported issues
 * - partial:  some data differs or is missing
 * - failed:   nothing usable was written
 *
 * @package TableX
 */

namespace TableX\Services\Import;

use TableX\Models\ImportJob;
use TableX\Models\Table;
use TableX\Models\TableRow;
use TableX\Models\TableSetting;
use TableX\Sources\SourceTable;

defined( 'ABSPATH' ) || exit;

final class Validator {

	private const MAX_MISMATCHES = 25;

	/**
	 * @param array{settings: array<string, mixed>, unmapped: string[]} $mapped
	 * @return array<string, mixed>
	 */
	public function validate( SourceTable $source, int $table_id, array $mapped ): array {
		$errors   = array();
		$warnings = $source->warnings;
		$checks   = array();

		$table  = Table::find( $table_id );
		$target = TableRow::matrix( $table_id );

		if ( ! $table ) {
			return $this->result( ImportJob::RESULT_FAILED, array( 'staging_table_missing' ), $warnings, array(), array() );
		}

		$src        = $source->data;
		$src_rows   = count( $src );
		$src_cols   = $source->col_count();
		$tgt_rows   = count( $target );
		$tgt_cols   = 0;
		foreach ( $target as $row ) {
			$tgt_cols = max( $tgt_cols, count( $row ) );
		}

		// 1. Structure.
		$checks['row_count']    = $this->check( $src_rows, $tgt_rows );
		$checks['col_count']    = $this->check( $src_cols, $tgt_cols );
		$checks['cell_count']   = $this->check( $this->cell_count( $src ), $this->cell_count( $target ) );
		$checks['row_order']    = $this->check( true, array_keys( $target ) === ( $tgt_rows ? range( 0, $tgt_rows - 1 ) : array() ) );
		$checks['meta_rows']    = $this->check( $src_rows, (int) $table->row_count );
		$checks['meta_cols']    = $this->check( $src_cols, (int) $table->col_count );

		// 2. Cell-by-cell (also covers column order, HTML, links, images, Unicode, multi-line, empty cells).
		$mismatches = array();
		$bad_cells  = 0;
		for ( $r = 0; $r < max( $src_rows, $tgt_rows ); $r++ ) {
			$a = $src[ $r ] ?? null;
			$b = $target[ $r ] ?? null;
			if ( null === $a || null === $b ) {
				$bad_cells += count( (array) ( $a ?? $b ) );
				if ( count( $mismatches ) < self::MAX_MISMATCHES ) {
					$mismatches[] = array(
						'row'    => $r + 1,
						'col'    => null,
						'reason' => null === $b ? 'row_missing_in_tablex' : 'extra_row_in_tablex',
					);
				}
				continue;
			}
			if ( CanonicalSerializer::row_hash( $a ) === CanonicalSerializer::row_hash( $b ) && $a === $b ) {
				continue;
			}
			for ( $c = 0; $c < max( count( $a ), count( $b ) ); $c++ ) {
				if ( ( $a[ $c ] ?? null ) !== ( $b[ $c ] ?? null ) ) {
					++$bad_cells;
					if ( count( $mismatches ) < self::MAX_MISMATCHES ) {
						$mismatches[] = array(
							'row'    => $r + 1,
							'col'    => $c + 1,
							'reason' => ! array_key_exists( $c, $b ) ? 'cell_missing' : 'content_differs',
						);
					}
				}
			}
		}
		$checks['cells'] = array(
			'ok'         => 0 === $bad_cells,
			'bad_cells'  => $bad_cells,
			'mismatches' => $mismatches,
		);

		// 3. Checksums (computed independently from each side).
		$src_sum              = $source->content_checksum();
		$tgt_sum              = CanonicalSerializer::content_checksum( array_values( $target ) );
		$checks['checksum']   = array(
			'ok'     => $src_sum === $tgt_sum,
			'source' => $src_sum,
			'target' => $tgt_sum,
		);
		$checks['stored_checksum'] = $this->check( $src_sum, (string) $table->content_checksum );

		// 4. Texts.
		$checks['title']       = $this->check( $source->title, (string) $table->title );
		$checks['description'] = $this->check( $source->description, (string) $table->description );

		// 5. Settings / metadata.
		$stored_source  = TableSetting::get_scope( $table_id, TableSetting::SCOPE_SOURCE );
		$stored_content = TableSetting::get_scope( $table_id, TableSetting::SCOPE_CONTENT );
		$checks['raw_options'] = $this->check(
			CanonicalSerializer::serialize( $source->options ),
			CanonicalSerializer::serialize( $stored_source['options'] ?? null )
		);
		$checks['raw_visibility'] = $this->check(
			CanonicalSerializer::serialize( $source->visibility ),
			CanonicalSerializer::serialize( $stored_source['visibility'] ?? null )
		);
		$checks['mapped_settings'] = $this->check(
			CanonicalSerializer::serialize( $mapped['settings'] ),
			CanonicalSerializer::serialize( $stored_content )
		);

		// 6. Statistics on both sides (informational + equality).
		$src_stats       = $this->stats( $src );
		$tgt_stats       = $this->stats( array_values( $target ) );
		$checks['stats'] = array(
			'ok'     => $src_stats === $tgt_stats,
			'source' => $src_stats,
			'target' => $tgt_stats,
		);

		foreach ( $checks as $name => $check ) {
			if ( empty( $check['ok'] ) ) {
				$errors[] = $name;
			}
		}

		if ( $mapped['unmapped'] ) {
			$warnings[] = sprintf(
				'Options without a TableX equivalent yet (kept verbatim in source settings, not lost): %s',
				implode( ', ', $mapped['unmapped'] )
			);
		}
		if ( $src_stats['four_byte_chars'] > 0 && ! $this->utf8mb4() ) {
			$warnings[] = 'Database charset is not utf8mb4; cells are stored ASCII-escaped and verified, but title/description with emoji may be affected.';
		}
		if ( 0 === $src_rows ) {
			$warnings[] = 'Source table is empty.';
		}

		if ( ! $errors ) {
			$status = $warnings ? ImportJob::RESULT_WARNING : ImportJob::RESULT_VERIFIED;
		} elseif ( 0 === $tgt_rows && $src_rows > 0 ) {
			$status = ImportJob::RESULT_FAILED;
		} else {
			$status = ImportJob::RESULT_PARTIAL;
		}

		return $this->result( $status, $errors, $warnings, $checks, array( 'source_checksum' => $src_sum, 'target_checksum' => $tgt_sum ) );
	}

	/**
	 * @param mixed $expected
	 * @param mixed $actual
	 * @return array<string, mixed>
	 */
	private function check( $expected, $actual ): array {
		$ok = $expected === $actual;
		$out = array( 'ok' => $ok );
		if ( ! $ok && is_scalar( $expected ) && is_scalar( $actual ) && strlen( (string) $expected ) < 200 ) {
			$out['expected'] = $expected;
			$out['actual']   = $actual;
		}
		return $out;
	}

	/**
	 * @param array<int, string[]> $matrix
	 */
	private function cell_count( array $matrix ): int {
		$n = 0;
		foreach ( $matrix as $row ) {
			$n += count( $row );
		}
		return $n;
	}

	/**
	 * @param array<int, string[]> $matrix
	 * @return array<string, int>
	 */
	private function stats( array $matrix ): array {
		$s = array(
			'links'           => 0,
			'images'          => 0,
			'html_cells'      => 0,
			'empty_cells'     => 0,
			'multiline_cells' => 0,
			'non_ascii_cells' => 0,
			'four_byte_chars' => 0,
			'merged_markers'  => 0,
			'formula_cells'   => 0,
			'bytes'           => 0,
		);
		foreach ( $matrix as $row ) {
			foreach ( $row as $cell ) {
				$s['bytes'] += strlen( $cell );
				if ( '' === $cell ) {
					++$s['empty_cells'];
					continue;
				}
				$s['links']  += preg_match_all( '/<a\s[^>]*href\s*=/i', $cell );
				$s['images'] += preg_match_all( '/<img\s/i', $cell );
				if ( $cell !== wp_strip_all_tags( $cell ) ) {
					++$s['html_cells'];
				}
				if ( false !== strpos( $cell, "\n" ) ) {
					++$s['multiline_cells'];
				}
				if ( preg_match( '/[^\x00-\x7F]/', $cell ) ) {
					++$s['non_ascii_cells'];
				}
				$s['four_byte_chars'] += (int) preg_match_all( '/[\xF0-\xF4][\x80-\xBF]{3}/', $cell );
				if ( in_array( $cell, array( '#colspan#', '#rowspan#', '#span#' ), true ) ) {
					++$s['merged_markers'];
				}
				if ( '=' === $cell[0] && strlen( $cell ) > 1 ) {
					++$s['formula_cells'];
				}
			}
		}
		return $s;
	}

	private function utf8mb4(): bool {
		global $wpdb;
		$charset = $wpdb->get_col_charset( Table::table_name(), 'title' );
		return is_string( $charset ) && 'utf8mb4' === $charset;
	}

	/**
	 * @param string[]             $errors
	 * @param string[]             $warnings
	 * @param array<string, mixed> $checks
	 * @param array<string, mixed> $extra
	 * @return array<string, mixed>
	 */
	private function result( string $status, array $errors, array $warnings, array $checks, array $extra ): array {
		return array_merge(
			array(
				'status'       => $status,
				'errors'       => array_values( $errors ),
				'warnings'     => array_values( array_unique( $warnings ) ),
				'checks'       => $checks,
				'validated_at' => gmdate( 'c' ),
				'serializer'   => CanonicalSerializer::VERSION,
			),
			$extra
		);
	}
}
