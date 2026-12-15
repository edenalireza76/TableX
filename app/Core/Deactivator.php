<?php
/**
 * Deactivation: stop scheduled work. Data is preserved.
 *
 * @package Tablix
 */

namespace Tablix\Core;

defined( 'ABSPATH' ) || exit;

final class Deactivator {

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'tablix_auto_sync' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'tablix_auto_sync' );
		}
	}
}
