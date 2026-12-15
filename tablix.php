<?php
/**
 * Plugin Name:       Tablix
 * Plugin URI:        https://example.com/tablix
 * Description:       Advanced Table Experience for WordPress — an independent table platform with lossless TablePress migration, validation and sync.
 * Version:           0.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Tablix
 * License:           GPL-2.0-or-later
 * Text Domain:       tablix
 * Domain Path:       /languages
 *
 * @package Tablix
 */

defined( 'ABSPATH' ) || exit;

define( 'TABLIX_VERSION', '0.1.1' );
define( 'TABLIX_DB_VERSION', 1 );
define( 'TABLIX_FILE', __FILE__ );
define( 'TABLIX_PATH', plugin_dir_path( __FILE__ ) );
define( 'TABLIX_URL', plugin_dir_url( __FILE__ ) );
define( 'TABLIX_BASENAME', plugin_basename( __FILE__ ) );

/*
 * Autoloading: prefer Composer when vendor/ exists, otherwise a small PSR-4
 * loader for the Tablix\ namespace mapped to app/ (no build step required).
 */
if ( is_readable( TABLIX_PATH . 'vendor/autoload.php' ) ) {
	require_once TABLIX_PATH . 'vendor/autoload.php';
} else {
	spl_autoload_register(
		static function ( $class ) {
			$prefix = 'Tablix\\';
			if ( 0 !== strpos( $class, $prefix ) ) {
				return;
			}
			$relative = substr( $class, strlen( $prefix ) );
			$file     = TABLIX_PATH . 'app/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( \Tablix\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Tablix\Core\Deactivator::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\Tablix\Core\Plugin::instance()->boot();
	}
);
