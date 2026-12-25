<?php
/**
 * Plugin Name:       TableX
 * Plugin URI:        https://github.com/edenalireza76/TableX
 * Description:       Beautiful, responsive and SEO-friendly tables: a spreadsheet-style editor, a visual Design Studio, an Elementor widget, HTML/CSV import and export, and lossless TablePress migration.
 * Version:           0.3.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            alirezamoghimian
 * Author URI:        https://alirezamoghimian.ir
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tablex
 * Domain Path:       /languages
 *
 * @package TableX
 */

defined( 'ABSPATH' ) || exit;

define( 'TABLEX_VERSION', '0.3.2' );
define( 'TABLEX_DB_VERSION', 1 );
define( 'TABLEX_FILE', __FILE__ );
define( 'TABLEX_PATH', plugin_dir_path( __FILE__ ) );
define( 'TABLEX_URL', plugin_dir_url( __FILE__ ) );
define( 'TABLEX_BASENAME', plugin_basename( __FILE__ ) );

/*
 * Autoloading: prefer Composer when vendor/ exists, otherwise a small PSR-4
 * loader for the TableX\ namespace mapped to app/ (no build step required).
 */
if ( is_readable( TABLEX_PATH . 'vendor/autoload.php' ) ) {
	require_once TABLEX_PATH . 'vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( $class ) {
			$prefix = 'TableX\\';
			if ( 0 !== strpos( $class, $prefix ) ) {
				return;
			}
			$relative = substr( $class, strlen( $prefix ) );
			$file     = TABLEX_PATH . 'app/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( \TableX\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \TableX\Core\Deactivator::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\TableX\Core\Plugin::instance()->boot();
	}
);
