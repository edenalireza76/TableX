<?php
/**
 * Performance check: 20,000 × 6 table import, steps, memory, render time, query count.
 */

use TableX\Models\TableRow;

require __DIR__ . '/lib.php';

$model = tbx_tp_model();
$rows  = 20000;
$data  = array( array( 'A', 'B', 'C', 'D', 'E', 'F' ) );
for ( $r = 1; $r <= $rows; $r++ ) {
	$data[] = array( (string) $r, "متن {$r} 🙂", '<a href="/x/' . $r . '">x</a>', str_repeat( 'y', 40 ), '', (string) ( $r * 3 ) );
}
$t           = $model->get_table_template();
$t['name']   = 'Perf 20k';
$t['data']   = $data;
$t['number'] = array( 'rows' => count( $data ), 'columns' => 6 );
$t['visibility'] = array( 'rows' => array_fill( 0, count( $data ), 1 ), 'columns' => array_fill( 0, 6, 1 ) );
$tp_id = (string) $model->add( $t );

$import = tbx_container()->get( 'import' );
$job    = $import->create_job( 'tablepress', $tp_id, 'import' );
$steps  = 0;
$t0     = microtime( true );
do {
	$job = $import->step( $job->id() );
	++$steps;
} while ( ! $job->is_finished() && $steps < 5000 );
$sec = round( microtime( true ) - $t0, 2 );

tbx_eq( 'verified', $job->result, "20k import verified in {$sec}s, {$steps} steps, peak " . round( memory_get_peak_usage() / 1048576 ) . ' MB' );
tbx_ok( $steps < 30, 'batches packed per step (' . $steps . ' steps for ' . ceil( ( $rows + 1 ) / 200 ) . ' batches)' );

global $wpdb;
$tid = (int) $job->target_table_id;
delete_transient( 'tablex_out_' . md5( $tid ) ); // Cache key differs; first render below is uncached anyway.
$q0 = $wpdb->num_queries;
$t0 = microtime( true );
$html = do_shortcode( '[tablex id="' . $tid . '"]' );
$render = round( ( microtime( true ) - $t0 ) * 1000 );
$queries = $wpdb->num_queries - $q0;
tbx_ok( substr_count( $html, '<tr>' ) === $rows + 1, "20k render complete ({$render} ms, {$queries} queries, " . round( strlen( $html ) / 1048576, 1 ) . ' MB HTML)' );
tbx_ok( $queries <= 10, 'render uses a bounded number of queries' );

$t0 = microtime( true );
do_shortcode( '[tablex id="' . $tid . '"]' );
echo '      cached render: ' . round( ( microtime( true ) - $t0 ) * 1000 ) . " ms\n";

tbx_done();
