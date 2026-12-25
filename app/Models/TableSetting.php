<?php
/**
 * Per-table settings, split by scope:
 * - content: behaviour that comes from the source (header rows, sorting, visibility…)
 * - source:  raw, unmodified source metadata kept for fidelity and re-validation
 * - design:  TableX-only appearance (presets, CSS, mobile, Elementor). Never
 *            overwritten by import or sync.
 *
 * @package TableX
 */

namespace TableX\Models;

use TableX\Database\Transaction;

defined( 'ABSPATH' ) || exit;

final class TableSetting extends Model {

	public const SCOPE_CONTENT = 'content';
	public const SCOPE_SOURCE  = 'source';
	public const SCOPE_DESIGN  = 'design';

	protected static string $table = 'tablex_table_settings';

	protected static array $columns = array(
		'id'            => 'int',
		'table_id'      => 'int',
		'scope'         => 'string',
		'setting_key'   => 'string',
		'setting_value' => 'string',
	);

	/**
	 * @param mixed $value
	 */
	public static function put( int $table_id, string $scope, string $key, $value ): void {
		global $wpdb;
		$json = json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		if ( false === $json ) {
			throw new \RuntimeException( esc_html( sprintf( 'Setting "%s" could not be encoded: %s', $key, json_last_error_msg() ) ) );
		}
		$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->prepare(
				'INSERT INTO %i (table_id,scope,setting_key,setting_value) VALUES (%d,%s,%s,%s) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
				self::table_name(),
				$table_id,
				$scope,
				$key,
				$json
			)
		);
		Transaction::assert_ok( $result, 'save setting ' . $key );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_scope( int $table_id, string $scope ): array {
		$out = array();
		foreach ( self::where( array( 'table_id' => $table_id, 'scope' => $scope ) ) as $setting ) {
			$out[ (string) $setting->setting_key ] = json_decode( (string) $setting->setting_value, true );
		}
		return $out;
	}

	/**
	 * Move one scope from a staging table to the target, replacing the target's
	 * values for that scope only. Other scopes (design) are untouched.
	 */
	public static function replace_scope_from( int $from_table_id, int $to_table_id, string $scope ): void {
		global $wpdb;
		self::delete_where( array( 'table_id' => $to_table_id, 'scope' => $scope ) );
		$result = $wpdb->update(
			self::table_name(),
			array( 'table_id' => $to_table_id ),
			array(
				'table_id' => $from_table_id,
				'scope'    => $scope,
			),
			array( '%d' ),
			array( '%d', '%s' )
		);
		Transaction::assert_ok( $result, 'move settings scope ' . $scope );
	}
}
