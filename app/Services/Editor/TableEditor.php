<?php
/**
 * Table editing service: load, create, save (optimistic locking, revisions,
 * diff-based row writes), duplicate, revision restore, preview, CSV export.
 *
 * Content written here changes the table's content checksum, so a later sync
 * with a linked source correctly reports "target changed" / conflict.
 *
 * @package TableX
 */

namespace TableX\Services\Editor;

use TableX\Database\Transaction;
use TableX\Models\SyncLog;
use TableX\Models\Table;
use TableX\Models\TableRevision;
use TableX\Models\TableRow;
use TableX\Models\TableSetting;
use TableX\Models\TableSource;
use TableX\Services\Import\CanonicalSerializer;
use TableX\Services\Render\TableRenderer;

defined( 'ABSPATH' ) || exit;

final class TableEditor {

	private TableRenderer $renderer;

	public function __construct( TableRenderer $renderer ) {
		$this->renderer = $renderer;
	}

	/** Custom CSS of the last preview (returned to the admin UI, which injects it). */
	public function last_custom_css(): string {
		return $this->renderer->last_custom_css();
	}

	public static function max_cells(): int {
		return max( 1, (int) apply_filters( 'tablex_editor_max_cells', 250000 ) );
	}

	/**
	 * Full editable payload.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function get( int $id ) {
		$table = $this->editable( $id );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$settings = TableSetting::get_scope( $id, TableSetting::SCOPE_CONTENT );
		$rows     = array_values( TableRow::matrix( $id ) );
		$link     = TableSource::first( array( 'table_id' => $id ) );

		return array(
			'id'          => $id,
			'title'       => (string) $table->title,
			'description' => (string) $table->description,
			'caption'     => (string) $table->caption,
			'data'        => $rows,
			'settings'    => ContentSettings::sanitize( $settings, count( $rows ), $this->col_count( $rows ), $settings ),
			'version'     => $this->version( $table, $settings ),
			'updated_at'  => (string) $table->updated_at,
			'shortcode'   => sprintf( '[tablex id="%d"]', $id ),
			'can_html'    => current_user_can( 'unfiltered_html' ),
			'source'      => $link ? array(
				'type'      => (string) $link->source_type,
				'id'        => (string) $link->source_id,
				'sync_mode' => (string) $link->sync_mode,
				'status'    => (string) $link->status,
			) : null,
		);
	}

	/**
	 * @param array<string, mixed> $args title, rows, cols, data (optional, e.g. from CSV)
	 * @return array<string, mixed>|\WP_Error
	 */
	public function create( array $args ) {
		if ( isset( $args['data'] ) && is_array( $args['data'] ) && $args['data'] ) {
			$data = $this->validate_data( $args['data'] );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		} else {
			$rows = max( 1, min( 1000, absint( $args['rows'] ?? 3 ) ) );
			$cols = max( 1, min( 100, absint( $args['cols'] ?? 3 ) ) );
			$data = array_fill( 0, $rows, array_fill( 0, $cols, '' ) );
		}
		$data  = $this->sanitize_cells( $data );
		$title = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
		$cols  = $this->col_count( $data );

		$preset    = (string) ( $args['preset'] ?? '' );
		$caption   = $this->kses( (string) ( $args['caption'] ?? '' ) );
		$overrides = array_intersect_key( $args, array_flip( array( 'header_rows', 'footer_rows' ) ) );
		$id        = Transaction::run(
			function () use ( $data, $title, $cols, $preset, $caption, $overrides ) {
				$table = Table::create_new(
					array(
						'title'            => '' !== $title ? $title : __( 'Untitled table', 'tablex' ),
						'caption'          => $caption,
						'status'           => Table::STATUS_PUBLISHED,
						'row_count'        => count( $data ),
						'col_count'        => $cols,
						'content_checksum' => CanonicalSerializer::content_checksum( $data ),
					)
				);
				$this->write_rows( $table->id(), $data, array() );
				$defaults = ContentSettings::sanitize( $overrides, count( $data ), $cols, ContentSettings::defaults( count( $data ), $cols ) );
				foreach ( $defaults as $key => $value ) {
					TableSetting::put( $table->id(), TableSetting::SCOPE_CONTENT, $key, $value );
				}
				if ( '' !== $preset ) {
					TableSetting::put( $table->id(), TableSetting::SCOPE_DESIGN, 'style', \TableX\Services\Design\DesignEngine::normalize_style( array( 'preset' => $preset ) ) );
				}
				return $table->id();
			}
		);
		SyncLog::log( 'table_created', 'Table created in editor.', (int) $id );
		return $this->get( (int) $id );
	}

	/**
	 * Save a full table state. `version` must match the current version.
	 *
	 * @param array<string, mixed> $payload title, description, caption, data, settings, version
	 * @return array<string, mixed>|\WP_Error
	 */
	public function save( int $id, array $payload, string $reason = 'before_edit' ) {
		$table = $this->editable( $id );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$existing = TableSetting::get_scope( $id, TableSetting::SCOPE_CONTENT );
		$current  = $this->version( $table, $existing );
		if ( (string) ( $payload['version'] ?? '' ) !== $current ) {
			return new \WP_Error(
				'tablex_version_conflict',
				__( 'This table was changed by someone else (or by a sync) since you opened it. Reload to see the latest version.', 'tablex' ),
				array(
					'status'  => 409,
					'version' => $current,
				)
			);
		}

		$data = $this->validate_data( $payload['data'] ?? null );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$data     = $this->sanitize_cells( $data );
		$cols     = $this->col_count( $data );
		$settings = ContentSettings::sanitize( (array) ( $payload['settings'] ?? array() ), count( $data ), $cols, $existing );
		$checksum = CanonicalSerializer::content_checksum( $data );
		$now      = Table::now();

		Transaction::run(
			function () use ( $id, $table, $data, $cols, $settings, $checksum, $now, $payload, $reason ) {
				TableRevision::snapshot( $id, $reason );
				$this->write_rows( $id, $data, TableRow::hashes( $id ) );
				TableRow::delete_from( $id, count( $data ) );
				TableSetting::delete_where(
					array(
						'table_id' => $id,
						'scope'    => TableSetting::SCOPE_CONTENT,
					)
				);
				foreach ( $settings as $key => $value ) {
					TableSetting::put( $id, TableSetting::SCOPE_CONTENT, (string) $key, $value );
				}
				$table->update(
					array(
						'title'            => sanitize_text_field( (string) ( $payload['title'] ?? $table->title ) ),
						'description'      => $this->kses( (string) ( $payload['description'] ?? $table->description ) ),
						'caption'          => $this->kses( (string) ( $payload['caption'] ?? $table->caption ) ),
						'row_count'        => count( $data ),
						'col_count'        => $cols,
						'content_checksum' => $checksum,
						'updated_at'       => $now,
					)
				);
			}
		);
		TableRevision::prune( $id );
		SyncLog::log( 'table_edited', 'Table saved in editor.', $id );
		do_action( 'tablex_table_saved', $id );

		return $this->get( $id );
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public function duplicate( int $id ) {
		$table = $this->editable( $id );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$new_id = Transaction::run(
			static function () use ( $id, $table ) {
				$copy = Table::create_new(
					array(
						/* translators: %s: table title */
						'title'            => sprintf( __( '%s (copy)', 'tablex' ), $table->title ),
						'description'      => (string) $table->description,
						'caption'          => (string) $table->caption,
						'status'           => Table::STATUS_PUBLISHED,
						'row_count'        => (int) $table->row_count,
						'col_count'        => (int) $table->col_count,
						'content_checksum' => (string) $table->content_checksum,
					)
				);
				TableRow::copy_all( $id, $copy->id() );
				foreach ( array( TableSetting::SCOPE_CONTENT, TableSetting::SCOPE_DESIGN ) as $scope ) {
					foreach ( TableSetting::get_scope( $id, $scope ) as $key => $value ) {
						TableSetting::put( $copy->id(), $scope, (string) $key, $value );
					}
				}
				return $copy->id();
			}
		);
		return $this->get( (int) $new_id );
	}

	/**
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public function revisions( int $id ) {
		$table = $this->editable( $id );
		return is_wp_error( $table ) ? $table : TableRevision::list_for( $id );
	}

	/**
	 * Restore a revision through the normal save path (so the current state is
	 * itself saved as a revision first and the result is validated/sanitized).
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function restore( int $id, int $revision_id, string $version ) {
		$rev = TableRevision::find( $revision_id );
		if ( ! $rev || (int) $rev->table_id !== $id ) {
			return new \WP_Error( 'tablex_revision_not_found', __( 'Revision not found.', 'tablex' ), array( 'status' => 404 ) );
		}
		$snap = json_decode( (string) $rev->snapshot, true );
		if ( ! is_array( $snap ) || ! isset( $snap['rows'] ) ) {
			return new \WP_Error( 'tablex_revision_corrupt', __( 'Revision data is unreadable.', 'tablex' ), array( 'status' => 422 ) );
		}
		return $this->save(
			$id,
			array(
				'version'     => $version,
				'title'       => (string) ( $snap['title'] ?? '' ),
				'description' => (string) ( $snap['description'] ?? '' ),
				'caption'     => (string) ( $snap['caption'] ?? '' ),
				'data'        => (array) $snap['rows'],
				'settings'    => (array) ( $snap['content'] ?? array() ),
			),
			'before_restore'
		);
	}

	/**
	 * Render unsaved editor state through the shared renderer.
	 *
	 * @param array<string, mixed> $payload
	 * @return string|\WP_Error
	 */
	public function preview( int $id, array $payload ) {
		$table = $this->editable( $id );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$data = $this->validate_data( $payload['data'] ?? null );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$data = $this->sanitize_cells( $data );
		return $this->renderer->render_data(
			array(
				'id'          => $id,
				'title'       => sanitize_text_field( (string) ( $payload['title'] ?? '' ) ),
				'description' => $this->kses( (string) ( $payload['description'] ?? '' ) ),
				'caption'     => $this->kses( (string) ( $payload['caption'] ?? '' ) ),
				'rows'        => $data,
				'settings'    => ContentSettings::sanitize( (array) ( $payload['settings'] ?? array() ), count( $data ), $this->col_count( $data ), TableSetting::get_scope( $id, TableSetting::SCOPE_CONTENT ) ),
				'design'      => isset( $payload['design'] ) && is_array( $payload['design'] )
					? array( 'style' => $payload['design'] )
					: TableSetting::get_scope( $id, TableSetting::SCOPE_DESIGN ),
			)
		);
	}

	/**
	 * Create a table from pasted HTML (<table> markup).
	 *
	 * @param array<string, mixed> $args html, title, preset
	 * @return array<string, mixed>|\WP_Error
	 */
	public function import_html( array $args ) {
		$parsed = \TableX\Services\Html\HtmlTableParser::parse( (string) ( $args['html'] ?? '' ) );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		return $this->create(
			array(
				'title'       => (string) ( $args['title'] ?? '' ),
				'preset'      => (string) ( $args['preset'] ?? '' ),
				'data'        => $parsed['data'],
				'caption'     => $parsed['caption'],
				'header_rows' => $parsed['header_rows'],
				'footer_rows' => $parsed['footer_rows'],
			)
		);
	}

	/**
	 * HTML export: the rendered table (shared renderer) as a snippet with its
	 * scoped styles, and as a standalone document including the front-end CSS.
	 *
	 * @return array{filename:string, snippet:string, document:string}|\WP_Error
	 */
	public function export_html( int $id ) {
		$table = $this->editable( $id );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$snippet = $this->renderer->render_table( $id, array(), 'tablex-export-' . $id );
		$custom  = $this->renderer->last_custom_css();
		if ( '' !== $custom ) {
			$snippet = '<style>' . $custom . '</style>' . "
" . $snippet;
		}
		$css     = (string) file_get_contents( TABLEX_PATH . 'assets/frontend/tablex.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$dir     = is_rtl() ? 'rtl' : 'ltr';
		$doc     = implode(
			"\n",
			array(
				'<!doctype html>',
				'<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '" dir="' . $dir . '">',
				'<head>',
				'<meta charset="utf-8">',
				'<meta name="viewport" content="width=device-width, initial-scale=1">',
				'<title>' . esc_html( (string) $table->title ) . '</title>',
				'<style>' . $css . 'body{font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;margin:0;padding:24px}</style>',
				'</head>',
				'<body>',
				$snippet,
				'</body>',
				'</html>',
				'',
			)
		);
		$slug    = sanitize_title( (string) $table->title );
		return array(
			'filename' => ( '' !== $slug ? $slug : 'table-' . $id ) . '.html',
			'snippet'  => $snippet,
			'document' => $doc,
		);
	}

	/**
	 * RFC 4180 CSV with UTF-8 BOM (opens correctly in Excel, incl. Persian).
	 *
	 * @return array{filename:string, csv:string}|\WP_Error
	 */
	public function export_csv( int $id ) {
		$table = $this->editable( $id );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$fh = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		foreach ( TableRow::matrix( $id ) as $row ) {
			fputcsv( $fh, $row, ',', '"', '' );
		}
		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$slug = sanitize_title( (string) $table->title );
		return array(
			'filename' => ( '' !== $slug ? $slug : 'table-' . $id ) . '.csv',
			'csv'      => "\xEF\xBB\xBF" . $csv,
		);
	}

	/* ------------------------------------------------------------------ */

	/** @return Table|\WP_Error */
	private function editable( int $id ) {
		$table = Table::find( $id );
		if ( ! $table || Table::STATUS_PUBLISHED !== $table->status ) {
			return new \WP_Error( 'tablex_table_not_found', __( 'Table not found.', 'tablex' ), array( 'status' => 404 ) );
		}
		return $table;
	}

	/**
	 * Optimistic-lock token over everything the editor can change.
	 *
	 * @param array<string, mixed> $settings
	 */
	public function version( Table $table, array $settings ): string {
		return substr(
			CanonicalSerializer::checksum(
				array(
					(string) $table->content_checksum,
					(string) $table->title,
					(string) $table->description,
					(string) $table->caption,
					$settings,
				),
				'editor-version'
			),
			0,
			20
		);
	}

	/**
	 * @param mixed $data
	 * @return array<int, string[]>|\WP_Error
	 */
	private function validate_data( $data ) {
		if ( ! is_array( $data ) || ! $data ) {
			return new \WP_Error( 'tablex_invalid_data', __( 'Table data must be a non-empty list of rows.', 'tablex' ), array( 'status' => 400 ) );
		}
		$data = array_values( $data );
		$cols = null;
		foreach ( $data as $i => $row ) {
			if ( ! is_array( $row ) || ! $row ) {
				return new \WP_Error( 'tablex_invalid_data', sprintf( 'Row %d is not a non-empty list of cells.', $i + 1 ), array( 'status' => 400 ) );
			}
			if ( null === $cols ) {
				$cols = count( $row );
			} elseif ( count( $row ) !== $cols ) {
				return new \WP_Error( 'tablex_invalid_data', sprintf( 'Row %d has %d cells, expected %d. All rows must have the same number of cells.', $i + 1, count( $row ), $cols ), array( 'status' => 400 ) );
			}
			foreach ( $row as $cell ) {
				if ( ! is_scalar( $cell ) && null !== $cell ) {
					return new \WP_Error( 'tablex_invalid_data', sprintf( 'Row %d contains a non-text cell.', $i + 1 ), array( 'status' => 400 ) );
				}
			}
		}
		if ( count( $data ) * $cols > self::max_cells() ) {
			return new \WP_Error( 'tablex_too_large', sprintf( 'Table exceeds the editor limit of %d cells.', self::max_cells() ), array( 'status' => 413 ) );
		}
		return CanonicalSerializer::normalize_matrix( $data );
	}

	/**
	 * Users without unfiltered_html get the same KSES treatment as post content.
	 *
	 * @param array<int, string[]> $data
	 * @return array<int, string[]>
	 */
	private function sanitize_cells( array $data ): array {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $data;
		}
		foreach ( $data as $r => $row ) {
			foreach ( $row as $c => $cell ) {
				$data[ $r ][ $c ] = in_array( $cell, array( '#colspan#', '#rowspan#', '#span#' ), true ) ? $cell : wp_kses_post( $cell );
			}
		}
		return $data;
	}

	private function kses( string $html ): string {
		return current_user_can( 'unfiltered_html' ) ? $html : wp_kses_post( $html );
	}

	/**
	 * Write only rows whose hash changed.
	 *
	 * @param array<int, string[]>  $data
	 * @param array<int, string>    $hashes existing row_index => hash
	 */
	private function write_rows( int $id, array $data, array $hashes ): void {
		$batch_start = null;
		$batch       = array();
		foreach ( $data as $i => $row ) {
			$changed = ( $hashes[ $i ] ?? '' ) !== CanonicalSerializer::row_hash( $row );
			if ( $changed && ( null === $batch_start || $batch_start + count( $batch ) === $i ) && count( $batch ) < 500 ) {
				$batch_start = $batch_start ?? $i;
				$batch[]     = $row;
				continue;
			}
			if ( $batch ) {
				TableRow::upsert_batch( $id, (int) $batch_start, $batch );
				$batch       = array();
				$batch_start = null;
			}
			if ( $changed ) {
				$batch_start = $i;
				$batch       = array( $row );
			}
		}
		if ( $batch ) {
			TableRow::upsert_batch( $id, (int) $batch_start, $batch );
		}
	}

	/** @param array<int, array<int, string>> $rows */
	private function col_count( array $rows ): int {
		return $rows ? count( reset( $rows ) ) : 0;
	}
}
