<?php
/**
 * Table Editor tests, all through the REST API (as the editor UI uses it).
 * Requires test-import.php to have run (for the imported-table integration test).
 */

use Tablix\Models\SyncLog;
use Tablix\Models\Table;
use Tablix\Models\TableRevision;
use Tablix\Models\TableRow;
use Tablix\Models\TableSource;

require __DIR__ . '/lib.php';

wp_set_current_user( 1 );

function tx_rest( string $method, string $path, array $body = array() ) {
	$req = new WP_REST_Request( $method, '/tablix/v1' . $path );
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
list( $st, $t ) = tx_rest( 'POST', '/tables', array( 'title' => 'Editor test', 'rows' => 3, 'cols' => 2 ) );
tx_eq( 200, $st, 'create: 200' );
$id = (int) $t['id'];
tx_eq( array( array( '', '' ), array( '', '' ), array( '', '' ) ), $t['data'], 'create: 3x2 empty grid' );
tx_eq( 1, $t['settings']['header_rows'], 'create: default header row' );
tx_eq( array( 1, 1, 1 ), $t['settings']['visibility']['rows'], 'create: visibility sized to rows' );

// 2. Save edits (structure change + unicode + HTML + settings).
$data = array(
	array( 'نام', 'Link', 'New col' ),
	array( 'سلام 😀', '<a href="https://example.com/?a=1&amp;b=2">x</a>', "multi\nline" ),
	array( '#rowspan#', '<img src="https://example.com/a.png" alt="">', '' ),
	array( 'added row', '#colspan#', 'z' ),
);
list( $st, $t2 ) = tx_rest(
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
tx_eq( 200, $st, 'save: 200' );
tx_eq( $data, $t2['data'], 'save: data stored byte-identical (admin has unfiltered_html)' );
tx_eq( 'Edited title', $t2['title'], 'save: title' );
tx_eq( 4, (int) Table::find( $id )->row_count, 'save: row_count updated' );
tx_eq( 3, (int) Table::find( $id )->col_count, 'save: col_count updated' );
tx_eq( 'a b script', $t2['settings']['css_classes'], 'save: css classes sanitized' );
tx_ok( ! isset( $t2['settings']['bogus_key'] ), 'save: unknown setting keys dropped' );
tx_eq( array( 1, 1, 0, 1 ), $t2['settings']['visibility']['rows'], 'save: visibility stored' );
tx_ok( $t2['version'] !== $t['version'], 'save: version token changed' );
tx_eq( 1, TableRevision::count( array( 'table_id' => $id ) ), 'save: revision created' );

// 3. Optimistic lock.
list( $st, $err ) = tx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t['version'], 'data' => $data ) );
tx_eq( 409, $st, 'stale version rejected with 409' );
tx_eq( $data, array_values( TableRow::matrix( $id ) ), 'stale save did not change data' );

// 4. Validation.
list( $st ) = tx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t2['version'], 'data' => array( array( 'a', 'b' ), array( 'c' ) ) ) );
tx_eq( 400, $st, 'ragged rows rejected (400)' );
add_filter( 'tablix_editor_max_cells', static fn() => 10 );
list( $st ) = tx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t2['version'], 'data' => array_fill( 0, 4, array_fill( 0, 3, 'x' ) ) ) );
tx_eq( 413, $st, 'over cell limit rejected (413)' );
remove_all_filters( 'tablix_editor_max_cells' );

// 5. Shrink: rows beyond the new size are deleted; only changed rows rewritten.
$small        = array( $data[0], $data[1] );
$small[1][2]  = 'changed';
list( $st, $t3 ) = tx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t2['version'], 'title' => 'Edited title', 'data' => $small, 'settings' => $t2['settings'] ) );
tx_eq( 200, $st, 'shrink save: 200' );
tx_eq( 2, TableRow::count( array( 'table_id' => $id ) ), 'shrink: extra rows deleted' );
tx_eq( array( 1, 1 ), $t3['settings']['visibility']['rows'], 'shrink: visibility trimmed' );
tx_eq( 1, $t3['settings']['footer_rows'], 'shrink: footer kept within bounds' );

// 6. Rendering through the shared renderer reflects the save immediately (cache invalidation).
$html1 = do_shortcode( "[tablix id=\"{$id}\"]" );
tx_ok( false !== strpos( $html1, 'changed' ), 'render shows saved content' );
$s                 = $t3['settings'];
$s['striped_rows'] = ! $s['striped_rows'];
list( $st, $t4 ) = tx_rest( 'PUT', "/tables/{$id}", array( 'version' => $t3['version'], 'title' => 'Edited title', 'data' => $small, 'settings' => $s ) );
$html2 = do_shortcode( "[tablix id=\"{$id}\"]" );
tx_ok( ( false !== strpos( $html1, 'tablix-striped' ) ) !== ( false !== strpos( $html2, 'tablix-striped' ) ), 'settings-only change invalidates render cache (same second)' );

// 7. Preview uses the shared renderer and does not persist.
list( $st, $pv ) = tx_rest( 'POST', "/tables/{$id}/preview", array( 'title' => 'Edited title', 'data' => array( array( 'PREVIEW ONLY' ) ), 'settings' => $s ) );
tx_ok( 200 === $st && false !== strpos( $pv['html'], 'PREVIEW ONLY' ) && false !== strpos( $pv['html'], 'tablix-table' ), 'preview renders unsaved data with the shared renderer' );
tx_ok( false === strpos( do_shortcode( "[tablix id=\"{$id}\"]" ), 'PREVIEW ONLY' ), 'preview did not persist' );
list( $st, $saved ) = tx_rest( 'GET', "/tables/{$id}" );
list( $st, $pv2 ) = tx_rest( 'POST', "/tables/{$id}/preview", $saved );
tx_eq( do_shortcode( "[tablix id=\"{$id}\"]" ), $pv2['html'], 'preview of saved state === front-end output' );

// 8. Revisions + restore.
list( $st, $revs ) = tx_rest( 'GET', "/tables/{$id}/revisions" );
tx_ok( count( $revs ) >= 3, 'revisions listed (' . count( $revs ) . ')' );
$first = end( $revs ); // Oldest = state before the first save (empty 3x2).
list( $st, $rest ) = tx_rest( 'POST', "/tables/{$id}/revisions/{$first['id']}/restore", array( 'version' => $saved['version'] ) );
tx_eq( 200, $st, 'restore: 200' );
tx_eq( array( array( '', '' ), array( '', '' ), array( '', '' ) ), $rest['data'], 'restore: original content back' );
list( $st ) = tx_rest( 'POST', "/tables/{$id}/revisions/{$first['id']}/restore", array( 'version' => 'stale' ) );
tx_eq( 409, $st, 'restore with stale version rejected' );
add_filter( 'tablix_revisions_keep', static fn() => 2 );
list( $st, $cur ) = tx_rest( 'GET', "/tables/{$id}" );
tx_rest( 'PUT', "/tables/{$id}", array( 'version' => $cur['version'], 'title' => 'x', 'data' => array( array( 'p' ) ) ) );
tx_eq( 2, TableRevision::count( array( 'table_id' => $id ) ), 'revisions pruned to the configured limit' );
remove_all_filters( 'tablix_revisions_keep' );

// 9. Duplicate (content + design copied, no source link).
list( $st, $cur ) = tx_rest( 'GET', "/tables/{$id}" );
\Tablix\Models\TableSetting::put( $id, 'design', 'preset', array( 'theme' => 'dark' ) );
list( $st, $dup ) = tx_rest( 'POST', "/tables/{$id}/duplicate" );
tx_ok( 200 === $st && (int) $dup['id'] !== $id, 'duplicate: new table' );
tx_eq( $cur['data'], $dup['data'], 'duplicate: same content' );
tx_eq( array( 'theme' => 'dark' ), \Tablix\Models\TableSetting::get_scope( (int) $dup['id'], 'design' )['preset'] ?? null, 'duplicate: design copied' );
tx_eq( null, $dup['source'], 'duplicate: not linked to a source' );

// 10. CSV export (BOM, quoting, Unicode, newlines).
list( $st, $cur ) = tx_rest( 'GET', "/tables/{$id}" );
tx_rest( 'PUT', "/tables/{$id}", array( 'version' => $cur['version'], 'title' => 'CSV', 'data' => array( array( 'a,b', 'q"q' ), array( "l1\nl2", 'فارسی 😀' ) ) ) );
list( $st, $csv ) = tx_rest( 'GET', "/tables/{$id}/export" );
tx_eq( "\xEF\xBB\xBF" . "\"a,b\",\"q\"\"q\"\n\"l1\nl2\",\"فارسی 😀\"\n", $csv['csv'], 'csv export exact' );
tx_eq( 'csv.csv', $csv['filename'], 'csv filename from title' );

// 11. Users without unfiltered_html get KSES on save.
$deny = static function ( $caps, $cap ) {
	return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
};
add_filter( 'map_meta_cap', $deny, 10, 2 );
list( $st, $cur ) = tx_rest( 'GET', "/tables/{$id}" );
list( $st, $k ) = tx_rest( 'PUT', "/tables/{$id}", array( 'version' => $cur['version'], 'title' => 'K', 'data' => array( array( '<script>alert(1)</script>ok', '<a href="https://e.com" onclick="x()">l</a>', '#colspan#' ) ) ) );
tx_eq( 'alert(1)ok', $k['data'][0][0], 'kses: script stripped for users without unfiltered_html' );
tx_eq( '<a href="https://e.com">l</a>', $k['data'][0][1], 'kses: event handler stripped, link kept' );
tx_eq( '#colspan#', $k['data'][0][2], 'kses: merge markers untouched' );
remove_filter( 'map_meta_cap', $deny, 10 );

// 12. CSV-style create with data.
list( $st, $c ) = tx_rest( 'POST', '/tables', array( 'title' => 'From CSV', 'data' => array( array( 'h1', 'h2' ), array( '۱', '۲' ) ) ) );
tx_eq( array( array( 'h1', 'h2' ), array( '۱', '۲' ) ), $c['data'], 'create from data' );
list( $st ) = tx_rest( 'POST', '/tables', array( 'data' => array( array( 'a' ), array( 'b', 'c' ) ) ) );
tx_eq( 400, $st, 'create with ragged data rejected' );

// 13. Editing an imported table → next sync reports a conflict (no silent overwrite).
$link = TableSource::first( array( 'source_type' => 'tablepress', 'status' => 'linked' ) );
if ( $link ) {
	$tid = (int) $link->table_id;
	list( $st, $imp ) = tx_rest( 'GET', "/tables/{$tid}" );
	tx_ok( null !== $imp['source'], 'imported table exposes its source link' );
	$imp['data'][0][0] = 'edited in Tablix editor';
	list( $st, $saved ) = tx_rest( 'PUT', "/tables/{$tid}", $imp );
	tx_eq( 200, $st, 'imported table saved in editor' );
	$model = tx_tp_model();
	$tp    = $model->load( (string) $link->source_id, true, true );
	$tp['data'][0][0] = 'edited in TablePress';
	$model->save( $tp );
	$r = tx_container()->get( 'sync' )->start( $tid );
	tx_ok( is_wp_error( $r ) && 'tablix_sync_conflict' === $r->get_error_code(), 'editor edit + source edit → conflict' );
	tx_eq( 'edited in Tablix editor', TableRow::matrix( $tid )[0][0], 'conflict kept the editor change' );
}

// 14. Non-admin is rejected.
wp_set_current_user( 0 );
list( $st ) = tx_rest( 'PUT', "/tables/{$id}", array( 'version' => 'x', 'data' => array( array( 'a' ) ) ) );
tx_ok( in_array( $st, array( 401, 403 ), true ), 'anonymous save rejected (' . $st . ')' );
wp_set_current_user( 1 );

// 15. Unsaved/unknown table.
list( $st ) = tx_rest( 'GET', '/tables/999999' );
tx_eq( 404, $st, 'unknown table 404' );

tx_done();
