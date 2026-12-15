<?php
/**
 * Tablix tables:
 * GET    /tables
 * DELETE /tables/{id}?confirm=1      deletes the Tablix copy only
 * POST   /tables/{id}/sync           {resolution?: take_source|keep_tablix, force?: bool}
 * POST   /tables/{id}/sync-mode      {mode: none|manual|auto}
 *
 * @package Tablix
 */

namespace Tablix\Controllers\Api;

use Tablix\Models\SyncLog;
use Tablix\Models\Table;
use Tablix\Models\TableSource;
use Tablix\Services\Import\ImportManager;
use Tablix\Services\Sync\SyncManager;

defined( 'ABSPATH' ) || exit;

final class TablesController extends RestController {

	private SyncManager $sync;

	private ImportManager $import;

	public function __construct( SyncManager $sync, ImportManager $import ) {
		$this->sync   = $sync;
		$this->import = $import;
	}

	public function routes(): void {
		$this->route( '/tables', 'GET', array( $this, 'index' ) );
		$this->route(
			'/tables/(?P<id>\d+)',
			'DELETE',
			array( $this, 'destroy' ),
			array(
				'confirm' => array(
					'type'     => 'boolean',
					'required' => true,
				),
			)
		);
		$this->route(
			'/tables/(?P<id>\d+)/sync',
			'POST',
			array( $this, 'sync' ),
			array(
				'resolution' => array(
					'type'    => 'string',
					'default' => '',
					'enum'    => array( '', SyncManager::RESOLUTION_TAKE_SOURCE, SyncManager::RESOLUTION_KEEP_TABLIX ),
				),
				'force'      => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
		$this->route(
			'/tables/(?P<id>\d+)/sync-mode',
			'POST',
			array( $this, 'sync_mode' ),
			array(
				'mode' => array(
					'type'     => 'string',
					'required' => true,
					'enum'     => array( TableSource::SYNC_NONE, TableSource::SYNC_MANUAL, TableSource::SYNC_AUTO ),
				),
			)
		);
	}

	/** @return array<int, array<string, mixed>> */
	public function index(): array {
		$out    = array();
		$tables = Table::where( array( 'status' => Table::STATUS_PUBLISHED ), 'id DESC', 1000 );
		$links  = array();
		$ids    = array_map(
			static function ( Table $t ) {
				return $t->id();
			},
			$tables
		);
		// One query for all links instead of one per table.
		foreach ( TableSource::where( array( 'table_id' => $ids ) ) as $l ) {
			$links[ (int) $l->table_id ] = $l;
		}
		foreach ( $tables as $table ) {
			$link  = $links[ $table->id() ] ?? null;
			$out[] = array(
				'id'          => $table->id(),
				'title'       => (string) $table->title,
				'rows'        => (int) $table->row_count,
				'cols'        => (int) $table->col_count,
				'updated_at'  => (string) $table->updated_at,
				'shortcode'   => sprintf( '[tablix id="%d"]', $table->id() ),
				'source'      => $link ? array(
					'type'           => (string) $link->source_type,
					'id'             => (string) $link->source_id,
					'sync_mode'      => (string) $link->sync_mode,
					'status'         => (string) $link->status,
					'last_synced_at' => (string) $link->last_synced_at,
				) : null,
			);
		}
		return $out;
	}

	/** @return array<string, mixed>|\WP_Error */
	public function destroy( \WP_REST_Request $request ) {
		if ( true !== $request['confirm'] ) {
			return new \WP_Error( 'tablix_confirm_required', __( 'Deletion must be confirmed.', 'tablix' ), array( 'status' => 400 ) );
		}
		$table = Table::find( (int) $request['id'] );
		if ( ! $table ) {
			return new \WP_Error( 'tablix_table_not_found', __( 'Table not found.', 'tablix' ), array( 'status' => 404 ) );
		}
		Table::purge( $table->id() );
		SyncLog::log( 'table_deleted', sprintf( 'Tablix table #%d deleted (source data untouched).', $table->id() ), $table->id() );
		return array(
			'deleted' => true,
			'id'      => $table->id(),
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	public function sync( \WP_REST_Request $request ) {
		return $this->sync->start( (int) $request['id'], (string) $request['resolution'], (bool) $request['force'] );
	}

	/** @return array<string, mixed>|\WP_Error */
	public function sync_mode( \WP_REST_Request $request ) {
		$link = TableSource::first( array( 'table_id' => (int) $request['id'] ) );
		if ( ! $link ) {
			return new \WP_Error( 'tablix_not_linked', __( 'This table is not linked to a source.', 'tablix' ), array( 'status' => 400 ) );
		}
		$link->update(
			array(
				'sync_mode'  => (string) $request['mode'],
				'updated_at' => TableSource::now(),
			)
		);
		return array(
			'id'        => (int) $request['id'],
			'sync_mode' => (string) $link->sync_mode,
		);
	}
}
