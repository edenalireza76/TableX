<?php
/**
 * Base controller contract: every controller registers its hooks via the Loader.
 *
 * @package TableX
 */

namespace TableX\Core;

defined( 'ABSPATH' ) || exit;

interface Controller {

	public function register( Loader $loader ): void;
}
