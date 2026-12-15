<?php
/**
 * Minimal dependency-injection container (lazy singletons).
 *
 * @package Tablix
 */

namespace Tablix\Core;

defined( 'ABSPATH' ) || exit;

final class ServiceContainer {

	/** @var array<string, callable> */
	private array $factories = array();

	/** @var array<string, object> */
	private array $instances = array();

	/**
	 * Register a factory. The factory receives the container.
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] ) || isset( $this->instances[ $id ] );
	}

	/**
	 * @return object
	 */
	public function get( string $id ) {
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}
		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new \InvalidArgumentException( sprintf( 'Tablix service "%s" is not registered.', $id ) );
		}
		$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
		return $this->instances[ $id ];
	}
}
