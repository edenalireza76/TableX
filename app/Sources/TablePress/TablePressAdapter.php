<?php
/**
 * Read-only adapter for TablePress.
 *
 * Verified against TablePress 3.5.1 source (models/model-table.php, model-post.php):
 * - Option `tablepress_tables`: {"last_id":int,"table_post":{"<table id>":<post id>}}
 * - CPT `tablepress_table` (filter `tablepress_post_type`):
 *   post_title = name, post_excerpt = description, post_content = JSON 2D array
 *   of cell strings, post_author, post_modified.
 * - Post meta `_tablepress_table_options`    = JSON object of table options.
 * - Post meta `_tablepress_table_visibility` = JSON {"rows":[1|0…],"columns":[1|0…]}.
 *
 * Strategy:
 * 1. Official API `TablePress::$model_table->load( $id, true, true )` when the
 *    plugin is active (preferred).
 * 2. Otherwise a direct read-only path (get_option / get_post / get_post_meta)
 *    so tables can be migrated even after TablePress is deactivated.
 * Nothing in this class writes to TablePress data.
 *
 * @package TableX
 */

namespace TableX\Sources\TablePress;

use TableX\Sources\SourceAdapterInterface;
use TableX\Sources\SourceTable;

defined( 'ABSPATH' ) || exit;

final class TablePressAdapter implements SourceAdapterInterface {

	public const TYPE = 'tablepress';

	public const OPTION_TABLES   = 'tablepress_tables';
	public const OPTION_PLUGIN   = 'tablepress_plugin_options';
	public const META_OPTIONS    = '_tablepress_table_options';
	public const META_VISIBILITY = '_tablepress_table_visibility';

	public function type(): string {
		return self::TYPE;
	}

	public function label(): string {
		return 'TablePress';
	}

	public function is_plugin_active(): bool {
		return class_exists( '\TablePress' );
	}

	public function is_available(): bool {
		return count( $this->table_post_map() ) > 0;
	}

	public function post_type(): string {
		return (string) apply_filters( 'tablepress_post_type', 'tablepress_table' ); // Mirror TablePress' own filter.
	}

	/** @return array<string, mixed> */
	public function environment(): array {
		$version      = '';
		$scheme       = '';
		$plugin_store = $this->decode_option( get_option( self::OPTION_PLUGIN, '' ) );

		if ( $this->is_plugin_active() && defined( 'TablePress::version' ) ) {
			$version = (string) constant( 'TablePress::version' );
			$scheme  = defined( 'TablePress::table_scheme_version' ) ? (string) constant( 'TablePress::table_scheme_version' ) : '';
		} else {
			// Best effort when inactive: TablePress stores its own version in plugin options.
			foreach ( array( 'tablepress_version', 'prev_tablepress_version' ) as $key ) {
				if ( ! empty( $plugin_store[ $key ] ) ) {
					$version = (string) $plugin_store[ $key ];
					break;
				}
			}
			if ( isset( $plugin_store['table_scheme_db_version'] ) ) {
				$scheme = (string) $plugin_store['table_scheme_db_version'];
			}
		}

		return array(
			'type'           => self::TYPE,
			'label'          => $this->label(),
			'available'      => $this->is_available(),
			'plugin_active'  => $this->is_plugin_active(),
			'api_available'  => null !== $this->api_model(),
			'version'        => $version ? $version : 'unknown',
			'table_scheme'   => $scheme ? $scheme : 'unknown',
			'table_count'    => count( $this->table_post_map() ),
			'read_method'    => null !== $this->api_model() ? 'api' : 'direct-readonly',
		);
	}

	/** @return array<int, array<string, mixed>> */
	public function list_tables(): array {
		$map = $this->table_post_map();
		if ( ! $map ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'              => $this->post_type(),
				'post__in'               => array_values( $map ),
				'post_status'            => 'any',
				'numberposts'            => -1,
				'orderby'                => 'post__in',
				'suppress_filters'       => true,
				'update_post_term_cache' => false,
			)
		);
		$by_id = array();
		foreach ( $posts as $post ) {
			$by_id[ (int) $post->ID ] = $post;
		}

		$list = array();
		foreach ( $map as $table_id => $post_id ) {
			$post = $by_id[ $post_id ] ?? null;
			if ( ! $post ) {
				$list[] = array(
					'id'      => (string) $table_id,
					'post_id' => $post_id,
					'name'    => '',
					'rows'    => 0,
					'cols'    => 0,
					'bytes'   => 0,
					'error'   => 'missing_post',
				);
				continue;
			}
			$dims   = $this->dimensions( $post );
			$list[] = array(
				'id'       => (string) $table_id,
				'post_id'  => $post_id,
				'name'     => (string) $post->post_title,
				'rows'     => $dims['rows'],
				'cols'     => $dims['cols'],
				'bytes'    => strlen( (string) $post->post_content ),
				'modified' => (string) $post->post_modified_gmt,
				'error'    => $dims['error'],
			);
		}
		return $list;
	}

	/** @return SourceTable|\WP_Error */
	public function load( string $source_id ) {
		$map = $this->table_post_map();
		if ( ! isset( $map[ $source_id ] ) ) {
			return new \WP_Error( 'tablex_source_not_found', sprintf( /* translators: %s: table ID */ __( 'TablePress table "%s" was not found.', 'tablex' ), $source_id ), array( 'status' => 404 ) );
		}
		$post_id  = (int) $map[ $source_id ];
		$warnings = array();
		$api      = $this->api_model();
		$table    = null;

		if ( $api ) {
			$loaded = $api->load( $source_id, true, true );
			if ( is_wp_error( $loaded ) ) {
				$warnings[] = 'api_load_failed: ' . $loaded->get_error_message() . ' — fell back to direct read-only path.';
			} else {
				$table = $loaded;
			}
		} else {
			$warnings[] = 'TablePress API not available (plugin inactive) — data read through the direct read-only adapter.';
		}

		$direct = $this->load_direct( $post_id );
		if ( is_wp_error( $direct ) ) {
			return $direct;
		}

		if ( null === $table ) {
			$table = $direct;
		} elseif ( ! empty( $table['is_corrupted'] ) ) {
			return new \WP_Error( 'tablex_source_corrupted', __( 'TablePress reports this table as corrupted (invalid JSON). It cannot be imported without data loss.', 'tablex' ), array( 'status' => 422 ) );
		} elseif ( (array) $table['data'] !== $direct['data'] ) {
			// API and stored data should be identical; surface any difference.
			$warnings[] = 'API data differs from stored post_content; the API version was used.';
		}

		$options    = is_array( $table['options'] ?? null ) ? $table['options'] : array();
		$visibility = is_array( $table['visibility'] ?? null ) ? $table['visibility'] : array();

		// Structural sanity checks (non-fatal, data is still imported verbatim).
		$data  = (array) $table['data'];
		$rows  = count( $data );
		$cols  = $rows ? count( (array) reset( $data ) ) : 0;
		foreach ( $data as $i => $row ) {
			if ( count( (array) $row ) !== $cols ) {
				$warnings[] = sprintf( 'Row %d has %d cells, expected %d (ragged table).', $i + 1, count( (array) $row ), $cols );
				break;
			}
		}
		if ( isset( $visibility['rows'] ) && count( (array) $visibility['rows'] ) !== $rows ) {
			$warnings[] = 'Row visibility length does not match the number of rows.';
		}
		if ( isset( $visibility['columns'] ) && count( (array) $visibility['columns'] ) !== $cols ) {
			$warnings[] = 'Column visibility length does not match the number of columns.';
		}

		return new SourceTable(
			array(
				'source_type' => self::TYPE,
				'source_id'   => $source_id,
				'post_id'     => $post_id,
				'title'       => (string) ( $table['name'] ?? '' ),
				'description' => (string) ( $table['description'] ?? '' ),
				'author_id'   => (int) ( $table['author'] ?? 0 ),
				'modified'    => (string) ( $table['last_modified'] ?? '' ),
				'data'        => $data,
				'options'     => $options,
				'visibility'  => $visibility,
				'warnings'    => $warnings,
				'meta'        => array(
					'shortcode'        => sprintf( '[table id=%s /]', $source_id ),
					'read_method'      => $api ? 'api' : 'direct-readonly',
					'source_version'   => $this->environment()['version'],
					'raw_options_meta' => $direct['options'],
				),
			)
		);
	}

	/** @return array{settings: array<string, mixed>, unmapped: string[]} */
	public function map_settings( SourceTable $table ): array {
		return OptionsMapper::map( $table->options, $table->visibility );
	}

	/* ------------------------------------------------------------------ */

	/** @return object|null TablePress_Table_Model when available. */
	private function api_model() {
		if ( ! $this->is_plugin_active() ) {
			return null;
		}
		if ( isset( \TablePress::$model_table ) && is_object( \TablePress::$model_table ) ) {
			return \TablePress::$model_table;
		}
		if ( method_exists( '\TablePress', 'load_model' ) ) {
			$model = \TablePress::load_model( 'table' );
			return is_object( $model ) && method_exists( $model, 'load' ) ? $model : null;
		}
		return null;
	}

	/**
	 * Table ID → post ID, natural-sorted like TablePress.
	 *
	 * @return array<string, int>
	 */
	public function table_post_map(): array {
		$option = $this->decode_option( get_option( self::OPTION_TABLES, '' ) );
		$map    = array();
		foreach ( (array) ( $option['table_post'] ?? array() ) as $table_id => $post_id ) {
			$map[ (string) $table_id ] = (int) $post_id;
		}
		uksort( $map, 'strnatcasecmp' );
		return $map;
	}

	/**
	 * Direct, read-only load. Mirrors TablePress' _post_to_table().
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function load_direct( int $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== $this->post_type() ) {
			return new \WP_Error( 'tablex_source_missing_post', __( 'The TablePress post for this table is missing.', 'tablex' ), array( 'status' => 404 ) );
		}
		$data = json_decode( (string) $post->post_content, true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'tablex_source_corrupted', sprintf( /* translators: %s: JSON error */ __( 'Table data is not valid JSON (%s). Nothing was imported.', 'tablex' ), json_last_error_msg() ), array( 'status' => 422 ) );
		}
		return array(
			'name'          => (string) $post->post_title,
			'description'   => (string) $post->post_excerpt,
			'author'        => (int) $post->post_author,
			'last_modified' => (string) $post->post_modified,
			'data'          => $data,
			'options'       => $this->decode_option( get_post_meta( $post_id, self::META_OPTIONS, true ) ),
			'visibility'    => $this->decode_option( get_post_meta( $post_id, self::META_VISIBILITY, true ) ),
		);
	}

	/**
	 * @param \WP_Post $post
	 * @return array{rows:int, cols:int, error:string}
	 */
	private function dimensions( $post ): array {
		$key    = 'tablex_tp_dims_' . $post->ID . '_' . md5( (string) $post->post_modified_gmt );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$data   = json_decode( (string) $post->post_content, true );
		$result = is_array( $data )
			? array(
				'rows'  => count( $data ),
				'cols'  => $data ? count( (array) reset( $data ) ) : 0,
				'error' => '',
			)
			: array(
				'rows'  => 0,
				'cols'  => 0,
				'error' => 'corrupted_json',
			);
		set_transient( $key, $result, WEEK_IN_SECONDS );
		return $result;
	}

	/**
	 * TablePress stores options as JSON strings; tolerate arrays too.
	 *
	 * @param mixed $value
	 * @return array<string, mixed>
	 */
	private function decode_option( $value ): array {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && '' !== $value ) {
			$decoded = json_decode( $value, true );
			return is_array( $decoded ) ? $decoded : array();
		}
		return array();
	}
}
