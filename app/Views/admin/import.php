<?php
/**
 * Import Manager screen (rendered by admin.js via REST).
 *
 * @package TableX
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap tablex-admin" id="tablex-import">
	<?php echo \TableX\Core\View::render( 'admin/partials/header', array( 'current' => 'import' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its output. ?>
	<h1><?php esc_html_e( 'Import from TablePress', 'tablex' ); ?></h1>
	<p class="description"><?php esc_html_e( 'TablePress data is only read, never modified. Every table is copied to a hidden staging area, validated cell by cell, and only then published.', 'tablex' ); ?></p>

	<div class="tablex-env" data-ref="env"></div>
	<div class="notice notice-warning inline tablex-hidden" data-ref="resume">
		<p>
			<span data-ref="resume-text"></span>
			<button type="button" class="button" data-action="resume"><?php esc_html_e( 'Resume', 'tablex' ); ?></button>
		</p>
	</div>

	<div class="tablex-toolbar">
		<input type="search" class="regular-text" data-ref="search" placeholder="<?php esc_attr_e( 'Search tables…', 'tablex' ); ?>">
		<label>
			<?php esc_html_e( 'After import:', 'tablex' ); ?>
			<select data-ref="sync-mode">
				<option value="none"><?php esc_html_e( 'One-time import (independent copy)', 'tablex' ); ?></option>
				<option value="manual"><?php esc_html_e( 'Manual sync', 'tablex' ); ?></option>
				<option value="auto"><?php esc_html_e( 'Automatic sync', 'tablex' ); ?></option>
			</select>
		</label>
		<button type="button" class="button button-primary" data-action="import-selected"><?php esc_html_e( 'Import selected', 'tablex' ); ?></button>
		<button type="button" class="button tablex-hidden" data-action="stop"><?php esc_html_e( 'Stop', 'tablex' ); ?></button>
	</div>

	<div class="tablex-progress tablex-hidden" data-ref="overall">
		<div class="tablex-progress-bar"><span data-ref="overall-bar"></span></div>
		<span data-ref="overall-text"></span>
	</div>

	<table class="widefat striped tablex-list">
		<thead>
			<tr>
				<td class="check-column"><input type="checkbox" data-action="select-all" aria-label="<?php esc_attr_e( 'Select all', 'tablex' ); ?>"></td>
				<th><?php esc_html_e( 'ID', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Name', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Size', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Data', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Status', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'tablex' ); ?></th>
			</tr>
		</thead>
		<tbody data-ref="rows">
			<tr><td colspan="7"><span class="spinner is-active"></span></td></tr>
		</tbody>
	</table>

	<dialog class="tablex-dialog" data-ref="dialog">
		<form method="dialog"><button class="button tablex-dialog-close" aria-label="<?php esc_attr_e( 'Close', 'tablex' ); ?>">×</button></form>
		<div data-ref="dialog-body"></div>
	</dialog>
</div>
