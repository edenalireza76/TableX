<?php
/**
 * Table Editor tests, all through the REST API (as the editor UI uses it).
 * Requires test-import.php to have run (for the imported-table integration test).
 */

use TableX\Models\SyncLog;
use TableX\Models\Table;
use TableX\Models\TableRevision;
use TableX\Models\TableRow;
use TableX\Models\TableSource;

require __DIR__ . '/lib.php';

wp_set_current_user( 1 );

function tbx_rest( string $method, string $path, array $body = array() ) {
	$req = new WP_REST_Request( $method, '/tablex/v1' . $path );
	if ( $body ) {
		if ( 'GET' === $method ) {
			$req->set_query_params( $body );
		} else {
			$req->set_header( 'content-type', 'application/json' );
			$req->set_body( wp_json_encode( $body ) );
		}
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
}

// 1. Create.
list( $st, $t ) = tbx_rest( 'POST', '/tables', array( 'title' => 'Editor test', 'rows' => 3, 'cols' => 2 ) );
tbx_eq( 200, $st, 'create: 200' );
$id = (int) $t['id'];
tbx_eq( array( array( '', '' ), array( '', '' ), array( '', '' ) ), $t['data'], 'create: 3x2 empty grid' );
tbx_eq( 1, $t['settings']['header_rows'], 'create: default header row' );
tbx_eq( array( 1, 1, 1 ), $t['settings']['visibility']['rows'], 'create: visibility sized to rows' );

// 2. Save edits (structure change + unicode + HTML + settings).
$data = array(
	array( 'نام', 'Link', 'New col' ),
	array( 'سلام 😀', '<a href="https://example.com/?a=1&amp;b=2">x</a>', "multi\nline" ),
	array( '#rowspan#', '<img src="https://example.com/a.png" alt="">', '' ),
	array( 'added row', '#colspan#', 'z' ),
);
list( $st, $t2 ) = tbx_rest(
	'PUT',
	"/tables/{$id}",
	array(
		'version'     => $t['version'],
		'title'       => 'Edited title',
		'description' => 'desc <strong>bold</strong>',
		'caption'     => 'Caption text',
		'data'        => $data,
		'settings'    => array(
			'header_rows' => 1,
			'footer_rows' => 1,
			'css_classes' => 'a b <script>',
			'visibility'  => array( 'rows' => array( 1, 1, 0, 1 ), 'columns' => array( 1, 1, 1 ) ),
			'bogus_key'   => 'x',
		),
	)
);
tbx_eq( 200, $st, 'save: 200' );
tbx_eq( $data, $t2['data'], 'save: data stored byte-identical (admin has unfiltered_html)' );
tbx_eq( 'Edited title', $t2['title'], 'save: title' );
tbx_eq( 4, (int) Table::find( $id )->row_count, 'save: row_count updated' );
tbx_eq( 3, (int) Table::find( $id )->col_count, 'save: col_count updated' );
tbx_eq( 'a b script', $t2['settings']['css_classes'], 'save: css classes sanitized' );
tbx_ok( ! isset( $t2['settings']['bogus_key'] ), 'save: unknown setting keys dropped' );
tbx_eq( array( 1, 1, 0, 1 ), $t2['settings']['visibility']['rows'], 'save: visibility stored' );
tbx_ok( $t2['version'] !== $t['version'], 'save: version token changed' );
tbx_eq( 1, TableRevision::count( array( 'table_id' => $id ) ), 'save: revision created' );

// 3. Optimistic lock.
list( $st, $err ) = tbx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t['version'], 'data' => $data ) );
tbx_eq( 409, $st, 'stale version rejected with 409' );
tbx_eq( $data, array_values( TableRow::matrix( $id ) ), 'stale save did not change data' );

// 4. Validation.
list( $st ) = tbx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t2['version'], 'data' => array( array( 'a', 'b' ), array( 'c' ) ) ) );
tbx_eq( 400, $st, 'ragged rows rejected (400)' );
add_filter( 'tablex_editor_max_cells', static fn() => 10 );
list( $st ) = tbx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t2['version'], 'data' => array_fill( 0, 4, array_fill( 0, 3, 'x' ) ) ) );
tbx_eq( 413, $st, 'over cell limit rejected (413)' );
remove_all_filters( 'tablex_editor_max_cells' );

// 5. Shrink: rows beyond the new size are deleted; only changed rows rewritten.
$small        = array( $data[0], $data[1] );
$small[1][2]  = 'changed';
list( $st, $t3 ) = tbx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t2['version'], 'title' => 'Edited title', 'data' => $small, 'settings' => $t2['settings'] ) );
tbx_eq( 200, $st, 'shrink save: 200' );
tbx_eq( 2, TableRow::count( array( 'table_id' => $id ) ), 'shrink: extra rows deleted' );
tbx_eq( array( 1, 1 ), $t3['settings']['visibility']['rows'], 'shrink: visibility trimmed' );
tbx_eq( 1, $t3['settings']['footer_rows'], 'shrink: footer kept within bounds' );

// 6. Rendering through the shared renderer reflects the save immediately (cache invalidation).
$html1 = do_shortcode( "[tablex id=\"{$id}\"]" );
tbx_ok( false !== strpos( $html1, 'changed' ), 'render shows saved content' );
$s                 = $t3['settings'];
$s['striped_rows'] = ! $s['striped_rows'];
list( $st, $t4 ) = tbx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t3['version'], 'title' => 'Edited title', 'data' => $small, 'settings' => $s ) );
$html2 = do_shortcode( "[tablex id=\"{$id}\"]" );
tbx_ok( ( false !== strpos( $html1, 'tablex-striped' ) ) !== ( false !== strpos( $html2, 'tablex-striped' ) ), 'settings-only change invalidates render cache (same second)' );

// 7. Preview uses the shared renderer and does not persist.
list( $st, $pv ) = tbx_rest( 'POST', "/tables/{$id}/preview", array( 'title' => 'Edited title', 'data' => array( array( 'PREVIEW ONLY' ) ), 'settings' => $s ) );
tbx_ok( 200 === $st && false !== strpos( $pv['html'], 'PREVIEW ONLY' ) && false !== strpos( $pv['html'], 'tablex-table' ), 'preview renders unsaved data with the shared renderer' );
tbx_ok( false === strpos( do_shortcode( "[tablex id=\"{$id}\"]" ), 'PREVIEW ONLY' ), 'preview did not persist' );
list( $st, $saved ) = tbx_rest( 'GET', "/tables/{$id}" );
list( $st, $pv2 ) = tbx_rest( 'POST', "/tables/{$id}/preview", $saved );
tbx_eq( do_shortcode( "[tablex id=\"{$id}\"]" ), $pv2['html'], 'preview of saved state === front-end output' );

// 8. Revisions + restore.
list( $st, $revs ) = tbx_rest( 'GET', "/tables/{$id}/revisions" );
tbx_ok( count( $revs ) >= 3, 'revisions listed (' . count( $revs ) . ')' );
$first = end( $revs ); // Oldest = state before the first save (empty 3x2).
list( $st, $rest ) = tbx_rest( 'POST', "/tables/{$id}/revisions/{$first['id']}/restore", array( 'version' => $saved['version'] ) );
tbx_eq( 200, $st, 'restore: 200' );
tbx_eq( array( array( '', '' ), array( '', '' ), array( '', '' ) ), $rest['data'], 'restore: original content back' );
list( $st ) = tbx_rest( 'POST', "/tables/{$id}/revisions/{$first['id']}/restore", array( 'version' => 'stale' ) );
tbx_eq( 409, $st, 'restore with stale version rejected' );
add_filter( 'tablex_revisions_keep', static fn() => 2 );
list( $st, $cur ) = tbx_rest( 'GET', "/tables/{$id}" );
tbx_rest( 'PUT', "/tables/{$id}", array( 'version' => $cur['version'], 'title' => 'x', 'data' => array( array( 'p' ) ) ) );
tbx_eq( 2, TableRevision::count( array( 'table_id' => $id ) ), 'revisions pruned to the configured limit' );
remove_all_filters( 'tablex_revisions_keep' );

// 9. Duplicate (content + design copied, no source link).
list( $st, $cur ) = tbx_rest( 'GET', "/tables/{$id}" );
\TableX\Models\TableSetting::put( $id, 'design', 'preset', array( 'theme' => 'dark' ) );
list( $st, $dup ) = tbx_rest( 'POST', "/tables/{$id}/duplicate" );
tbx_ok( 200 === $st && (int) $dup['id'] !== $id, 'duplicate: new table' );
tbx_eq( $cur['data'], $dup['data'], 'duplicate: same content' );
tbx_eq( array( 'theme' => 'dark' ), \TableX\Models\TableSetting::get_scope( (int) $dup['id'], 'design' )['preset'] ?? null, 'duplicate: design copied' );
tbx_eq( null, $dup['source'], 'duplicate: not linked to a source' );

// 10. CSV export (BOM, quoting, Unicode, newlines).
list( $st, $cur ) = tbx_rest( 'GET', "/tables/{$id}" );
tbx_rest( 'PUT', "/tables/{$id}", array( 'version' => $cur['version'], 'title' => 'CSV', 'data' => array( array( 'a,b', 'q"q' ), array( "l1\nl2", 'فارسی 😀' ) ) ) );
list( $st, $csv ) = tbx_rest( 'GET', "/tables/{$id}/export" );
tbx_eq( "\xEF\xBB\xBF" . "\"a,b\",\"q\"\"q\"\n\"l1\nl2\",\"فارسی 😀\"\n", $csv['csv'], 'csv export exact' );
tbx_eq( 'csv.csv', $csv['filename'], 'csv filename from title' );

// 11. Users without unfiltered_html get KSES on save.
$deny = static function ( $caps, $cap ) {
	return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
};
add_filter( 'map_meta_cap', $deny, 10, 2 );
list( $st, $cur ) = tbx_rest( 'GET', "/tables/{$id}" );
list( $st, $k ) = tbx_rest( 'PUT', "/tables/{$id}", array( 'version' => $cur['version'], 'title' => 'K', 'data' => array( array( '<script>alert(1)</script>ok', '<a href="https://e.com" onclick="x()">l</a>', '#colspan#' ) ) ) );
tbx_eq( 'alert(1)ok', $k['data'][0][0], 'kses: script stripped for users without unfiltered_html' );
tbx_eq( '<a href="https://e.com">l</a>', $k['data'][0][1], 'kses: event handler stripped, link kept' );
tbx_eq( '#colspan#', $k['data'][0][2], 'kses: merge markers untouched' );
remove_filter( 'map_meta_cap', $deny, 10 );

// 12. CSV-style create with data.
list( $st, $c ) = tbx_rest( 'POST', '/tables', array( 'title' => 'From CSV', 'data' => array( array( 'h1', 'h2' ), array( '۱', '۲' ) ) ) );
tbx_eq( array( array( 'h1', 'h2' ), array( '۱', '۲' ) ), $c['data'], 'create from data' );
list( $st ) = tbx_rest( 'POST', '/tables', array( 'data' => array( array( 'a' ), array( 'b', 'c' ) ) ) );
tbx_eq( 400, $st, 'create with ragged data rejected' );

// 13. Editing an imported table → next sync reports a conflict (no silent overwrite).
$link = TableSource::first( array( 'source_type' => 'tablepress', 'status' => 'linked' ) );
if ( $link ) {
	$tid = (int) $link->table_id;
	list( $st, $imp ) = tbx_rest( 'GET', "/tables/{$tid}" );
	tbx_ok( null !== $imp['source'], 'imported table exposes its source link' );
	$imp['data'][0][0] = 'edited in TableX editor';
	list( $st, $saved ) = tbx_rest( 'PUT', "/tables/{$tid}", $imp );
	tbx_eq( 200, $st, 'imported table saved in editor' );
	$model = tbx_tp_model();
	$tp    = $model->load( (string) $link->source_id, true, true );
	$tp['data'][0][0] = 'edited in TablePress';
	$model->save( $tp );
	$r = tbx_container()->get( 'sync' )->start( $tid );
	tbx_ok( is_wp_error( $r ) && 'tablex_sync_conflict' === $r->get_error_code(), 'editor edit + source edit → conflict' );
	tbx_eq( 'edited in TableX editor', TableRow::matrix( $tid )[0][0], 'conflict kept the editor change' );
}

// 14. Non-admin is rejected.
wp_set_current_user( 0 );
list( $st ) = tbx_rest( 'PUT', "/tables/{$id}", array( 'version' => 'x', 'data' => array( array( 'a' ) ) ) );
tbx_ok( in_array( $st, array( 401, 403 ), true ), 'anonymous save rejected (' . $st . ')' );
wp_set_current_user( 1 );

// 15. Unsaved/unknown table.
list( $st ) = tbx_rest( 'GET', '/tables/999999' );
tbx_eq( 404, $st, 'unknown table 404' );

tbx_done();
