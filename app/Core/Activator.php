<?php
/**
 * Activation: create/upgrade schema. Never touches TablePress data.
 *
 * @package TableX
 */

namespace TableX\Core;

use TableX\Database\LegacyMigration;
use TableX\Database\Schema;

defined( 'ABSPATH' ) || exit;

final class Activator {

	public static function activate(): void {
		LegacyMigration::maybe_run();
		Schema::install();
		add_option( 'tablex_tablepress_shortcode_compat', 1 );
		add_option( 'tablex_remove_data_on_uninstall', 0 );
	}

	/**
	 * Run schema upgrades when the stored DB version is behind the code.
	 */
	public static function maybe_upgrade(): void {
		LegacyMigration::maybe_run();
		if ( (int) get_option( 'tablex_db_version', 0 ) < TABLEX_DB_VERSION ) {
			Schema::install();
		}
	}
}
