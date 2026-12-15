<?php
/**
 * User-defined design preset (a named set of design tokens).
 *
 * @package TableX
 */

namespace TableX\Models;

defined( 'ABSPATH' ) || exit;

final class DesignPreset extends Model {

	protected static string $table = 'tablex_design_presets';

	protected static array $columns = array(
		'id'         => 'int',
		'name'       => 'string',
		'slug'       => 'string',
		'config'     => 'string',
		'created_at' => 'string',
		'updated_at' => 'string',
	);
}
