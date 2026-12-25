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
 * @package TableX
 */

namespace TableX\Controllers\Api;

use TableX\Models\DesignPreset;
use TableX\Models\Table;
use TableX\Models\TableSetting;
use TableX\Services\Design\DesignEngine;
use TableX\Services\Design\DesignSchema;
use TableX\Services\Design\Presets;
use TableX\Services\Render\TableRenderer;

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
		$this->route( '/settings/clear-cache', 'POST', array( $this, 'clear_cache' ) );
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
			array( __( 'Plan', 'tablex' ), __( 'Speed', 'tablex' ), __( 'Price', 'tablex' ) ),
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
					'dom_id'          => 'tbx-pv-' . ( ++$i ),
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
			array( __( 'Product', 'tablex' ), __( 'Rating', 'tablex' ), __( 'Price', 'tablex' ), __( 'Link', 'tablex' ) ),
			array( 'Alpha', '4.8 ★', '$19', '<a href="#">' . esc_html__( 'View', 'tablex' ) . '</a>' ),
			array( 'Beta', '4.5 ★', '$29', '<a href="#">' . esc_html__( 'View', 'tablex' ) . '</a>' ),
			array( 'Gamma', '4.9 ★', '$39', '<a href="#">' . esc_html__( 'View', 'tablex' ) . '</a>' ),
			array( 'Delta', '4.2 ★', '$9', '<a href="#">' . esc_html__( 'View', 'tablex' ) . '</a>' ),
		);
		$html = $this->renderer->render_data(
				array(
					'id'       => 0,
					'dom_id'   => 'tbx-sample',
					'rows'     => $rows,
					'settings' => array( 'header_rows' => 1, 'striped_rows' => true, 'row_hover' => true ),
					'design'   => array( 'style' => $design ),
				)
		);
		return array(
			'html' => $html,
			'css'  => $this->renderer->last_custom_css(),
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	public function show( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! $this->table( $id ) ) {
			return new \WP_Error( 'tablex_table_not_found', __( 'Table not found.', 'tablex' ), array( 'status' => 404 ) );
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
			return new \WP_Error( 'tablex_table_not_found', __( 'Table not found.', 'tablex' ), array( 'status' => 404 ) );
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
		$preset = Presets::create( '' !== $name ? $name : __( 'My preset', 'tablex' ), (array) $request['tokens'] );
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
			return new \WP_Error( 'tablex_preset_not_found', __( 'Preset not found.', 'tablex' ), array( 'status' => 404 ) );
		}
		$preset->delete();
		Presets::flush();
		update_option( 'tablex_render_salt', uniqid( '', true ) ); // Tables using it fall back to the default.
		return array( 'deleted' => true );
	}

	/** @return array<string, mixed> */
	public function get_settings(): array {
		return array(
			'design_defaults'        => DesignEngine::site_defaults(),
			'tablepress_compat'      => (bool) get_option( 'tablex_tablepress_shortcode_compat', 1 ),
			'remove_data_on_uninstall' => (bool) get_option( 'tablex_remove_data_on_uninstall', 0 ),
			'revisions_keep'         => (int) get_option( 'tablex_revisions_keep', 25 ),
			'convert_line_breaks'    => (bool) get_option( 'tablex_convert_line_breaks', 1 ),
			'cell_shortcodes'        => (bool) get_option( 'tablex_cell_shortcodes', 1 ),
			'render_cache'           => (bool) get_option( 'tablex_render_cache', 1 ),
			'system'                 => array(
				'version'    => TABLEX_VERSION,
				'db_version' => (int) get_option( 'tablex_db_version', 0 ),
				'wp'         => get_bloginfo( 'version' ),
				'php'        => PHP_VERSION,
				'tables'     => Table::count( array( 'status' => Table::STATUS_PUBLISHED ) ),
				'tablepress' => class_exists( '\TablePress' ),
				'elementor'  => did_action( 'elementor/loaded' ) > 0,
			),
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
			update_option( 'tablex_render_salt', uniqid( '', true ) );
		}
		if ( array_key_exists( 'tablepress_compat', $p ) ) {
			update_option( 'tablex_tablepress_shortcode_compat', rest_sanitize_boolean( $p['tablepress_compat'] ) ? 1 : 0 );
		}
		if ( array_key_exists( 'remove_data_on_uninstall', $p ) ) {
			update_option( 'tablex_remove_data_on_uninstall', rest_sanitize_boolean( $p['remove_data_on_uninstall'] ) ? 1 : 0 );
		}
		foreach ( array( 'convert_line_breaks', 'cell_shortcodes', 'render_cache' ) as $flag ) {
			if ( array_key_exists( $flag, $p ) ) {
				update_option( 'tablex_' . $flag, rest_sanitize_boolean( $p[ $flag ] ) ? 1 : 0 );
				update_option( 'tablex_render_salt', uniqid( '', true ) );
			}
		}
		if ( array_key_exists( 'revisions_keep', $p ) ) {
			update_option( 'tablex_revisions_keep', max( 1, min( 200, absint( $p['revisions_keep'] ) ) ) );
		}
		return $this->get_settings();
	}

	/**
	 * Drop every cached table render.
	 *
	 * @return array<string, mixed>
	 */
	public function clear_cache(): array {
		global $wpdb;
		update_option( 'tablex_render_salt', uniqid( '', true ) );
		$deleted = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_tablex_out_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_tablex_out_' ) . '%'
			)
		);
		return array( 'cleared' => true, 'entries' => $deleted );
	}

	/** @return Table|null */
	private function table( int $id ) {
		$t = Table::find( $id );
		return $t && Table::STATUS_PUBLISHED === $t->status ? $t : null;
	}
}
