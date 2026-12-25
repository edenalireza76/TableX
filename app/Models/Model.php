<?php
/**
 * Lightweight active-record base over $wpdb. Column names are whitelisted by
 * pattern, all values go through $wpdb->prepare / insert / update.
 *
 * @package TableX
 */

namespace TableX\Models;

use TableX\Database\Transaction;

defined( 'ABSPATH' ) || exit;

abstract class Model {

	/** Table name without prefix. */
	protected static string $table = '';

	/** @var array<string, string> column => 'int'|'string' */
	protected static array $columns = array();

	/** @var array<string, mixed> */
	protected array $attributes = array();

	/**
	 * @param array<string, mixed> $attributes
	 */
	final public function __construct( array $attributes = array() ) {
		$this->attributes = $attributes;
	}

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . static::$table;
	}

	/** @return mixed */
	public function __get( string $key ) {
		return $this->attributes[ $key ] ?? null;
	}

	/** @param mixed $value */
	public function __set( string $key, $value ): void {
		$this->attributes[ $key ] = $value;
	}

	public function __isset( string $key ): bool {
		return isset( $this->attributes[ $key ] );
	}

	/** @return array<string, mixed> */
	public function to_array(): array {
		return $this->attributes;
	}

	public function id(): int {
		return (int) ( $this->attributes['id'] ?? 0 );
	}

	/** @return static|null */
	public static function find( int $id ) {
		return static::first( array( 'id' => $id ) );
	}

	/**
	 * @param array<string, mixed> $where
	 * @return static|null
	 */
	public static function first( array $where, string $order = 'id ASC' ) {
		$rows = static::where( $where, $order, 1 );
		return $rows ? $rows[0] : null;
	}

	/**
	 * @param array<string, mixed> $where Column => value, or column => array of values (IN).
	 * @return static[]
	 */
	public static function where( array $where = array(), string $order = 'id ASC', int $limit = 0, int $offset = 0 ): array {
		global $wpdb;
		list( $sql_where, $params ) = static::build_where( $where );

		// ORDER BY column (whitelisted, passed as %i) and a fixed direction keyword.
		$parts     = explode( ' ', $order );
		$order_col = isset( static::$columns[ $parts[0] ] ) ? $parts[0] : 'id';
		$order_dir = isset( $parts[1] ) && 'DESC' === $parts[1] ? 'DESC' : 'ASC';

		$sql    = 'SELECT * FROM %i' . $sql_where . ' ORDER BY %i ' . $order_dir;
		$params = array_merge( array( static::table_name() ), $params, array( $order_col ) );
		if ( $limit > 0 ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$params[] = $limit;
			$params[] = $offset;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- $sql holds only fixed SQL and %i/%d/%s placeholders; custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		return array_map(
			static function ( $row ) {
				return new static( static::cast( $row ) );
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * @param array<string, mixed> $where
	 */
	public static function count( array $where = array() ): int {
		global $wpdb;
		list( $sql_where, $params ) = static::build_where( $where );
		$sql                        = 'SELECT COUNT(*) FROM %i' . $sql_where;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- $sql holds only fixed SQL and placeholders; custom table.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, array_merge( array( static::table_name() ), $params ) ) );
	}

	/**
	 * @param array<string, mixed> $data
	 * @return static
	 */
	public static function create( array $data ) {
		global $wpdb;
		$data   = static::only_columns( $data );
		$result = $wpdb->insert( static::table_name(), $data, static::formats( $data ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		Transaction::assert_ok( $result, 'insert ' . static::$table );
		$data['id'] = (int) $wpdb->insert_id;
		return new static( $data );
	}

	/**
	 * Persist changed attributes.
	 *
	 * @param array<string, mixed> $changes
	 */
	public function update( array $changes ): void {
		global $wpdb;
		$changes = static::only_columns( $changes );
		unset( $changes['id'] );
		if ( ! $changes ) {
			return;
		}
		$result = $wpdb->update( static::table_name(), $changes, array( 'id' => $this->id() ), static::formats( $changes ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		Transaction::assert_ok( $result, 'update ' . static::$table );
		$this->attributes = array_merge( $this->attributes, $changes );
	}

	public function delete(): void {
		static::delete_where( array( 'id' => $this->id() ) );
	}

	/**
	 * @param array<string, mixed> $where
	 */
	public static function delete_where( array $where ): int {
		global $wpdb;
		if ( ! $where ) {
			throw new \InvalidArgumentException( esc_html( 'Refusing to delete without conditions.' ) );
		}
		list( $sql_where, $params ) = static::build_where( $where );
		$sql                        = 'DELETE FROM %i' . $sql_where;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- $sql holds only fixed SQL and placeholders; custom table.
		$result = $wpdb->query( $wpdb->prepare( $sql, array_merge( array( static::table_name() ), $params ) ) );
		Transaction::assert_ok( $result, 'delete ' . static::$table );
		return (int) $result;
	}

	/**
	 * WHERE clause from fixed fragments and placeholders: columns (whitelisted)
	 * are passed as %i, values as %d / %s.
	 *
	 * @param array<string, mixed> $where
	 * @return array{0:string,1:array<int,mixed>}
	 */
	protected static function build_where( array $where ): array {
		$clauses = array();
		$params  = array();
		foreach ( $where as $column => $value ) {
			if ( ! isset( static::$columns[ $column ] ) ) {
				throw new \InvalidArgumentException( esc_html( sprintf( 'Unknown column "%s".', $column ) ) );
			}
			$format = 'int' === static::$columns[ $column ] ? '%d' : '%s';
			if ( is_array( $value ) ) {
				if ( ! $value ) {
					$clauses[] = '1=0';
					continue;
				}
				$clauses[] = '%i IN (' . implode( ',', array_fill( 0, count( $value ), $format ) ) . ')';
				$params[]  = $column;
				foreach ( $value as $v ) {
					$params[] = $v;
				}
			} elseif ( null === $value ) {
				$clauses[] = '%i IS NULL';
				$params[]  = $column;
			} else {
				$clauses[] = '%i = ' . $format;
				$params[]  = $column;
				$params[]  = $value;
			}
		}
		return array( $clauses ? ' WHERE ' . implode( ' AND ', $clauses ) : '', $params );
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	protected static function only_columns( array $data ): array {
		return array_intersect_key( $data, static::$columns );
	}

	/**
	 * @param array<string, mixed> $data
	 * @return string[]
	 */
	protected static function formats( array $data ): array {
		$formats = array();
		foreach ( array_keys( $data ) as $column ) {
			$formats[] = 'int' === static::$columns[ $column ] ? '%d' : '%s';
		}
		return $formats;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	protected static function cast( array $row ): array {
		foreach ( $row as $column => $value ) {
			if ( null !== $value && isset( static::$columns[ $column ] ) && 'int' === static::$columns[ $column ] ) {
				$row[ $column ] = (int) $value;
			}
		}
		return $row;
	}

	public static function now(): string {
		return current_time( 'mysql', true );
	}
}
