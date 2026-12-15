<?php
/**
 * Stand-in for TablePress' Elementor widget ("tablepress-table"), registered
 * only while TablePress is inactive. Existing Elementor pages store
 * widgetType "tablepress-table" + settings.table_id; this renders the
 * imported TableX copy of that table so pages keep working after migration.
 * Hidden from the Elementor panel (new tables should use "TableX Table").
 *
 * @package TableX
 */

namespace TableX\Integrations\Elementor;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use TableX\Services\Render\TableRenderer;

defined( 'ABSPATH' ) || exit;

class TablePressCompatWidget extends Widget_Base {

	/** @var TableRenderer|null */
	public static $renderer = null;

	public function get_name() {
		return 'tablepress-table';
	}

	public function get_title() {
		return __( 'TablePress table (via TableX)', 'tablex' );
	}

	public function get_icon() {
		return 'eicon-table';
	}

	public function get_categories() {
		return array( 'tablex' );
	}

	public function show_in_panel() {
		return false;
	}

	public function get_style_depends() {
		return array( 'tablex' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'section_table', array( 'label' => __( 'Table', 'tablex' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_control(
			'table_id',
			array(
				'label'       => __( 'TablePress table ID', 'tablex' ),
				'type'        => Controls_Manager::TEXT,
				'description' => __( 'Rendered from the imported TableX copy. Replace with the "TableX Table" widget for full styling controls.', 'tablex' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$s  = $this->get_settings_for_display();
		$tp = (string) ( ! empty( $s['table_id'] ) ? $s['table_id'] : ( $s['id'] ?? '' ) ); // TablePress also accepted a legacy "id".
		$id = WidgetData::tablex_id_for( $tp );
		if ( ! $id ) {
			return;
		}
		wp_enqueue_style( 'tablex' );
		$renderer = self::$renderer ? self::$renderer : new TableRenderer();
		echo $renderer->render( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared renderer escapes/sanitizes.
	}
}
