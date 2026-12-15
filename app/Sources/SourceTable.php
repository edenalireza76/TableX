<?php
/**
 * Immutable snapshot of a table as read from a source.
 *
 * @package TableX
 */

namespace TableX\Sources;

use TableX\Services\Import\CanonicalSerializer;

defined( 'ABSPATH' ) || exit;

final class SourceTable {

	public string $source_type;
	public string $source_id;
	public int $post_id;
	public string $title;
	public string $description;
	public int $author_id;
	public string $modified;

	/** @var array<int, string[]> Normalized matrix (list of rows, cells as strings). */
	public array $data;

	/** @var array<string, mixed> Raw options exactly as stored by the source. */
	public array $options;

	/** @var array<string, mixed> Raw visibility exactly as stored by the source. */
	public array $visibility;

	/** @var array<string, mixed> Other metadata (shortcode, versions, read method…). */
	public array $meta;

	/** @var string[] Non-fatal issues found while reading. */
	public array $warnings;

	/**
	 * @param array<string, mixed> $args
	 */
	public function __construct( array $args ) {
		$this->source_type = (string) $args['source_type'];
		$this->source_id   = (string) $args['source_id'];
		$this->post_id     = (int) ( $args['post_id'] ?? 0 );
		$this->title       = (string) ( $args['title'] ?? '' );
		$this->description = (string) ( $args['description'] ?? '' );
		$this->author_id   = (int) ( $args['author_id'] ?? 0 );
		$this->modified    = (string) ( $args['modified'] ?? '' );
		$this->data        = CanonicalSerializer::normalize_matrix( (array) ( $args['data'] ?? array() ) );
		$this->options     = (array) ( $args['options'] ?? array() );
		$this->visibility  = (array) ( $args['visibility'] ?? array() );
		$this->meta        = (array) ( $args['meta'] ?? array() );
		$this->warnings    = array_values( (array) ( $args['warnings'] ?? array() ) );
	}

	public function row_count(): int {
		return count( $this->data );
	}

	public function col_count(): int {
		$max = 0;
		foreach ( $this->data as $row ) {
			$max = max( $max, count( $row ) );
		}
		return $max;
	}

	public function content_checksum(): string {
		return CanonicalSerializer::content_checksum( $this->data );
	}

	/** Checksum over everything that defines the source table (content + settings + texts). */
	public function full_checksum(): string {
		return CanonicalSerializer::checksum(
			array(
				'title'       => $this->title,
				'description' => $this->description,
				'content'     => $this->content_checksum(),
				'options'     => $this->options,
				'visibility'  => $this->visibility,
			),
			'source-full'
		);
	}
}
