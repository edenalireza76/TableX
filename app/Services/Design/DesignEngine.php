<?php
/**
 * Resolves the design of a table and turns it into scoped CSS + wrapper classes.
 *
 * Layers (later wins): schema defaults → site default preset/tokens (Settings)
 * → table preset → table tokens → context overrides (e.g. an Elementor widget).
 *
 * Everything is scoped to the table's wrapper id, so styles never leak and two
 * tables with different designs can live on one page.
 *
 * @package TableX
 */

namespace TableX\Services\Design;

defined( 'ABSPATH' ) || exit;

final class DesignEngine {

	public const OPTION_DEFAULTS = 'tablex_design_defaults';

	/** @return array{preset:string, tokens:array<string, mixed>} */
	public static function site_defaults(): array {
		$opt = get_option( self::OPTION_DEFAULTS, array() );
		$opt = is_array( $opt ) ? $opt : array();
		return array(
			'preset' => Presets::exists( (string) ( $opt['preset'] ?? '' ) ) ? (string) $opt['preset'] : Presets::DEFAULT_SLUG,
			'tokens' => DesignSchema::sanitize( (array) ( $opt['tokens'] ?? array() ) ),
		);
	}

	/**
	 * Normalize a stored style ({preset, tokens}). An empty preset means "site default".
	 *
	 * @param mixed $style
	 * @return array{preset:string, tokens:array<string, mixed>}
	 */
	public static function normalize_style( $style ): array {
		$style  = is_array( $style ) ? $style : array();
		$preset = (string) ( $style['preset'] ?? '' );
		return array(
			'preset' => '' !== $preset && Presets::exists( $preset ) ? $preset : '',
			'tokens' => DesignSchema::sanitize( (array) ( $style['tokens'] ?? array() ) ),
		);
	}

	/**
	 * @param array<string, mixed> $style    Table style {preset, tokens}.
	 * @param array<string, mixed> $override Context override {preset?, tokens?}.
	 * @return array<string, mixed> Full token map.
	 */
	public static function resolve( array $style, array $override = array() ): array {
		$site   = self::site_defaults();
		$style  = self::normalize_style( $style );
		$over   = self::normalize_style( $override );
		$preset = '' !== $over['preset'] ? $over['preset'] : ( '' !== $style['preset'] ? $style['preset'] : $site['preset'] );

		$tokens = DesignSchema::defaults();
		$tokens = array_merge( $tokens, Presets::tokens_for( $site['preset'] ), $site['tokens'] );
		if ( $preset !== $site['preset'] ) {
			// A different preset replaces the site layer entirely.
			$tokens = array_merge( DesignSchema::defaults(), Presets::tokens_for( $preset ) );
		}
		$tokens = array_merge( $tokens, $style['tokens'], $over['tokens'] );
		$tokens['_preset'] = $preset;
		return $tokens;
	}

	/**
	 * Wrapper classes expressing non-color tokens.
	 *
	 * @param array<string, mixed> $t
	 * @return string[]
	 */
	public static function classes( array $t ): array {
		$c = array(
			'tbx-head-' . $t['header_style'],
			'tbx-rows-' . $t['row_layout'],
			'tbx-border-' . $t['border_mode'],
			'tbx-shadow-' . $t['shadow'],
			'tbx-hover-' . $t['hover_effect'],
			'tbx-m-' . $t['mobile_mode'],
			'tbx-w-' . $t['width'],
			'tbx-preset-' . sanitize_html_class( (string) $t['_preset'] ),
		);
		if ( ! empty( $t['highlight_first_col'] ) ) {
			$c[] = 'tbx-first-col';
		}
		if ( ! empty( $t['sticky_header'] ) ) {
			$c[] = 'tbx-sticky';
		}
		if ( ! empty( $t['first_col_sticky'] ) ) {
			$c[] = 'tbx-sticky-col';
		}
		if ( 'uppercase' === $t['header_transform'] ) {
			$c[] = 'tbx-upper';
		}
		if ( 'cards' === $t['mobile_mode'] ) {
			$c[] = 'tbx-bp-' . ( in_array( (string) $t['breakpoint'], self::BREAKPOINTS, true ) ? $t['breakpoint'] : '640' );
		}
		return $c;
	}

	/** Breakpoints for the stacked "cards" layout (each has a container query in tablex.css). */
	public const BREAKPOINTS = array( '480', '560', '640', '768', '900', '1024' );

	/**
	 * Design tokens as CSS custom properties, for the wrapper's style attribute.
	 * No <style> element is printed: the stylesheet reads these variables.
	 *
	 * @param array<string, mixed> $t
	 */
	public static function vars( array $t ): string {
		$fonts = array(
			'inherit'   => 'inherit',
			'system'    => 'system-ui,-apple-system,Segoe UI,Tahoma,sans-serif',
			'serif'     => 'Georgia,Times New Roman,serif',
			'monospace' => 'ui-monospace,Menlo,Consolas,monospace',
			'vazirmatn' => 'Vazirmatn,Vazir,Tahoma,sans-serif',
		);
		$align = array(
			'start'  => 'start',
			'center' => 'center',
			'end'    => 'end',
		);
		$vars  = array(
			'--tbx-accent'      => $t['accent'],
			'--tbx-head-bg'     => $t['header_bg'],
			'--tbx-head-text'   => $t['header_text'],
			'--tbx-body-bg'     => $t['body_bg'],
			'--tbx-body-text'   => $t['body_text'],
			'--tbx-stripe'      => $t['stripe_bg'],
			'--tbx-hover'       => $t['hover_bg'],
			'--tbx-border'      => $t['border_color'],
			'--tbx-link'        => $t['link_color'],
			'--tbx-font'        => $fonts[ $t['font_family'] ] ?? 'inherit',
			'--tbx-size'        => $t['font_size'] . 'px',
			'--tbx-head-size'   => $t['header_font_size'] . 'px',
			'--tbx-head-weight' => $t['header_weight'],
			'--tbx-lh'          => (string) $t['line_height'],
			'--tbx-align'       => $align[ $t['text_align'] ] ?? 'start',
			'--tbx-head-align'  => $align[ $t['header_align'] ] ?? 'start',
			'--tbx-py'          => $t['cell_py'] . 'px',
			'--tbx-px'          => $t['cell_px'] . 'px',
			'--tbx-radius'      => $t['radius'] . 'px',
			'--tbx-bw'          => $t['border_width'] . 'px',
			'--tbx-max-h'       => (int) $t['max_height'] > 0 ? (int) $t['max_height'] . 'px' : 'none',
		);
		$decl  = array();
		foreach ( $vars as $k => $v ) {
			if ( '' !== (string) $v ) {
				$decl[] = $k . ':' . $v;
			}
		}
		// No trailing ";" so the attribute is identical after wp_kses()/safecss_filter_attr().
		return implode( ';', $decl );
	}

	/**
	 * The table's custom CSS with "selector" scoped to its wrapper ('' if none).
	 * Printed through wp_add_inline_style() by the renderer, never inline.
	 *
	 * @param array<string, mixed> $t
	 */
	public static function custom_css( string $scope, array $t ): string {
		$custom = trim( (string) ( $t['custom_css'] ?? '' ) );
		return '' === $custom ? '' : str_replace( 'selector', '#' . $scope, $custom );
	}
}
