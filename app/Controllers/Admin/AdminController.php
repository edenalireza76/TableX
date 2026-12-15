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
	private const SLUG_EDIT     = 'tablix-edit';
	private const SLUG_SETTINGS = 'tablix-settings';

	public function register( Loader $loader ): void {
		$loader->action( 'admin_menu', array( $this, 'menu' ) );
		$loader->action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu(): void {
		$cap = Plugin::capability();
		add_menu_page( 'Tablix', 'Tablix', $cap, self::SLUG_TABLES, array( $this, 'tables_page' ), 'dashicons-editor-table', 30 );
		add_submenu_page( self::SLUG_TABLES, __( 'All Tables', 'tablix' ), __( 'All Tables', 'tablix' ), $cap, self::SLUG_TABLES, array( $this, 'tables_page' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		$editing = isset( $_GET['page'], $_GET['table'] ) && self::SLUG_EDIT === $_GET['page'] && absint( $_GET['table'] ) > 0;
		$title   = $editing ? __( 'Edit Table', 'tablix' ) : __( 'Add New', 'tablix' );
		add_submenu_page( self::SLUG_TABLES, $title, __( 'Add New', 'tablix' ), $cap, self::SLUG_EDIT, array( $this, 'editor_page' ) );
		add_submenu_page( self::SLUG_TABLES, __( 'Import', 'tablix' ), __( 'Import', 'tablix' ), $cap, self::SLUG_IMPORT, array( $this, 'import_page' ) );
		add_submenu_page( self::SLUG_TABLES, __( 'Settings', 'tablix' ), __( 'Settings', 'tablix' ), $cap, self::SLUG_SETTINGS, array( $this, 'settings_page' ) );
	}

	public function assets( string $hook ): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		if ( self::SLUG_EDIT === $page || self::SLUG_SETTINGS === $page ) {
			$this->editor_assets( self::SLUG_SETTINGS === $page );
			return;
		}
		if ( ! in_array( $page, array( self::SLUG_TABLES, self::SLUG_IMPORT ), true ) ) {
			return;
		}
		wp_enqueue_style( 'tablix-admin', TABLIX_URL . 'assets/admin/admin.css', array(), self::ver( 'assets/admin/admin.css' ) );
		wp_enqueue_script( 'tablix-admin', TABLIX_URL . 'assets/admin/admin.js', array(), self::ver( 'assets/admin/admin.js' ), true );
		wp_add_inline_script(
			'tablix-admin',
			'window.TablixAdmin = ' . wp_json_encode(
				array(
					'root'  => esc_url_raw( rest_url( 'tablix/v1/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'page'  => self::SLUG_IMPORT === $page ? 'import' : 'tables',
					'editUrl' => admin_url( 'admin.php?page=' . self::SLUG_EDIT . '&table=' ),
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

	private function editor_assets( bool $settings_page = false ): void {
		$table_id = isset( $_GET['table'] ) ? absint( $_GET['table'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		wp_enqueue_style( 'tablix-admin', TABLIX_URL . 'assets/admin/admin.css', array(), self::ver( 'assets/admin/admin.css' ) );
		wp_enqueue_style( 'tablix-editor', TABLIX_URL . 'assets/admin/editor.css', array( 'tablix-admin' ), self::ver( 'assets/admin/editor.css' ) );
		wp_enqueue_style( 'tablix', TABLIX_URL . 'assets/frontend/tablix.css', array(), self::ver( 'assets/frontend/tablix.css' ) ); // Same CSS as the front end, for previews.
		wp_enqueue_style( 'tablix-studio', TABLIX_URL . 'assets/admin/studio.css', array( 'tablix-admin' ), self::ver( 'assets/admin/studio.css' ) );
		wp_enqueue_script( 'tablix-studio', TABLIX_URL . 'assets/admin/design-studio.js', array(), self::ver( 'assets/admin/design-studio.js' ), true );
		$script = $settings_page ? 'settings' : 'editor';
		wp_enqueue_script( 'tablix-' . $script, TABLIX_URL . 'assets/admin/' . $script . '.js', array( 'tablix-studio' ), self::ver( 'assets/admin/' . $script . '.js' ), true );
		wp_add_inline_script(
			'tablix-studio',
			'window.TablixEditor = ' . wp_json_encode(
				array(
					'root'     => esc_url_raw( rest_url( 'tablix/v1/' ) ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'tableId'  => $table_id,
					'editUrl'  => admin_url( 'admin.php?page=' . self::SLUG_EDIT . '&table=' ),
					'listUrl'  => admin_url( 'admin.php?page=' . self::SLUG_TABLES ),
					'maxCells' => \Tablix\Services\Editor\TableEditor::max_cells(),
				)
			) . ';',
			'before'
		);
	}

	/** Cache-busting version: plugin version + file mtime. */
	private static function ver( string $rel ): string {
		$file = TABLIX_PATH . $rel;
		return TABLIX_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
	}

	public function settings_page(): void {
		$this->guard();
		echo View::render( 'admin/settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its output.
	}

	public function editor_page(): void {
		$this->guard();
		echo View::render( 'admin/editor' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its output.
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
