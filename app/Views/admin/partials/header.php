<?php
/**
 * Shared admin header: product name, version badge and section navigation.
 *
 * @package TableX
 * @var array<string, mixed> $view  current => tables|edit|import|settings
 */

defined( 'ABSPATH' ) || exit;

$tablex_current = (string) ( $view['current'] ?? '' );
$tablex_nav     = array(
	'tables'   => array( 'tablex', __( 'All Tables', 'tablex' ) ),
	'edit'     => array( 'tablex-edit', __( 'Add New', 'tablex' ) ),
	'import'   => array( 'tablex-import', __( 'Import', 'tablex' ) ),
	'settings' => array( 'tablex-settings', __( 'Settings', 'tablex' ) ),
);
?>
<header class="tbx-appbar">
	<div class="tbx-brand">
		<span class="tbx-logo" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
		<span class="tbx-brand-name"><?php echo esc_html_x( 'TableX', 'plugin name', 'tablex' ); ?></span>
		<span class="tbx-version" title="<?php esc_attr_e( 'Installed version', 'tablex' ); ?>">
			<?php
			/* translators: %s: plugin version number */
			echo esc_html( sprintf( __( 'v%s', 'tablex' ), TABLEX_VERSION ) );
			?>
		</span>
	</div>
	<nav class="tbx-appnav" aria-label="<?php esc_attr_e( 'TableX sections', 'tablex' ); ?>">
		<?php foreach ( $tablex_nav as $tablex_key => $tablex_item ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $tablex_item[0] ) ); ?>" class="<?php echo $tablex_key === $tablex_current ? 'is-current' : ''; ?>" <?php echo $tablex_key === $tablex_current ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $tablex_item[1] ); ?></a>
		<?php endforeach; ?>
	</nav>
</header>
