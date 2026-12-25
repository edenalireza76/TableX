<?php
/**
 * InnoDB transaction helper. Rolls back on any exception and re-throws.
 *
 * @package TableX
 */

namespace TableX\Database;

defined( 'ABSPATH' ) || exit;

final class Transaction {

	/**
	 * @template T
	 * @param callable():T $callback
	 * @return T
	 */
	public static function run( callable $callback ) {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction control for the plugin's own tables.
		try {
			$result = $callback();
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction control.
			return $result;
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction control.
			throw $e;
		}
	}

	/**
	 * Throw when the last $wpdb call failed. Use after every write.
	 *
	 * @param mixed $result Return value of a $wpdb write.
	 */
	public static function assert_ok( $result, string $context ): void {
		global $wpdb;
		if ( false === $result ) {
			throw new \RuntimeException( esc_html( sprintf( '%s: %s', $context, $wpdb->last_error ? $wpdb->last_error : 'database write failed' ) ) );
		}
	}
}
