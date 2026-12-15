<?php
/**
 * Front-end table template. Cell HTML is pre-sanitized by TableRenderer.
 *
 * @package Tablix
 * @var array<string, mixed> $view
 */

defined( 'ABSPATH' ) || exit;

$tablix_s      = $view['settings'];
$tablix_title  = ! empty( $tablix_s['show_title'] ) && '' !== $view['title'];
$tablix_desc   = ! empty( $tablix_s['show_description'] ) && '' !== $view['description'];
$tablix_t_pos  = $tablix_s['title_position'] ?? 'above';
$tablix_d_pos  = $tablix_s['description_position'] ?? 'below';
$tablix_render = static function ( array $rows, string $tag ) {
	foreach ( $rows as $row ) {
		echo '<tr>';
		foreach ( $row as $cell ) {
			printf(
				'<%1$s%2$s%3$s>%4$s</%1$s>',
				tag_escape( $tag ),
				$cell['colspan'] > 1 ? ' colspan="' . (int) $cell['colspan'] . '"' : '',
				$cell['rowspan'] > 1 ? ' rowspan="' . (int) $cell['rowspan'] . '"' : '',
				$cell['html'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized by TableRenderer::cell_html().
			);
		}
		echo '</tr>';
	}
};
?>
<div class="tablix-wrapper<?php echo ! empty( $tablix_s['scroll_x'] ) ? ' tablix-scroll-x' : ''; ?>" id="tablix-<?php echo (int) $view['id']; ?>-wrapper" data-tablix="<?php echo esc_attr( (string) wp_json_encode( $view['features'] ) ); ?>">
	<?php if ( $tablix_title && 'above' === $tablix_t_pos ) : ?>
		<h2 class="tablix-title"><?php echo esc_html( $view['title'] ); ?></h2>
	<?php endif; ?>
	<?php if ( $tablix_desc && 'above' === $tablix_d_pos ) : ?>
		<div class="tablix-description"><?php echo wp_kses_post( $view['description'] ); ?></div>
	<?php endif; ?>
	<table id="tablix-<?php echo (int) $view['id']; ?>" class="<?php echo esc_attr( implode( ' ', $view['classes'] ) ); ?>">
		<?php if ( '' !== $view['caption'] ) : ?>
			<caption><?php echo wp_kses_post( $view['caption'] ); ?></caption>
		<?php endif; ?>
		<?php if ( $view['head'] ) : ?>
			<thead><?php $tablix_render( $view['head'], 'th' ); ?></thead>
		<?php endif; ?>
		<tbody><?php $tablix_render( $view['body'], 'td' ); ?></tbody>
		<?php if ( $view['foot'] ) : ?>
			<tfoot><?php $tablix_render( $view['foot'], 'th' ); ?></tfoot>
		<?php endif; ?>
	</table>
	<?php if ( $tablix_title && 'below' === $tablix_t_pos ) : ?>
		<h2 class="tablix-title"><?php echo esc_html( $view['title'] ); ?></h2>
	<?php endif; ?>
	<?php if ( $tablix_desc && 'below' === $tablix_d_pos ) : ?>
		<div class="tablix-description"><?php echo wp_kses_post( $view['description'] ); ?></div>
	<?php endif; ?>
</div>
