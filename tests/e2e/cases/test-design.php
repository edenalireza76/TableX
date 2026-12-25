<?php
/**
 * Design Studio / presets / site defaults / widget-data tests (REST, as the UI uses them).
 */

use TableX\Integrations\Elementor\WidgetData;
use TableX\Models\TableSource;
use TableX\Services\Design\DesignEngine;
use TableX\Services\Design\DesignSchema;

require __DIR__ . '/lib.php';

wp_set_current_user( 1 );

function tbx_rest( string $method, string $path, array $body = array() ) {
	$req = new WP_REST_Request( $method, '/tablex/v1' . $path );
	if ( $body ) {
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( $body ) );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
}

// Schema.
list( $st, $schema ) = tbx_rest( 'GET', '/design/schema' );
tbx_eq( 200, $st, 'schema: 200' );
tbx_ok( isset( $schema['groups']['colors']['tokens']['accent'], $schema['groups']['responsive']['tokens']['mobile_mode'] ), 'schema: groups and tokens present' );
tbx_ok( count( $schema['presets'] ) >= 10, 'schema: built-in presets (' . count( $schema['presets'] ) . ')' );
list( $st, $pv ) = tbx_rest( 'GET', '/design/preset-previews' );
tbx_ok( 200 === $st && false !== strpos( $pv['midnight'], 'tbx-preset-midnight' ) && false !== strpos( $pv['midnight'], '--tbx-body-bg:#0f172a' ), 'preset previews rendered by shared renderer' );

// Create a table with a preset.
list( $st, $t ) = tbx_rest( 'POST', '/tables', array( 'title' => 'Design test', 'preset' => 'ocean', 'data' => array( array( 'Name', 'Price', 'Link' ), array( 'A', '$5', '<a href="https://e.com">go</a>' ), array( 'B', '$9', '' ) ) ) );
$id = (int) $t['id'];
list( $st, $d ) = tbx_rest( 'GET', "/tables/{$id}/design" );
tbx_eq( 'ocean', $d['style']['preset'], 'create with preset stores style' );
$html = do_shortcode( "[tablex id=\"{$id}\"]" );
tbx_ok( false !== strpos( $html, 'id="tablex-' . $id . '-wrapper"' ) && 1 === preg_match( '/style="[^"]*--tbx-accent:#0284c7/', $html ), 'render: CSS variables from preset in the wrapper style attribute' );
tbx_ok( false === strpos( $html, '<style' ), 'render: no <style> element printed in the markup' );
tbx_ok( false !== strpos( $html, 'tbx-preset-ocean' ) && false !== strpos( $html, 'tablex-container' ) && false !== strpos( $html, 'tablex-frame' ), 'render: design classes and structure' );

// Update design: tokens sanitized, cache invalidated immediately.
list( $st, $u ) = tbx_rest(
	'PUT',
	"/tables/{$id}/design",
	array(
		'preset' => 'ocean',
		'tokens' => array(
			'accent'       => '#FF0000',
			'header_text'  => 'red; background:url(x)',
			'radius'       => 999,
			'header_style' => 'solid',
			'bogus'        => 'x',
			'mobile_mode'  => 'cards',
			'breakpoint'   => '480',
			'sticky_header' => 'yes',
			'custom_css'   => 'selector td{color:#123} selector > tr{color:red} </style><script>alert(1)</script> @import url(evil.css);',
		),
	)
);
tbx_eq( 200, $st, 'design save: 200' );
tbx_eq( '#ff0000', $u['style']['tokens']['accent'], 'design: color normalized' );
tbx_ok( ! isset( $u['style']['tokens']['header_text'] ), 'design: invalid color dropped' );
tbx_eq( 32, $u['style']['tokens']['radius'], 'design: range clamped' );
tbx_ok( ! isset( $u['style']['tokens']['bogus'] ), 'design: unknown token dropped' );
tbx_eq( true, $u['style']['tokens']['sticky_header'], 'design: bool sanitized' );
$css = $u['style']['tokens']['custom_css'];
tbx_ok( false === strpos( $css, '<' ) && false === stripos( $css, 'script>' ) && false === stripos( $css, '@import' ), 'design: custom CSS stripped of markup/imports' );

$html2 = do_shortcode( "[tablex id=\"{$id}\"]" );
tbx_ok( false !== strpos( $html2, '--tbx-accent:#ff0000' ) && false !== strpos( $html2, 'tbx-head-solid' ) && false !== strpos( $html2, 'tbx-sticky' ), 'render reflects design change immediately (cache invalidated)' );
$queued = implode( '', (array) wp_styles()->get_data( 'tablex-custom', 'after' ) );
tbx_ok( wp_style_is( 'tablex-custom', 'enqueued' ) && false !== strpos( $queued, "#tablex-{$id}-wrapper td{color:#123}" ), 'custom CSS scoped via "selector" and queued with wp_add_inline_style' );
tbx_ok( false === strpos( $queued, '>' ) && false === strpos( $html2, 'color:#123' ), 'custom CSS: no child combinator, not printed inside the markup' );
tbx_ok( false !== strpos( $html2, 'tbx-m-cards' ) && false !== strpos( $html2, 'tbx-bp-480' ), 'cards mode: breakpoint class' );
tbx_ok( false !== strpos( $html2, 'data-label="Price"' ), 'cards mode: data-label from header row' );
tbx_ok( false === strpos( $html2, '<script' ), 'no script in output' );

// Preview with an unsaved design does not persist.
list( $st, $full ) = tbx_rest( 'GET', "/tables/{$id}" );
$full['design']    = array( 'preset' => 'midnight', 'tokens' => array() );
list( $st, $p ) = tbx_rest( 'POST', "/tables/{$id}/preview", $full );
tbx_ok( false !== strpos( $p['html'], 'tbx-preset-midnight' ), 'preview uses unsaved design' );
tbx_ok( false === strpos( do_shortcode( "[tablex id=\"{$id}\"]" ), 'tbx-preset-midnight' ), 'preview design not persisted' );

// Site defaults apply to tables without their own design.
list( $st, $plain ) = tbx_rest( 'POST', '/tables', array( 'title' => 'Plain', 'rows' => 2, 'cols' => 2 ) );
$pid = (int) $plain['id'];
tbx_ok( false !== strpos( do_shortcode( "[tablex id=\"{$pid}\"]" ), 'tbx-preset-brand' ), 'no design → site default (TableX Teal)' );
list( $st, $set ) = tbx_rest( 'PUT', '/settings', array( 'design_defaults' => array( 'preset' => 'paper', 'tokens' => array( 'radius' => 3 ) ), 'revisions_keep' => 7 ) );
tbx_eq( 'paper', $set['design_defaults']['preset'], 'settings: default preset saved' );
tbx_eq( 7, $set['revisions_keep'], 'settings: revisions_keep saved' );
$ph = do_shortcode( "[tablex id=\"{$pid}\"]" );
tbx_ok( false !== strpos( $ph, 'tbx-preset-paper' ) && false !== strpos( $ph, '--tbx-radius:3px' ), 'site default change applies (render cache invalidated)' );
tbx_ok( false !== strpos( do_shortcode( "[tablex id=\"{$id}\"]" ), 'tbx-preset-ocean' ), 'table with own preset keeps it' );
tbx_rest( 'PUT', '/settings', array( 'design_defaults' => array( 'preset' => 'brand' ), 'revisions_keep' => 25 ) );

// Custom presets.
list( $st, $cp ) = tbx_rest( 'POST', '/presets', array( 'name' => 'Brand <b>X</b>', 'tokens' => array( 'accent' => '#123456', 'radius' => 4 ) ) );
tbx_ok( 200 === $st && 0 === strpos( $cp['slug'], 'custom-' ), 'custom preset created' );
tbx_eq( 'Brand X', $cp['label'], 'custom preset name sanitized' );
tbx_rest( 'PUT', "/tables/{$pid}/design", array( 'preset' => $cp['slug'], 'tokens' => array() ) );
tbx_ok( false !== strpos( do_shortcode( "[tablex id=\"{$pid}\"]" ), '--tbx-accent:#123456' ), 'table uses custom preset' );
list( $st ) = tbx_rest( 'DELETE', '/presets/' . $cp['id'] );
tbx_eq( 200, $st, 'custom preset deleted' );
tbx_ok( false !== strpos( do_shortcode( "[tablex id=\"{$pid}\"]" ), 'tbx-preset-brand' ), 'deleted preset → table falls back to site default' );

// Duplicate copies the design.
list( $st, $dup ) = tbx_rest( 'POST', "/tables/{$id}/duplicate" );
list( $st, $dd ) = tbx_rest( 'GET', '/tables/' . $dup['id'] . '/design' );
tbx_eq( '#ff0000', $dd['style']['tokens']['accent'] ?? null, 'duplicate keeps design' );

// Elementor widget data mapping (Elementor-independent helpers).
$ov = WidgetData::override_from_settings(
	array(
		'tbx_preset'        => 'sunset',
		'tbx_accent'        => '#00aa00',
		'tbx_header_bg'     => '',
		'tbx_radius'        => array( 'unit' => 'px', 'size' => 8 ),
		'tbx_cell_py'       => array( 'unit' => 'px', 'size' => '' ),
		'tbx_sticky_header' => 'no',
		'tbx_highlight_first_col' => 'yes',
		'tbx_border_mode'   => '',
	)
);
tbx_eq( array( 'preset' => 'sunset', 'tokens' => array( 'accent' => '#00aa00', 'radius' => 8, 'highlight_first_col' => true, 'sticky_header' => false ) ), array( 'preset' => $ov['preset'], 'tokens' => array( 'accent' => $ov['tokens']['accent'], 'radius' => $ov['tokens']['radius'], 'highlight_first_col' => $ov['tokens']['highlight_first_col'], 'sticky_header' => $ov['tokens']['sticky_header'] ) ), 'widget: settings → design override' );
tbx_ok( ! isset( $ov['tokens']['header_bg'] ) && ! isset( $ov['tokens']['cell_py'] ) && ! isset( $ov['tokens']['border_mode'] ), 'widget: empty fields inherit' );
tbx_eq( array( array( 'a', 'b', 'c' ), array( '1', '2', '' ) ), WidgetData::parse_inline( "a\tb\tc\n1\t2" ), 'widget: TSV paste parsed' );
tbx_eq( array( array( 'Feature', 'Basic' ), array( 'Price', '$5' ) ), WidgetData::parse_inline( "Feature | Basic\nPrice | \$5" ), 'widget: pipe rows parsed' );
tbx_eq( array( array( 'x,y', 'z' ) ), WidgetData::parse_inline( '"x,y",z' ), 'widget: CSV quoting parsed' );
$r = tbx_container()->get( 'renderer' );
$el = $r->render_table( $id, $ov, 'tablex-el-abc123' );
tbx_ok( false !== strpos( $el, 'id="tablex-el-abc123-wrapper"' ) && false !== strpos( $el, '--tbx-accent:#00aa00' ) && false !== strpos( $el, 'tbx-first-col' ), 'widget: render_table applies override with its own scope' );
tbx_ok( false !== strpos( $el, '--tbx-radius:8px' ), 'widget: widget override wins over table design' );
$inline = $r->render_data( array( 'id' => 0, 'dom_id' => 'tablex-el-x', 'rows' => WidgetData::parse_inline( "H1|H2\nv1|<a href=\"https://e.com\" onclick=\"x()\">l</a>" ), 'settings' => array( 'header_rows' => 1 ), 'design_override' => $ov ) );
tbx_ok( false !== strpos( $inline, '<th>H1</th>' ) && false !== strpos( $inline, 'href="https://e.com"' ) && false === strpos( $inline, 'onclick' ), 'widget inline: rendered + sanitized by shared renderer' );
$link = TableSource::first( array( 'source_type' => 'tablepress' ) );
if ( $link ) {
	tbx_eq( (int) $link->table_id, WidgetData::tablex_id_for( (string) $link->source_id ), 'TablePress widget compat: TablePress id → TableX id' );
}
tbx_eq( 0, WidgetData::tablex_id_for( '../x' ), 'TablePress widget compat: unknown id → 0' );

// Front-end asset is registered on init (needed for Elementor renders).
tbx_ok( wp_style_is( 'tablex', 'registered' ), 'tablex.css registered on init' );

tbx_done();
