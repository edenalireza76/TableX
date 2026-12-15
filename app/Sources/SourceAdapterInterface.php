<?php
/**
 * Contract for read-only table sources (TablePress today; CSV, Sheets… later).
 * Adapters must never write to the source.
 *
 * @package TableX
 */

namespace TableX\Sources;

defined( 'ABSPATH' ) || exit;

interface SourceAdapterInterface {

	public function type(): string;

	public function label(): string;

	/** Source data exists on this site (plugin may be inactive). */
	public function is_available(): bool;

	/** @return array<string, mixed> Detection details (versions, read method). */
	public function environment(): array;

	/**
	 * Lightweight list for the import screen.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list_tables(): array;

	/**
	 * Full, unmodified table.
	 *
	 * @return SourceTable|\WP_Error
	 */
	public function load( string $source_id );

	/**
	 * Map raw source options to TableX content settings.
	 *
	 * @return array{settings: array<string, mixed>, unmapped: string[]}
	 */
	public function map_settings( SourceTable $table ): array;
}
