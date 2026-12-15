<?php
/**
 * Elementor "TableX Table" widget.
 *
 * Content: pick an existing TableX table, or build one inline (paste from
 * Excel/Sheets, CSV, or "|"-separated lines). Style: every Design Studio token
 * as a native Elementor control (+ Elementor typography groups). Output always
 * comes from the shared TableRenderer — no separate rendering engine.
 *
 * @package TableX
 */

namespace TableX\Integrations\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use TableX\Models\Table;
use TableX\Services\Design\DesignSchema;
use TableX\Services\Design\Presets;
use TableX\Services\Render\TableRenderer;

defined( 'ABSPATH' ) || exit;

class TableWidget extends Widget_Base {

	/** @var TableRenderer|null Injected by ElementorController. */
	public static $renderer = null;

	public function get_name() {
		return 'tablex-table';
	}

	public function get_title() {
		return __( 'TableX Table', 'tablex' );
	}

	public function get_icon() {
		return 'eicon-table';
	}

	public function get_categories() {
		return array( 'tablex', 'general' );
	}

	public function get_keywords() {
		return array( 'table', 'tablex', 'jadval', 'جدول', 'comparison', 'pricing', 'tablepress' );
	}

	public function get_style_depends() {
		return array( 'tablex' );
	}

	/** @return array<string, string> */
	private function table_options(): array {
		$out = array( '' => __( '— Select a table —', 'tablex' ) );
		foreach ( Table::where( array( 'status' => Table::STATUS_PUBLISHED ), 'id DESC', 500 ) as $t ) {
			$out[ (string) $t->id() ] = '#' . $t->id() . ' — ' . wp_html_excerpt( (string) $t->title, 60, '…' );
		}
		return $out;
	}

	protected function register_controls() {
		/* ---------------- Content */
		$this->start_controls_section( 'tbx_content', array( 'label' => __( 'Table', 'tablex' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_control(
			'tbx_source',
			array(
				'label'   => __( 'Source', 'tablex' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'table',
				'options' => array(
					'table'  => __( 'Existing TableX table', 'tablex' ),
					'inline' => __( 'Build here in Elementor', 'tablex' ),
				),
			)
		);
		$this->add_control(
			'tbx_table_id',
			array(
				'label'       => __( 'Table', 'tablex' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => $this->table_options(),
				'default'     => '',
				'condition'   => array( 'tbx_source' => 'table' ),
				'description' => sprintf(
					/* translators: %s: admin URL */
					__( 'Edit content in <a href="%s" target="_blank">TableX → All Tables</a>.', 'tablex' ),
					esc_url( admin_url( 'admin.php?page=tablex' ) )
				),
			)
		);
		$this->add_control(
			'tbx_inline_data',
			array(
				'label'       => __( 'Table data', 'tablex' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 10,
				'default'     => "Feature | Basic | Pro\nPrice | $5 | $15\nSupport | Email | 24/7",
				'description' => __( 'One row per line. Paste cells from Excel / Google Sheets, or separate cells with | or commas. HTML (links, images) is allowed.', 'tablex' ),
				'condition'   => array( 'tbx_source' => 'inline' ),
			)
		);
		$this->add_control(
			'tbx_inline_header',
			array(
				'label'     => __( 'Header rows', 'tablex' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 0,
				'max'       => 10,
				'default'   => 1,
				'condition' => array( 'tbx_source' => 'inline' ),
			)
		);
		$this->add_control(
			'tbx_inline_caption',
			array(
				'label'     => __( 'Caption (accessibility / SEO)', 'tablex' ),
				'type'      => Controls_Manager::TEXT,
				'condition' => array( 'tbx_source' => 'inline' ),
			)
		);
		$this->add_control(
			'tbx_striped',
			array(
				'label'   => __( 'Striped rows', 'tablex' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''    => __( 'Table setting', 'tablex' ),
					'yes' => __( 'Yes', 'tablex' ),
					'no'  => __( 'No', 'tablex' ),
				),
			)
		);
		$this->end_controls_section();

		/* ---------------- Style: preset */
		$presets = array( '' => __( 'Table / site default', 'tablex' ) );
		foreach ( Presets::all() as $slug => $p ) {
			$presets[ $slug ] = $p['label'];
		}
		$this->start_controls_section( 'tbx_style_preset', array( 'label' => __( 'Style preset', 'tablex' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control(
			'tbx_preset',
			array(
				'label'       => __( 'Preset', 'tablex' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => $presets,
				'default'     => '',
				'description' => __( 'Start from a preset, then fine-tune below. Empty fields keep the preset value.', 'tablex' ),
			)
		);
		$this->end_controls_section();

		/* ---------------- Style: one section per Design Studio group */
		foreach ( DesignSchema::groups() as $gkey => $group ) {
			$this->start_controls_section( 'tbx_style_' . $gkey, array( 'label' => $group['label'], 'tab' => Controls_Manager::TAB_STYLE ) );
			foreach ( $group['tokens'] as $key => $def ) {
				$this->add_control( 'tbx_' . $key, $this->control_for( $def ) );
			}
			if ( 'typography' === $gkey ) {
				$this->add_group_control(
					Group_Control_Typography::get_type(),
					array(
						'name'     => 'tbx_header_typo',
						'label'    => __( 'Header typography (Elementor)', 'tablex' ),
						'selector' => '{{WRAPPER}} .tablex-table thead th',
					)
				);
				$this->add_group_control(
					Group_Control_Typography::get_type(),
					array(
						'name'     => 'tbx_body_typo',
						'label'    => __( 'Body typography (Elementor)', 'tablex' ),
						'selector' => '{{WRAPPER}} .tablex-table td',
					)
				);
			}
			$this->end_controls_section();
		}
	}

	/**
	 * @param array<string, mixed> $def
	 * @return array<string, mixed>
	 */
	private function control_for( array $def ): array {
		switch ( $def['type'] ) {
			case 'color':
				return array( 'label' => $def['label'], 'type' => Controls_Manager::COLOR, 'alpha' => false, 'default' => '' );
			case 'range':
				return array(
					'label'      => $def['label'],
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( '' === $def['unit'] ? 'em' : $def['unit'] ),
					'range'      => array(
						( '' === $def['unit'] ? 'em' : $def['unit'] ) => array(
							'min'  => $def['min'],
							'max'  => $def['max'],
							'step' => $def['step'],
						),
					),
					'default'    => array( 'size' => '' ),
				);
			case 'select':
				return array(
					'label'   => $def['label'],
					'type'    => Controls_Manager::SELECT,
					'options' => array( '' => __( 'Default', 'tablex' ) ) + $def['options'],
					'default' => '',
				);
			case 'bool':
				return array(
					'label'   => $def['label'],
					'type'    => Controls_Manager::SELECT,
					'options' => array(
						''    => __( 'Default', 'tablex' ),
						'yes' => __( 'Yes', 'tablex' ),
						'no'  => __( 'No', 'tablex' ),
					),
					'default' => '',
				);
			default: // css
				return array(
					'label'       => $def['label'],
					'type'        => Controls_Manager::CODE,
					'language'    => 'css',
					'rows'        => 8,
					'default'     => '',
					'description' => __( 'Use "selector" to target this table, e.g. selector td { font-weight: 600; }', 'tablex' ),
				);
		}
	}

	protected function render() {
		$s        = $this->get_settings_for_display();
		$override = WidgetData::override_from_settings( (array) $s );
		$dom_id   = 'tablex-el-' . $this->get_id();
		$renderer = self::$renderer ? self::$renderer : new TableRenderer();
		wp_enqueue_style( 'tablex' );

		if ( 'inline' === ( $s['tbx_source'] ?? 'table' ) ) {
			$rows = WidgetData::parse_inline( (string) ( $s['tbx_inline_data'] ?? '' ) );
			if ( ! $rows ) {
				$this->placeholder( __( 'Add some rows in the "Table data" field.', 'tablex' ) );
				return;
			}
			$striped = $s['tbx_striped'] ?? '';
			echo $renderer->render_data( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared renderer escapes/sanitizes.
				array(
					'id'              => 0,
					'dom_id'          => $dom_id,
					'caption'         => sanitize_text_field( (string) ( $s['tbx_inline_caption'] ?? '' ) ),
					'rows'            => $rows,
					'settings'        => array(
						'header_rows'  => max( 0, (int) ( $s['tbx_inline_header'] ?? 1 ) ),
						'striped_rows' => 'no' !== $striped,
						'row_hover'    => true,
					),
					'design'          => array(),
					'design_override' => $override,
				)
			);
			return;
		}

		$id = absint( $s['tbx_table_id'] ?? 0 );
		if ( ! $id ) {
			$this->placeholder( __( 'Select a TableX table in the widget settings.', 'tablex' ) );
			return;
		}
		$html = $renderer->render_table( $id, $override, $dom_id );
		if ( '' === $html ) {
			$this->placeholder( __( 'This table no longer exists.', 'tablex' ) );
			return;
		}
		if ( in_array( $s['tbx_striped'] ?? '', array( 'yes', 'no' ), true ) ) {
			$html = 'no' === $s['tbx_striped']
				? str_replace( ' tablex-striped', '', $html )
				: preg_replace( '/class="tablex-table /', 'class="tablex-table tablex-striped ', $html, 1 );
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared renderer escapes/sanitizes.
	}

	private function placeholder( string $text ): void {
		if ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			echo '<div class="tablex-el-placeholder" style="padding:24px;border:2px dashed #c3c4c7;border-radius:12px;text-align:center;color:#646970">' . esc_html( $text ) . '</div>';
		}
	}
}
