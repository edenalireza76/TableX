<?php
/**
 * Tablix tables list (rendered by admin.js via REST).
 *
 * @package Tablix
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap tablix-admin" id="tablix-tables">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Tablix Tables', 'tablix' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=tablix-edit' ) ); ?>"><?php esc_html_e( 'Add New', 'tablix' ); ?></a>
	<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=tablix-import' ) ); ?>"><?php esc_html_e( 'Import from TablePress', 'tablix' ); ?></a>
	<hr class="wp-header-end">

	<table class="widefat striped tablix-list">
		<thead>
			<tr>
				<th><?php esc_html_e( 'ID', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Title', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Size', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Shortcode', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Source / Sync', 'tablix' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'tablix' ); ?></th>
			</tr>
		</thead>
		<tbody data-ref="rows">
			<tr><td colspan="6"><span class="spinner is-active"></span></td></tr>
		</tbody>
	</table>
</div>
