<?php
/**
 * Elementor integration. Loaded only when Elementor is active; widget classes
 * are referenced inside callbacks so Elementor's base classes exist by then.
 *
 * - "Tablix Table" widget: show any Tablix table, or build one inline, with
 *   full styling controls (generated from DesignSchema, rendered by the shared renderer).
 * - TablePress compatibility widget (name "tablepress-table"): registered only
 *   when TablePress is inactive, so pages built with TablePress' Elementor widget
 *   keep rendering their imported Tablix copy.
 *
 * @package Tablix
 */

namespace Tablix\Integrations\Elementor;

use Tablix\Core\Controller;
use Tablix\Core\Loader;
use Tablix\Services\Render\TableRenderer;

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
			'tablix',
			array(
				'title' => 'Tablix',
				'icon'  => 'eicon-table',
			)
		);
	}

	/** @param \Elementor\Widgets_Manager $manager */
	public function widgets( $manager ): void {
		TableWidget::$renderer = $this->renderer;
		$manager->register( new TableWidget() );

		if ( ! class_exists( '\TablePress' ) && get_option( 'tablix_tablepress_shortcode_compat', 1 ) ) {
			TablePressCompatWidget::$renderer = $this->renderer;
			$manager->register( new TablePressCompatWidget() );
		}
	}
}
