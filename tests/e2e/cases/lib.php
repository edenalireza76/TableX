<?php
/**
 * Tiny assertion helpers for wp eval-file test scripts.
 */

$GLOBALS['tbx_pass'] = 0;
$GLOBALS['tbx_fail'] = 0;

function tbx_ok( $cond, string $name, $detail = '' ): bool {
	if ( $cond ) {
		$GLOBALS['tbx_pass']++;
		echo "PASS  {$name}\n";
	} else {
		$GLOBALS['tbx_fail']++;
		echo "FAIL  {$name}" . ( '' !== $detail ? ' — ' . ( is_string( $detail ) ? $detail : wp_json_encode( $detail ) ) : '' ) . "\n";
	}
	return (bool) $cond;
}

function tbx_eq( $expected, $actual, string $name ): bool {
	return tbx_ok( $expected === $actual, $name, array( 'expected' => $expected, 'actual' => $actual ) );
}

function tbx_done(): void {
	echo "\nRESULT: {$GLOBALS['tbx_pass']} passed, {$GLOBALS['tbx_fail']} failed\n";
	if ( $GLOBALS['tbx_fail'] > 0 ) {
		exit( 1 );
	}
}

function tbx_container() {
	return \TableX\Core\Plugin::instance()->container();
}

function tbx_tp_model() {
	if ( isset( \TablePress::$model_table ) && is_object( \TablePress::$model_table ) ) {
		return \TablePress::$model_table;
	}
	return \TablePress::load_model( 'table' );
}

/** Fingerprint of every TablePress row in the DB (posts, meta, options). */
function tbx_tablepress_fingerprint(): string {
	global $wpdb;
	$posts = $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE post_type IN ('tablepress_table','revision') ORDER BY ID", ARRAY_A );
	$ids   = wp_list_pluck( $posts, 'ID' );
	$meta  = $ids ? $wpdb->get_results( 'SELECT * FROM ' . $wpdb->postmeta . ' WHERE post_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ') ORDER BY meta_id', ARRAY_A ) : array();
	$opts  = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'tablepress%' ORDER BY option_name", ARRAY_A );
	return md5( serialize( array( $posts, $meta, $opts ) ) );
}

/** Run an import/sync job to the end, stepping like the admin UI does. */
function tbx_run_job( int $job_id, int $max_steps = 5000 ) {
	$import = tbx_container()->get( 'import' );
	for ( $i = 0; $i < $max_steps; $i++ ) {
		$job = $import->step( $job_id );
		if ( is_wp_error( $job ) || $job->is_finished() ) {
			return $job;
		}
	}
	return $job;
}

function tbx_find_tp_id( string $name ): string {
	$model = tbx_tp_model();
	foreach ( $model->load_all( false ) as $id ) {
		$t = $model->load( $id, false, false );
		if ( ! is_wp_error( $t ) && $t['name'] === $name ) {
			return (string) $id;
		}
	}
	return '';
}
