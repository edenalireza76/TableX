<?php
/**
 * [tablex id="12"] and, when TablePress is inactive, a compatibility
 * [table id="X" /] that maps TablePress IDs to imported TableX tables so
 * existing posts keep working after TablePress is removed.
 *
 * @package TableX
 */

namespace TableX\Controllers\Frontend;

use TableX\Core\Controller;
use TableX\Core\Loader;
use TableX\Models\TableSource;
use TableX\Services\Render\TableRenderer;
use TableX\Sources\TablePress\TablePressAdapter;

defined( 'ABSPATH' ) || exit;

final class ShortcodeController implements Controller {

	private TableRenderer $renderer;

	public function __construct( TableRenderer $renderer ) {
		$this->renderer = $renderer;
	}

	public function register( Loader $loader ): void {
		$loader->action( 'init', array( $this, 'register_shortcodes' ), 20 );
		// Registered on init (not wp_enqueue_scripts) so Elementor's editor/AJAX renders can enqueue it too.
		$loader->action( 'init', array( $this, 'register_assets' ), 5 );
	}

	public function register_shortcodes(): void {
		add_shortcode( 'tablex', array( $this, 'tablex_shortcode' ) );

		if ( get_option( 'tablex_tablepress_shortcode_compat', 1 ) && ! class_exists( '\TablePress' ) && ! shortcode_exists( 'table' ) ) {
			add_shortcode( 'table', array( $this, 'tablepress_compat_shortcode' ) );
		}
	}

	public function register_assets(): void {
		$file = TABLEX_PATH . 'assets/frontend/tablex.css';
		wp_register_style( 'tablex', TABLEX_URL . 'assets/frontend/tablex.css', array(), TABLEX_VERSION . '.' . ( is_readable( $file ) ? filemtime( $file ) : '0' ) );
	}

	/**
	 * @param array<string, string>|string $atts
	 */
	public function tablex_shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts, 'tablex' );
		wp_enqueue_style( 'tablex' );
		return $this->renderer->render( absint( $atts['id'] ) );
	}

	/**
	 * @param array<string, string>|string $atts
	 */
	public function tablepress_compat_shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => '' ), (array) $atts, 'table' );
		$id   = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $atts['id'] );
		$link = '' !== $id ? TableSource::for_source( TablePressAdapter::TYPE, $id ) : null;
		if ( ! $link ) {
			return '';
		}
		wp_enqueue_style( 'tablex' );
		return $this->renderer->render( (int) $link->table_id );
	}
}
