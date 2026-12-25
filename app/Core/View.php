<?php
/**
 * Renders PHP templates from app/Views. Templates receive a single $view array.
 *
 * @package TableX
 */

namespace TableX\Core;

defined( 'ABSPATH' ) || exit;

final class View {

	/**
	 * Output a template directly (the template escapes everything it prints).
	 *
	 * @param array<string, mixed> $view Template variables.
	 */
	public static function display( string $template, array $view = array() ): void {
		$file = self::file( $template, $view );
		if ( '' !== $file ) {
			( static function ( $__file, $view ) {
				include $__file;
			} )( $file, $view );
		}
	}

	/**
	 * Resolve a template path inside app/Views ('' if missing).
	 *
	 * @param array<string, mixed> $view
	 */
	private static function file( string $template, array $view ): string {
		$template = trim( str_replace( array( '..', '\\' ), array( '', '/' ), $template ), '/' );
		$file     = (string) apply_filters( 'tablex_view_file', TABLEX_PATH . 'app/Views/' . $template . '.php', $template, $view );
		return is_readable( $file ) ? $file : '';
	}

	/**
	 * Render a template to a string.
	 *
	 * @param array<string, mixed> $view Template variables.
	 */
	public static function render( string $template, array $view = array() ): string {
		ob_start();
		self::display( $template, $view );
		return (string) ob_get_clean();
	}
}
