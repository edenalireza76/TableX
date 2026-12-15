<?php
/**
 * TableX settings screen (AJAX, rendered by settings.js).
 *
 * @package TableX
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap tablex-admin tbx-settings-wrap" id="tablex-settings">
	<?php echo \TableX\Core\View::render( 'admin/partials/header', array( 'current' => 'settings' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its output. ?>
	<h1 class="screen-reader-text"><?php esc_html_e( 'Settings', 'tablex' ); ?></h1>
	<hr class="wp-header-end">

	<div class="tbx-settings-top">
		<nav class="tbx-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'tablex' ); ?>">
			<button type="button" role="tab" class="tbx-tab is-active" data-tab="design" aria-selected="true"><?php esc_html_e( 'Default design', 'tablex' ); ?></button>
			<button type="button" role="tab" class="tbx-tab" data-tab="general" aria-selected="false"><?php esc_html_e( 'General', 'tablex' ); ?></button>
			<button type="button" role="tab" class="tbx-tab" data-tab="rendering" aria-selected="false"><?php esc_html_e( 'Rendering & performance', 'tablex' ); ?></button>
			<button type="button" role="tab" class="tbx-tab" data-tab="tools" aria-selected="false"><?php esc_html_e( 'HTML tools', 'tablex' ); ?></button>
			<button type="button" role="tab" class="tbx-tab" data-tab="about" aria-selected="false"><?php esc_html_e( 'About', 'tablex' ); ?></button>
		</nav>
		<p class="tbx-settings-status" data-ref="status" aria-live="polite"></p>
	</div>

	<section class="tbx-pane" data-pane="design">
		<div class="tbx-card">
			<header class="tbx-card-head">
				<h2><?php esc_html_e( 'Default design', 'tablex' ); ?></h2>
				<p><?php esc_html_e( 'Applies to every table that has no design of its own. Changes save automatically.', 'tablex' ); ?></p>
			</header>
			<div class="tbx-design-layout">
				<div class="tbx-studio-host" data-ref="studio"><span class="spinner is-active"></span></div>
				<div class="tbx-preview-pane">
					<div class="tbx-preview-bar">
						<span class="tbx-devices" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'tablex' ); ?>">
							<button type="button" class="button is-active" data-device="100%"><?php esc_html_e( 'Desktop', 'tablex' ); ?></button>
							<button type="button" class="button" data-device="768px"><?php esc_html_e( 'Tablet', 'tablex' ); ?></button>
							<button type="button" class="button" data-device="390px"><?php esc_html_e( 'Mobile', 'tablex' ); ?></button>
						</span>
					</div>
					<div class="tbx-preview-stage"><div class="tbx-preview-frame" data-ref="preview"></div></div>
				</div>
			</div>
		</div>
	</section>

	<section class="tbx-pane" data-pane="general" hidden>
		<div class="tbx-card">
			<header class="tbx-card-head"><h2><?php esc_html_e( 'General', 'tablex' ); ?></h2></header>
			<label class="tbx-row">
				<span class="tbx-row-text"><strong><?php esc_html_e( 'TablePress compatibility', 'tablex' ); ?></strong><small><?php esc_html_e( 'When TablePress is deactivated, keep [table id=…] shortcodes and TablePress Elementor widgets working with the imported copies.', 'tablex' ); ?></small></span>
				<input type="checkbox" class="tbx-switch" data-opt="tablepress_compat">
			</label>
			<label class="tbx-row">
				<span class="tbx-row-text"><strong><?php esc_html_e( 'Revisions kept per table', 'tablex' ); ?></strong><small><?php esc_html_e( 'A revision is stored before every save, sync and restore. Older ones are removed.', 'tablex' ); ?></small></span>
				<input type="number" min="1" max="200" class="small-text" data-opt="revisions_keep">
			</label>
			<label class="tbx-row">
				<span class="tbx-row-text"><strong><?php esc_html_e( 'Delete all TableX data when the plugin is deleted', 'tablex' ); ?></strong><small><?php esc_html_e( 'Off by default. TablePress data is never touched.', 'tablex' ); ?></small></span>
				<input type="checkbox" class="tbx-switch" data-opt="remove_data_on_uninstall">
			</label>
		</div>
	</section>

	<section class="tbx-pane" data-pane="rendering" hidden>
		<div class="tbx-card">
			<header class="tbx-card-head"><h2><?php esc_html_e( 'Rendering & performance', 'tablex' ); ?></h2></header>
			<label class="tbx-row">
				<span class="tbx-row-text"><strong><?php esc_html_e( 'Convert line breaks in cells', 'tablex' ); ?></strong><small><?php esc_html_e( 'Line breaks typed in a cell are shown as new lines (same as TablePress).', 'tablex' ); ?></small></span>
				<input type="checkbox" class="tbx-switch" data-opt="convert_line_breaks">
			</label>
			<label class="tbx-row">
				<span class="tbx-row-text"><strong><?php esc_html_e( 'Run shortcodes inside cells', 'tablex' ); ?></strong><small><?php esc_html_e( 'Tables with shortcodes are never cached, so their output stays current.', 'tablex' ); ?></small></span>
				<input type="checkbox" class="tbx-switch" data-opt="cell_shortcodes">
			</label>
			<label class="tbx-row">
				<span class="tbx-row-text"><strong><?php esc_html_e( 'Cache rendered tables', 'tablex' ); ?></strong><small><?php esc_html_e( 'Stores the finished HTML of each table. The cache refreshes itself whenever a table or a design changes.', 'tablex' ); ?></small></span>
				<input type="checkbox" class="tbx-switch" data-opt="render_cache">
			</label>
			<div class="tbx-row">
				<span class="tbx-row-text"><strong><?php esc_html_e( 'Clear table cache', 'tablex' ); ?></strong><small><?php esc_html_e( 'Rarely needed. Use it after changing theme CSS that affects tables.', 'tablex' ); ?></small></span>
				<button type="button" class="button" data-action="clear-cache"><?php esc_html_e( 'Clear cache', 'tablex' ); ?></button>
			</div>
			<p class="tbx-note"><?php esc_html_e( 'Front-end CSS loads only on pages that contain a table. No JavaScript is added to your site.', 'tablex' ); ?></p>
		</div>
	</section>

	<section class="tbx-pane" data-pane="tools" hidden>
		<div class="tbx-card">
			<header class="tbx-card-head">
				<h2><?php esc_html_e( 'Create a table from HTML', 'tablex' ); ?></h2>
				<p><?php esc_html_e( 'Paste the HTML of a <table> (from a website, Word, or an old post). Header, footer, merged cells, links and images are kept.', 'tablex' ); ?></p>
			</header>
			<label for="tbx-html-title" class="tbx-field-label"><?php esc_html_e( 'Title', 'tablex' ); ?></label>
			<input type="text" id="tbx-html-title" class="regular-text" data-ref="html-title">
			<label for="tbx-html-code" class="tbx-field-label"><?php esc_html_e( 'HTML code', 'tablex' ); ?></label>
			<textarea id="tbx-html-code" class="large-text code" rows="10" data-ref="html-code" dir="ltr" placeholder="&lt;table&gt;&lt;tr&gt;&lt;th&gt;…&lt;/th&gt;&lt;/tr&gt;&lt;/table&gt;"></textarea>
			<p><button type="button" class="button button-primary" data-action="import-html"><?php esc_html_e( 'Create table', 'tablex' ); ?></button></p>
			<p class="tbx-note"><?php esc_html_e( 'To get the HTML of an existing table, open it and use "Export HTML" in the editor.', 'tablex' ); ?></p>
		</div>
	</section>

	<section class="tbx-pane" data-pane="about" hidden>
		<div class="tbx-card tbx-about">
			<header class="tbx-card-head"><h2><?php esc_html_e( 'About TableX', 'tablex' ); ?></h2></header>
			<dl class="tbx-facts" data-ref="system"></dl>
			<p class="tbx-note">
				<?php
				printf(
					/* translators: %s: author name */
					esc_html__( 'Made by %s.', 'tablex' ),
					'<a href="https://alirezamoghimian.ir" target="_blank" rel="noopener">alirezamoghimian</a>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
				);
				?>
			</p>
		</div>
	</section>
</div>
