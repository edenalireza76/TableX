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
	<h1 class="screen-reader-text"><?php esc_html_e( 'Add New Table', 'tablix' ); ?></h1>
	<hr class="wp-header-end">
	<div class="tx-new" data-ref="create">
		<header class="tx-new-hero">
			<div>
				<h2><?php esc_html_e( 'Create a new table', 'tablix' ); ?></h2>
				<p><?php esc_html_e( 'Pick a starting point and a style. Everything can be changed later in the editor and the Design Studio.', 'tablix' ); ?></p>
			</div>
		</header>

		<section class="tx-new-step">
			<h3><span class="tx-step">1</span><?php esc_html_e( 'Start from', 'tablix' ); ?></h3>
			<div class="tx-templates" data-ref="templates" role="radiogroup" aria-label="<?php esc_attr_e( 'Templates', 'tablix' ); ?>"></div>
			<div class="tx-template-extra" data-ref="template-extra"></div>
		</section>

		<section class="tx-new-step">
			<h3><span class="tx-step">2</span><?php esc_html_e( 'Choose a style', 'tablix' ); ?></h3>
			<div class="tx-presets tx-presets-row" data-ref="new-presets"><span class="spinner is-active"></span></div>
		</section>

		<section class="tx-new-step tx-new-final">
			<h3><span class="tx-step">3</span><?php esc_html_e( 'Name it', 'tablix' ); ?></h3>
			<div class="tx-new-row">
				<input type="text" class="tx-new-title" data-ref="new-title" placeholder="<?php esc_attr_e( 'e.g. Best WordPress hosting 2026', 'tablix' ); ?>" aria-label="<?php esc_attr_e( 'Table title', 'tablix' ); ?>">
				<button type="button" class="button button-primary button-hero" data-ref="create-btn"><?php esc_html_e( 'Create table', 'tablix' ); ?></button>
			</div>
			<p class="tx-new-status" data-ref="create-status" aria-live="polite"></p>
		</section>
	</div>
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

	<nav class="tx-tabs" role="tablist">
		<button type="button" role="tab" class="tx-tab is-active" data-tab="content" aria-selected="true"><?php esc_html_e( 'Content', 'tablix' ); ?></button>
		<button type="button" role="tab" class="tx-tab" data-tab="design" aria-selected="false"><?php esc_html_e( 'Design Studio', 'tablix' ); ?></button>
	</nav>

	<section class="tx-pane" data-pane="design" hidden>
		<div class="tx-design-layout">
			<div class="tx-studio-host" data-ref="studio"><span class="spinner is-active"></span></div>
			<div class="tx-preview-pane">
				<div class="tx-preview-bar">
					<span class="tx-devices" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'tablix' ); ?>">
						<button type="button" class="button is-active" data-device="100%"><?php esc_html_e( 'Desktop', 'tablix' ); ?></button>
						<button type="button" class="button" data-device="768px"><?php esc_html_e( 'Tablet', 'tablix' ); ?></button>
						<button type="button" class="button" data-device="390px"><?php esc_html_e( 'Mobile', 'tablix' ); ?></button>
					</span>
					<span class="tx-design-status" data-ref="design-status" aria-live="polite"></span>
				</div>
				<div class="tx-preview-stage" data-ref="stage"><div class="tx-preview-frame" data-ref="design-preview"></div></div>
				<p class="description"><?php esc_html_e( 'Design changes are saved automatically. The preview uses the exact same renderer as your site.', 'tablix' ); ?></p>
			</div>
		</div>
	</section>

	<section class="tx-pane" data-pane="content">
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
	</section>
	<dialog class="tablix-dialog" data-ref="dialog">
		<form method="dialog"><button class="button tablix-dialog-close" aria-label="<?php esc_attr_e( 'Close', 'tablix' ); ?>">×</button></form>
		<div data-ref="dialog-body"></div>
	</dialog>
<?php endif; ?>
</div>
