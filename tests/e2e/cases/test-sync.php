<?php
/**
 * Sync, conflict, auto-sync, cancel/resume, mid-import change tests.
 * Requires test-import.php to have run first.
 * Run: wp eval-file /tests/test-sync.php --user=admin
 */

use TableX\Models\ImportJob;
use TableX\Models\Table;
use TableX\Models\TableRevision;
use TableX\Models\TableRow;
use TableX\Models\TableSetting;
use TableX\Models\TableSource;

require __DIR__ . '/lib.php';

$import = tbx_container()->get( 'import' );
$sync   = tbx_container()->get( 'sync' );
$model  = tbx_tp_model();

$tp_id = tbx_find_tp_id( 'Options table' );
$link  = TableSource::for_source( 'tablepress', $tp_id );
$tid   = (int) $link->table_id;

// Design setting that must survive every sync.
TableSetting::put( $tid, 'design', 'preset', array( 'color' => '#ff0000', 'mobile' => 'cards' ) );

// 1. Unchanged.
$r = $sync->start( $tid );
tbx_eq( 'none', is_array( $r ) ? $r['action'] : $r->get_error_code(), 'sync: unchanged source → nothing to do' );

// 2. Source changed → manual sync.
$t                  = $model->load( $tp_id, true, true );
$t['data'][2][0]    = 'changed in TablePress 🚀';
$t['name']          = 'Options table v2';
$saved              = $model->save( $t );
tbx_ok( ! is_wp_error( $saved ), 'tablepress save via API' );
$state = $sync->detect( TableSource::for_source( 'tablepress', $tp_id ) );
tbx_eq( 'source_changed', $state['state'], 'detect: source_changed' );

$r = $sync->start( $tid );
tbx_eq( 'job', $r['action'] ?? '', 'sync: job started' );
$job = tbx_run_job( (int) $r['job']['id'] );
tbx_eq( 'completed', $job->status, 'sync job completed (' . $job->result . ')' );
tbx_eq( $tid, (int) $job->target_table_id, 'sync kept the same TableX table id' );
$matrix = TableRow::matrix( $tid );
tbx_eq( 'changed in TablePress 🚀', $matrix[2][0], 'sync: new cell content' );
tbx_eq( 'Options table v2', (string) Table::find( $tid )->title, 'sync: new title' );
tbx_eq( array( 'color' => '#ff0000', 'mobile' => 'cards' ), TableSetting::get_scope( $tid, 'design' )['preset'] ?? null, 'sync: design settings preserved' );
tbx_eq( 1, TableRevision::count( array( 'table_id' => $tid ) ), 'sync: revision saved before overwrite' );
tbx_eq( 0, Table::count( array( 'status' => 'staging' ) ), 'no staging tables left behind' );

// 3. Conflict: both sides changed.
TableRow::upsert_batch( $tid, 0, array( array( 'edited in TableX', 'H1b', 'H1c' ) ) );
$t               = $model->load( $tp_id, true, true );
$t['data'][0][0] = 'edited in TablePress';
$model->save( $t );
$r = $sync->start( $tid );
tbx_ok( is_wp_error( $r ) && 'tablex_sync_conflict' === $r->get_error_code(), 'conflict detected, nothing overwritten' );
tbx_eq( 'edited in TableX', TableRow::matrix( $tid )[0][0], 'conflict: TableX content intact' );
tbx_eq( 'conflict', (string) TableSource::for_source( 'tablepress', $tp_id )->status, 'conflict: link marked' );

// 3a. keep_tablex.
$r = $sync->start( $tid, 'keep_tablex' );
tbx_eq( 'acknowledged', $r['action'] ?? '', 'conflict: keep_tablex acknowledged' );
tbx_eq( 'edited in TableX', TableRow::matrix( $tid )[0][0], 'keep_tablex: content kept' );
$r = $sync->start( $tid );
tbx_eq( 'none', $r['action'] ?? '', 'after keep_tablex: in sync' );

// 3b. take_source after another source change.
$t               = $model->load( $tp_id, true, true );
$t['data'][0][0] = 'TablePress wins';
$model->save( $t );
TableRow::upsert_batch( $tid, 0, array( array( 'TableX edit 2', 'H1b', 'H1c' ) ) );
$r   = $sync->start( $tid, 'take_source' );
$job = tbx_run_job( (int) $r['job']['id'] );
tbx_eq( 'TablePress wins', TableRow::matrix( $tid )[0][0], 'take_source: source content applied' );
tbx_eq( 2, TableRevision::count( array( 'table_id' => $tid ) ), 'take_source: revision of TableX edit saved' );

// 4. Auto-sync via TablePress hook.
$tlink = TableSource::for_source( 'tablepress', $tp_id );
$tlink->update( array( 'sync_mode' => 'auto' ) );
$t               = $model->load( $tp_id, true, true );
$t['data'][1][2] = 'auto ✓';
$model->save( $t ); // Fires tablepress_event_saved_table.
$scheduled = wp_next_scheduled( 'tablex_auto_sync', array( 'tablepress', $tp_id ) )
	|| ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'tablex_auto_sync', array( 'tablepress', $tp_id ), 'tablex' ) );
tbx_ok( $scheduled, 'auto: sync event scheduled on TablePress save' );
do_action( 'tablex_auto_sync', 'tablepress', $tp_id );
tbx_eq( 'auto ✓', TableRow::matrix( $tid )[1][2], 'auto: content synced in background handler' );

// 5. Cancel + resume on the big table. One batch per step so the job can be interrupted.
add_filter( 'tablex_import_step_seconds', '__return_zero' );
$big_id  = tbx_find_tp_id( 'Big table' );
$copy_id = (string) $model->copy( $big_id );
$job     = $import->create_job( 'tablepress', $copy_id, 'import' );
for ( $i = 0; $i < 3; $i++ ) {
	$job = $import->step( $job->id() );
}
$staging = (int) $job->staging_table_id;
tbx_ok( $staging > 0 && $job->processed_rows > 0 && $job->processed_rows < $job->total_rows, 'resume: job partially processed (' . $job->processed_rows . '/' . $job->total_rows . ')' );
tbx_eq( 'staging', (string) Table::find( $staging )->status, 'partial import invisible (staging)' );
tbx_ok( false === strpos( do_shortcode( '[tablex id="' . $staging . '"]' ), '<table' ), 'staging table not renderable' );
$same = $import->create_job( 'tablepress', $copy_id, 'import' );
tbx_eq( $job->id(), $same->id(), 'resume: creating again returns the unfinished job' );
$job = tbx_run_job( $job->id() );
tbx_eq( 'verified', $job->result, 'resume: completed and verified' );

$copy2 = (string) $model->copy( $big_id );
$job   = $import->create_job( 'tablepress', $copy2, 'import' );
$job   = $import->step( $job->id() );
$job   = $import->step( $job->id() );
$st    = (int) $job->staging_table_id;
$job   = $import->cancel( $job->id() );
tbx_eq( 'cancelled', $job->status, 'cancel: job cancelled' );
tbx_eq( null, Table::find( $st ), 'cancel: staging table purged' );
tbx_eq( 0, TableRow::count( array( 'table_id' => $st ) ), 'cancel: staging rows purged' );
$job = $import->retry( $job->id() );
$job = tbx_run_job( $job->id() );
tbx_eq( 'completed', $job->status, 'retry after cancel completes' );

// 6. Source changes during import → restart, never a mixed copy.
$copy3 = (string) $model->copy( $big_id );
$job   = $import->create_job( 'tablepress', $copy3, 'import' );
$job   = $import->step( $job->id() );
$job   = $import->step( $job->id() );
$t     = $model->load( $copy3, true, true );
$t['data'][1][1] = 'changed mid-import';
$model->save( $t );
$job = tbx_run_job( $job->id() );
tbx_eq( 'verified', $job->result, 'mid-import change: still verified' );
tbx_ok( (int) $job->restarts >= 1, 'mid-import change: job restarted' );
tbx_eq( 'changed mid-import', TableRow::matrix( (int) $job->target_table_id )[1][1], 'mid-import change: final copy has new data' );

// 7. Source deleted → orphaned, TableX copy kept.
$model->delete( $copy3 );
$l = TableSource::for_source( 'tablepress', $copy3 );
tbx_eq( 'orphaned', (string) $l->status, 'source deleted → link orphaned' );
tbx_eq( 'published', (string) Table::find( (int) $l->table_id )->status, 'source deleted → TableX copy kept' );

// 8. Validator catches corruption (tamper staging during validate stage).
$copy4 = (string) $model->copy( tbx_find_tp_id( 'Unicode & HTML' ) );
$job   = $import->create_job( 'tablepress', $copy4, 'import' );
while ( 'validate' !== $job->stage && ! $job->is_finished() ) {
	$job = $import->step( $job->id() );
}
TableRow::upsert_batch( (int) $job->staging_table_id, 1, array( array( 'tampered', 'x', 'y', 'z' ) ) );
$job = tbx_run_job( $job->id() );
tbx_eq( 'failed', $job->status, 'tampered staging → job failed' );
tbx_eq( 'partial', $job->result, 'tampered staging → result partial' );
tbx_eq( 'quarantine', (string) Table::find( (int) $job->staging_table_id )->status, 'tampered staging → quarantined, not published' );
tbx_eq( null, TableSource::for_source( 'tablepress', $copy4 ), 'tampered staging → no source link recorded' );

tbx_done();
