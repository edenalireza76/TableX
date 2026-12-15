<?php
/**
 * Admin menu and screens. Data operations go through the REST API.
 *
 * @package TableX
 */

namespace TableX\Controllers\Admin;

use TableX\Core\Controller;
use TableX\Core\Loader;
use TableX\Core\Plugin;
use TableX\Core\View;

defined( 'ABSPATH' ) || exit;

final class AdminController implements Controller {

	private const SLUG_TABLES = 'tablex';
	private const SLUG_IMPORT = 'tablex-import';
	private const SLUG_EDIT     = 'tablex-edit';
	private const SLUG_SETTINGS = 'tablex-settings';

	public function register( Loader $loader ): void {
		$loader->action( 'admin_menu', array( $this, 'menu' ) );
		$loader->action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu(): void {
		$cap = Plugin::capability();
		$name = _x( 'TableX', 'plugin name', 'tablex' );
		add_menu_page( $name, $name, $cap, self::SLUG_TABLES, array( $this, 'tables_page' ), 'dashicons-editor-table', 30 );
		add_submenu_page( self::SLUG_TABLES, __( 'All Tables', 'tablex' ), __( 'All Tables', 'tablex' ), $cap, self::SLUG_TABLES, array( $this, 'tables_page' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		$editing = isset( $_GET['page'], $_GET['table'] ) && self::SLUG_EDIT === $_GET['page'] && absint( $_GET['table'] ) > 0;
		$title   = $editing ? __( 'Edit Table', 'tablex' ) : __( 'Add New', 'tablex' );
		add_submenu_page( self::SLUG_TABLES, $title, __( 'Add New', 'tablex' ), $cap, self::SLUG_EDIT, array( $this, 'editor_page' ) );
		add_submenu_page( self::SLUG_TABLES, __( 'Import', 'tablex' ), __( 'Import', 'tablex' ), $cap, self::SLUG_IMPORT, array( $this, 'import_page' ) );
		add_submenu_page( self::SLUG_TABLES, __( 'Settings', 'tablex' ), __( 'Settings', 'tablex' ), $cap, self::SLUG_SETTINGS, array( $this, 'settings_page' ) );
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
		wp_enqueue_style( 'tablex-admin', TABLEX_URL . 'assets/admin/admin.css', array(), self::ver( 'assets/admin/admin.css' ) );
		wp_enqueue_script( 'tablex-admin', TABLEX_URL . 'assets/admin/admin.js', array( 'wp-i18n' ), self::ver( 'assets/admin/admin.js' ), true );
		wp_set_script_translations( 'tablex-admin', 'tablex', TABLEX_PATH . 'languages' );
		wp_add_inline_script(
			'tablex-admin',
			'window.TableXAdmin = ' . wp_json_encode(
				array(
					'root'  => esc_url_raw( rest_url( 'tablex/v1/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'page'  => self::SLUG_IMPORT === $page ? 'import' : 'tables',
					'editUrl' => admin_url( 'admin.php?page=' . self::SLUG_EDIT . '&table=' ),
					'i18n'  => array(
						'confirmDelete'   => __( 'Delete this TableX table? The original TablePress table is not affected. This cannot be undone.', 'tablex' ),
						'conflict'        => __( "Both TablePress and the TableX copy changed.\n\nOK = take TablePress content (a revision is saved, design is kept)\nCancel = keep TableX content", 'tablex' ),
						'upToDate'        => __( 'Already up to date.', 'tablex' ),
						'noSelection'     => __( 'Select at least one table.', 'tablex' ),
						'stopped'         => __( 'Stopped. Unfinished jobs can be resumed.', 'tablex' ),
						'notImported'     => __( 'Not imported', 'tablex' ),
						'imported'        => __( 'Imported', 'tablex' ),
						'verified'        => __( 'Verified', 'tablex' ),
						'warning'         => __( 'Imported with warnings', 'tablex' ),
						'partial'         => __( 'Incomplete — not published', 'tablex' ),
						'failed'          => __( 'Failed', 'tablex' ),
						'noTablePress'    => __( 'No TablePress tables were found on this site.', 'tablex' ),
					),
				)
			) . ';',
			'before'
		);
	}

	private function editor_assets( bool $settings_page = false ): void {
		$table_id = isset( $_GET['table'] ) ? absint( $_GET['table'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		wp_enqueue_style( 'tablex-admin', TABLEX_URL . 'assets/admin/admin.css', array(), self::ver( 'assets/admin/admin.css' ) );
		wp_enqueue_style( 'tablex-editor', TABLEX_URL . 'assets/admin/editor.css', array( 'tablex-admin' ), self::ver( 'assets/admin/editor.css' ) );
		wp_enqueue_style( 'tablex', TABLEX_URL . 'assets/frontend/tablex.css', array(), self::ver( 'assets/frontend/tablex.css' ) ); // Same CSS as the front end, for previews.
		wp_enqueue_style( 'tablex-studio', TABLEX_URL . 'assets/admin/studio.css', array( 'tablex-admin' ), self::ver( 'assets/admin/studio.css' ) );
		wp_enqueue_script( 'tablex-studio', TABLEX_URL . 'assets/admin/design-studio.js', array( 'wp-i18n' ), self::ver( 'assets/admin/design-studio.js' ), true );
		wp_set_script_translations( 'tablex-studio', 'tablex', TABLEX_PATH . 'languages' );
		$script = $settings_page ? 'settings' : 'editor';
		wp_enqueue_script( 'tablex-' . $script, TABLEX_URL . 'assets/admin/' . $script . '.js', array( 'tablex-studio', 'wp-i18n' ), self::ver( 'assets/admin/' . $script . '.js' ), true );
		wp_set_script_translations( 'tablex-' . $script, 'tablex', TABLEX_PATH . 'languages' );
		wp_add_inline_script(
			'tablex-studio',
			'window.TableXEditor = ' . wp_json_encode(
				array(
					'root'     => esc_url_raw( rest_url( 'tablex/v1/' ) ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'tableId'  => $table_id,
					'editUrl'  => admin_url( 'admin.php?page=' . self::SLUG_EDIT . '&table=' ),
					'listUrl'  => admin_url( 'admin.php?page=' . self::SLUG_TABLES ),
					'maxCells' => \TableX\Services\Editor\TableEditor::max_cells(),
				)
			) . ';',
			'before'
		);
	}

	/** Cache-busting version: plugin version + file mtime. */
	private static function ver( string $rel ): string {
		$file = TABLEX_PATH . $rel;
		return TABLEX_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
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
			wp_die( esc_html__( 'You do not have permission to access this page.', 'tablex' ) );
		}
	}
}
