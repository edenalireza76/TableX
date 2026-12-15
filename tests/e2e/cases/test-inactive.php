<?php
/**
 * TablePress deactivated: direct read-only adapter + [table] compat shortcode.
 * Run after `wp plugin deactivate tablepress`.
 */

use Tablix\Models\TableRow;
use Tablix\Models\TableSource;
use Tablix\Services\Import\CanonicalSerializer;

require __DIR__ . '/lib.php';

tx_ok( ! class_exists( 'TablePress' ), 'TablePress is inactive' );
$adapter = tx_container()->get( 'sources' )->get( 'tablepress' );
$env     = $adapter->environment();
tx_eq( 'direct-readonly', $env['read_method'], 'adapter falls back to direct read-only' );
tx_ok( $env['available'] && $env['table_count'] > 0, 'tables still detected while inactive (' . $env['table_count'] . ')' );
echo '      version while inactive: ' . $env['version'] . "\n";

$before = tx_tablepress_fingerprint();
$links  = TableSource::where( array( 'source_type' => 'tablepress', 'status' => 'linked' ) );
foreach ( $links as $link ) {
	$src = $adapter->load( (string) $link->source_id );
	if ( is_wp_error( $src ) ) {
		tx_ok( false, 'direct load ' . $link->source_id, $src->get_error_message() );
		continue;
	}
	$tgt = array_values( TableRow::matrix( (int) $link->table_id ) );
	tx_eq( CanonicalSerializer::content_checksum( $tgt ), $src->content_checksum(), "direct read matches Tablix copy [{$link->source_id}]" );
}
tx_eq( $before, tx_tablepress_fingerprint(), 'direct adapter did not modify TablePress data' );

$first = $links[0];
$html  = do_shortcode( '[table id=' . $first->source_id . ' /]' );
tx_ok( false !== strpos( $html, 'tablix-table' ), 'compat [table id=X /] renders the Tablix copy' );
tx_eq( '', do_shortcode( '[table id=does-not-exist /]' ), 'compat shortcode: unknown id renders nothing' );

// Import while TablePress is inactive (fresh source not yet imported, if any).
$import = tx_container()->get( 'import' );
foreach ( $adapter->list_tables() as $row ) {
	if ( ! TableSource::for_source( 'tablepress', $row['id'] ) ) {
		$job = $import->create_job( 'tablepress', $row['id'], 'import' );
		$job = tx_run_job( $job->id() );
		tx_ok( in_array( $job->result, array( 'verified', 'warning' ), true ), 'import while inactive [' . $row['id'] . '] ' . $job->result );
		break;
	}
}

tx_done();
