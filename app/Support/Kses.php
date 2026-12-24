<?php
/**
 * Allowed HTML for escaping rendered tables at output time (late escaping).
 * Post-content tags plus the table structure, data attributes and the scoped
 * <style> element that TableRenderer produces.
 *
 * @package TableX
 */

namespace TableX\Support;

defined( 'ABSPATH' ) || exit;

final class Kses {

	/** @return array<string, array<string, bool>> */
	public static function table(): array {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}
		$allowed = wp_kses_allowed_html( 'post' );
		$cell    = array(
			'class'      => true,
			'colspan'    => true,
			'rowspan'    => true,
			'data-label' => true,
			'scope'      => true,
		);
		$extra   = array(
			'style'   => array(),
			'div'     => array( 'class' => true, 'id' => true, 'data-tablex' => true, 'dir' => true ),
			'table'   => array( 'class' => true, 'id' => true ),
			'caption' => array( 'class' => true ),
			'thead'   => array(),
			'tbody'   => array(),
			'tfoot'   => array(),
			'tr'      => array( 'class' => true ),
			'th'      => $cell,
			'td'      => $cell,
			'h2'      => array( 'class' => true ),
		);
		foreach ( $extra as $tag => $attrs ) {
			$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), $attrs );
		}
		$allowed = (array) apply_filters( 'tablex_allowed_table_html', $allowed );
		return $allowed;
	}

	/**
	 * Escape rendered table HTML for output.
	 */
	public static function table_html( string $html ): string {
		return wp_kses( $html, self::table() );
	}
}
