<?php
/**
 * Design Studio + global settings endpoints (all AJAX via REST):
 * GET    /design/schema                 token groups, presets, site defaults
 * GET    /design/preset-previews        server-rendered preset thumbnails (shared renderer)
 * GET    /tables/{id}/design            stored style + resolved tokens
 * PUT    /tables/{id}/design            {preset, tokens} (autosave)
 * POST   /presets                       {name, tokens}
 * DELETE /presets/{id}
 * GET    /settings, PUT /settings       site-wide options
 *
 * @package Tablix
 */

namespace Tablix\Controllers\Api;

use Tablix\Models\DesignPreset;
use Tablix\Models\Table;
use Tablix\Models\TableSetting;
use Tablix\Services\Design\DesignEngine;
use Tablix\Services\Design\DesignSchema;
use Tablix\Services\Design\Presets;
use Tablix\Services\Render\TableRenderer;

defined( 'ABSPATH' ) || exit;

final class DesignController extends RestController {

	private TableRenderer $renderer;

	public function __construct( TableRenderer $renderer ) {
		$this->renderer = $renderer;
	}

	public function routes(): void {
		$this->route( '/design/schema', 'GET', array( $this, 'schema' ) );
		$this->route( '/design/preset-previews', 'GET', array( $this, 'preset_previews' ) );
		$this->route( '/design/sample', 'POST', array( $this, 'sample' ) );
		$this->route( '/tables/(?P<id>\d+)/design', 'GET', array( $this, 'show' ) );
		$this->route(
			'/tables/(?P<id>\d+)/design',
			'PUT',
			array( $this, 'update' ),
			array(
				'preset' => array( 'type' => 'string', 'default' => '' ),
				'tokens' => array( 'type' => 'object', 'default' => array() ),
			)
		);
		$this->route(
			'/presets',
			'POST',
			array( $this, 'create_preset' ),
			array(
				'name'   => array( 'type' => 'string', 'required' => true, 'minLength' => 1 ),
				'tokens' => array( 'type' => 'object', 'default' => array() ),
			)
		);
		$this->route( '/presets/(?P<id>\d+)', 'DELETE', array( $this, 'delete_preset' ) );
		$this->route( '/settings', 'GET', array( $this, 'get_settings' ) );
		$this->route( '/settings', 'PUT', array( $this, 'update_settings' ) );
	}

	/** @return array<string, mixed> */
	public function schema(): array {
		$presets = array();
		foreach ( Presets::all() as $slug => $p ) {
			$presets[] = array(
				'slug'     => $slug,
				'label'    => $p['label'],
				'custom'   => $p['custom'],
				'id'       => $p['id'],
				'tokens'   => $p['tokens'],
				'resolved' => DesignEngine::resolve( array( 'preset' => $slug ) ),
			);
		}
		return array(
			'groups'   => DesignSchema::groups(),
			'defaults' => DesignSchema::defaults(),
			'presets'  => $presets,
			'site'     => DesignEngine::site_defaults(),
		);
	}

	/**
	 * Small sample table rendered with each preset by the real renderer.
	 *
	 * @return array<string, string>
	 */
	public function preset_previews(): array {
		$rows = array(
			array( __( 'Plan', 'tablix' ), __( 'Speed', 'tablix' ), __( 'Price', 'tablix' ) ),
			array( 'Basic', '★★', '$5' ),
			array( 'Pro', '★★★★', '$12' ),
			array( 'Max', '★★★★★', '$20' ),
		);
		$out = array();
		$i   = 0;
		foreach ( array_keys( Presets::all() ) as $slug ) {
			$out[ $slug ] = $this->renderer->render_data(
				array(
					'id'              => 0,
					'dom_id'          => 'tx-pv-' . ( ++$i ),
					'rows'            => $rows,
					'settings'        => array( 'header_rows' => 1, 'striped_rows' => true, 'row_hover' => true ),
					'design'          => array(),
					'design_override' => array( 'preset' => $slug ),
				)
			);
		}
		return $out;
	}

	/**
	 * Sample table rendered with an unsaved design (site-default design preview).
	 *
	 * @return array<string, string>
	 */
	public function sample( \WP_REST_Request $request ): array {
		$design = (array) $request->get_param( 'design' );
		$rows   = array(
			array( __( 'Product', 'tablix' ), __( 'Rating', 'tablix' ), __( 'Price', 'tablix' ), __( 'Link', 'tablix' ) ),
			array( 'Alpha', '4.8 ★', '$19', '<a href="#">' . esc_html__( 'View', 'tablix' ) . '</a>' ),
			array( 'Beta', '4.5 ★', '$29', '<a href="#">' . esc_html__( 'View', 'tablix' ) . '</a>' ),
			array( 'Gamma', '4.9 ★', '$39', '<a href="#">' . esc_html__( 'View', 'tablix' ) . '</a>' ),
			array( 'Delta', '4.2 ★', '$9', '<a href="#">' . esc_html__( 'View', 'tablix' ) . '</a>' ),
		);
		return array(
			'html' => $this->renderer->render_data(
				array(
					'id'       => 0,
					'dom_id'   => 'tx-sample',
					'rows'     => $rows,
					'settings' => array( 'header_rows' => 1, 'striped_rows' => true, 'row_hover' => true ),
					'design'   => array( 'style' => $design ),
				)
			),
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	public function show( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! $this->table( $id ) ) {
			return new \WP_Error( 'tablix_table_not_found', __( 'Table not found.', 'tablix' ), array( 'status' => 404 ) );
		}
		$style = DesignEngine::normalize_style( TableSetting::get_scope( $id, TableSetting::SCOPE_DESIGN )['style'] ?? array() );
		return array(
			'style'    => $style,
			'resolved' => DesignEngine::resolve( $style ),
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	public function update( \WP_REST_Request $request ) {
		$id    = (int) $request['id'];
		$table = $this->table( $id );
		if ( ! $table ) {
			return new \WP_Error( 'tablix_table_not_found', __( 'Table not found.', 'tablix' ), array( 'status' => 404 ) );
		}
		$style = DesignEngine::normalize_style(
			array(
				'preset' => (string) $request['preset'],
				'tokens' => (array) $request['tokens'],
			)
		);
		TableSetting::put( $id, TableSetting::SCOPE_DESIGN, 'style', $style );
		$table->update( array( 'updated_at' => Table::now() ) ); // Invalidates the render cache.
		return array(
			'style'    => $style,
			'resolved' => DesignEngine::resolve( $style ),
		);
	}

	/** @return array<string, mixed> */
	public function create_preset( \WP_REST_Request $request ) {
		$name   = sanitize_text_field( (string) $request['name'] );
		$preset = Presets::create( '' !== $name ? $name : __( 'My preset', 'tablix' ), (array) $request['tokens'] );
		return array(
			'id'    => $preset->id(),
			'slug'  => (string) $preset->slug,
			'label' => (string) $preset->name,
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	public function delete_preset( \WP_REST_Request $request ) {
		$preset = DesignPreset::find( (int) $request['id'] );
		if ( ! $preset ) {
			return new \WP_Error( 'tablix_preset_not_found', __( 'Preset not found.', 'tablix' ), array( 'status' => 404 ) );
		}
		$preset->delete();
		Presets::flush();
		update_option( 'tablix_render_salt', uniqid( '', true ) ); // Tables using it fall back to the default.
		return array( 'deleted' => true );
	}

	/** @return array<string, mixed> */
	public function get_settings(): array {
		return array(
			'design_defaults'        => DesignEngine::site_defaults(),
			'tablepress_compat'      => (bool) get_option( 'tablix_tablepress_shortcode_compat', 1 ),
			'remove_data_on_uninstall' => (bool) get_option( 'tablix_remove_data_on_uninstall', 0 ),
			'revisions_keep'         => (int) get_option( 'tablix_revisions_keep', 25 ),
		);
	}

	/** @return array<string, mixed> */
	public function update_settings( \WP_REST_Request $request ) {
		$p = (array) $request->get_json_params();
		if ( isset( $p['design_defaults'] ) && is_array( $p['design_defaults'] ) ) {
			$defaults = DesignEngine::normalize_style( $p['design_defaults'] );
			if ( '' === $defaults['preset'] ) {
				$defaults['preset'] = Presets::DEFAULT_SLUG;
			}
			update_option( DesignEngine::OPTION_DEFAULTS, $defaults );
			update_option( 'tablix_render_salt', uniqid( '', true ) );
		}
		if ( array_key_exists( 'tablepress_compat', $p ) ) {
			update_option( 'tablix_tablepress_shortcode_compat', rest_sanitize_boolean( $p['tablepress_compat'] ) ? 1 : 0 );
		}
		if ( array_key_exists( 'remove_data_on_uninstall', $p ) ) {
			update_option( 'tablix_remove_data_on_uninstall', rest_sanitize_boolean( $p['remove_data_on_uninstall'] ) ? 1 : 0 );
		}
		if ( array_key_exists( 'revisions_keep', $p ) ) {
			update_option( 'tablix_revisions_keep', max( 1, min( 200, absint( $p['revisions_keep'] ) ) ) );
		}
		return $this->get_settings();
	}

	/** @return Table|null */
	private function table( int $id ) {
		$t = Table::find( $id );
		return $t && Table::STATUS_PUBLISHED === $t->status ? $t : null;
	}
}
