<?php
/**
 * Reusable design preset (phase 2: styling engine). Schema ready now.
 *
 * @package Tablix
 */

namespace Tablix\Models;

defined( 'ABSPATH' ) || exit;

final class DesignPreset extends Model {

	protected static string $table = 'tablix_design_presets';

	protected static array $columns = array(
		'id'         => 'int',
		'name'       => 'string',
		'slug'       => 'string',
		'config'     => 'string',
		'created_at' => 'string',
		'updated_at' => 'string',
	);
}
