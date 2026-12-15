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
 * @package Tablix
 */

namespace Tablix\Services\Design;

defined( 'ABSPATH' ) || exit;

final class DesignEngine {

	public const OPTION_DEFAULTS = 'tablix_design_defaults';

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
			'tx-head-' . $t['header_style'],
			'tx-border-' . $t['border_mode'],
			'tx-shadow-' . $t['shadow'],
			'tx-hover-' . $t['hover_effect'],
			'tx-m-' . $t['mobile_mode'],
			'tx-w-' . $t['width'],
			'tx-preset-' . sanitize_html_class( (string) $t['_preset'] ),
		);
		if ( ! empty( $t['highlight_first_col'] ) ) {
			$c[] = 'tx-first-col';
		}
		if ( ! empty( $t['sticky_header'] ) ) {
			$c[] = 'tx-sticky';
		}
		if ( ! empty( $t['first_col_sticky'] ) ) {
			$c[] = 'tx-sticky-col';
		}
		if ( 'uppercase' === $t['header_transform'] ) {
			$c[] = 'tx-upper';
		}
		return $c;
	}

	/**
	 * Scoped CSS: custom properties + breakpoint rules + custom CSS.
	 *
	 * @param array<string, mixed> $t
	 */
	public static function css( string $scope, array $t ): string {
		$fonts = array(
			'inherit'   => 'inherit',
			'system'    => 'system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif',
			'serif'     => 'Georgia,"Times New Roman",serif',
			'monospace' => 'ui-monospace,Menlo,Consolas,monospace',
		);
		$align = array(
			'start'  => 'start',
			'center' => 'center',
			'end'    => 'end',
		);
		$vars = array(
			'--tx-accent'     => $t['accent'],
			'--tx-head-bg'    => $t['header_bg'],
			'--tx-head-text'  => $t['header_text'],
			'--tx-body-bg'    => $t['body_bg'],
			'--tx-body-text'  => $t['body_text'],
			'--tx-stripe'     => $t['stripe_bg'],
			'--tx-hover'      => $t['hover_bg'],
			'--tx-border'     => $t['border_color'],
			'--tx-link'       => $t['link_color'],
			'--tx-font'       => $fonts[ $t['font_family'] ] ?? 'inherit',
			'--tx-size'       => $t['font_size'] . 'px',
			'--tx-head-size'  => $t['header_font_size'] . 'px',
			'--tx-head-weight' => $t['header_weight'],
			'--tx-lh'         => (string) $t['line_height'],
			'--tx-align'      => $align[ $t['text_align'] ] ?? 'start',
			'--tx-head-align' => $align[ $t['header_align'] ] ?? 'start',
			'--tx-py'         => $t['cell_py'] . 'px',
			'--tx-px'         => $t['cell_px'] . 'px',
			'--tx-radius'     => $t['radius'] . 'px',
			'--tx-bw'         => $t['border_width'] . 'px',
			'--tx-max-h'      => (int) $t['max_height'] > 0 ? (int) $t['max_height'] . 'px' : 'none',
		);
		$decl = '';
		foreach ( $vars as $k => $v ) {
			if ( '' !== (string) $v ) {
				$decl .= $k . ':' . $v . ';';
			}
		}
		$sel = '#' . $scope;
		$css = $sel . '{' . $decl . '}';

		if ( 'cards' === $t['mobile_mode'] ) {
			$bp   = (int) $t['breakpoint'];
			$card = $sel . ' .tablix-table,' . $sel . ' .tablix-table tbody,' . $sel . ' .tablix-table tr,' . $sel . ' .tablix-table td{display:block;width:100%;box-sizing:border-box}'
				. $sel . ' .tablix-table thead{display:none}'
				. $sel . ' .tablix-table tbody tr{margin:0 0 12px;border:var(--tx-bw,1px) solid var(--tx-border-c);border-radius:var(--tx-radius,12px);overflow:hidden;background:var(--tx-body-bg-c)}'
				. $sel . ' .tablix-table td{display:flex;gap:12px;justify-content:space-between;align-items:baseline;border:0;border-bottom:1px solid var(--tx-border-c);text-align:end;overflow-wrap:anywhere;min-width:0}'
				. $sel . ' .tablix-table td:last-child{border-bottom:0}'
				. $sel . ' .tablix-table td[data-label]::before{content:attr(data-label);font-weight:var(--tx-head-weight,700);color:var(--tx-accent-c);flex:0 0 40%;text-align:start}'
				. $sel . ' .tablix-frame{box-shadow:none;border:0;background:transparent;overflow:visible}';
			// Container query: reacts to the table's own width (works in sidebars, columns and previews).
			$css .= '@container tablix (max-width:' . $bp . 'px){' . $card . '}';
		}

		$custom = (string) ( $t['custom_css'] ?? '' );
		if ( '' !== $custom ) {
			$css .= str_replace( 'selector', $sel, $custom );
		}
		return $css;
	}
}
