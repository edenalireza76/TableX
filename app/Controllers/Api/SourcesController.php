<?php
/**
 * GET /tablix/v1/sources/{type}            detection + table list with import state
 * GET /tablix/v1/sources/{type}/{id}/preview
 *
 * @package Tablix
 */

namespace Tablix\Controllers\Api;

use Tablix\Models\ImportJob;
use Tablix\Models\TableSource;
use Tablix\Sources\SourceRegistry;

defined( 'ABSPATH' ) || exit;

final class SourcesController extends RestController {

	private SourceRegistry $sources;

	public function __construct( SourceRegistry $sources ) {
		$this->sources = $sources;
	}

	public function routes(): void {
		$this->route( '/sources/(?P<type>[a-z0-9_-]+)', 'GET', array( $this, 'index' ) );
		$this->route( '/sources/(?P<type>[a-z0-9_-]+)/(?P<id>[A-Za-z0-9_-]+)/preview', 'GET', array( $this, 'preview' ) );
	}

	/** @return array<string, mixed>|\WP_Error */
	public function index( \WP_REST_Request $request ) {
		$adapter = $this->sources->get( (string) $request['type'] );
		if ( ! $adapter ) {
			return new \WP_Error( 'tablix_unknown_source', __( 'Unknown source type.', 'tablix' ), array( 'status' => 404 ) );
		}

		$tables = $adapter->list_tables();
		$links  = array();
		foreach ( TableSource::where( array( 'source_type' => $adapter->type() ) ) as $link ) {
			$links[ (string) $link->source_id ] = $link;
		}
		$jobs = array();
		foreach ( ImportJob::where( array( 'source_type' => $adapter->type() ), 'id DESC', 500 ) as $job ) {
			$jobs[ (string) $job->source_id ] = $jobs[ (string) $job->source_id ] ?? $job;
		}

		foreach ( $tables as &$table ) {
			$link = $links[ $table['id'] ] ?? null;
			$job  = $jobs[ $table['id'] ] ?? null;

			$table['tablix_table_id'] = $link ? (int) $link->table_id : 0;
			$table['sync_mode']       = $link ? (string) $link->sync_mode : '';
			$table['link_status']     = $link ? (string) $link->status : '';
			$table['last_synced_at']  = $link ? (string) $link->last_synced_at : '';
			$table['last_job']        = $job ? array(
				'id'     => $job->id(),
				'status' => $job->status,
				'result' => $job->result,
				'error'  => $job->error_message,
			) : null;
		}
		unset( $table );

		return array(
			'environment' => $adapter->environment(),
			'tables'      => $tables,
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	public function preview( \WP_REST_Request $request ) {
		$adapter = $this->sources->get( (string) $request['type'] );
		if ( ! $adapter ) {
			return new \WP_Error( 'tablix_unknown_source', __( 'Unknown source type.', 'tablix' ), array( 'status' => 404 ) );
		}
		$table = $adapter->load( (string) $request['id'] );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$mapped = $adapter->map_settings( $table );
		$limit  = (int) apply_filters( 'tablix_preview_rows', 20 );

		return array(
			'id'          => $table->source_id,
			'title'       => $table->title,
			'description' => $table->description,
			'rows'        => $table->row_count(),
			'cols'        => $table->col_count(),
			'checksum'    => $table->content_checksum(),
			'sample'      => array_slice( $table->data, 0, $limit ), // Rendered as escaped text in the admin UI.
			'settings'    => $mapped['settings'],
			'unmapped'    => $mapped['unmapped'],
			'warnings'    => $table->warnings,
			'meta'        => array(
				'shortcode'   => $table->meta['shortcode'] ?? '',
				'read_method' => $table->meta['read_method'] ?? '',
			),
		);
	}
}
