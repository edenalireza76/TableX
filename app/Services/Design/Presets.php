<?php
/**
 * Built-in design presets (code) + user presets (tablix_design_presets table).
 * A preset is a partial token map layered over DesignSchema defaults.
 *
 * @package Tablix
 */

namespace Tablix\Services\Design;

use Tablix\Models\DesignPreset;

defined( 'ABSPATH' ) || exit;

final class Presets {

	public const DEFAULT_SLUG = 'modern';

	/** @var array<string, array<string, mixed>>|null Per-request cache. */
	private static ?array $cache = null;

	/** @return array<string, array{label:string, tokens:array<string, mixed>}> */
	public static function builtin(): array {
		return array(
			'modern'     => array(
				'label'  => __( 'Modern', 'tablix' ),
				'tokens' => array(),
			),
			'ocean'      => array(
				'label'  => __( 'Ocean', 'tablix' ),
				'tokens' => array( 'accent' => '#0284c7', 'radius' => 18, 'shadow' => 'medium' ),
			),
			'emerald'    => array(
				'label'  => __( 'Emerald', 'tablix' ),
				'tokens' => array( 'accent' => '#059669', 'header_style' => 'soft', 'hover_effect' => 'accent', 'radius' => 12 ),
			),
			'sunset'     => array(
				'label'  => __( 'Sunset', 'tablix' ),
				'tokens' => array( 'accent' => '#ea580c', 'header_style' => 'gradient', 'radius' => 20, 'shadow' => 'medium' ),
			),
			'rose'       => array(
				'label'  => __( 'Comparison', 'tablix' ),
				'tokens' => array( 'accent' => '#db2777', 'highlight_first_col' => true, 'border_mode' => 'all', 'header_align' => 'center', 'text_align' => 'center' ),
			),
			'minimal'    => array(
				'label'  => __( 'Minimal', 'tablix' ),
				'tokens' => array( 'accent' => '#111827', 'header_style' => 'underline', 'shadow' => 'none', 'radius' => 0, 'cell_px' => 12, 'hover_effect' => 'none' ),
			),
			'midnight'   => array(
				'label'  => __( 'Midnight (dark)', 'tablix' ),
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
				'label'  => __( 'Paper', 'tablix' ),
				'tokens' => array( 'accent' => '#78350f', 'body_bg' => '#fffbeb', 'header_style' => 'soft', 'font_family' => 'serif', 'border_mode' => 'all', 'radius' => 6, 'shadow' => 'none' ),
			),
			'compact'    => array(
				'label'  => __( 'Compact data', 'tablix' ),
				'tokens' => array( 'accent' => '#334155', 'header_style' => 'solid', 'cell_py' => 6, 'cell_px' => 10, 'font_size' => 13, 'header_font_size' => 13, 'radius' => 8, 'border_mode' => 'all', 'shadow' => 'none' ),
			),
			'tablepress' => array(
				'label'  => __( 'TablePress Classic', 'tablix' ),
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
