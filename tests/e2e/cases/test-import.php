<?php
/**
 * Import tests: every TablePress table → TableX, then independent source/target comparison.
 * Run: wp eval-file /tests/test-import.php --user=admin
 */

use TableX\Models\Table;
use TableX\Models\TableRow;
use TableX\Models\TableSetting;
use TableX\Models\TableSource;

require __DIR__ . '/lib.php';

$import = tbx_container()->get( 'import' );
$model  = tbx_tp_model();
$before = tbx_tablepress_fingerprint();

tbx_ok( tbx_container()->get( 'sources' )->get( 'tablepress' )->is_available(), 'adapter detects TablePress data' );

$env = tbx_container()->get( 'sources' )->get( 'tablepress' )->environment();
tbx_ok( 'unknown' !== $env['version'], 'adapter reports TablePress version', $env );

foreach ( $model->load_all( false ) as $tp_id ) {
	$tp_id = (string) $tp_id;
	$src   = $model->load( $tp_id, true, true );
	$label = "[{$tp_id} {$src['name']}]";

	$job = $import->create_job( 'tablepress', $tp_id, 'import' );
	if ( ! tbx_ok( ! is_wp_error( $job ), "$label job created", is_wp_error( $job ) ? $job->get_error_message() : '' ) ) {
		continue;
	}
	$t0  = microtime( true );
	$job = tbx_run_job( $job->id() );
	$sec = round( microtime( true ) - $t0, 2 );

	tbx_eq( 'completed', $job->status, "$label job completed ({$sec}s)" );
	tbx_ok( in_array( $job->result, array( 'verified', 'warning' ), true ), "$label result verified/warning ({$job->result})", $job->report_data()['errors'] ?? $job->error_message );
	if ( 'warning' === $job->result ) {
		echo '      warnings: ' . implode( ' | ', $job->report_data()['warnings'] ) . "\n";
	}

	$table_id = (int) $job->target_table_id;
	$table    = Table::find( $table_id );
	tbx_eq( 'published', $table ? $table->status : null, "$label published" );

	// Independent comparison against a fresh TablePress API load (not the adapter).
	$matrix = array_values( TableRow::matrix( $table_id ) );
	$expect = array_map(
		static function ( $row ) {
			return array_map( 'strval', array_values( $row ) );
		},
		array_values( $src['data'] )
	);
	tbx_ok( $expect === $matrix, "$label every cell byte-identical", array( 'first_src' => $expect[1] ?? null, 'first_tgt' => $matrix[1] ?? null ) );
	tbx_eq( $src['name'], (string) $table->title, "$label title" );
	tbx_eq( $src['description'], (string) $table->description, "$label description" );

	$source_scope = TableSetting::get_scope( $table_id, 'source' );
	tbx_ok( $source_scope['options'] == $src['options'], "$label raw options preserved" );
	tbx_ok( array_map( 'intval', $source_scope['visibility']['rows'] ) === array_map( 'intval', $src['visibility']['rows'] ), "$label row visibility preserved" );

	$content = TableSetting::get_scope( $table_id, 'content' );
	tbx_eq( is_bool( $src['options']['table_head'] ) ? (int) $src['options']['table_head'] : (int) $src['options']['table_head'], $content['header_rows'], "$label header_rows mapped" );

	$link = TableSource::for_source( 'tablepress', $tp_id );
	tbx_eq( $table_id, $link ? (int) $link->table_id : 0, "$label source link stored" );

	// Duplicate prevention.
	$dup = $import->create_job( 'tablepress', $tp_id, 'import' );
	tbx_ok( is_wp_error( $dup ) && 'tablex_already_imported' === $dup->get_error_code(), "$label duplicate import blocked" );

	// Rendering through the shared renderer.
	$html = do_shortcode( '[tablex id="' . $table_id . '"]' );
	tbx_ok( false !== strpos( $html, '<table' ), "$label shortcode renders" );
	if ( 'Unicode & HTML' === $src['name'] ) {
		tbx_ok( false !== strpos( $html, 'href="https://example.com/?a=1&amp;b=2"' ), "$label link rendered" );
		tbx_ok( false !== strpos( $html, '<img src="https://example.com/i.jpg"' ), "$label image rendered" );
		tbx_ok( false !== strpos( $html, 'colspan="2"' ), "$label colspan merged" );
		tbx_ok( false !== strpos( $html, 'rowspan="2"' ), "$label rowspan merged" );
		tbx_ok( false !== strpos( $html, '🇮🇷' ), "$label emoji rendered" );
		tbx_ok( false !== strpos( $html, 'my-class' ), "$label extra css class" );
		tbx_ok( false !== strpos( $html, 'tablex-title' ), "$label title printed" );
		tbx_ok( false !== strpos( $html, "line1<br />\nline2<br />\r\nline3" ), "$label line breaks converted like TablePress" );
	}
	if ( 'Options table' === $src['name'] ) {
		tbx_ok( false === strpos( $html, 'hidden-col' ) && false === strpos( $html, 'hidden-row' ), "$label hidden row/col not rendered" );
		if ( version_compare( TablePress::version, '3.0', '>=' ) ) {
			tbx_eq( 2, substr_count( preg_replace( '/.*<thead>(.*)<\/thead>.*/s', '$1', $html ), '<tr>' ), "$label two header rows" );
		}
		tbx_ok( false !== strpos( $html, '<tfoot>' ), "$label footer rendered" );
	}
}

tbx_eq( $before, tbx_tablepress_fingerprint(), 'TablePress data unchanged by import' );

// REST permission: anonymous must be rejected.
wp_set_current_user( 0 );
$res = rest_do_request( new WP_REST_Request( 'GET', '/tablex/v1/tables' ) );
tbx_ok( in_array( $res->get_status(), array( 401, 403 ), true ), 'REST rejects anonymous (' . $res->get_status() . ')' );
wp_set_current_user( 1 );
$res = rest_do_request( new WP_REST_Request( 'GET', '/tablex/v1/sources/tablepress' ) );
tbx_eq( 200, $res->get_status(), 'REST source list for admin' );

tbx_done();
