<?php
/**
 * Resumable, staged, validated import/sync engine.
 *
 * Pipeline per job (each call to step() advances one unit of work):
 *   init     → read source, fingerprint it, create a hidden staging table
 *   rows     → copy rows in batches (idempotent upserts, one transaction per batch)
 *   settings → write content/source settings to the staging table
 *   validate → compare source vs staging (structure, cells, checksums, settings)
 *   finalize → verified/warning: publish (import) or swap into target (sync),
 *              atomically; partial/failed: quarantine staging, job fails.
 *
 * If the source changes while a job runs, the job restarts from scratch so a
 * mixed old/new copy can never be published.
 *
 * @package TableX
 */

namespace TableX\Services\Import;

use TableX\Database\Transaction;
use TableX\Models\ImportJob;
use TableX\Models\SyncLog;
use TableX\Models\Table;
use TableX\Models\TableRevision;
use TableX\Models\TableRow;
use TableX\Models\TableSetting;
use TableX\Models\TableSource;
use TableX\Sources\SourceAdapterInterface;
use TableX\Sources\SourceRegistry;
use TableX\Sources\SourceTable;

defined( 'ABSPATH' ) || exit;

final class ImportManager {

	public const MODE_IMPORT = 'import';
	public const MODE_SYNC   = 'sync';

	private const MAX_RESTARTS = 3;

	private SourceRegistry $sources;

	private Validator $validator;

	public function __construct( SourceRegistry $sources, Validator $validator ) {
		$this->sources   = $sources;
		$this->validator = $validator;
	}

	/**
	 * @param array<string, mixed> $args sync_mode, target_table_id
	 * @return ImportJob|\WP_Error
	 */
	public function create_job( string $source_type, string $source_id, string $mode = self::MODE_IMPORT, array $args = array() ) {
		$adapter = $this->sources->get( $source_type );
		if ( ! $adapter ) {
			return new \WP_Error( 'tablex_unknown_source', __( 'Unknown source type.', 'tablex' ), array( 'status' => 400 ) );
		}

		$active = ImportJob::active_for( $source_type, $source_id );
		if ( $active ) {
			return $active; // Resume instead of duplicating.
		}

		$link = TableSource::for_source( $source_type, $source_id );
		if ( self::MODE_IMPORT === $mode && $link ) {
			return new \WP_Error(
				'tablex_already_imported',
				__( 'This table has already been imported. Use sync to update it.', 'tablex' ),
				array(
					'status'   => 409,
					'table_id' => (int) $link->table_id,
				)
			);
		}
		if ( self::MODE_SYNC === $mode && ! $link ) {
			return new \WP_Error( 'tablex_not_linked', __( 'This table is not linked to a source.', 'tablex' ), array( 'status' => 400 ) );
		}

		$sync_mode = (string) ( $args['sync_mode'] ?? TableSource::SYNC_NONE );
		if ( ! TableSource::valid_sync_mode( $sync_mode ) ) {
			$sync_mode = TableSource::SYNC_NONE;
		}

		$now = ImportJob::now();
		return ImportJob::create(
			array(
				'source_type'     => $source_type,
				'source_id'       => $source_id,
				'mode'            => $mode,
				'sync_mode'       => $link ? (string) $link->sync_mode : $sync_mode,
				'status'          => ImportJob::STATUS_PENDING,
				'stage'           => 'init',
				'result'          => '',
				'target_table_id' => $link ? (int) $link->table_id : 0,
				'batch_size'      => max( 10, (int) apply_filters( 'tablex_import_batch_size', 200 ) ),
				'report'          => '{}',
				'error_message'   => '',
				'created_by'      => get_current_user_id(),
				'created_at'      => $now,
				'updated_at'      => $now,
			)
		);
	}

	/**
	 * Advance a job by one unit of work.
	 *
	 * @return ImportJob|\WP_Error
	 */
	public function step( int $job_id ) {
		$job = ImportJob::find( $job_id );
		if ( ! $job ) {
			return new \WP_Error( 'tablex_job_not_found', __( 'Import job not found.', 'tablex' ), array( 'status' => 404 ) );
		}
		if ( $job->is_finished() ) {
			return $job;
		}
		if ( ! $job->acquire_lock() ) {
			return $job; // Another request is working on it; caller just polls again.
		}

		try {
			$adapter = $this->sources->get( (string) $job->source_type );
			if ( ! $adapter ) {
				throw new \RuntimeException( esc_html( 'Source adapter is not available.' ) );
			}
			$source = $adapter->load( (string) $job->source_id );
			if ( is_wp_error( $source ) ) {
				throw new \RuntimeException( esc_html( $source->get_error_message() ) );
			}

			if ( 'init' !== $job->stage && $source->full_checksum() !== $job->source_checksum ) {
				$this->restart( $job, 'Source table changed during import; restarting.' );
			} else {
				$this->run_stage( $job, $adapter, $source );
			}
		} catch ( \Throwable $e ) {
			$this->fail( $job, $e->getMessage() );
		} finally {
			$job->release_lock();
		}

		return ImportJob::find( $job_id );
	}

	/**
	 * Run a job to completion within a time budget (used by cron/auto-sync).
	 *
	 * @return ImportJob|\WP_Error
	 */
	public function run( int $job_id, int $seconds = 25 ) {
		$deadline = microtime( true ) + $seconds;
		do {
			$job = $this->step( $job_id );
			if ( is_wp_error( $job ) || $job->is_finished() ) {
				return $job;
			}
		} while ( microtime( true ) < $deadline );
		return $job;
	}

	/**
	 * @return ImportJob|\WP_Error
	 */
	public function cancel( int $job_id ) {
		$job = ImportJob::find( $job_id );
		if ( ! $job ) {
			return new \WP_Error( 'tablex_job_not_found', __( 'Import job not found.', 'tablex' ), array( 'status' => 404 ) );
		}
		if ( $job->is_finished() ) {
			return $job;
		}
		$this->discard_staging( $job );
		$job->update(
			array(
				'status'     => ImportJob::STATUS_CANCELLED,
				'updated_at' => ImportJob::now(),
			)
		);
		SyncLog::log( 'import_cancelled', 'Import cancelled by user.', (int) $job->target_table_id );
		return $job;
	}

	/**
	 * Retry a failed or cancelled job as a fresh job.
	 *
	 * @return ImportJob|\WP_Error
	 */
	public function retry( int $job_id ) {
		$job = ImportJob::find( $job_id );
		if ( ! $job ) {
			return new \WP_Error( 'tablex_job_not_found', __( 'Import job not found.', 'tablex' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $job->status, array( ImportJob::STATUS_FAILED, ImportJob::STATUS_CANCELLED ), true ) ) {
			return new \WP_Error( 'tablex_job_not_retryable', __( 'Only failed or cancelled jobs can be retried.', 'tablex' ), array( 'status' => 409 ) );
		}
		$this->discard_staging( $job );
		return $this->create_job( (string) $job->source_type, (string) $job->source_id, (string) $job->mode, array( 'sync_mode' => $job->sync_mode ) );
	}

	/* ------------------------------------------------------------------ */

	private function run_stage( ImportJob $job, SourceAdapterInterface $adapter, SourceTable $source ): void {
		switch ( $job->stage ) {
			case 'init':
				$this->stage_init( $job, $source );
				break;
			case 'rows':
				$this->stage_rows( $job, $source );
				break;
			case 'settings':
				$this->stage_settings( $job, $adapter, $source );
				break;
			case 'validate':
				$this->stage_validate( $job, $adapter, $source );
				break;
			case 'finalize':
				$this->stage_finalize( $job, $source );
				break;
			default:
				throw new \RuntimeException( esc_html( 'Unknown job stage: ' . $job->stage ) );
		}
	}

	private function stage_init( ImportJob $job, SourceTable $source ): void {
		$this->discard_staging( $job );
		$staging = Table::create_new(
			array(
				'title'            => $source->title,
				'description'      => $source->description,
				'status'           => Table::STATUS_STAGING,
				'row_count'        => $source->row_count(),
				'col_count'        => $source->col_count(),
				'content_checksum' => $source->content_checksum(),
				'author_id'        => $source->author_id ? $source->author_id : get_current_user_id(),
			)
		);
		$job->update(
			array(
				'status'           => ImportJob::STATUS_RUNNING,
				'stage'            => $source->row_count() > 0 ? 'rows' : 'settings',
				'staging_table_id' => $staging->id(),
				'total_rows'       => $source->row_count(),
				'processed_rows'   => 0,
				'source_checksum'  => $source->full_checksum(),
				'updated_at'       => ImportJob::now(),
			)
		);
	}

	/**
	 * Copy as many batches as fit in the per-step time budget. The source is
	 * decoded once per step, so packing batches avoids re-reading a large
	 * table for every 200 rows. Each batch is still its own transaction.
	 */
	private function stage_rows( ImportJob $job, SourceTable $source ): void {
		$staging  = (int) $job->staging_table_id;
		$deadline = microtime( true ) + max( 0.0, (float) apply_filters( 'tablex_import_step_seconds', 3.0 ) ); // 0 = one batch per step.

		do {
			$offset = (int) $job->processed_rows;
			$batch  = array_slice( $source->data, $offset, (int) $job->batch_size );
			$next   = $offset + count( $batch );
			$done   = $next >= $source->row_count();

			Transaction::run(
				static function () use ( $staging, $offset, $batch, $job, $next, $done ) {
					TableRow::upsert_batch( $staging, $offset, $batch );
					$job->update(
						array(
							'processed_rows' => $next,
							'stage'          => $done ? 'settings' : 'rows',
							'updated_at'     => ImportJob::now(),
						)
					);
				}
			);
		} while ( ! $done && microtime( true ) < $deadline );
	}

	private function stage_settings( ImportJob $job, SourceAdapterInterface $adapter, SourceTable $source ): void {
		$staging = (int) $job->staging_table_id;
		$mapped  = $adapter->map_settings( $source );

		Transaction::run(
			static function () use ( $staging, $mapped, $source, $job ) {
				TableSetting::delete_where(
					array(
						'table_id' => $staging,
						'scope'    => array( TableSetting::SCOPE_CONTENT, TableSetting::SCOPE_SOURCE ),
					)
				);
				foreach ( $mapped['settings'] as $key => $value ) {
					TableSetting::put( $staging, TableSetting::SCOPE_CONTENT, (string) $key, $value );
				}
				TableSetting::put( $staging, TableSetting::SCOPE_SOURCE, 'options', $source->options );
				TableSetting::put( $staging, TableSetting::SCOPE_SOURCE, 'visibility', $source->visibility );
				TableSetting::put(
					$staging,
					TableSetting::SCOPE_SOURCE,
					'meta',
					array_merge(
						$source->meta,
						array(
							'source_type'     => $source->source_type,
							'source_id'       => $source->source_id,
							'source_post_id'  => $source->post_id,
							'source_author'   => $source->author_id,
							'source_modified' => $source->modified,
							'unmapped'        => $mapped['unmapped'],
						)
					)
				);
				$job->update(
					array(
						'stage'      => 'validate',
						'updated_at' => ImportJob::now(),
					)
				);
			}
		);
	}

	private function stage_validate( ImportJob $job, SourceAdapterInterface $adapter, SourceTable $source ): void {
		$staging = (int) $job->staging_table_id;
		$report  = $this->validator->validate( $source, $staging, $adapter->map_settings( $source ) );
		$result  = (string) $report['status'];

		$report['source'] = array(
			'type'        => $source->source_type,
			'id'          => $source->source_id,
			'title'       => $source->title,
			'rows'        => $source->row_count(),
			'cols'        => $source->col_count(),
			'read_method' => $source->meta['read_method'] ?? '',
			'version'     => $source->meta['source_version'] ?? '',
		);

		if ( in_array( $result, array( ImportJob::RESULT_VERIFIED, ImportJob::RESULT_WARNING ), true ) ) {
			$job->update(
				array(
					'stage'      => 'finalize',
					'result'     => $result,
					'report'     => (string) wp_json_encode( $report ),
					'updated_at' => ImportJob::now(),
				)
			);
			return;
		}

		// Never publish incomplete data: quarantine the staging copy for diagnosis.
		$table = Table::find( $staging );
		if ( $table ) {
			$table->update( array( 'status' => Table::STATUS_QUARANTINE ) );
		}
		$job->update(
			array(
				'status'        => ImportJob::STATUS_FAILED,
				'stage'         => 'done',
				'result'        => $result,
				'report'        => (string) wp_json_encode( $report ),
				'error_message' => sprintf( 'Validation %s: %s', $result, implode( ', ', (array) $report['errors'] ) ),
				'updated_at'    => ImportJob::now(),
			)
		);
		SyncLog::log( 'import_validation_failed', (string) $job->error_message, $staging, 0, 'error', array( 'job' => $job->id() ) );
	}

	private function stage_finalize( ImportJob $job, SourceTable $source ): void {
		$staging_id = (int) $job->staging_table_id;
		$target_id  = (int) $job->target_table_id;
		$checksum   = $source->content_checksum();
		$now        = ImportJob::now();

		$final_id = Transaction::run(
			static function () use ( $job, $source, $staging_id, $target_id, $checksum, $now ) {
				$link = TableSource::for_source( $source->source_type, $source->source_id );

				if ( ImportManager::MODE_IMPORT === $job->mode || ! $target_id || ! Table::find( $target_id ) ) {
					if ( $link && ImportManager::MODE_IMPORT === $job->mode ) {
						throw new \RuntimeException( esc_html( 'Table was imported by another process; duplicate prevented.' ) );
					}
					$staging = Table::find( $staging_id );
					if ( ! $staging ) {
						throw new \RuntimeException( esc_html( 'Staging table disappeared.' ) );
					}
					$staging->update(
						array(
							'status'     => Table::STATUS_PUBLISHED,
							'updated_at' => $now,
						)
					);
					$final = $staging_id;
				} else {
					// Sync: replace content + source scopes of the target; design scope is untouched.
					TableRevision::snapshot( $target_id, 'before_sync' );
					TableRow::delete_where( array( 'table_id' => $target_id ) );
					TableRow::reassign( $staging_id, $target_id );
					TableSetting::replace_scope_from( $staging_id, $target_id, TableSetting::SCOPE_CONTENT );
					TableSetting::replace_scope_from( $staging_id, $target_id, TableSetting::SCOPE_SOURCE );
					$target = Table::find( $target_id );
					$target->update(
						array(
							'title'            => $source->title,
							'description'      => $source->description,
							'row_count'        => $source->row_count(),
							'col_count'        => $source->col_count(),
							'content_checksum' => $checksum,
							'updated_at'       => $now,
						)
					);
					TableSetting::delete_where( array( 'table_id' => $staging_id ) );
					Table::delete_where( array( 'id' => $staging_id ) );
					$final = $target_id;
				}

				$link_data = array(
					'table_id'             => $final,
					'source_post_id'       => $source->post_id,
					'status'               => TableSource::STATUS_LINKED,
					'last_source_checksum' => $source->full_checksum(),
					'last_target_checksum' => $checksum,
					'source_version'       => (string) ( $source->meta['source_version'] ?? '' ),
					'last_synced_at'       => $now,
					'updated_at'           => $now,
				);
				if ( $link ) {
					$link->update( $link_data );
				} else {
					TableSource::create(
						array_merge(
							$link_data,
							array(
								'source_type' => $source->source_type,
								'source_id'   => $source->source_id,
								'sync_mode'   => (string) $job->sync_mode,
								'created_at'  => $now,
							)
						)
					);
				}

				$job->update(
					array(
						'status'           => ImportJob::STATUS_COMPLETED,
						'stage'            => 'done',
						'target_table_id'  => $final,
						'staging_table_id' => 0,
						'updated_at'       => $now,
					)
				);
				return $final;
			}
		);

		SyncLog::log(
			self::MODE_SYNC === $job->mode ? 'sync_completed' : 'import_completed',
			sprintf( '%s %s → TableX #%d (%s)', $source->source_type, $source->source_id, $final_id, $job->result ),
			(int) $final_id
		);
		do_action( 'tablex_table_imported', (int) $final_id, $source, $job );
	}

	private function restart( ImportJob $job, string $reason ): void {
		if ( (int) $job->restarts >= self::MAX_RESTARTS ) {
			$this->fail( $job, 'Source kept changing during import; giving up after ' . self::MAX_RESTARTS . ' restarts.' );
			return;
		}
		$this->discard_staging( $job );
		$job->update(
			array(
				'stage'            => 'init',
				'staging_table_id' => 0,
				'processed_rows'   => 0,
				'restarts'         => (int) $job->restarts + 1,
				'updated_at'       => ImportJob::now(),
			)
		);
		SyncLog::log( 'import_restarted', $reason, (int) $job->target_table_id, 0, 'warning', array( 'job' => $job->id() ) );
	}

	private function fail( ImportJob $job, string $message ): void {
		$staging = (int) $job->staging_table_id;
		if ( $staging ) {
			$table = Table::find( $staging );
			if ( $table && Table::STATUS_STAGING === $table->status ) {
				$table->update( array( 'status' => Table::STATUS_QUARANTINE ) );
			}
		}
		$job->update(
			array(
				'status'        => ImportJob::STATUS_FAILED,
				'stage'         => 'done',
				'result'        => $job->result ? $job->result : ImportJob::RESULT_FAILED,
				'error_message' => $message,
				'updated_at'    => ImportJob::now(),
			)
		);
		SyncLog::log( 'import_failed', $message, (int) $job->target_table_id, 0, 'error', array( 'job' => $job->id() ) );
	}

	/**
	 * Remove a job's staging/quarantined copy. Never touches published tables.
	 */
	private function discard_staging( ImportJob $job ): void {
		$staging = (int) $job->staging_table_id;
		if ( ! $staging ) {
			return;
		}
		$table = Table::find( $staging );
		if ( $table && in_array( $table->status, array( Table::STATUS_STAGING, Table::STATUS_QUARANTINE ), true ) ) {
			Table::purge( $staging );
		}
		if ( $job->id() ) {
			$job->update( array( 'staging_table_id' => 0 ) );
		}
	}
}
