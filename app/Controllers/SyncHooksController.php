<?php
/**
 * Listens to TablePress events (verified in TablePress 3.5.1 model-table.php)
 * and schedules auto-sync. Only reads; never writes TablePress data.
 *
 * @package Tablix
 */

namespace Tablix\Controllers;

use Tablix\Core\Controller;
use Tablix\Core\Loader;
use Tablix\Models\SyncLog;
use Tablix\Models\TableSource;
use Tablix\Services\Sync\SyncManager;
use Tablix\Sources\TablePress\TablePressAdapter;

defined( 'ABSPATH' ) || exit;

final class SyncHooksController implements Controller {

	private SyncManager $sync;

	public function __construct( SyncManager $sync ) {
		$this->sync = $sync;
	}

	public function register( Loader $loader ): void {
		$loader->action( 'tablepress_event_saved_table', array( $this, 'on_saved' ), 20, 1 );
		$loader->action( 'tablepress_event_deleted_table', array( $this, 'on_deleted' ), 20, 1 );
		$loader->action( 'tablepress_event_changed_table_id', array( $this, 'on_id_changed' ), 20, 2 );
		$loader->action( 'tablix_auto_sync', array( $this->sync, 'auto_sync' ), 10, 2 );
	}

	/**
	 * @param string|int $table_id
	 */
	public function on_saved( $table_id ): void {
		$link = TableSource::for_source( TablePressAdapter::TYPE, (string) $table_id );
		if ( $link && TableSource::SYNC_AUTO === $link->sync_mode ) {
			// Deferred so the save request is not slowed down and TablePress has finished writing.
			$this->sync->schedule( TablePressAdapter::TYPE, (string) $table_id, 5 );
		}
	}

	/**
	 * Source deleted: keep the Tablix table (it is independent), mark the link orphaned.
	 *
	 * @param string|int $table_id
	 */
	public function on_deleted( $table_id ): void {
		$link = TableSource::for_source( TablePressAdapter::TYPE, (string) $table_id );
		if ( $link ) {
			$link->update(
				array(
					'status'     => TableSource::STATUS_ORPHANED,
					'updated_at' => TableSource::now(),
				)
			);
			SyncLog::log( 'source_deleted', 'TablePress table deleted; Tablix copy kept.', (int) $link->table_id, $link->id(), 'warning' );
		}
	}

	/**
	 * @param string|int $new_id
	 * @param string|int $old_id
	 */
	public function on_id_changed( $new_id, $old_id ): void {
		$link = TableSource::for_source( TablePressAdapter::TYPE, (string) $old_id );
		if ( $link ) {
			$link->update(
				array(
					'source_id'  => (string) $new_id,
					'updated_at' => TableSource::now(),
				)
			);
			SyncLog::log( 'source_id_changed', sprintf( 'TablePress ID %s → %s', $old_id, $new_id ), (int) $link->table_id, $link->id() );
		}
	}
}
