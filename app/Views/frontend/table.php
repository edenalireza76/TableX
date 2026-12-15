<?php
/**
 * Front-end table template (used by every context: shortcode, editor preview,
 * Elementor). Cell HTML is pre-sanitized by TableRenderer; CSS is built and
 * scoped by DesignEngine.
 *
 * Structure:
 *   .tablix-container (container query root)
 *     .tablix-wrapper#{scope}.tx-*   (design classes + scoped <style>)
 *       title / description
 *       .tablix-frame                (radius, shadow, scroll, max-height)
 *         table.tablix-table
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
				'<%1$s%2$s%3$s%4$s>%5$s</%1$s>',
				tag_escape( $tag ),
				$cell['colspan'] > 1 ? ' colspan="' . (int) $cell['colspan'] . '"' : '',
				$cell['rowspan'] > 1 ? ' rowspan="' . (int) $cell['rowspan'] . '"' : '',
				( 'td' === $tag && '' !== $cell['label'] ) ? ' data-label="' . esc_attr( $cell['label'] ) . '"' : '',
				$cell['html'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized by TableRenderer::cell_html().
			);
		}
		echo '</tr>';
	}
};
$tablix_wrap = array_merge( array( 'tablix-wrapper' ), $view['wrapper_classes'] );
if ( ! empty( $tablix_s['scroll_x'] ) ) {
	$tablix_wrap[] = 'tablix-scroll-x';
}
?>
<div class="tablix-container">
<div class="<?php echo esc_attr( implode( ' ', $tablix_wrap ) ); ?>" id="<?php echo esc_attr( $view['scope'] ); ?>" data-tablix="<?php echo esc_attr( (string) wp_json_encode( $view['features'] ) ); ?>">
	<style><?php echo $view['css']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from sanitized tokens; custom CSS stripped of markup. ?></style>
	<?php if ( $tablix_title && 'above' === $tablix_t_pos ) : ?>
		<h2 class="tablix-title"><?php echo esc_html( $view['title'] ); ?></h2>
	<?php endif; ?>
	<?php if ( $tablix_desc && 'above' === $tablix_d_pos ) : ?>
		<div class="tablix-description"><?php echo wp_kses_post( $view['description'] ); ?></div>
	<?php endif; ?>
	<div class="tablix-frame">
		<table id="<?php echo esc_attr( $view['dom_id'] ); ?>" class="<?php echo esc_attr( implode( ' ', $view['classes'] ) ); ?>">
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
	</div>
	<?php if ( $tablix_title && 'below' === $tablix_t_pos ) : ?>
		<h2 class="tablix-title"><?php echo esc_html( $view['title'] ); ?></h2>
	<?php endif; ?>
	<?php if ( $tablix_desc && 'below' === $tablix_d_pos ) : ?>
		<div class="tablix-description"><?php echo wp_kses_post( $view['description'] ); ?></div>
	<?php endif; ?>
</div>
</div>
