<?php
/**
 * Server-side table renderer (no JS, no TablePress dependency).
 *
 * Supports: header/footer rows, hidden rows/columns (visibility), merged cells
 * via TablePress markers (#colspan#, #rowspan#, #span#), title/description
 * placement, extra CSS classes, striped/hover classes, horizontal scroll.
 * Interactive features (sort/search/pagination) are stored and will be served
 * by a future front-end module; they are emitted as data attributes now.
 *
 * Output is cached per table version; cells containing shortcodes are not cached.
 *
 * @package TableX
 */

namespace TableX\Services\Render;

use TableX\Core\View;
use TableX\Models\Table;
use TableX\Models\TableRow;
use TableX\Models\TableSetting;
use TableX\Services\Design\DesignEngine;

defined( 'ABSPATH' ) || exit;

final class TableRenderer {

	private const MARKERS = array( '#colspan#', '#rowspan#', '#span#' );

	/** Custom CSS produced by the last render_data() call ('' if none). */
	private string $last_custom_css = '';

	public function last_custom_css(): string {
		return $this->last_custom_css;
	}

	/**
	 * Print a table's custom CSS through the WordPress style queue. Uses its own
	 * late-enqueued handle so it is printed even when the main stylesheet was
	 * already output in <head> (e.g. Elementor enqueues it early).
	 */
	public static function enqueue_custom_css( string $css ): void {
		if ( '' === $css ) {
			return;
		}
		if ( ! wp_style_is( 'tablex-custom', 'registered' ) ) {
			wp_register_style( 'tablex-custom', false, array(), TABLEX_VERSION );
		}
		wp_enqueue_style( 'tablex-custom' );
		wp_add_inline_style( 'tablex-custom', $css );
	}

	public function render( int $table_id ): string {
		$table = Table::find( $table_id );
		if ( ! $table || Table::STATUS_PUBLISHED !== $table->status ) {
			return current_user_can( 'edit_posts' )
				? '<!-- TableX: table ' . (int) $table_id . ' not found -->'
				: '';
		}

		$settings = TableSetting::get_scope( $table_id, TableSetting::SCOPE_CONTENT );
		$design   = TableSetting::get_scope( $table_id, TableSetting::SCOPE_DESIGN );

		// The key covers everything that affects output, so any edit (content,
		// texts, content or design settings) invalidates it — even within the same second.
		$cache_key = 'tablex_out_' . md5(
			implode(
				'|',
				array(
					$table_id,
					$table->updated_at,
					$table->content_checksum,
					md5( $table->title . "\0" . $table->description . "\0" . $table->caption ),
					md5( (string) wp_json_encode( $settings ) ),
					md5( (string) wp_json_encode( $design ) ),
					md5( (string) wp_json_encode( get_option( DesignEngine::OPTION_DEFAULTS ) ) ),
					(string) get_option( 'tablex_render_salt', '0' ),
					TABLEX_VERSION,
				)
			)
		);
		$use_cache = (bool) get_option( 'tablex_render_cache', 1 );
		$cached    = $use_cache ? get_transient( $cache_key ) : false;
		if ( is_array( $cached ) && isset( $cached['html'] ) ) {
			self::enqueue_custom_css( (string) ( $cached['css'] ?? '' ) );
			return (string) $cached['html'];
		}

		$has_shortcodes = false;
		$html           = $this->render_data(
			array(
				'id'          => $table_id,
				'title'       => (string) $table->title,
				'description' => (string) $table->description,
				'caption'     => (string) $table->caption,
				'rows'        => TableRow::matrix( $table_id ),
				'settings'    => $settings,
				'design'      => $design,
			),
			$has_shortcodes
		);

		$html = (string) apply_filters( 'tablex_table_html', $html, $table_id );
		$css  = $this->last_custom_css;
		self::enqueue_custom_css( $css );
		if ( $use_cache && ! $has_shortcodes ) {
			set_transient(
				$cache_key,
				array(
					'html' => $html,
					'css'  => $css,
				),
				DAY_IN_SECONDS
			);
		}
		return $html;
	}

	/**
	 * Render a stored table with a context-specific design override (e.g. an
	 * Elementor widget). Not transient-cached: the caller's page cache applies.
	 *
	 * @param array<string, mixed> $override {preset?, tokens?}
	 */
	public function render_table( int $table_id, array $override, string $dom_id ): string {
		$table = Table::find( $table_id );
		if ( ! $table || Table::STATUS_PUBLISHED !== $table->status ) {
			return '';
		}
		$html = (string) apply_filters(
			'tablex_table_html',
			$this->render_data(
				array(
					'id'              => $table_id,
					'dom_id'          => $dom_id,
					'title'           => (string) $table->title,
					'description'     => (string) $table->description,
					'caption'         => (string) $table->caption,
					'rows'            => TableRow::matrix( $table_id ),
					'settings'        => TableSetting::get_scope( $table_id, TableSetting::SCOPE_CONTENT ),
					'design'          => TableSetting::get_scope( $table_id, TableSetting::SCOPE_DESIGN ),
					'design_override' => $override,
				)
			),
			$table_id
		);
		self::enqueue_custom_css( $this->last_custom_css );
		return $html;
	}

	/**
	 * The single rendering path for every context (shortcode, editor preview,
	 * and later Elementor / Gutenberg). Takes plain data, no DB access.
	 *
	 * @param array<string, mixed> $data id, title, description, caption, rows, settings, design.
	 */
	public function render_data( array $data, bool &$has_shortcodes = false ): string {
		$table_id = (int) ( $data['id'] ?? 0 );
		$settings = (array) ( $data['settings'] ?? array() );
		$grid     = $this->build_grid( (array) ( $data['rows'] ?? array() ), (array) ( $settings['visibility'] ?? array() ), $has_shortcodes );

		$head_n = min( (int) ( $settings['header_rows'] ?? 1 ), count( $grid ) );
		$foot_n = min( (int) ( $settings['footer_rows'] ?? 0 ), max( 0, count( $grid ) - $head_n ) );

		$classes = array( 'tablex-table', 'tablex-table-' . $table_id );
		if ( ! empty( $settings['striped_rows'] ) ) {
			$classes[] = 'tablex-striped';
		}
		if ( ! empty( $settings['row_hover'] ) ) {
			$classes[] = 'tablex-hover';
		}
		foreach ( preg_split( '/\s+/', (string) ( $settings['css_classes'] ?? '' ) ) as $class ) {
			if ( '' !== $class ) {
				$classes[] = sanitize_html_class( $class );
			}
		}

		// Design: resolved tokens → scoped CSS + wrapper classes (same for every context).
		$dom_id = (string) ( $data['dom_id'] ?? ( 'tablex-' . $table_id ) );
		$dom_id = preg_replace( '/[^A-Za-z0-9_-]/', '', $dom_id );
		$design = (array) ( $data['design'] ?? array() );
		$tokens = DesignEngine::resolve( (array) ( $design['style'] ?? array() ), (array) ( $data['design_override'] ?? array() ) );
		$scope  = $dom_id . '-wrapper';
		$this->last_custom_css = DesignEngine::custom_css( $scope, $tokens );

		// Column labels (from the last header row) for the stacked "cards" mobile layout.
		$labels = array();
		if ( $head_n > 0 ) {
			foreach ( $grid[ $head_n - 1 ] as $cell ) {
				$text = trim( wp_strip_all_tags( (string) $cell['html'] ) );
				for ( $k = 0; $k < $cell['colspan']; $k++ ) {
					$labels[ $cell['col'] + $k ] = $text;
				}
			}
		}
		foreach ( $grid as $r => $row ) {
			foreach ( $row as $i => $cell ) {
				$grid[ $r ][ $i ]['label'] = $labels[ $cell['col'] ] ?? '';
			}
		}

		return View::render(
			'frontend/table',
			array(
				'id'          => $table_id,
				'dom_id'      => $dom_id,
				'scope'       => $scope,
				'style_attr'  => DesignEngine::vars( $tokens ),
				'wrapper_classes' => DesignEngine::classes( $tokens ),
				'title'       => (string) ( $data['title'] ?? '' ),
				'description' => (string) ( $data['description'] ?? '' ),
				'caption'     => (string) ( $data['caption'] ?? '' ),
				'settings'    => $settings,
				'design'      => (array) ( $data['design'] ?? array() ),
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
					'col'     => $c,
					'colspan' => $colspan,
					'rowspan' => $rowspan,
				);
			}
			$grid[] = $out;
		}
		return $grid;
	}

	/**
	 * Cell content before output. Escaping happens at print time in the view
	 * (wp_kses with Kses::table()), after shortcodes run.
	 */
	private function cell_html( string $cell ): string {
		$html = $cell;
		// Same as TablePress' default "convert line breaks": keeps migrated tables looking identical.
		if ( apply_filters( 'tablex_cell_convert_line_breaks', (bool) get_option( 'tablex_convert_line_breaks', 1 ) ) ) {
			$html = nl2br( $html );
		}
		if ( apply_filters( 'tablex_cell_shortcodes', (bool) get_option( 'tablex_cell_shortcodes', 1 ) ) ) {
			$html = do_shortcode( $html );
		}
		return $html;
	}
}
