<?php
/**
 * Registry of source adapters.
 *
 * @package TableX
 */

namespace TableX\Sources;

defined( 'ABSPATH' ) || exit;

final class SourceRegistry {

	/** @var array<string, SourceAdapterInterface> */
	private array $adapters = array();

	public function add( SourceAdapterInterface $adapter ): void {
		$this->adapters[ $adapter->type() ] = $adapter;
	}

	/** @return SourceAdapterInterface|null */
	public function get( string $type ) {
		return $this->adapters[ $type ] ?? null;
	}

	/** @return array<string, SourceAdapterInterface> */
	public function all(): array {
		return $this->adapters;
	}
}
