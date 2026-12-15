<?php
/**
 * Tablix settings screen (AJAX, rendered by settings.js).
 *
 * @package Tablix
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap tablix-admin tx-settings-wrap" id="tablix-settings">
	<h1><?php esc_html_e( 'Tablix Settings', 'tablix' ); ?></h1>
	<hr class="wp-header-end">
	<p class="tx-settings-status" data-ref="status" aria-live="polite"></p>

	<div class="tx-settings-grid">
		<section class="tx-card tx-card-wide">
			<header class="tx-card-head">
				<h2><?php esc_html_e( 'Default design', 'tablix' ); ?></h2>
				<p><?php esc_html_e( 'Used by every table that has no design of its own. Changes are saved automatically and apply site-wide.', 'tablix' ); ?></p>
			</header>
			<div class="tx-design-layout">
				<div class="tx-studio-host" data-ref="studio"><span class="spinner is-active"></span></div>
				<div class="tx-preview-pane">
					<div class="tx-preview-bar">
						<span class="tx-devices" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'tablix' ); ?>">
							<button type="button" class="button is-active" data-device="100%"><?php esc_html_e( 'Desktop', 'tablix' ); ?></button>
							<button type="button" class="button" data-device="768px"><?php esc_html_e( 'Tablet', 'tablix' ); ?></button>
							<button type="button" class="button" data-device="390px"><?php esc_html_e( 'Mobile', 'tablix' ); ?></button>
						</span>
					</div>
					<div class="tx-preview-stage"><div class="tx-preview-frame" data-ref="preview"></div></div>
				</div>
			</div>
		</section>

		<section class="tx-card">
			<header class="tx-card-head"><h2><?php esc_html_e( 'General', 'tablix' ); ?></h2></header>
			<label class="tx-toggle-row">
				<input type="checkbox" class="tx-switch" data-opt="tablepress_compat">
				<span><strong><?php esc_html_e( 'TablePress compatibility', 'tablix' ); ?></strong><br><small><?php esc_html_e( 'When TablePress is deactivated, keep [table id=…] shortcodes and TablePress Elementor widgets working with the imported Tablix copies.', 'tablix' ); ?></small></span>
			</label>
			<label class="tx-toggle-row">
				<span><strong><?php esc_html_e( 'Revisions to keep per table', 'tablix' ); ?></strong></span>
				<input type="number" min="1" max="200" class="small-text" data-opt="revisions_keep">
			</label>
			<label class="tx-toggle-row">
				<input type="checkbox" class="tx-switch" data-opt="remove_data_on_uninstall">
				<span><strong><?php esc_html_e( 'Delete all Tablix data when the plugin is deleted', 'tablix' ); ?></strong><br><small><?php esc_html_e( 'Off by default. TablePress data is never touched.', 'tablix' ); ?></small></span>
			</label>
		</section>
	</div>
</div>
