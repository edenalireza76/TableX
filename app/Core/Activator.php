<?php
/**
 * Activation: create/upgrade schema. Never touches TablePress data.
 *
 * @package Tablix
 */

namespace Tablix\Core;

use Tablix\Database\Schema;

defined( 'ABSPATH' ) || exit;

final class Activator {

	public static function activate(): void {
		Schema::install();
		add_option( 'tablix_tablepress_shortcode_compat', 1 );
		add_option( 'tablix_remove_data_on_uninstall', 0 );
	}

	/**
	 * Run schema upgrades when the stored DB version is behind the code.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'tablix_db_version', 0 ) < TABLIX_DB_VERSION ) {
			Schema::install();
		}
	}
}
