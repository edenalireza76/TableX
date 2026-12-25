<?php
/**
 * Persistent, resumable import/sync job.
 *
 * status: pending | running | completed | failed | cancelled
 * stage:  init → rows → settings → validate → finalize → done
 * result: verified | warning | partial | failed (set after validation)
 *
 * @package TableX
 */

namespace TableX\Models;

defined( 'ABSPATH' ) || exit;

final class ImportJob extends Model {

	public const STATUS_PENDING   = 'pending';
	public const STATUS_RUNNING   = 'running';
	public const STATUS_COMPLETED = 'completed';
	public const STATUS_FAILED    = 'failed';
	public const STATUS_CANCELLED = 'cancelled';

	public const RESULT_VERIFIED = 'verified';
	public const RESULT_WARNING  = 'warning';
	public const RESULT_PARTIAL  = 'partial';
	public const RESULT_FAILED   = 'failed';

	protected static string $table = 'tablex_import_jobs';

	protected static array $columns = array(
		'id'               => 'int',
		'source_type'      => 'string',
		'source_id'        => 'string',
		'mode'             => 'string',
		'sync_mode'        => 'string',
		'status'           => 'string',
		'stage'            => 'string',
		'result'           => 'string',
		'target_table_id'  => 'int',
		'staging_table_id' => 'int',
		'total_rows'       => 'int',
		'processed_rows'   => 'int',
		'batch_size'       => 'int',
		'restarts'         => 'int',
		'source_checksum'  => 'string',
		'report'           => 'string',
		'error_message'    => 'string',
		'locked_until'     => 'string',
		'created_by'       => 'int',
		'created_at'       => 'string',
		'updated_at'       => 'string',
	);

	public function is_finished(): bool {
		return in_array( $this->status, array( self::STATUS_COMPLETED, self::STATUS_FAILED, self::STATUS_CANCELLED ), true );
	}

	/** @return ImportJob|null Unfinished job for a source, if any. */
	public static function active_for( string $type, string $source_id ) {
		return self::first(
			array(
				'source_type' => $type,
				'source_id'   => $source_id,
				'status'      => array( self::STATUS_PENDING, self::STATUS_RUNNING ),
			),
			'id DESC'
		);
	}

	/**
	 * Atomic row-level lock so two requests never process the same job.
	 */
	public function acquire_lock( int $seconds = 120 ): bool {
		global $wpdb;
		$now   = self::now();
		$until = gmdate( 'Y-m-d H:i:s', time() + $seconds );
		$rows  = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->prepare(
				'UPDATE %i SET locked_until = %s WHERE id = %d AND (locked_until IS NULL OR locked_until < %s)',
				self::table_name(),
				$until,
				$this->id(),
				$now
			)
		);
		return 1 === $rows;
	}

	public function release_lock(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET locked_until = NULL WHERE id = %d', self::table_name(), $this->id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
	}

	/** @return array<string, mixed> */
	public function report_data(): array {
		$data = json_decode( (string) $this->report, true );
		return is_array( $data ) ? $data : array();
	}

	/** Public representation for REST. @return array<string, mixed> */
	public function to_public(): array {
		$total = max( 1, (int) $this->total_rows );
		$stage_weights = array(
			'init'     => 0,
			'rows'     => 5,
			'settings' => 85,
			'validate' => 90,
			'finalize' => 97,
			'done'     => 100,
		);
		$progress = $stage_weights[ $this->stage ] ?? 0;
		if ( 'rows' === $this->stage ) {
			$progress = 5 + (int) floor( 80 * min( 1, (int) $this->processed_rows / $total ) );
		}
		return array(
			'id'               => $this->id(),
			'source_type'      => $this->source_type,
			'source_id'        => $this->source_id,
			'mode'             => $this->mode,
			'status'           => $this->status,
			'stage'            => $this->stage,
			'result'           => $this->result,
			'progress'         => $progress,
			'total_rows'       => (int) $this->total_rows,
			'processed_rows'   => (int) $this->processed_rows,
			'target_table_id'  => (int) $this->target_table_id,
			'staging_table_id' => (int) $this->staging_table_id,
			'error'            => (string) $this->error_message,
			'report'           => $this->report_data(),
			'updated_at'       => $this->updated_at,
		);
	}
}
