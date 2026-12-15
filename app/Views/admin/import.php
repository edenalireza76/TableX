<?php
/**
 * Import Manager screen (rendered by admin.js via REST).
 *
 * @package Tablix
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap tablix-admin" id="tablix-import">
	<h1><?php esc_html_e( 'Tablix — Import from TablePress', 'tablix' ); ?></h1>
	<p class="description"><?php esc_html_e( 'TablePress data is only read, never modified. Every table is copied to a hidden staging area, validated cell by cell, and only then published.', 'tablix' ); ?></p>

	<div class="tablix-env" data-ref="env"></div>
	<div class="notice notice-warning inline tablix-hidden" data-ref="resume">
		<p>
			<span data-ref="resume-text"></span>
			<button type="button" class="button" data-action="resume"><?php esc_html_e( 'Resume', 'tablix' ); ?></button>
		</p>
	</div>

	<div class="tablix-toolbar">
		<input type="search" class="regular-text" data-ref="search" placeholder="<?php esc_attr_e( 'Search tables…', 'tablix' ); ?>">
		<label>
			<?php esc_html_e( 'After import:', 'tablix' ); ?>
			<select data-ref="sync-mode">
				<option value="none"><?php esc_html_e( 'One-time import (independent copy)', 'tablix' ); ?></option>
				<option value="manual"><?php esc_html_e( 'Manual sync', 'tablix' ); ?></option>
				<option value="auto"><?php esc_html_e( 'Automatic sync', 'tablix' ); ?></option>
			</select>
		</label>
		<button type="button" class="button button-primary" data-action="import-selected"><?php esc_html_e( 'Import selected', 'tablix' ); ?></button>
		<button type="button" class="button tablix-hidden" data-action="stop"><?php esc_html_e( 'Stop', 'tablix' ); ?></button>
	</div>

	<div class="tablix-progress tablix-hidden" data-ref="overall">
		<div class="tablix-progress-bar"><span data-ref="overall-bar"></span></div>
		<span data-ref="overall-text"></span>
	</div>

	<table class="widefat striped tablix-list">
		<thead>
			<tr>
				<td class="check-column"><input type="checkbox" data-action="select-all" aria-label="<?php esc_attr_e( 'Select all', 'tablix' ); ?>"></td>
				<th><?php esc_html_e( 'ID', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Name', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Size', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Data', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Status', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'tablix' ); ?></th>
			</tr>
		</thead>
		<tbody data-ref="rows">
			<tr><td colspan="7"><span class="spinner is-active"></span></td></tr>
		</tbody>
	</table>

	<dialog class="tablix-dialog" data-ref="dialog">
		<form method="dialog"><button class="button tablix-dialog-close" aria-label="<?php esc_attr_e( 'Close', 'tablix' ); ?>">×</button></form>
		<div data-ref="dialog-body"></div>
	</dialog>
</div>
