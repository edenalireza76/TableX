<?php
/**
 * Base REST controller: namespace, capability check (cookie auth requires the
 * wp_rest nonce, enforced by core), consistent error handling.
 *
 * @package TableX
 */

namespace TableX\Controllers\Api;

use TableX\Core\Controller;
use TableX\Core\Loader;
use TableX\Core\Plugin;

defined( 'ABSPATH' ) || exit;

abstract class RestController implements Controller {

	public const REST_NAMESPACE = 'tablex/v1';

	public function register( Loader $loader ): void {
		$loader->action( 'rest_api_init', array( $this, 'routes' ) );
	}

	abstract public function routes(): void;

	public function can_manage(): bool {
		return current_user_can( Plugin::capability() );
	}

	/**
	 * Wrap a callable so uncaught exceptions become clean REST errors instead of
	 * fatal HTML output.
	 *
	 * @param callable $callback
	 */
	protected function guard( callable $callback ): callable {
		return static function ( \WP_REST_Request $request ) use ( $callback ) {
			try {
				return rest_ensure_response( $callback( $request ) );
			} catch ( \Throwable $e ) {
				return new \WP_Error( 'tablex_internal_error', $e->getMessage(), array( 'status' => 500 ) );
			}
		};
	}

	/**
	 * @param string $methods
	 * @param callable $callback
	 * @param array<string, mixed> $args
	 */
	protected function route( string $path, string $methods, callable $callback, array $args = array() ): void {
		register_rest_route(
			self::REST_NAMESPACE,
			$path,
			array(
				'methods'             => $methods,
				'callback'            => $this->guard( $callback ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => $args,
			)
		);
	}
}
