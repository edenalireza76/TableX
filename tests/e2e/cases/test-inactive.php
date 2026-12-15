<?php
/**
 * TablePress deactivated: direct read-only adapter + [table] compat shortcode.
 * Run after `wp plugin deactivate tablepress`.
 */

use TableX\Models\TableRow;
use TableX\Models\TableSource;
use TableX\Services\Import\CanonicalSerializer;

require __DIR__ . '/lib.php';

tbx_ok( ! class_exists( 'TablePress' ), 'TablePress is inactive' );
$adapter = tbx_container()->get( 'sources' )->get( 'tablepress' );
$env     = $adapter->environment();
tbx_eq( 'direct-readonly', $env['read_method'], 'adapter falls back to direct read-only' );
tbx_ok( $env['available'] && $env['table_count'] > 0, 'tables still detected while inactive (' . $env['table_count'] . ')' );
echo '      version while inactive: ' . $env['version'] . "\n";

$before = tbx_tablepress_fingerprint();
$links  = TableSource::where( array( 'source_type' => 'tablepress', 'status' => 'linked' ) );
foreach ( $links as $link ) {
	$src = $adapter->load( (string) $link->source_id );
	if ( is_wp_error( $src ) ) {
		tbx_ok( false, 'direct load ' . $link->source_id, $src->get_error_message() );
		continue;
	}
	$tgt = array_values( TableRow::matrix( (int) $link->table_id ) );
	tbx_eq( CanonicalSerializer::content_checksum( $tgt ), $src->content_checksum(), "direct read matches TableX copy [{$link->source_id}]" );
}
tbx_eq( $before, tbx_tablepress_fingerprint(), 'direct adapter did not modify TablePress data' );

$first = $links[0];
$html  = do_shortcode( '[table id=' . $first->source_id . ' /]' );
tbx_ok( false !== strpos( $html, 'tablex-table' ), 'compat [table id=X /] renders the TableX copy' );
tbx_eq( '', do_shortcode( '[table id=does-not-exist /]' ), 'compat shortcode: unknown id renders nothing' );

// Import while TablePress is inactive (fresh source not yet imported, if any).
$import = tbx_container()->get( 'import' );
foreach ( $adapter->list_tables() as $row ) {
	if ( ! TableSource::for_source( 'tablepress', $row['id'] ) ) {
		$job = $import->create_job( 'tablepress', $row['id'], 'import' );
		$job = tbx_run_job( $job->id() );
		tbx_ok( in_array( $job->result, array( 'verified', 'warning' ), true ), 'import while inactive [' . $row['id'] . '] ' . $job->result );
		break;
	}
}

tbx_done();
