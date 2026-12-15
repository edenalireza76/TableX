<?php
/**
 * [tablix id="12"] and, when TablePress is inactive, a compatibility
 * [table id="X" /] that maps TablePress IDs to imported Tablix tables so
 * existing posts keep working after TablePress is removed.
 *
 * @package Tablix
 */

namespace Tablix\Controllers\Frontend;

use Tablix\Core\Controller;
use Tablix\Core\Loader;
use Tablix\Models\TableSource;
use Tablix\Services\Render\TableRenderer;
use Tablix\Sources\TablePress\TablePressAdapter;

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
		add_shortcode( 'tablix', array( $this, 'tablix_shortcode' ) );

		if ( get_option( 'tablix_tablepress_shortcode_compat', 1 ) && ! class_exists( '\TablePress' ) && ! shortcode_exists( 'table' ) ) {
			add_shortcode( 'table', array( $this, 'tablepress_compat_shortcode' ) );
		}
	}

	public function register_assets(): void {
		$file = TABLIX_PATH . 'assets/frontend/tablix.css';
		wp_register_style( 'tablix', TABLIX_URL . 'assets/frontend/tablix.css', array(), TABLIX_VERSION . '.' . ( is_readable( $file ) ? filemtime( $file ) : '0' ) );
	}

	/**
	 * @param array<string, string>|string $atts
	 */
	public function tablix_shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts, 'tablix' );
		wp_enqueue_style( 'tablix' );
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
		wp_enqueue_style( 'tablix' );
		return $this->renderer->render( (int) $link->table_id );
	}
}
