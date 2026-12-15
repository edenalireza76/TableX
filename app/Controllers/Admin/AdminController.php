<?php
/**
 * Admin menu and screens. Data operations go through the REST API.
 *
 * @package Tablix
 */

namespace Tablix\Controllers\Admin;

use Tablix\Core\Controller;
use Tablix\Core\Loader;
use Tablix\Core\Plugin;
use Tablix\Core\View;

defined( 'ABSPATH' ) || exit;

final class AdminController implements Controller {

	private const SLUG_TABLES = 'tablix';
	private const SLUG_IMPORT = 'tablix-import';

	public function register( Loader $loader ): void {
		$loader->action( 'admin_menu', array( $this, 'menu' ) );
		$loader->action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu(): void {
		$cap = Plugin::capability();
		add_menu_page( 'Tablix', 'Tablix', $cap, self::SLUG_TABLES, array( $this, 'tables_page' ), 'dashicons-editor-table', 30 );
		add_submenu_page( self::SLUG_TABLES, __( 'All Tables', 'tablix' ), __( 'All Tables', 'tablix' ), $cap, self::SLUG_TABLES, array( $this, 'tables_page' ) );
		add_submenu_page( self::SLUG_TABLES, __( 'Import', 'tablix' ), __( 'Import', 'tablix' ), $cap, self::SLUG_IMPORT, array( $this, 'import_page' ) );
	}

	public function assets( string $hook ): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		if ( ! in_array( $page, array( self::SLUG_TABLES, self::SLUG_IMPORT ), true ) ) {
			return;
		}
		wp_enqueue_style( 'tablix-admin', TABLIX_URL . 'assets/admin/admin.css', array(), TABLIX_VERSION );
		wp_enqueue_script( 'tablix-admin', TABLIX_URL . 'assets/admin/admin.js', array(), TABLIX_VERSION, true );
		wp_add_inline_script(
			'tablix-admin',
			'window.TablixAdmin = ' . wp_json_encode(
				array(
					'root'  => esc_url_raw( rest_url( 'tablix/v1/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'page'  => self::SLUG_IMPORT === $page ? 'import' : 'tables',
					'i18n'  => array(
						'confirmDelete'   => __( 'Delete this Tablix table? The original TablePress table is not affected. This cannot be undone.', 'tablix' ),
						'conflict'        => __( "Both TablePress and the Tablix copy changed.\n\nOK = take TablePress content (a revision is saved, design is kept)\nCancel = keep Tablix content", 'tablix' ),
						'upToDate'        => __( 'Already up to date.', 'tablix' ),
						'noSelection'     => __( 'Select at least one table.', 'tablix' ),
						'stopped'         => __( 'Stopped. Unfinished jobs can be resumed.', 'tablix' ),
						'notImported'     => __( 'Not imported', 'tablix' ),
						'imported'        => __( 'Imported', 'tablix' ),
						'verified'        => __( 'Verified', 'tablix' ),
						'warning'         => __( 'Imported with warnings', 'tablix' ),
						'partial'         => __( 'Incomplete — not published', 'tablix' ),
						'failed'          => __( 'Failed', 'tablix' ),
						'noTablePress'    => __( 'No TablePress tables were found on this site.', 'tablix' ),
					),
				)
			) . ';',
			'before'
		);
	}

	public function tables_page(): void {
		$this->guard();
		echo View::render( 'admin/tables' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its output.
	}

	public function import_page(): void {
		$this->guard();
		echo View::render( 'admin/import' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its output.
	}

	private function guard(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'tablix' ) );
		}
	}
}
