<?php
/**
 * Deactivation: stop scheduled work. Data is preserved.
 *
 * @package TableX
 */

namespace TableX\Core;

defined( 'ABSPATH' ) || exit;

final class Deactivator {

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'tablex_auto_sync' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'tablex_auto_sync' );
		}
	}
}
