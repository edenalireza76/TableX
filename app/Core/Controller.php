<?php
/**
 * Base controller contract: every controller registers its hooks via the Loader.
 *
 * @package Tablix
 */

namespace Tablix\Core;

defined( 'ABSPATH' ) || exit;

interface Controller {

	public function register( Loader $loader ): void;
}
