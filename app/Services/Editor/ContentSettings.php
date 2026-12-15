<?php
/**
 * Schema for content-scope settings: defaults, types and sanitization.
 * Keys match what OptionsMapper produces from TablePress, so imported and
 * natively created tables share one format.
 *
 * @package Tablix
 */

namespace Tablix\Services\Editor;

defined( 'ABSPATH' ) || exit;

final class ContentSettings {

	/** key => [type, default] */
	private const SCHEMA = array(
		'header_rows'          => array( 'int', 1 ),
		'footer_rows'          => array( 'int', 0 ),
		'striped_rows'         => array( 'bool', true ),
		'row_hover'            => array( 'bool', true ),
		'show_title'           => array( 'bool', false ),
		'title_position'       => array( 'position', 'above' ),
		'show_description'     => array( 'bool', false ),
		'description_position' => array( 'position', 'below' ),
		'css_classes'          => array( 'classes', '' ),
		'interactive'          => array( 'bool', true ),
		'sorting'              => array( 'bool', true ),
		'search'               => array( 'bool', true ),
		'pagination'           => array( 'bool', true ),
		'page_length'          => array( 'int', 10 ),
		'page_length_change'   => array( 'bool', true ),
		'info'                 => array( 'bool', true ),
		'scroll_x'             => array( 'bool', false ),
	);

	/** @return array<string, mixed> */
	public static function defaults( int $rows = 0, int $cols = 0 ): array {
		$out = array();
		foreach ( self::SCHEMA as $key => $def ) {
			$out[ $key ] = $def[1];
		}
		$out['visibility'] = array(
			'rows'    => array_fill( 0, max( 0, $rows ), 1 ),
			'columns' => array_fill( 0, max( 0, $cols ), 1 ),
		);
		return $out;
	}

	/**
	 * Sanitize user input. Keys outside the schema that already exist (e.g.
	 * custom_js_commands, source_last_editor from an import) are preserved
	 * untouched; unknown new keys are dropped.
	 *
	 * @param array<string, mixed> $input
	 * @param array<string, mixed> $existing
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, int $rows, int $cols, array $existing = array() ): array {
		$out = array();
		foreach ( $existing as $key => $value ) {
			if ( ! isset( self::SCHEMA[ $key ] ) && 'visibility' !== $key ) {
				$out[ $key ] = $value;
			}
		}
		foreach ( self::SCHEMA as $key => $def ) {
			$value       = array_key_exists( $key, $input ) ? $input[ $key ] : ( $existing[ $key ] ?? $def[1] );
			$out[ $key ] = self::cast( $def[0], $value, $def[1] );
		}
		$out['header_rows'] = min( $out['header_rows'], $rows );
		$out['footer_rows'] = min( $out['footer_rows'], max( 0, $rows - $out['header_rows'] ) );
		$out['page_length'] = max( 1, min( 1000, $out['page_length'] ) );

		$vis               = (array) ( $input['visibility'] ?? $existing['visibility'] ?? array() );
		$out['visibility'] = array(
			'rows'    => self::flags( (array) ( $vis['rows'] ?? array() ), $rows ),
			'columns' => self::flags( (array) ( $vis['columns'] ?? array() ), $cols ),
		);
		return $out;
	}

	/**
	 * @param mixed $value
	 * @param mixed $default
	 * @return mixed
	 */
	private static function cast( string $type, $value, $default ) {
		switch ( $type ) {
			case 'int':
				return is_numeric( $value ) || is_bool( $value ) ? absint( $value ) : (int) $default;
			case 'bool':
				return rest_sanitize_boolean( $value );
			case 'position':
				return 'above' === $value ? 'above' : 'below';
			case 'classes':
				$classes = array();
				foreach ( preg_split( '/\s+/', (string) $value ) as $class ) {
					$class = sanitize_html_class( $class );
					if ( '' !== $class ) {
						$classes[] = $class;
					}
				}
				return implode( ' ', array_unique( $classes ) );
		}
		return $default;
	}

	/**
	 * Normalize a visibility flag list to exactly $n entries of 0/1 (missing = visible).
	 *
	 * @param array<int, mixed> $flags
	 * @return int[]
	 */
	private static function flags( array $flags, int $n ): array {
		$flags = array_values( $flags );
		$out   = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$out[] = isset( $flags[ $i ] ) && 0 === (int) $flags[ $i ] ? 0 : 1;
		}
		return $out;
	}
}
