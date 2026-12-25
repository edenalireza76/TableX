<?php
/**
 * 0.3.0 release tests: HTML import/export, rendering settings, cache clear,
 * Persian translation loading, row layouts, legacy (Tablix) migration.
 */

use TableX\Database\LegacyMigration;
use TableX\Models\Table;
use TableX\Models\TableRow;

require __DIR__ . '/lib.php';

wp_set_current_user( 1 );

function tbx_rest( string $method, string $path, array $body = array() ) {
	$req = new WP_REST_Request( $method, '/tablex/v1' . $path );
	if ( $body ) {
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( $body ) );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
}

// HTML import: thead/tbody/tfoot, colspan/rowspan, links, images, caption, Persian.
$html = '<p>intro</p><table class="x"><caption>قیمت‌ها</caption>
<thead><tr><th>پلن</th><th colspan="2">مشخصات</th></tr></thead>
<tbody>
<tr><td rowspan="2">پایه</td><td><a href="https://example.com/a">لینک</a></td><td>۱۰ GB</td></tr>
<tr><td><img src="https://example.com/i.png" alt="x"></td><td>۵ دلار</td></tr>
</tbody>
<tfoot><tr><td>جمع</td><td></td><td>—</td></tr></tfoot></table>';
list( $st, $t ) = tbx_rest( 'POST', '/tables/import-html', array( 'html' => $html, 'title' => 'از HTML', 'preset' => 'floating' ) );
tbx_eq( 200, $st, 'import-html: 200' );
$id = (int) $t['id'];
tbx_eq(
	array(
		array( 'پلن', 'مشخصات', '#colspan#' ),
		array( 'پایه', '<a href="https://example.com/a">لینک</a>', '۱۰ GB' ),
		array( '#rowspan#', '<img src="https://example.com/i.png" alt="x">', '۵ دلار' ),
		array( 'جمع', '', '—' ),
	),
	$t['data'],
	'import-html: cells, merges, links, images, Persian'
);
tbx_eq( 1, $t['settings']['header_rows'], 'import-html: header rows from <thead>' );
tbx_eq( 1, $t['settings']['footer_rows'], 'import-html: footer rows from <tfoot>' );
tbx_eq( 'قیمت‌ها', $t['caption'], 'import-html: caption' );
list( $st, $err ) = tbx_rest( 'POST', '/tables/import-html', array( 'html' => '<p>no table here</p>' ) );
tbx_eq( 400, $st, 'import-html: no <table> → 400' );
list( $st, $nt ) = tbx_rest( 'POST', '/tables/import-html', array( 'html' => '<table><tr><th>A</th><th>B</th></tr><tr><td>1</td><td>2</td></tr></table>' ) );
tbx_eq( 1, $nt['settings']['header_rows'], 'import-html: first all-<th> row becomes header without <thead>' );

// Round trip: export HTML → import again → same data.
list( $st, $ex ) = tbx_rest( 'GET', "/tables/{$id}/export-html" );
tbx_eq( 200, $st, 'export-html: 200' );
tbx_ok( false !== strpos( $ex['document'], '<!doctype html>' ) && false !== strpos( $ex['document'], '.tablex-wrapper' ) && false !== strpos( $ex['document'], 'colspan="2"' ), 'export-html: standalone document with CSS and merges' );
tbx_ok( false !== strpos( $ex['snippet'], 'tbx-rows-floating' ) && false === strpos( $ex['snippet'], '<script' ), 'export-html: snippet carries design, no script' );
list( $st, $rt ) = tbx_rest( 'POST', '/tables/import-html', array( 'html' => $ex['snippet'] ) );
tbx_eq( $t['data'], $rt['data'], 'HTML round trip keeps the data' );

// Late escaping used by the Elementor widgets keeps the rendered table intact.
$raw     = tbx_container()->get( 'renderer' )->render_table( $id, array( 'tokens' => array( 'font_family' => 'system', 'mobile_mode' => 'cards' ) ), 'tablex-el-esc' );
$escaped = \TableX\Support\Kses::table_html( $raw );
preg_match( '#id="tablex-el-esc-wrapper" style="([^"]*)"#', $raw, $m1 );
preg_match( '#id="tablex-el-esc-wrapper" style="([^"]*)"#', $escaped, $m2 );
tbx_ok( ! empty( $m1[1] ) && false !== strpos( $m1[1], '--tbx-' ), 'design variables rendered in style attribute' );
tbx_eq( $m1[1] ?? '', $m2[1] ?? null, 'kses: design variables in the style attribute survive unchanged' );
tbx_eq( $raw, $escaped, 'kses: rendered table is unchanged by late escaping' );
tbx_ok( false !== strpos( $escaped, 'data-label="' ) && false !== strpos( $escaped, 'colspan="2"' ) && false !== strpos( $escaped, 'data-tablex=' ) && false !== strpos( $escaped, 'id="tablex-el-esc-wrapper"' ), 'kses: data-label, merges, data attributes and ids kept' );
tbx_eq( substr_count( $raw, '<td' ), substr_count( $escaped, '<td' ), 'kses: every cell kept' );
tbx_ok( false === strpos( \TableX\Support\Kses::table_html( '<table><tr><td onclick="x()">a<script>b</script></td></tr></table>' ), 'onclick' ), 'kses: event handlers and scripts removed' );

// Row layouts render as classes.
tbx_ok( false !== strpos( do_shortcode( "[tablex id=\"{$id}\"]" ), 'tbx-rows-floating' ), 'row layout class rendered' );

// Rendering settings.
list( $st, $s ) = tbx_rest( 'GET', '/settings' );
tbx_ok( $s['convert_line_breaks'] && $s['cell_shortcodes'] && $s['render_cache'], 'rendering settings default on' );
tbx_eq( TABLEX_VERSION, $s['system']['version'], 'about: version reported' );
list( $st, $lb ) = tbx_rest( 'POST', '/tables', array( 'title' => 'LB', 'data' => array( array( 'h' ), array( "a\nb" ) ) ) );
tbx_ok( false !== strpos( do_shortcode( '[tablex id="' . $lb['id'] . '"]' ), "a<br />\nb" ), 'line breaks converted by default' );
tbx_rest( 'PUT', '/settings', array( 'convert_line_breaks' => false ) );
tbx_ok( false === strpos( do_shortcode( '[tablex id="' . $lb['id'] . '"]' ), '<br />' ), 'line break conversion can be turned off (cache invalidated)' );
tbx_rest( 'PUT', '/settings', array( 'convert_line_breaks' => true, 'render_cache' => false ) );
do_shortcode( '[tablex id="' . $lb['id'] . '"]' );
global $wpdb;
$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_tablex\\_out\\_%'" );
tbx_rest( 'PUT', '/settings', array( 'render_cache' => true ) );
do_shortcode( '[tablex id="' . $lb['id'] . '"]' );
$after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_tablex\\_out\\_%'" );
tbx_ok( $after > $before, 'render cache writes only when enabled' );
list( $st, $cc ) = tbx_rest( 'POST', '/settings/clear-cache' );
tbx_ok( 200 === $st && $cc['entries'] >= 1, 'clear cache removes cached renders (' . $cc['entries'] . ')' );
tbx_eq( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_tablex\\_out\\_%'" ), 'no cached renders left' );

// Persian translation loads from the bundled files.
$force_fa = static function () {
	return 'fa_IR';
};
add_filter( 'locale', $force_fa );
add_filter( 'determine_locale', $force_fa );
unload_textdomain( 'tablex' );
load_plugin_textdomain( 'tablex', false, dirname( TABLEX_BASENAME ) . '/languages' );
tbx_eq( 'همه جدول‌ها', __( 'All Tables', 'tablex' ), 'fa_IR: PHP string translated' );
tbx_eq( 'جدولینو', _x( 'TableX', 'plugin name', 'tablex' ), 'fa_IR: plugin name is جدولینو' );
tbx_eq( 'نسخه 0.3.2', sprintf( __( 'v%s', 'tablex' ), '0.3.2' ), 'fa_IR: version badge translated' );
$json = glob( TABLEX_PATH . 'languages/tablex-fa_IR-*.json' );
tbx_ok( count( $json ) >= 4, 'fa_IR: JSON translations for admin scripts (' . count( $json ) . ')' );
$js_msgs = array();
foreach ( $json as $file ) {
	$decoded = json_decode( (string) file_get_contents( $file ), true );
	$js_msgs = array_merge( $js_msgs, (array) ( $decoded['locale_data']['messages'] ?? array() ) );
}
tbx_eq( array( 'طراحی ذخیره شد' ), $js_msgs['Design saved'] ?? null, 'fa_IR: JS strings included' );
remove_filter( 'locale', $force_fa );
remove_filter( 'determine_locale', $force_fa );

// Legacy migration: simulate a Tablix 0.1/0.2 install and migrate.
$p = $wpdb->prefix;
$wpdb->query( "CREATE TABLE {$p}tablix_tables LIKE {$p}tablex_tables" );
$wpdb->query( "CREATE TABLE {$p}tablix_rows LIKE {$p}tablex_rows" );
$wpdb->query( "INSERT INTO {$p}tablix_tables (uuid,title,description,caption,status,row_count,col_count,content_checksum,author_id,created_at,updated_at) VALUES ('legacy-uuid','Legacy table','','','published',1,1,'',1,NOW(),NOW())" );
update_option( 'tablix_revisions_keep', 9 );
delete_option( 'tablex_revisions_keep' ); // A real upgrade has no TableX options yet.
delete_option( 'tablex_legacy_migrated' );
// Fresh empty target tables must be replaced; populated ones must never be overwritten.
$wpdb->query( "RENAME TABLE {$p}tablex_tables TO {$p}tablex_tables_keep" );
$wpdb->query( "CREATE TABLE {$p}tablex_tables LIKE {$p}tablex_tables_keep" );
$wpdb->query( "RENAME TABLE {$p}tablex_rows TO {$p}tablex_rows_keep" );
$wpdb->query( "CREATE TABLE {$p}tablex_rows LIKE {$p}tablex_rows_keep" );
$wpdb->query( "INSERT INTO {$p}tablex_rows (table_id,row_index,cells,row_hash) VALUES (1,0,'[\"keep\"]','')" );
LegacyMigration::maybe_run();
tbx_eq( 'Legacy table', (string) $wpdb->get_var( "SELECT title FROM {$p}tablex_tables WHERE uuid='legacy-uuid'" ), 'migration: legacy table renamed into empty TableX table' );
tbx_eq( null, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . 'tablix_tables' ) ), 'migration: old table gone' );
tbx_eq( '["keep"]', (string) $wpdb->get_var( "SELECT cells FROM {$p}tablex_rows WHERE table_id=1 AND row_index=0" ), 'migration: populated TableX table not overwritten' );
tbx_eq( 9, (int) get_option( 'tablex_revisions_keep' ), 'migration: option copied' );
tbx_eq( false, get_option( 'tablix_revisions_keep' ), 'migration: old option removed' );
tbx_ok( (bool) get_option( 'tablex_legacy_migrated' ), 'migration: marked done' );
// Restore the real tables for the remaining suites.
$wpdb->query( "DROP TABLE IF EXISTS {$p}tablex_tables, {$p}tablex_rows, {$p}tablix_rows" );
$wpdb->query( "RENAME TABLE {$p}tablex_tables_keep TO {$p}tablex_tables, {$p}tablex_rows_keep TO {$p}tablex_rows" );
tbx_ok( Table::find( $id ) !== null, 'real data intact after migration test' );

tbx_done();
