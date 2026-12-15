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
	 * @param array<string, mixed> $view Template variables.
	 */
	public static function render( string $template, array $view = array() ): string {
		$template = trim( str_replace( array( '..', '\\' ), array( '', '/' ), $template ), '/' );
		$file     = TABLEX_PATH . 'app/Views/' . $template . '.php';

		/** Allow themes/addons to override a template file. */
		$file = (string) apply_filters( 'tablex_view_file', $file, $template, $view );

		if ( ! is_readable( $file ) ) {
			return '';
		}

		ob_start();
		( static function ( $__file, $view ) {
			include $__file;
		} )( $file, $view );
		return (string) ob_get_clean();
	}
}
