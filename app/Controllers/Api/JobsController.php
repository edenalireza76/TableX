<?php
/**
 * Import jobs:
 * GET  /jobs                 unfinished jobs (for resume)
 * POST /jobs                 {source_type, source_id, sync_mode}
 * GET  /jobs/{id}
 * POST /jobs/{id}/step       advance one unit of work
 * POST /jobs/{id}/cancel
 * POST /jobs/{id}/retry
 *
 * @package Tablix
 */

namespace Tablix\Controllers\Api;

use Tablix\Models\ImportJob;
use Tablix\Services\Import\ImportManager;

defined( 'ABSPATH' ) || exit;

final class JobsController extends RestController {

	private ImportManager $import;

	public function __construct( ImportManager $import ) {
		$this->import = $import;
	}

	public function routes(): void {
		$this->route( '/jobs', 'GET', array( $this, 'index' ) );
		$this->route(
			'/jobs',
			'POST',
			array( $this, 'create' ),
			array(
				'source_type' => array(
					'type'              => 'string',
					'default'           => 'tablepress',
					'sanitize_callback' => 'sanitize_key',
				),
				'source_id'   => array(
					'type'     => 'string',
					'required' => true,
					'pattern'  => '^[A-Za-z0-9_-]+$',
				),
				'sync_mode'   => array(
					'type'    => 'string',
					'default' => 'none',
					'enum'    => array( 'none', 'manual', 'auto' ),
				),
			)
		);
		$this->route( '/jobs/(?P<id>\d+)', 'GET', array( $this, 'show' ) );
		$this->route( '/jobs/(?P<id>\d+)/step', 'POST', array( $this, 'step' ) );
		$this->route( '/jobs/(?P<id>\d+)/cancel', 'POST', array( $this, 'cancel' ) );
		$this->route( '/jobs/(?P<id>\d+)/retry', 'POST', array( $this, 'retry' ) );
	}

	/** @return array<int, array<string, mixed>> */
	public function index(): array {
		$jobs = ImportJob::where( array( 'status' => array( ImportJob::STATUS_PENDING, ImportJob::STATUS_RUNNING ) ), 'id ASC', 200 );
		return array_map(
			static function ( ImportJob $job ) {
				return $job->to_public();
			},
			$jobs
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	public function create( \WP_REST_Request $request ) {
		$job = $this->import->create_job(
			(string) $request['source_type'],
			(string) $request['source_id'],
			ImportManager::MODE_IMPORT,
			array( 'sync_mode' => (string) $request['sync_mode'] )
		);
		return is_wp_error( $job ) ? $job : $job->to_public();
	}

	/** @return array<string, mixed>|\WP_Error */
	public function show( \WP_REST_Request $request ) {
		$job = ImportJob::find( (int) $request['id'] );
		return $job ? $job->to_public() : new \WP_Error( 'tablix_job_not_found', __( 'Import job not found.', 'tablix' ), array( 'status' => 404 ) );
	}

	/** @return array<string, mixed>|\WP_Error */
	public function step( \WP_REST_Request $request ) {
		$job = $this->import->step( (int) $request['id'] );
		return is_wp_error( $job ) ? $job : $job->to_public();
	}

	/** @return array<string, mixed>|\WP_Error */
	public function cancel( \WP_REST_Request $request ) {
		$job = $this->import->cancel( (int) $request['id'] );
		return is_wp_error( $job ) ? $job : $job->to_public();
	}

	/** @return array<string, mixed>|\WP_Error */
	public function retry( \WP_REST_Request $request ) {
		$job = $this->import->retry( (int) $request['id'] );
		return is_wp_error( $job ) ? $job : $job->to_public();
	}
}
