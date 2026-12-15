<?php
/**
 * Manual + automatic sync with conflict detection.
 *
 * Change detection uses two fingerprints stored on the source link at the last
 * successful import/sync:
 * - last_source_checksum: full source fingerprint (content + options + texts)
 * - last_target_checksum: content checksum of the TableX rows
 * If both sides changed since, it is a conflict and nothing is overwritten
 * until the user picks a resolution:
 * - take_source: replace TableX content with source content (a revision is
 *   saved first; design settings are always kept)
 * - keep_tablex: keep TableX content and acknowledge the current source state
 *
 * @package TableX
 */

namespace TableX\Services\Sync;

use TableX\Models\ImportJob;
use TableX\Models\SyncLog;
use TableX\Models\TableRow;
use TableX\Models\TableSource;
use TableX\Services\Import\CanonicalSerializer;
use TableX\Services\Import\ImportManager;
use TableX\Sources\SourceRegistry;

defined( 'ABSPATH' ) || exit;

final class SyncManager {

	public const RESOLUTION_TAKE_SOURCE = 'take_source';
	public const RESOLUTION_KEEP_TABLEX = 'keep_tablex';

	private SourceRegistry $sources;

	private ImportManager $import;

	public function __construct( SourceRegistry $sources, ImportManager $import ) {
		$this->sources = $sources;
		$this->import  = $import;
	}

	/**
	 * @return array{state:string, source_changed:bool, target_changed:bool}|\WP_Error
	 */
	public function detect( TableSource $link ) {
		$adapter = $this->sources->get( (string) $link->source_type );
		if ( ! $adapter ) {
			return new \WP_Error( 'tablex_unknown_source', __( 'Unknown source type.', 'tablex' ), array( 'status' => 400 ) );
		}
		$source = $adapter->load( (string) $link->source_id );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$source_changed = $source->full_checksum() !== (string) $link->last_source_checksum;
		$target_sum     = CanonicalSerializer::content_checksum( array_values( TableRow::matrix( (int) $link->table_id ) ) );
		$target_changed = $target_sum !== (string) $link->last_target_checksum;

		if ( $source_changed && $target_changed ) {
			$state = 'conflict';
		} elseif ( $source_changed ) {
			$state = 'source_changed';
		} elseif ( $target_changed ) {
			$state = 'target_changed';
		} else {
			$state = 'unchanged';
		}
		return array(
			'state'          => $state,
			'source_changed' => $source_changed,
			'target_changed' => $target_changed,
		);
	}

	/**
	 * Start a sync for a TableX table.
	 *
	 * @return array<string, mixed>|\WP_Error ['action' => 'job'|'none'|'acknowledged', 'job' => …]
	 */
	public function start( int $table_id, string $resolution = '', bool $force = false ) {
		$link = TableSource::first( array( 'table_id' => $table_id ) );
		if ( ! $link ) {
			return new \WP_Error( 'tablex_not_linked', __( 'This table is not linked to a source.', 'tablex' ), array( 'status' => 400 ) );
		}
		$state = $this->detect( $link );
		if ( is_wp_error( $state ) ) {
			if ( 'tablex_source_not_found' === $state->get_error_code() || 'tablex_source_missing_post' === $state->get_error_code() ) {
				$link->update(
					array(
						'status'     => TableSource::STATUS_ORPHANED,
						'updated_at' => TableSource::now(),
					)
				);
			}
			return $state;
		}

		if ( 'unchanged' === $state['state'] && ! $force ) {
			return array(
				'action' => 'none',
				'state'  => $state,
			);
		}

		if ( 'conflict' === $state['state'] || ( 'target_changed' === $state['state'] && ! $force ) ) {
			if ( self::RESOLUTION_KEEP_TABLEX === $resolution ) {
				return $this->acknowledge( $link, $state );
			}
			if ( self::RESOLUTION_TAKE_SOURCE !== $resolution ) {
				$link->update(
					array(
						'status'     => TableSource::STATUS_CONFLICT,
						'updated_at' => TableSource::now(),
					)
				);
				SyncLog::log( 'sync_conflict', 'Source and TableX both changed; waiting for user decision.', $table_id, $link->id(), 'warning', $state );
				return new \WP_Error(
					'tablex_sync_conflict',
					__( 'Both the source and the TableX copy changed. Choose which content to keep.', 'tablex' ),
					array(
						'status' => 409,
						'state'  => $state,
					)
				);
			}
		}

		$job = $this->import->create_job( (string) $link->source_type, (string) $link->source_id, ImportManager::MODE_SYNC );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		return array(
			'action' => 'job',
			'state'  => $state,
			'job'    => $job->to_public(),
		);
	}

	/**
	 * @param array<string, mixed> $state
	 * @return array<string, mixed>
	 */
	private function acknowledge( TableSource $link, array $state ): array {
		$adapter = $this->sources->get( (string) $link->source_type );
		$source  = $adapter ? $adapter->load( (string) $link->source_id ) : null;
		$changes = array(
			'status'               => TableSource::STATUS_LINKED,
			'last_target_checksum' => CanonicalSerializer::content_checksum( array_values( TableRow::matrix( (int) $link->table_id ) ) ),
			'updated_at'           => TableSource::now(),
		);
		if ( $source && ! is_wp_error( $source ) ) {
			$changes['last_source_checksum'] = $source->full_checksum();
		}
		$link->update( $changes );
		SyncLog::log( 'sync_conflict_resolved', 'Kept TableX content.', (int) $link->table_id, $link->id() );
		return array(
			'action' => 'acknowledged',
			'state'  => $state,
		);
	}

	/**
	 * Background auto-sync for one source (cron / Action Scheduler).
	 * Conflicts are never auto-resolved.
	 */
	public function auto_sync( string $source_type, string $source_id ): void {
		$link = TableSource::for_source( $source_type, $source_id );
		if ( ! $link || TableSource::SYNC_AUTO !== $link->sync_mode ) {
			return;
		}
		$result = $this->start( (int) $link->table_id );
		if ( is_wp_error( $result ) || 'job' !== ( $result['action'] ?? '' ) ) {
			return;
		}
		$job = $this->import->run( (int) $result['job']['id'] );
		if ( ! is_wp_error( $job ) && ! $job->is_finished() ) {
			// Out of time budget: continue in a follow-up event.
			$this->schedule( $source_type, $source_id, 30 );
		} elseif ( ! is_wp_error( $job ) && ImportJob::STATUS_FAILED === $job->status ) {
			SyncLog::log( 'auto_sync_failed', (string) $job->error_message, (int) $link->table_id, $link->id(), 'error' );
		}
	}

	public function schedule( string $source_type, string $source_id, int $delay = 5 ): void {
		$args = array( $source_type, $source_id );
		if ( function_exists( 'as_enqueue_async_action' ) && 0 === $delay ) {
			as_enqueue_async_action( 'tablex_auto_sync', $args, 'tablex' );
			return;
		}
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( ! as_has_scheduled_action( 'tablex_auto_sync', $args, 'tablex' ) ) {
				as_schedule_single_action( time() + $delay, 'tablex_auto_sync', $args, 'tablex' );
			}
			return;
		}
		if ( ! wp_next_scheduled( 'tablex_auto_sync', $args ) ) {
			wp_schedule_single_event( time() + $delay, 'tablex_auto_sync', $args );
		}
	}
}
