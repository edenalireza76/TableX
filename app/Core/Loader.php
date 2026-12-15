<?php
/**
 * Collects hooks from controllers and registers them in one place.
 *
 * @package Tablix
 */

namespace Tablix\Core;

defined( 'ABSPATH' ) || exit;

final class Loader {

	/** @var array<int, array{0:string,1:string,2:callable,3:int,4:int}> */
	private array $hooks = array();

	public function action( string $hook, callable $callback, int $priority = 10, int $args = 1 ): void {
		$this->hooks[] = array( 'action', $hook, $callback, $priority, $args );
	}

	public function filter( string $hook, callable $callback, int $priority = 10, int $args = 1 ): void {
		$this->hooks[] = array( 'filter', $hook, $callback, $priority, $args );
	}

	public function run(): void {
		foreach ( $this->hooks as $hook ) {
			list( $type, $name, $callback, $priority, $args ) = $hook;
			if ( 'action' === $type ) {
				add_action( $name, $callback, $priority, $args );
			} else {
				add_filter( $name, $callback, $priority, $args );
			}
		}
		$this->hooks = array();
	}
}
