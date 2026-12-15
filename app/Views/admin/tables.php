<?php
/**
 * TableX tables list (rendered by admin.js via REST).
 *
 * @package TableX
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap tablex-admin" id="tablex-tables">
	<?php echo \TableX\Core\View::render( 'admin/partials/header', array( 'current' => 'tables' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- partial escapes its output. ?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'All Tables', 'tablex' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=tablex-edit' ) ); ?>"><?php esc_html_e( 'Add New', 'tablex' ); ?></a>
	<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=tablex-import' ) ); ?>"><?php esc_html_e( 'Import from TablePress', 'tablex' ); ?></a>
	<hr class="wp-header-end">

	<table class="widefat striped tablex-list">
		<thead>
			<tr>
				<th><?php esc_html_e( 'ID', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Title', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Size', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Shortcode', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Source / Sync', 'tablex' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'tablex' ); ?></th>
			</tr>
		</thead>
		<tbody data-ref="rows">
			<tr><td colspan="6"><span class="spinner is-active"></span></td></tr>
		</tbody>
	</table>
</div>
