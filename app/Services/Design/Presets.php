<?php
/**
 * Built-in design presets (code) + user presets (tablex_design_presets table).
 * A preset is a partial token map layered over DesignSchema defaults.
 *
 * @package TableX
 */

namespace TableX\Services\Design;

use TableX\Models\DesignPreset;

defined( 'ABSPATH' ) || exit;

final class Presets {

	public const DEFAULT_SLUG = 'brand';

	/** @var array<string, array<string, mixed>>|null Per-request cache. */
	private static ?array $cache = null;

	/** @return array<string, array{label:string, tokens:array<string, mixed>}> */
	public static function builtin(): array {
		return array(
			'brand'      => array(
				'label'  => __( 'TableX Teal', 'tablex' ),
				'tokens' => array(),
			),
			'aqua'       => array(
				'label'  => __( 'Aqua Soft', 'tablex' ),
				'tokens' => array( 'accent' => '#1b9292', 'header_style' => 'soft', 'hover_effect' => 'accent', 'radius' => 16 ),
			),
			'floating'   => array(
				'label'  => __( 'Floating Rows', 'tablex' ),
				'tokens' => array( 'accent' => '#106b7e', 'row_layout' => 'floating', 'header_style' => 'underline', 'shadow' => 'none', 'radius' => 12, 'cell_py' => 16 ),
			),
			'boxed'      => array(
				'label'  => __( 'Boxed Grid', 'tablex' ),
				'tokens' => array( 'accent' => '#36b0b0', 'row_layout' => 'boxed', 'header_style' => 'solid', 'shadow' => 'none', 'radius' => 10, 'text_align' => 'center', 'header_align' => 'center' ),
			),
			'lines'      => array(
				'label'  => __( 'Editorial Lines', 'tablex' ),
				'tokens' => array( 'accent' => '#0f3d47', 'row_layout' => 'lines', 'header_style' => 'underline', 'shadow' => 'none', 'radius' => 0, 'border_mode' => 'rows', 'header_transform' => 'uppercase', 'header_font_size' => 12 ),
			),
			'modern'     => array(
				'label'  => __( 'Indigo', 'tablex' ),
				'tokens' => array( 'accent' => '#4f46e5' ),
			),
			'ocean'      => array(
				'label'  => __( 'Ocean', 'tablex' ),
				'tokens' => array( 'accent' => '#0284c7', 'radius' => 18, 'shadow' => 'medium' ),
			),
			'emerald'    => array(
				'label'  => __( 'Emerald', 'tablex' ),
				'tokens' => array( 'accent' => '#059669', 'header_style' => 'soft', 'hover_effect' => 'accent', 'radius' => 12 ),
			),
			'sunset'     => array(
				'label'  => __( 'Sunset', 'tablex' ),
				'tokens' => array( 'accent' => '#ea580c', 'header_style' => 'gradient', 'radius' => 20, 'shadow' => 'medium' ),
			),
			'rose'       => array(
				'label'  => __( 'Comparison', 'tablex' ),
				'tokens' => array( 'accent' => '#db2777', 'highlight_first_col' => true, 'border_mode' => 'all', 'header_align' => 'center', 'text_align' => 'center' ),
			),
			'minimal'    => array(
				'label'  => __( 'Minimal', 'tablex' ),
				'tokens' => array( 'accent' => '#111827', 'header_style' => 'underline', 'shadow' => 'none', 'radius' => 0, 'cell_px' => 12, 'hover_effect' => 'none' ),
			),
			'deepsea'    => array(
				'label'  => __( 'Deep Sea (dark)', 'tablex' ),
				'tokens' => array(
					'accent'       => '#36b0b0',
					'body_bg'      => '#0b2a31',
					'body_text'    => '#d8eef0',
					'stripe_bg'    => '#0e333b',
					'hover_bg'     => '#134450',
					'border_color' => '#174a55',
					'link_color'   => '#7fd6d6',
					'header_text'  => '#062126',
					'shadow'       => 'strong',
					'radius'       => 16,
				),
			),
			'midnight'   => array(
				'label'  => __( 'Midnight (dark)', 'tablex' ),
				'tokens' => array(
					'accent'       => '#8b5cf6',
					'body_bg'      => '#0f172a',
					'body_text'    => '#e2e8f0',
					'stripe_bg'    => '#131d36',
					'hover_bg'     => '#1e2a4a',
					'border_color' => '#1e293b',
					'link_color'   => '#a5b4fc',
					'shadow'       => 'strong',
					'radius'       => 16,
				),
			),
			'paper'      => array(
				'label'  => __( 'Paper', 'tablex' ),
				'tokens' => array( 'accent' => '#78350f', 'body_bg' => '#fffbeb', 'header_style' => 'soft', 'font_family' => 'serif', 'border_mode' => 'all', 'radius' => 6, 'shadow' => 'none' ),
			),
			'compact'    => array(
				'label'  => __( 'Compact data', 'tablex' ),
				'tokens' => array( 'accent' => '#334155', 'header_style' => 'solid', 'cell_py' => 6, 'cell_px' => 10, 'font_size' => 13, 'header_font_size' => 13, 'radius' => 8, 'border_mode' => 'all', 'shadow' => 'none' ),
			),
			'tablepress' => array(
				'label'  => __( 'TablePress Classic', 'tablex' ),
				'tokens' => array(
					'accent'       => '#d9edf7',
					'header_style' => 'solid',
					'header_bg'    => '#d9edf7',
					'header_text'  => '#111111',
					'body_bg'      => '#ffffff',
					'body_text'    => '#111111',
					'stripe_bg'    => '#f9f9f9',
					'hover_bg'     => '#f3f3f3',
					'border_color' => '#dddddd',
					'border_mode'  => 'rows',
					'radius'       => 0,
					'shadow'       => 'none',
					'cell_py'      => 8,
					'cell_px'      => 8,
					'font_size'    => 14,
					'header_font_size' => 14,
				),
			),
		);
	}

	/**
	 * All presets: built-in first, then user presets ("custom-{id}").
	 *
	 * @return array<string, array{label:string, tokens:array<string, mixed>, custom:bool, id:int}>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$out = array();
		foreach ( self::builtin() as $slug => $p ) {
			$out[ $slug ] = array( 'label' => $p['label'], 'tokens' => $p['tokens'], 'custom' => false, 'id' => 0 );
		}
		foreach ( DesignPreset::where( array(), 'id ASC', 200 ) as $row ) {
			$config                 = json_decode( (string) $row->config, true );
			$out[ (string) $row->slug ] = array(
				'label'  => (string) $row->name,
				'tokens' => DesignSchema::sanitize( (array) ( $config['tokens'] ?? array() ) ),
				'custom' => true,
				'id'     => $row->id(),
			);
		}
		self::$cache = $out;
		return $out;
	}

	public static function flush(): void {
		self::$cache = null;
	}

	/** @return array<string, mixed> */
	public static function tokens_for( string $slug ): array {
		$all = self::all();
		return $all[ $slug ]['tokens'] ?? array();
	}

	public static function exists( string $slug ): bool {
		return isset( self::all()[ $slug ] );
	}

	/**
	 * @param array<string, mixed> $tokens
	 */
	public static function create( string $name, array $tokens ): DesignPreset {
		$now    = DesignPreset::now();
		$preset = DesignPreset::create(
			array(
				'name'       => $name,
				'slug'       => 'custom-' . substr( md5( $name . microtime() ), 0, 8 ),
				'config'     => (string) wp_json_encode( array( 'tokens' => DesignSchema::sanitize( $tokens ) ) ),
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		self::flush();
		return $preset;
	}
}
