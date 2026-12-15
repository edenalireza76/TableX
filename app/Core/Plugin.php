<?php
/**
 * Composition root: registers services and controllers.
 *
 * @package TableX
 */

namespace TableX\Core;

use TableX\Controllers\Admin\AdminController;
use TableX\Controllers\Api\DesignController;
use TableX\Controllers\Api\EditorController;
use TableX\Controllers\Api\JobsController;
use TableX\Services\Editor\TableEditor;
use TableX\Controllers\Api\SourcesController;
use TableX\Controllers\Api\TablesController;
use TableX\Controllers\Frontend\ShortcodeController;
use TableX\Controllers\SyncHooksController;
use TableX\Services\Import\ImportManager;
use TableX\Services\Import\Validator;
use TableX\Services\Render\TableRenderer;
use TableX\Services\Sync\SyncManager;
use TableX\Sources\SourceRegistry;
use TableX\Sources\TablePress\TablePressAdapter;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?Plugin $instance = null;

	private ServiceContainer $container;

	private Loader $loader;

	private bool $booted = false;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->container = new ServiceContainer();
		$this->loader    = new Loader();
	}

	public function container(): ServiceContainer {
		return $this->container;
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		Activator::maybe_upgrade();
		// Bundled translations (Persian ships with the plugin); translate.wordpress.org packs take precedence.
		add_action(
			'init',
			static function () {
				load_plugin_textdomain( 'tablex', false, dirname( TABLEX_BASENAME ) . '/languages' );
			},
			1
		);

		$this->register_services();

		$controllers = array(
			'controller.admin',
			'controller.api.sources',
			'controller.api.jobs',
			'controller.api.tables',
			'controller.api.editor',
			'controller.api.design',
			'controller.shortcode',
			'controller.sync_hooks',
			'controller.elementor',
		);
		foreach ( $controllers as $id ) {
			$controller = $this->container->get( $id );
			if ( $controller instanceof Controller ) {
				$controller->register( $this->loader );
			}
		}

		/** Let addons (Elementor, Gutenberg, SEO modules…) hook in. */
		do_action( 'tablex_register', $this->container, $this->loader );

		$this->loader->run();
	}

	private function register_services(): void {
		$c = $this->container;

		$c->set(
			'sources',
			static function () {
				$registry = new SourceRegistry();
				$registry->add( new TablePressAdapter() );
				do_action( 'tablex_register_sources', $registry );
				return $registry;
			}
		);
		$c->set( 'validator', static fn() => new Validator() );
		$c->set(
			'import',
			static fn( ServiceContainer $c ) => new ImportManager( $c->get( 'sources' ), $c->get( 'validator' ) )
		);
		$c->set(
			'sync',
			static fn( ServiceContainer $c ) => new SyncManager( $c->get( 'sources' ), $c->get( 'import' ) )
		);
		$c->set( 'renderer', static fn() => new TableRenderer() );
		$c->set( 'editor', static fn( ServiceContainer $c ) => new TableEditor( $c->get( 'renderer' ) ) );
		$c->set( 'controller.elementor', static fn( ServiceContainer $c ) => new \TableX\Integrations\Elementor\ElementorController( $c->get( 'renderer' ) ) );
		$c->set( 'controller.api.design', static fn( ServiceContainer $c ) => new DesignController( $c->get( 'renderer' ) ) );
		$c->set( 'controller.api.editor', static fn( ServiceContainer $c ) => new EditorController( $c->get( 'editor' ) ) );

		$c->set( 'controller.admin', static fn() => new AdminController() );
		$c->set( 'controller.api.sources', static fn( ServiceContainer $c ) => new SourcesController( $c->get( 'sources' ) ) );
		$c->set( 'controller.api.jobs', static fn( ServiceContainer $c ) => new JobsController( $c->get( 'import' ) ) );
		$c->set(
			'controller.api.tables',
			static fn( ServiceContainer $c ) => new TablesController( $c->get( 'sync' ), $c->get( 'import' ) )
		);
		$c->set( 'controller.shortcode', static fn( ServiceContainer $c ) => new ShortcodeController( $c->get( 'renderer' ) ) );
		$c->set( 'controller.sync_hooks', static fn( ServiceContainer $c ) => new SyncHooksController( $c->get( 'sync' ) ) );
	}

	/**
	 * Capability required for every TableX admin/REST action.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'tablex_capability', 'manage_options' );
	}
}
