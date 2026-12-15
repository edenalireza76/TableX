<?php
/**
 * Server-side table renderer (no JS, no TablePress dependency).
 *
 * Supports: header/footer rows, hidden rows/columns (visibility), merged cells
 * via TablePress markers (#colspan#, #rowspan#, #span#), title/description
 * placement, extra CSS classes, striped/hover classes, horizontal scroll.
 * Interactive features (sort/search/pagination) are stored and will be served
 * by the phase-2 front-end module; they are emitted as data attributes now.
 *
 * Output is cached per table version; cells containing shortcodes are not cached.
 *
 * @package Tablix
 */

namespace Tablix\Services\Render;

use Tablix\Core\View;
use Tablix\Models\Table;
use Tablix\Models\TableRow;
use Tablix\Models\TableSetting;

defined( 'ABSPATH' ) || exit;

final class TableRenderer {

	private const MARKERS = array( '#colspan#', '#rowspan#', '#span#' );

	public function render( int $table_id ): string {
		$table = Table::find( $table_id );
		if ( ! $table || Table::STATUS_PUBLISHED !== $table->status ) {
			return current_user_can( 'edit_posts' )
				? '<!-- Tablix: table ' . (int) $table_id . ' not found -->'
				: '';
		}

		$cache_key = 'tablix_out_' . md5( $table_id . '|' . $table->updated_at . '|' . $table->content_checksum . '|' . TABLIX_VERSION );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) ) {
			return $cached;
		}

		$settings = TableSetting::get_scope( $table_id, TableSetting::SCOPE_CONTENT );
		$design   = TableSetting::get_scope( $table_id, TableSetting::SCOPE_DESIGN );
		$matrix   = TableRow::matrix( $table_id );

		$has_shortcodes = false;
		$grid           = $this->build_grid( $matrix, (array) ( $settings['visibility'] ?? array() ), $has_shortcodes );

		$head_n = min( (int) ( $settings['header_rows'] ?? 1 ), count( $grid ) );
		$foot_n = min( (int) ( $settings['footer_rows'] ?? 0 ), max( 0, count( $grid ) - $head_n ) );

		$classes = array( 'tablix-table', 'tablix-table-' . $table_id );
		if ( ! empty( $settings['striped_rows'] ) ) {
			$classes[] = 'tablix-striped';
		}
		if ( ! empty( $settings['row_hover'] ) ) {
			$classes[] = 'tablix-hover';
		}
		foreach ( preg_split( '/\s+/', (string) ( $settings['css_classes'] ?? '' ) ) as $class ) {
			if ( '' !== $class ) {
				$classes[] = sanitize_html_class( $class );
			}
		}

		$html = View::render(
			'frontend/table',
			array(
				'id'          => $table_id,
				'title'       => (string) $table->title,
				'description' => (string) $table->description,
				'caption'     => (string) $table->caption,
				'settings'    => $settings,
				'design'      => $design,
				'classes'     => array_unique( array_filter( $classes ) ),
				'head'        => array_slice( $grid, 0, $head_n ),
				'body'        => array_slice( $grid, $head_n, count( $grid ) - $head_n - $foot_n ),
				'foot'        => $foot_n ? array_slice( $grid, -$foot_n ) : array(),
				'features'    => array(
					'sorting'    => ! empty( $settings['interactive'] ) && ! empty( $settings['sorting'] ),
					'search'     => ! empty( $settings['interactive'] ) && ! empty( $settings['search'] ),
					'pagination' => ! empty( $settings['interactive'] ) && ! empty( $settings['pagination'] ),
					'pageLength' => (int) ( $settings['page_length'] ?? 10 ),
				),
			)
		);

		$html = (string) apply_filters( 'tablix_table_html', $html, $table_id );
		if ( ! $has_shortcodes ) {
			set_transient( $cache_key, $html, DAY_IN_SECONDS );
		}
		return $html;
	}

	/**
	 * Apply visibility and merge markers. Returns rows of cells:
	 * ['html' => string, 'colspan' => int, 'rowspan' => int].
	 *
	 * @param array<int, string[]>  $matrix
	 * @param array<string, mixed>  $visibility
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private function build_grid( array $matrix, array $visibility, bool &$has_shortcodes ): array {
		$row_flags = array_values( (array) ( $visibility['rows'] ?? array() ) );
		$col_flags = array_values( (array) ( $visibility['columns'] ?? array() ) );

		// Visible sub-matrix (missing flag = visible).
		$visible = array();
		foreach ( array_values( $matrix ) as $r => $row ) {
			if ( isset( $row_flags[ $r ] ) && 0 === (int) $row_flags[ $r ] ) {
				continue;
			}
			$cells = array();
			foreach ( $row as $c => $cell ) {
				if ( isset( $col_flags[ $c ] ) && 0 === (int) $col_flags[ $c ] ) {
					continue;
				}
				$cells[] = $cell;
			}
			$visible[] = $cells;
		}

		$grid = array();
		foreach ( $visible as $r => $row ) {
			$out = array();
			foreach ( $row as $c => $cell ) {
				if ( in_array( $cell, self::MARKERS, true ) ) {
					continue; // Covered by a neighbouring cell.
				}
				$colspan = 1;
				while ( isset( $row[ $c + $colspan ] ) && '#colspan#' === $row[ $c + $colspan ] ) {
					++$colspan;
				}
				$rowspan = 1;
				while ( isset( $visible[ $r + $rowspan ][ $c ] ) && '#rowspan#' === $visible[ $r + $rowspan ][ $c ] ) {
					++$rowspan;
				}
				if ( false !== strpos( $cell, '[' ) ) {
					$has_shortcodes = true;
				}
				$out[] = array(
					'html'    => $this->cell_html( $cell ),
					'colspan' => $colspan,
					'rowspan' => $rowspan,
				);
			}
			$grid[] = $out;
		}
		return $grid;
	}

	private function cell_html( string $cell ): string {
		/**
		 * Cell content is filtered with wp_kses_post by default. Sites whose
		 * editors are trusted with unfiltered HTML can widen this via the filter.
		 */
		$html = (string) apply_filters( 'tablix_cell_kses', wp_kses_post( $cell ), $cell );
		if ( apply_filters( 'tablix_cell_shortcodes', true ) ) {
			$html = do_shortcode( $html );
		}
		return $html;
	}
}
