<?php
/**
 * Import tests: every TablePress table → Tablix, then independent source/target comparison.
 * Run: wp eval-file /tests/test-import.php --user=admin
 */

use Tablix\Models\Table;
use Tablix\Models\TableRow;
use Tablix\Models\TableSetting;
use Tablix\Models\TableSource;

require __DIR__ . '/lib.php';

$import = tx_container()->get( 'import' );
$model  = tx_tp_model();
$before = tx_tablepress_fingerprint();

tx_ok( tx_container()->get( 'sources' )->get( 'tablepress' )->is_available(), 'adapter detects TablePress data' );

$env = tx_container()->get( 'sources' )->get( 'tablepress' )->environment();
tx_ok( 'unknown' !== $env['version'], 'adapter reports TablePress version', $env );

foreach ( $model->load_all( false ) as $tp_id ) {
	$tp_id = (string) $tp_id;
	$src   = $model->load( $tp_id, true, true );
	$label = "[{$tp_id} {$src['name']}]";

	$job = $import->create_job( 'tablepress', $tp_id, 'import' );
	if ( ! tx_ok( ! is_wp_error( $job ), "$label job created", is_wp_error( $job ) ? $job->get_error_message() : '' ) ) {
		continue;
	}
	$t0  = microtime( true );
	$job = tx_run_job( $job->id() );
	$sec = round( microtime( true ) - $t0, 2 );

	tx_eq( 'completed', $job->status, "$label job completed ({$sec}s)" );
	tx_ok( in_array( $job->result, array( 'verified', 'warning' ), true ), "$label result verified/warning ({$job->result})", $job->report_data()['errors'] ?? $job->error_message );
	if ( 'warning' === $job->result ) {
		echo '      warnings: ' . implode( ' | ', $job->report_data()['warnings'] ) . "\n";
	}

	$table_id = (int) $job->target_table_id;
	$table    = Table::find( $table_id );
	tx_eq( 'published', $table ? $table->status : null, "$label published" );

	// Independent comparison against a fresh TablePress API load (not the adapter).
	$matrix = array_values( TableRow::matrix( $table_id ) );
	$expect = array_map(
		static function ( $row ) {
			return array_map( 'strval', array_values( $row ) );
		},
		array_values( $src['data'] )
	);
	tx_ok( $expect === $matrix, "$label every cell byte-identical", array( 'first_src' => $expect[1] ?? null, 'first_tgt' => $matrix[1] ?? null ) );
	tx_eq( $src['name'], (string) $table->title, "$label title" );
	tx_eq( $src['description'], (string) $table->description, "$label description" );

	$source_scope = TableSetting::get_scope( $table_id, 'source' );
	tx_ok( $source_scope['options'] == $src['options'], "$label raw options preserved" );
	tx_ok( array_map( 'intval', $source_scope['visibility']['rows'] ) === array_map( 'intval', $src['visibility']['rows'] ), "$label row visibility preserved" );

	$content = TableSetting::get_scope( $table_id, 'content' );
	tx_eq( is_bool( $src['options']['table_head'] ) ? (int) $src['options']['table_head'] : (int) $src['options']['table_head'], $content['header_rows'], "$label header_rows mapped" );

	$link = TableSource::for_source( 'tablepress', $tp_id );
	tx_eq( $table_id, $link ? (int) $link->table_id : 0, "$label source link stored" );

	// Duplicate prevention.
	$dup = $import->create_job( 'tablepress', $tp_id, 'import' );
	tx_ok( is_wp_error( $dup ) && 'tablix_already_imported' === $dup->get_error_code(), "$label duplicate import blocked" );

	// Rendering through the shared renderer.
	$html = do_shortcode( '[tablix id="' . $table_id . '"]' );
	tx_ok( false !== strpos( $html, '<table' ), "$label shortcode renders" );
	if ( 'Unicode & HTML' === $src['name'] ) {
		tx_ok( false !== strpos( $html, 'href="https://example.com/?a=1&amp;b=2"' ), "$label link rendered" );
		tx_ok( false !== strpos( $html, '<img src="https://example.com/i.jpg"' ), "$label image rendered" );
		tx_ok( false !== strpos( $html, 'colspan="2"' ), "$label colspan merged" );
		tx_ok( false !== strpos( $html, 'rowspan="2"' ), "$label rowspan merged" );
		tx_ok( false !== strpos( $html, '🇮🇷' ), "$label emoji rendered" );
		tx_ok( false !== strpos( $html, 'my-class' ), "$label extra css class" );
		tx_ok( false !== strpos( $html, 'tablix-title' ), "$label title printed" );
		tx_ok( false !== strpos( $html, "line1<br />\nline2<br />\r\nline3" ), "$label line breaks converted like TablePress" );
	}
	if ( 'Options table' === $src['name'] ) {
		tx_ok( false === strpos( $html, 'hidden-col' ) && false === strpos( $html, 'hidden-row' ), "$label hidden row/col not rendered" );
		if ( version_compare( TablePress::version, '3.0', '>=' ) ) {
			tx_eq( 2, substr_count( preg_replace( '/.*<thead>(.*)<\/thead>.*/s', '$1', $html ), '<tr>' ), "$label two header rows" );
		}
		tx_ok( false !== strpos( $html, '<tfoot>' ), "$label footer rendered" );
	}
}

tx_eq( $before, tx_tablepress_fingerprint(), 'TablePress data unchanged by import' );

// REST permission: anonymous must be rejected.
wp_set_current_user( 0 );
$res = rest_do_request( new WP_REST_Request( 'GET', '/tablix/v1/tables' ) );
tx_ok( in_array( $res->get_status(), array( 401, 403 ), true ), 'REST rejects anonymous (' . $res->get_status() . ')' );
wp_set_current_user( 1 );
$res = rest_do_request( new WP_REST_Request( 'GET', '/tablix/v1/sources/tablepress' ) );
tx_eq( 200, $res->get_status(), 'REST source list for admin' );

tx_done();
