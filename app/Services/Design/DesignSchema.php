<?php
/**
 * Design tokens: the single definition used by the Design Studio UI (served
 * via REST), the Elementor widget controls, sanitization and the CSS builder.
 *
 * Empty color = "auto" (derived from the accent color in CSS).
 *
 * @package TableX
 */

namespace TableX\Services\Design;

defined( 'ABSPATH' ) || exit;

final class DesignSchema {

	/**
	 * group => [label, tokens => [key => def]]
	 * def: type (color|range|select|bool|css), default, label, + min/max/step/unit or options.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function groups(): array {
		$align = array(
			'start'  => __( 'Start', 'tablex' ),
			'center' => __( 'Center', 'tablex' ),
			'end'    => __( 'End', 'tablex' ),
		);
		return array(
			'colors'     => array(
				'label'  => __( 'Colors', 'tablex' ),
				'tokens' => array(
					'accent'       => array( 'type' => 'color', 'default' => '#106b7e', 'label' => __( 'Accent', 'tablex' ) ),
					'header_bg'    => array( 'type' => 'color', 'default' => '', 'label' => __( 'Header background', 'tablex' ) ),
					'header_text'  => array( 'type' => 'color', 'default' => '', 'label' => __( 'Header text', 'tablex' ) ),
					'body_bg'      => array( 'type' => 'color', 'default' => '', 'label' => __( 'Body background', 'tablex' ) ),
					'body_text'    => array( 'type' => 'color', 'default' => '', 'label' => __( 'Body text', 'tablex' ) ),
					'stripe_bg'    => array( 'type' => 'color', 'default' => '', 'label' => __( 'Stripe background', 'tablex' ) ),
					'hover_bg'     => array( 'type' => 'color', 'default' => '', 'label' => __( 'Hover background', 'tablex' ) ),
					'border_color' => array( 'type' => 'color', 'default' => '', 'label' => __( 'Border color', 'tablex' ) ),
					'link_color'   => array( 'type' => 'color', 'default' => '', 'label' => __( 'Link color', 'tablex' ) ),
				),
			),
			'typography' => array(
				'label'  => __( 'Typography', 'tablex' ),
				'tokens' => array(
					'font_family'      => array(
						'type'    => 'select',
						'default' => 'inherit',
						'label'   => __( 'Font', 'tablex' ),
						'options' => array(
							'inherit'   => __( 'Theme font', 'tablex' ),
							'vazirmatn' => __( 'Vazirmatn (if installed by your theme)', 'tablex' ),
							'system'    => __( 'System UI', 'tablex' ),
							'serif'     => __( 'Serif', 'tablex' ),
							'monospace' => __( 'Monospace', 'tablex' ),
						),
					),
					'font_size'        => array( 'type' => 'range', 'default' => 15, 'min' => 11, 'max' => 24, 'step' => 1, 'unit' => 'px', 'label' => __( 'Body size', 'tablex' ) ),
					'header_font_size' => array( 'type' => 'range', 'default' => 15, 'min' => 11, 'max' => 28, 'step' => 1, 'unit' => 'px', 'label' => __( 'Header size', 'tablex' ) ),
					'header_weight'    => array(
						'type'    => 'select',
						'default' => '700',
						'label'   => __( 'Header weight', 'tablex' ),
						'options' => array( '400' => '400', '500' => '500', '600' => '600', '700' => '700', '800' => '800' ),
					),
					'line_height'      => array( 'type' => 'range', 'default' => 1.6, 'min' => 1, 'max' => 2.4, 'step' => 0.1, 'unit' => '', 'label' => __( 'Line height', 'tablex' ) ),
					'text_align'       => array( 'type' => 'select', 'default' => 'start', 'label' => __( 'Body alignment', 'tablex' ), 'options' => $align ),
					'header_align'     => array( 'type' => 'select', 'default' => 'start', 'label' => __( 'Header alignment', 'tablex' ), 'options' => $align ),
					'header_transform' => array(
						'type'    => 'select',
						'default' => 'none',
						'label'   => __( 'Header case', 'tablex' ),
						'options' => array(
							'none'      => __( 'Normal', 'tablex' ),
							'uppercase' => __( 'UPPERCASE', 'tablex' ),
						),
					),
				),
			),
			'layout'     => array(
				'label'  => __( 'Layout & borders', 'tablex' ),
				'tokens' => array(
					'row_layout'   => array(
						'type'    => 'select',
						'default' => 'standard',
						'label'   => __( 'Row layout', 'tablex' ),
						'options' => array(
							'standard' => __( 'Standard', 'tablex' ),
							'floating' => __( 'Floating rows', 'tablex' ),
							'boxed'    => __( 'Boxed cells', 'tablex' ),
							'lines'    => __( 'Minimal lines', 'tablex' ),
						),
					),
					'header_style' => array(
						'type'    => 'select',
						'default' => 'gradient',
						'label'   => __( 'Header style', 'tablex' ),
						'options' => array(
							'gradient'  => __( 'Gradient', 'tablex' ),
							'solid'     => __( 'Solid', 'tablex' ),
							'soft'      => __( 'Soft tint', 'tablex' ),
							'underline' => __( 'Underline', 'tablex' ),
						),
					),
					'cell_py'      => array( 'type' => 'range', 'default' => 14, 'min' => 4, 'max' => 32, 'step' => 1, 'unit' => 'px', 'label' => __( 'Cell padding (vertical)', 'tablex' ) ),
					'cell_px'      => array( 'type' => 'range', 'default' => 18, 'min' => 6, 'max' => 40, 'step' => 1, 'unit' => 'px', 'label' => __( 'Cell padding (horizontal)', 'tablex' ) ),
					'radius'       => array( 'type' => 'range', 'default' => 14, 'min' => 0, 'max' => 32, 'step' => 1, 'unit' => 'px', 'label' => __( 'Corner radius', 'tablex' ) ),
					'border_mode'  => array(
						'type'    => 'select',
						'default' => 'rows',
						'label'   => __( 'Borders', 'tablex' ),
						'options' => array(
							'rows'  => __( 'Between rows', 'tablex' ),
							'all'   => __( 'All cells', 'tablex' ),
							'outer' => __( 'Outline only', 'tablex' ),
							'none'  => __( 'None', 'tablex' ),
						),
					),
					'border_width' => array( 'type' => 'range', 'default' => 1, 'min' => 0, 'max' => 4, 'step' => 1, 'unit' => 'px', 'label' => __( 'Border width', 'tablex' ) ),
					'shadow'       => array(
						'type'    => 'select',
						'default' => 'soft',
						'label'   => __( 'Shadow', 'tablex' ),
						'options' => array(
							'none'   => __( 'None', 'tablex' ),
							'soft'   => __( 'Soft', 'tablex' ),
							'medium' => __( 'Medium', 'tablex' ),
							'strong' => __( 'Strong', 'tablex' ),
						),
					),
					'width'        => array(
						'type'    => 'select',
						'default' => 'full',
						'label'   => __( 'Width', 'tablex' ),
						'options' => array(
							'full' => __( 'Full width', 'tablex' ),
							'auto' => __( 'Fit content', 'tablex' ),
						),
					),
				),
			),
			'effects'    => array(
				'label'  => __( 'Effects', 'tablex' ),
				'tokens' => array(
					'hover_effect'        => array(
						'type'    => 'select',
						'default' => 'highlight',
						'label'   => __( 'Row hover', 'tablex' ),
						'options' => array(
							'highlight' => __( 'Highlight', 'tablex' ),
							'accent'    => __( 'Accent bar', 'tablex' ),
							'none'      => __( 'None', 'tablex' ),
						),
					),
					'highlight_first_col' => array( 'type' => 'bool', 'default' => false, 'label' => __( 'Emphasize first column', 'tablex' ) ),
					'sticky_header'       => array( 'type' => 'bool', 'default' => false, 'label' => __( 'Sticky header (with max height)', 'tablex' ) ),
					'max_height'          => array( 'type' => 'range', 'default' => 0, 'min' => 0, 'max' => 1200, 'step' => 20, 'unit' => 'px', 'label' => __( 'Max height (0 = none)', 'tablex' ) ),
				),
			),
			'responsive' => array(
				'label'  => __( 'Mobile', 'tablex' ),
				'tokens' => array(
					'mobile_mode'     => array(
						'type'    => 'select',
						'default' => 'scroll',
						'label'   => __( 'On small screens', 'tablex' ),
						'options' => array(
							'scroll' => __( 'Horizontal scroll', 'tablex' ),
							'cards'  => __( 'Stack rows as cards', 'tablex' ),
						),
					),
					'breakpoint'      => array(
						'type'    => 'select',
						'default' => '640',
						'label'   => __( 'Breakpoint', 'tablex' ),
						'options' => array(
							'480'  => '480 px',
							'560'  => '560 px',
							'640'  => '640 px',
							'768'  => '768 px',
							'900'  => '900 px',
							'1024' => '1024 px',
						),
					),
					'first_col_sticky' => array( 'type' => 'bool', 'default' => false, 'label' => __( 'Sticky first column when scrolling', 'tablex' ) ),
				),
			),
			'advanced'   => array(
				'label'  => __( 'Custom CSS', 'tablex' ),
				'tokens' => array(
					'custom_css' => array( 'type' => 'css', 'default' => '', 'label' => __( 'CSS (use "selector" for this table)', 'tablex' ) ),
				),
			),
		);
	}

	/** @return array<string, array<string, mixed>> flat key => def */
	public static function tokens(): array {
		static $flat = null;
		if ( null === $flat ) {
			$flat = array();
			foreach ( self::groups() as $group ) {
				foreach ( $group['tokens'] as $key => $def ) {
					$flat[ $key ] = $def;
				}
			}
		}
		return $flat;
	}

	/** @return array<string, mixed> */
	public static function defaults(): array {
		return array_map(
			static function ( $def ) {
				return $def['default'];
			},
			self::tokens()
		);
	}

	/**
	 * Sanitize a partial token map. Unknown keys are dropped; invalid values removed
	 * (so they fall back to the preset/default instead of becoming garbage).
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$out = array();
		foreach ( self::tokens() as $key => $def ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$v = $input[ $key ];
			switch ( $def['type'] ) {
				case 'color':
					$v = is_string( $v ) ? trim( $v ) : '';
					if ( '' === $v || 'transparent' === $v ) {
						$out[ $key ] = $v;
					} elseif ( sanitize_hex_color( $v ) ) {
						$out[ $key ] = strtolower( (string) sanitize_hex_color( $v ) );
					}
					break;
				case 'range':
					if ( is_numeric( $v ) ) {
						$n           = max( (float) $def['min'], min( (float) $def['max'], (float) $v ) );
						$out[ $key ] = ( (float) $def['step'] ) < 1 ? round( $n, 2 ) : (int) round( $n );
					}
					break;
				case 'select':
					if ( isset( $def['options'][ (string) $v ] ) ) {
						$out[ $key ] = (string) $v;
					}
					break;
				case 'bool':
					$out[ $key ] = rest_sanitize_boolean( $v );
					break;
				case 'css':
					$out[ $key ] = self::sanitize_css( (string) $v );
					break;
			}
		}
		return $out;
	}

	/**
	 * Keep CSS as CSS: no markup, no imports, no script-ish values.
	 */
	public static function sanitize_css( string $css ): string {
		$css = str_replace( '<', '', wp_strip_all_tags( $css ) );
		$css = preg_replace( '/@import[^;]*;?|expression\s*\(|javascript\s*:|behavior\s*:|-moz-binding/i', '', $css );
		$css = str_replace( '>', ' ', (string) $css ); // Child combinator is not supported; treated as a descendant selector.
		return trim( substr( (string) $css, 0, 20000 ) );
	}
}
