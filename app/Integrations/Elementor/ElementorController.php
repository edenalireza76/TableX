<?php
/**
 * Elementor integration. Loaded only when Elementor is active; widget classes
 * are referenced inside callbacks so Elementor's base classes exist by then.
 *
 * - "TableX Table" widget: show any TableX table, or build one inline, with
 *   full styling controls (generated from DesignSchema, rendered by the shared renderer).
 * - TablePress compatibility widget (name "tablepress-table"): registered only
 *   when TablePress is inactive, so pages built with TablePress' Elementor widget
 *   keep rendering their imported TableX copy.
 *
 * @package TableX
 */

namespace TableX\Integrations\Elementor;

use TableX\Core\Controller;
use TableX\Core\Loader;
use TableX\Services\Render\TableRenderer;

defined( 'ABSPATH' ) || exit;

final class ElementorController implements Controller {

	private TableRenderer $renderer;

	public function __construct( TableRenderer $renderer ) {
		$this->renderer = $renderer;
	}

	public function register( Loader $loader ): void {
		$loader->action( 'elementor/elements/categories_registered', array( $this, 'category' ) );
		$loader->action( 'elementor/widgets/register', array( $this, 'widgets' ) );
	}

	/** @param \Elementor\Elements_Manager $manager */
	public function category( $manager ): void {
		$manager->add_category(
			'tablex',
			array(
				'title' => 'TableX',
				'icon'  => 'eicon-table',
			)
		);
	}

	/** @param \Elementor\Widgets_Manager $manager */
	public function widgets( $manager ): void {
		TableWidget::$renderer = $this->renderer;
		$manager->register( new TableWidget() );

		if ( ! class_exists( '\TablePress' ) && get_option( 'tablex_tablepress_shortcode_compat', 1 ) ) {
			TablePressCompatWidget::$renderer = $this->renderer;
			$manager->register( new TablePressCompatWidget() );
		}
	}
}
