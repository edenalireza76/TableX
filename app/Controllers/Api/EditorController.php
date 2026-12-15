<?php
/**
 * Editor endpoints:
 * POST /tables                              create {title, rows, cols, data?}
 * GET  /tables/{id}                         full editable payload
 * PUT  /tables/{id}                         save {version, title, description, caption, data, settings}
 * POST /tables/{id}/preview                 render unsaved state (shared renderer)
 * POST /tables/{id}/duplicate
 * GET  /tables/{id}/revisions
 * POST /tables/{id}/revisions/{rev}/restore {version}
 * GET  /tables/{id}/export                  CSV
 *
 * @package Tablix
 */

namespace Tablix\Controllers\Api;

use Tablix\Services\Editor\TableEditor;

defined( 'ABSPATH' ) || exit;

final class EditorController extends RestController {

	private TableEditor $editor;

	public function __construct( TableEditor $editor ) {
		$this->editor = $editor;
	}

	public function routes(): void {
		$this->route(
			'/tables',
			'POST',
			array( $this, 'create' ),
			array(
				'title' => array( 'type' => 'string', 'default' => '' ),
				'rows'  => array( 'type' => 'integer', 'default' => 3, 'minimum' => 1, 'maximum' => 1000 ),
				'cols'  => array( 'type' => 'integer', 'default' => 3, 'minimum' => 1, 'maximum' => 100 ),
				'data'   => array( 'type' => 'array', 'default' => array() ),
				'preset' => array( 'type' => 'string', 'default' => '' ),
			)
		);
		$this->route( '/tables/(?P<id>\d+)', 'GET', array( $this, 'show' ) );
		$this->route(
			'/tables/(?P<id>\d+)',
			'PUT',
			array( $this, 'update' ),
			array(
				'version'  => array( 'type' => 'string', 'required' => true ),
				'data'     => array( 'type' => 'array', 'required' => true ),
				'settings' => array( 'type' => 'object', 'default' => array() ),
			)
		);
		$this->route( '/tables/(?P<id>\d+)/preview', 'POST', array( $this, 'preview' ) );
		$this->route( '/tables/(?P<id>\d+)/duplicate', 'POST', array( $this, 'duplicate' ) );
		$this->route( '/tables/(?P<id>\d+)/revisions', 'GET', array( $this, 'revisions' ) );
		$this->route(
			'/tables/(?P<id>\d+)/revisions/(?P<rev>\d+)/restore',
			'POST',
			array( $this, 'restore' ),
			array( 'version' => array( 'type' => 'string', 'required' => true ) )
		);
		$this->route( '/tables/(?P<id>\d+)/export', 'GET', array( $this, 'export' ) );
	}

	/** @return mixed */
	public function create( \WP_REST_Request $request ) {
		return $this->editor->create(
			array(
				'title' => (string) $request['title'],
				'rows'  => (int) $request['rows'],
				'cols'  => (int) $request['cols'],
				'data'   => (array) $request['data'],
				'preset' => (string) $request['preset'],
			)
		);
	}

	/** @return mixed */
	public function show( \WP_REST_Request $request ) {
		return $this->editor->get( (int) $request['id'] );
	}

	/** @return mixed */
	public function update( \WP_REST_Request $request ) {
		return $this->editor->save( (int) $request['id'], $this->payload( $request ) );
	}

	/** @return mixed */
	public function preview( \WP_REST_Request $request ) {
		$html = $this->editor->preview( (int) $request['id'], $this->payload( $request ) );
		return is_wp_error( $html ) ? $html : array( 'html' => $html );
	}

	/** @return mixed */
	public function duplicate( \WP_REST_Request $request ) {
		return $this->editor->duplicate( (int) $request['id'] );
	}

	/** @return mixed */
	public function revisions( \WP_REST_Request $request ) {
		return $this->editor->revisions( (int) $request['id'] );
	}

	/** @return mixed */
	public function restore( \WP_REST_Request $request ) {
		return $this->editor->restore( (int) $request['id'], (int) $request['rev'], (string) $request['version'] );
	}

	/** @return mixed */
	public function export( \WP_REST_Request $request ) {
		return $this->editor->export_csv( (int) $request['id'] );
	}

	/** @return array<string, mixed> */
	private function payload( \WP_REST_Request $request ): array {
		return array(
			'version'     => (string) $request['version'],
			'title'       => (string) $request['title'],
			'description' => (string) $request['description'],
			'caption'     => (string) $request['caption'],
			'data'        => $request['data'],
			'settings'    => (array) $request['settings'],
			'design'      => is_array( $request['design'] ) ? $request['design'] : null,
		);
	}
}
