<?php
/**
 * Table editor screen. Without ?table=ID it shows the "create table" form.
 * All behaviour lives in assets/admin/editor.js (REST-driven).
 *
 * @package Tablix
 */

defined( 'ABSPATH' ) || exit;

$tablix_id = isset( $_GET['table'] ) ? absint( $_GET['table'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
?>
<div class="wrap tablix-admin tx-editor-wrap" id="tablix-editor" data-table="<?php echo (int) $tablix_id; ?>">
<?php if ( ! $tablix_id ) : ?>
	<h1><?php esc_html_e( 'Add New Table', 'tablix' ); ?></h1>
	<form class="tx-create" data-ref="create-form">
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="tx-new-title"><?php esc_html_e( 'Title', 'tablix' ); ?></label></th>
				<td><input id="tx-new-title" name="title" type="text" class="regular-text" required></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Size', 'tablix' ); ?></th>
				<td>
					<label><input name="rows" type="number" min="1" max="1000" value="5" class="small-text"> <?php esc_html_e( 'rows', 'tablix' ); ?></label>
					<label><input name="cols" type="number" min="1" max="100" value="4" class="small-text"> <?php esc_html_e( 'columns', 'tablix' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tx-new-csv"><?php esc_html_e( 'Or start from a CSV file', 'tablix' ); ?></label></th>
				<td><input id="tx-new-csv" name="csv" type="file" accept=".csv,text/csv,.tsv,text/tab-separated-values"><p class="description"><?php esc_html_e( 'UTF-8 CSV or TSV. Overrides the size above.', 'tablix' ); ?></p></td>
			</tr>
		</table>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Create table', 'tablix' ); ?></button> <span data-ref="create-status"></span></p>
	</form>
<?php else : ?>
	<h1 class="screen-reader-text"><?php esc_html_e( 'Edit Table', 'tablix' ); ?></h1>
	<hr class="wp-header-end">
	<div class="tx-head">
		<input type="text" class="tx-title" data-ref="title" aria-label="<?php esc_attr_e( 'Table title', 'tablix' ); ?>" placeholder="<?php esc_attr_e( 'Table title', 'tablix' ); ?>">
		<code data-ref="shortcode" title="<?php esc_attr_e( 'Click to copy', 'tablix' ); ?>"></code>
		<span class="tx-status" data-ref="status" aria-live="polite"></span>
		<button type="button" class="button button-primary" data-action="save"><?php esc_html_e( 'Save', 'tablix' ); ?></button>
	</div>
	<div class="notice notice-info inline tablix-hidden" data-ref="source-note"><p></p></div>

	<div class="tx-toolbar" role="toolbar" aria-label="<?php esc_attr_e( 'Table tools', 'tablix' ); ?>">
		<span class="tx-group">
			<button type="button" class="button" data-action="undo" title="Ctrl+Z">↶</button>
			<button type="button" class="button" data-action="redo" title="Ctrl+Y">↷</button>
		</span>
		<span class="tx-group">
			<button type="button" class="button" data-action="row-above"><?php esc_html_e( '+ Row above', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="row-below"><?php esc_html_e( '+ Row below', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="row-delete"><?php esc_html_e( '− Row', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="row-up" title="<?php esc_attr_e( 'Move rows up', 'tablix' ); ?>">↑</button>
			<button type="button" class="button" data-action="row-down" title="<?php esc_attr_e( 'Move rows down', 'tablix' ); ?>">↓</button>
		</span>
		<span class="tx-group">
			<button type="button" class="button" data-action="col-left"><?php esc_html_e( '+ Col left', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="col-right"><?php esc_html_e( '+ Col right', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="col-delete"><?php esc_html_e( '− Col', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="col-move-left" title="<?php esc_attr_e( 'Move columns left', 'tablix' ); ?>">←</button>
			<button type="button" class="button" data-action="col-move-right" title="<?php esc_attr_e( 'Move columns right', 'tablix' ); ?>">→</button>
		</span>
		<span class="tx-group">
			<button type="button" class="button" data-action="toggle-row-vis"><?php esc_html_e( 'Hide/show rows', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="toggle-col-vis"><?php esc_html_e( 'Hide/show cols', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="merge"><?php esc_html_e( 'Merge', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="unmerge"><?php esc_html_e( 'Unmerge', 'tablix' ); ?></button>
		</span>
		<span class="tx-group">
			<button type="button" class="button" data-action="preview"><?php esc_html_e( 'Preview', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="revisions"><?php esc_html_e( 'Revisions', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="export"><?php esc_html_e( 'Export CSV', 'tablix' ); ?></button>
			<button type="button" class="button" data-action="duplicate"><?php esc_html_e( 'Duplicate', 'tablix' ); ?></button>
		</span>
	</div>

	<div class="tx-layout">
		<div class="tx-grid-wrap" data-ref="grid-wrap" tabindex="0" aria-label="<?php esc_attr_e( 'Table cells. Arrow keys move, Enter edits, Ctrl+V pastes from spreadsheets.', 'tablix' ); ?>">
			<table class="tx-grid" data-ref="grid"></table>
			<textarea class="tx-cell-editor tablix-hidden" data-ref="cell-editor" aria-label="<?php esc_attr_e( 'Cell content', 'tablix' ); ?>"></textarea>
			<textarea class="tx-kbd" data-ref="kbd" aria-label="<?php esc_attr_e( 'Table cells. Arrow keys move, type to edit, Ctrl+V pastes from spreadsheets.', 'tablix' ); ?>" autocomplete="off" spellcheck="false"></textarea>
		</div>
		<aside class="tx-side">
			<h2><?php esc_html_e( 'Table', 'tablix' ); ?></h2>
			<label><?php esc_html_e( 'Description', 'tablix' ); ?><textarea data-ref="description" rows="3"></textarea></label>
			<label><?php esc_html_e( 'Caption (accessibility / SEO)', 'tablix' ); ?><input type="text" data-ref="caption"></label>
			<h2><?php esc_html_e( 'Structure', 'tablix' ); ?></h2>
			<label><?php esc_html_e( 'Header rows', 'tablix' ); ?><input type="number" min="0" data-setting="header_rows"></label>
			<label><?php esc_html_e( 'Footer rows', 'tablix' ); ?><input type="number" min="0" data-setting="footer_rows"></label>
			<label class="tx-check"><input type="checkbox" data-setting="striped_rows"> <?php esc_html_e( 'Striped rows', 'tablix' ); ?></label>
			<label class="tx-check"><input type="checkbox" data-setting="row_hover"> <?php esc_html_e( 'Row hover', 'tablix' ); ?></label>
			<label class="tx-check"><input type="checkbox" data-setting="scroll_x"> <?php esc_html_e( 'Horizontal scrolling', 'tablix' ); ?></label>
			<label class="tx-check"><input type="checkbox" data-setting="show_title"> <?php esc_html_e( 'Show title', 'tablix' ); ?></label>
			<label><?php esc_html_e( 'Title position', 'tablix' ); ?><select data-setting="title_position"><option value="above"><?php esc_html_e( 'Above', 'tablix' ); ?></option><option value="below"><?php esc_html_e( 'Below', 'tablix' ); ?></option></select></label>
			<label class="tx-check"><input type="checkbox" data-setting="show_description"> <?php esc_html_e( 'Show description', 'tablix' ); ?></label>
			<label><?php esc_html_e( 'Description position', 'tablix' ); ?><select data-setting="description_position"><option value="above"><?php esc_html_e( 'Above', 'tablix' ); ?></option><option value="below"><?php esc_html_e( 'Below', 'tablix' ); ?></option></select></label>
			<label><?php esc_html_e( 'Extra CSS classes', 'tablix' ); ?><input type="text" data-setting="css_classes"></label>
			<h2><?php esc_html_e( 'Interactive (front end, phase 7)', 'tablix' ); ?></h2>
			<label class="tx-check"><input type="checkbox" data-setting="interactive"> <?php esc_html_e( 'Enable interactive features', 'tablix' ); ?></label>
			<label class="tx-check"><input type="checkbox" data-setting="sorting"> <?php esc_html_e( 'Sorting', 'tablix' ); ?></label>
			<label class="tx-check"><input type="checkbox" data-setting="search"> <?php esc_html_e( 'Search', 'tablix' ); ?></label>
			<label class="tx-check"><input type="checkbox" data-setting="pagination"> <?php esc_html_e( 'Pagination', 'tablix' ); ?></label>
			<label><?php esc_html_e( 'Rows per page', 'tablix' ); ?><input type="number" min="1" max="1000" data-setting="page_length"></label>
			<p class="description"><?php esc_html_e( 'Shortcuts: Enter edit · Shift+Enter new line · Tab next · Del clear · Ctrl+C/V copy/paste (Excel, Sheets) · Ctrl+Z/Y · Ctrl+S save', 'tablix' ); ?></p>
		</aside>
	</div>
	<dialog class="tablix-dialog" data-ref="dialog">
		<form method="dialog"><button class="button tablix-dialog-close" aria-label="<?php esc_attr_e( 'Close', 'tablix' ); ?>">×</button></form>
		<div data-ref="dialog-body"></div>
	</dialog>
<?php endif; ?>
</div>
