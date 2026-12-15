<?php
/**
 * Stand-in for TablePress' Elementor widget ("tablepress-table"), registered
 * only while TablePress is inactive. Existing Elementor pages store
 * widgetType "tablepress-table" + settings.table_id; this renders the
 * imported Tablix copy of that table so pages keep working after migration.
 * Hidden from the Elementor panel (new tables should use "Tablix Table").
 *
 * @package Tablix
 */

namespace Tablix\Integrations\Elementor;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use Tablix\Services\Render\TableRenderer;

defined( 'ABSPATH' ) || exit;

class TablePressCompatWidget extends Widget_Base {

	/** @var TableRenderer|null */
	public static $renderer = null;

	public function get_name() {
		return 'tablepress-table';
	}

	public function get_title() {
		return __( 'TablePress table (via Tablix)', 'tablix' );
	}

	public function get_icon() {
		return 'eicon-table';
	}

	public function get_categories() {
		return array( 'tablix' );
	}

	public function show_in_panel() {
		return false;
	}

	public function get_style_depends() {
		return array( 'tablix' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'section_table', array( 'label' => __( 'Table', 'tablix' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_control(
			'table_id',
			array(
				'label'       => __( 'TablePress table ID', 'tablix' ),
				'type'        => Controls_Manager::TEXT,
				'description' => __( 'Rendered from the imported Tablix copy. Replace with the "Tablix Table" widget for full styling controls.', 'tablix' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$s  = $this->get_settings_for_display();
		$tp = (string) ( ! empty( $s['table_id'] ) ? $s['table_id'] : ( $s['id'] ?? '' ) ); // TablePress also accepted a legacy "id".
		$id = WidgetData::tablix_id_for( $tp );
		if ( ! $id ) {
			return;
		}
		wp_enqueue_style( 'tablix' );
		$renderer = self::$renderer ? self::$renderer : new TableRenderer();
		echo $renderer->render( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared renderer escapes/sanitizes.
	}
}
