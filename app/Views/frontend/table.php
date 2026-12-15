<?php
/**
 * Front-end table template (used by every context: shortcode, editor preview,
 * Elementor). Cell HTML is pre-sanitized by TableRenderer; CSS is built and
 * scoped by DesignEngine.
 *
 * Structure:
 *   .tablex-container (container query root)
 *     .tablex-wrapper#{scope}.tbx-*   (design classes + scoped <style>)
 *       title / description
 *       .tablex-frame                (radius, shadow, scroll, max-height)
 *         table.tablex-table
 *
 * @package TableX
 * @var array<string, mixed> $view
 */

defined( 'ABSPATH' ) || exit;

$tablex_s      = $view['settings'];
$tablex_title  = ! empty( $tablex_s['show_title'] ) && '' !== $view['title'];
$tablex_desc   = ! empty( $tablex_s['show_description'] ) && '' !== $view['description'];
$tablex_t_pos  = $tablex_s['title_position'] ?? 'above';
$tablex_d_pos  = $tablex_s['description_position'] ?? 'below';
$tablex_render = static function ( array $rows, string $tag ) {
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
$tablex_wrap = array_merge( array( 'tablex-wrapper' ), $view['wrapper_classes'] );
if ( ! empty( $tablex_s['scroll_x'] ) ) {
	$tablex_wrap[] = 'tablex-scroll-x';
}
?>
<div class="tablex-container">
<div class="<?php echo esc_attr( implode( ' ', $tablex_wrap ) ); ?>" id="<?php echo esc_attr( $view['scope'] ); ?>" data-tablex="<?php echo esc_attr( (string) wp_json_encode( $view['features'] ) ); ?>">
	<style><?php echo $view['css']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from sanitized tokens; custom CSS stripped of markup. ?></style>
	<?php if ( $tablex_title && 'above' === $tablex_t_pos ) : ?>
		<h2 class="tablex-title"><?php echo esc_html( $view['title'] ); ?></h2>
	<?php endif; ?>
	<?php if ( $tablex_desc && 'above' === $tablex_d_pos ) : ?>
		<div class="tablex-description"><?php echo wp_kses_post( $view['description'] ); ?></div>
	<?php endif; ?>
	<div class="tablex-frame">
		<table id="<?php echo esc_attr( $view['dom_id'] ); ?>" class="<?php echo esc_attr( implode( ' ', $view['classes'] ) ); ?>">
			<?php if ( '' !== $view['caption'] ) : ?>
				<caption><?php echo wp_kses_post( $view['caption'] ); ?></caption>
			<?php endif; ?>
			<?php if ( $view['head'] ) : ?>
				<thead><?php $tablex_render( $view['head'], 'th' ); ?></thead>
			<?php endif; ?>
			<tbody><?php $tablex_render( $view['body'], 'td' ); ?></tbody>
			<?php if ( $view['foot'] ) : ?>
				<tfoot><?php $tablex_render( $view['foot'], 'th' ); ?></tfoot>
			<?php endif; ?>
		</table>
	</div>
	<?php if ( $tablex_title && 'below' === $tablex_t_pos ) : ?>
		<h2 class="tablex-title"><?php echo esc_html( $view['title'] ); ?></h2>
	<?php endif; ?>
	<?php if ( $tablex_desc && 'below' === $tablex_d_pos ) : ?>
		<div class="tablex-description"><?php echo wp_kses_post( $view['description'] ); ?></div>
	<?php endif; ?>
</div>
</div>
