<?php
/**
 * Table editor screen. Without ?table=ID it shows the "create table" form.
 * All behaviour lives in assets/admin/editor.js (REST-driven).
 *
 * @package TableX
 */

defined( 'ABSPATH' ) || exit;

$tablex_id = isset( $_GET['table'] ) ? absint( $_GET['table'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
?>
<div class="wrap tablex-admin tbx-editor-wrap" id="tablex-editor" data-table="<?php echo (int) $tablex_id; ?>">
	<?php echo \TableX\Core\View::render( 'admin/partials/header', array( 'current' => 'edit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its output. ?>
<?php if ( ! $tablex_id ) : ?>
	<h1 class="screen-reader-text"><?php esc_html_e( 'Add New Table', 'tablex' ); ?></h1>
	<hr class="wp-header-end">
	<div class="tbx-new" data-ref="create">
		<header class="tbx-new-hero">
			<div>
				<h2><?php esc_html_e( 'Create a new table', 'tablex' ); ?></h2>
				<p><?php esc_html_e( 'Pick a starting point and a style. Everything can be changed later in the editor and the Design Studio.', 'tablex' ); ?></p>
			</div>
		</header>

		<section class="tbx-new-step">
			<h3><span class="tbx-step">1</span><?php esc_html_e( 'Start from', 'tablex' ); ?></h3>
			<div class="tbx-templates" data-ref="templates" role="radiogroup" aria-label="<?php esc_attr_e( 'Templates', 'tablex' ); ?>"></div>
			<div class="tbx-template-extra" data-ref="template-extra"></div>
		</section>

		<section class="tbx-new-step">
			<h3><span class="tbx-step">2</span><?php esc_html_e( 'Choose a style', 'tablex' ); ?></h3>
			<div class="tbx-presets tbx-presets-row" data-ref="new-presets"><span class="spinner is-active"></span></div>
		</section>

		<section class="tbx-new-step tbx-new-final">
			<h3><span class="tbx-step">3</span><?php esc_html_e( 'Name it', 'tablex' ); ?></h3>
			<div class="tbx-new-row">
				<input type="text" class="tbx-new-title" data-ref="new-title" placeholder="<?php esc_attr_e( 'e.g. Best WordPress hosting 2026', 'tablex' ); ?>" aria-label="<?php esc_attr_e( 'Table title', 'tablex' ); ?>">
				<button type="button" class="button button-primary button-hero" data-ref="create-btn"><?php esc_html_e( 'Create table', 'tablex' ); ?></button>
			</div>
			<p class="tbx-new-status" data-ref="create-status" aria-live="polite"></p>
		</section>
	</div>
<?php else : ?>
	<h1 class="screen-reader-text"><?php esc_html_e( 'Edit Table', 'tablex' ); ?></h1>
	<hr class="wp-header-end">
	<div class="tbx-head">
		<input type="text" class="tbx-title" data-ref="title" aria-label="<?php esc_attr_e( 'Table title', 'tablex' ); ?>" placeholder="<?php esc_attr_e( 'Table title', 'tablex' ); ?>">
		<code data-ref="shortcode" title="<?php esc_attr_e( 'Click to copy', 'tablex' ); ?>"></code>
		<span class="tbx-status" data-ref="status" aria-live="polite"></span>
		<button type="button" class="button button-primary" data-action="save"><?php esc_html_e( 'Save', 'tablex' ); ?></button>
	</div>
	<div class="notice notice-info inline tablex-hidden" data-ref="source-note"><p></p></div>

	<nav class="tbx-tabs" role="tablist">
		<button type="button" role="tab" class="tbx-tab is-active" data-tab="content" aria-selected="true"><?php esc_html_e( 'Content', 'tablex' ); ?></button>
		<button type="button" role="tab" class="tbx-tab" data-tab="design" aria-selected="false"><?php esc_html_e( 'Design Studio', 'tablex' ); ?></button>
	</nav>

	<section class="tbx-pane" data-pane="design" hidden>
		<div class="tbx-design-layout">
			<div class="tbx-studio-host" data-ref="studio"><span class="spinner is-active"></span></div>
			<div class="tbx-preview-pane">
				<div class="tbx-preview-bar">
					<span class="tbx-devices" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'tablex' ); ?>">
						<button type="button" class="button is-active" data-device="100%"><?php esc_html_e( 'Desktop', 'tablex' ); ?></button>
						<button type="button" class="button" data-device="768px"><?php esc_html_e( 'Tablet', 'tablex' ); ?></button>
						<button type="button" class="button" data-device="390px"><?php esc_html_e( 'Mobile', 'tablex' ); ?></button>
					</span>
					<span class="tbx-design-status" data-ref="design-status" aria-live="polite"></span>
				</div>
				<div class="tbx-preview-stage" data-ref="stage"><div class="tbx-preview-frame" data-ref="design-preview"></div></div>
				<p class="description"><?php esc_html_e( 'Design changes are saved automatically. The preview uses the exact same renderer as your site.', 'tablex' ); ?></p>
			</div>
		</div>
	</section>

	<section class="tbx-pane" data-pane="content">
	<div class="tbx-toolbar" role="toolbar" aria-label="<?php esc_attr_e( 'Table tools', 'tablex' ); ?>">
		<span class="tbx-group">
			<button type="button" class="button" data-action="undo" title="Ctrl+Z">↶</button>
			<button type="button" class="button" data-action="redo" title="Ctrl+Y">↷</button>
		</span>
		<span class="tbx-group">
			<button type="button" class="button" data-action="row-above"><?php esc_html_e( '+ Row above', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="row-below"><?php esc_html_e( '+ Row below', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="row-delete"><?php esc_html_e( '− Row', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="row-up" title="<?php esc_attr_e( 'Move rows up', 'tablex' ); ?>">↑</button>
			<button type="button" class="button" data-action="row-down" title="<?php esc_attr_e( 'Move rows down', 'tablex' ); ?>">↓</button>
		</span>
		<span class="tbx-group">
			<button type="button" class="button" data-action="col-left"><?php esc_html_e( '+ Col left', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="col-right"><?php esc_html_e( '+ Col right', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="col-delete"><?php esc_html_e( '− Col', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="col-move-left" title="<?php esc_attr_e( 'Move columns left', 'tablex' ); ?>">←</button>
			<button type="button" class="button" data-action="col-move-right" title="<?php esc_attr_e( 'Move columns right', 'tablex' ); ?>">→</button>
		</span>
		<span class="tbx-group">
			<button type="button" class="button" data-action="toggle-row-vis"><?php esc_html_e( 'Hide/show rows', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="toggle-col-vis"><?php esc_html_e( 'Hide/show cols', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="merge"><?php esc_html_e( 'Merge', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="unmerge"><?php esc_html_e( 'Unmerge', 'tablex' ); ?></button>
		</span>
		<span class="tbx-group">
			<button type="button" class="button" data-action="preview"><?php esc_html_e( 'Preview', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="revisions"><?php esc_html_e( 'Revisions', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="export"><?php esc_html_e( 'Export CSV', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="export-html"><?php esc_html_e( 'Export HTML', 'tablex' ); ?></button>
			<button type="button" class="button" data-action="duplicate"><?php esc_html_e( 'Duplicate', 'tablex' ); ?></button>
		</span>
	</div>

	<div class="tbx-layout">
		<div class="tbx-grid-wrap" data-ref="grid-wrap" tabindex="0" aria-label="<?php esc_attr_e( 'Table cells. Arrow keys move, Enter edits, Ctrl+V pastes from spreadsheets.', 'tablex' ); ?>">
			<table class="tbx-grid" data-ref="grid"></table>
			<textarea class="tbx-cell-editor tablex-hidden" data-ref="cell-editor" aria-label="<?php esc_attr_e( 'Cell content', 'tablex' ); ?>"></textarea>
			<textarea class="tbx-kbd" data-ref="kbd" aria-label="<?php esc_attr_e( 'Table cells. Arrow keys move, type to edit, Ctrl+V pastes from spreadsheets.', 'tablex' ); ?>" autocomplete="off" spellcheck="false"></textarea>
		</div>
		<aside class="tbx-side">
			<h2><?php esc_html_e( 'Table', 'tablex' ); ?></h2>
			<label><?php esc_html_e( 'Description', 'tablex' ); ?><textarea data-ref="description" rows="3"></textarea></label>
			<label><?php esc_html_e( 'Caption (accessibility / SEO)', 'tablex' ); ?><input type="text" data-ref="caption"></label>
			<h2><?php esc_html_e( 'Structure', 'tablex' ); ?></h2>
			<label><?php esc_html_e( 'Header rows', 'tablex' ); ?><input type="number" min="0" data-setting="header_rows"></label>
			<label><?php esc_html_e( 'Footer rows', 'tablex' ); ?><input type="number" min="0" data-setting="footer_rows"></label>
			<label class="tbx-check"><input type="checkbox" data-setting="striped_rows"> <?php esc_html_e( 'Striped rows', 'tablex' ); ?></label>
			<label class="tbx-check"><input type="checkbox" data-setting="row_hover"> <?php esc_html_e( 'Row hover', 'tablex' ); ?></label>
			<label class="tbx-check"><input type="checkbox" data-setting="scroll_x"> <?php esc_html_e( 'Horizontal scrolling', 'tablex' ); ?></label>
			<label class="tbx-check"><input type="checkbox" data-setting="show_title"> <?php esc_html_e( 'Show title', 'tablex' ); ?></label>
			<label><?php esc_html_e( 'Title position', 'tablex' ); ?><select data-setting="title_position"><option value="above"><?php esc_html_e( 'Above', 'tablex' ); ?></option><option value="below"><?php esc_html_e( 'Below', 'tablex' ); ?></option></select></label>
			<label class="tbx-check"><input type="checkbox" data-setting="show_description"> <?php esc_html_e( 'Show description', 'tablex' ); ?></label>
			<label><?php esc_html_e( 'Description position', 'tablex' ); ?><select data-setting="description_position"><option value="above"><?php esc_html_e( 'Above', 'tablex' ); ?></option><option value="below"><?php esc_html_e( 'Below', 'tablex' ); ?></option></select></label>
			<label><?php esc_html_e( 'Extra CSS classes', 'tablex' ); ?><input type="text" data-setting="css_classes"></label>
			<h2><?php esc_html_e( 'Interactive features (stored for an upcoming release)', 'tablex' ); ?></h2>
			<label class="tbx-check"><input type="checkbox" data-setting="interactive"> <?php esc_html_e( 'Enable interactive features', 'tablex' ); ?></label>
			<label class="tbx-check"><input type="checkbox" data-setting="sorting"> <?php esc_html_e( 'Sorting', 'tablex' ); ?></label>
			<label class="tbx-check"><input type="checkbox" data-setting="search"> <?php esc_html_e( 'Search', 'tablex' ); ?></label>
			<label class="tbx-check"><input type="checkbox" data-setting="pagination"> <?php esc_html_e( 'Pagination', 'tablex' ); ?></label>
			<label><?php esc_html_e( 'Rows per page', 'tablex' ); ?><input type="number" min="1" max="1000" data-setting="page_length"></label>
			<p class="description"><?php esc_html_e( 'Shortcuts: Enter edit · Shift+Enter new line · Tab next · Del clear · Ctrl+C/V copy/paste (Excel, Sheets) · Ctrl+Z/Y · Ctrl+S save', 'tablex' ); ?></p>
		</aside>
	</div>
	</section>
	<dialog class="tablex-dialog" data-ref="dialog">
		<form method="dialog"><button class="button tablex-dialog-close" aria-label="<?php esc_attr_e( 'Close', 'tablex' ); ?>">×</button></form>
		<div data-ref="dialog-body"></div>
	</dialog>
<?php endif; ?>
</div>
