<?php
/**
 * Design Studio / presets / site defaults / widget-data tests (REST, as the UI uses them).
 */

use Tablix\Integrations\Elementor\WidgetData;
use Tablix\Models\TableSource;
use Tablix\Services\Design\DesignEngine;
use Tablix\Services\Design\DesignSchema;

require __DIR__ . '/lib.php';

wp_set_current_user( 1 );

function tx_rest( string $method, string $path, array $body = array() ) {
	$req = new WP_REST_Request( $method, '/tablix/v1' . $path );
	if ( $body ) {
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( $body ) );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
}

// Schema.
list( $st, $schema ) = tx_rest( 'GET', '/design/schema' );
tx_eq( 200, $st, 'schema: 200' );
tx_ok( isset( $schema['groups']['colors']['tokens']['accent'], $schema['groups']['responsive']['tokens']['mobile_mode'] ), 'schema: groups and tokens present' );
tx_ok( count( $schema['presets'] ) >= 10, 'schema: built-in presets (' . count( $schema['presets'] ) . ')' );
list( $st, $pv ) = tx_rest( 'GET', '/design/preset-previews' );
tx_ok( 200 === $st && false !== strpos( $pv['midnight'], 'tx-preset-midnight' ) && false !== strpos( $pv['midnight'], '--tx-body-bg:#0f172a' ), 'preset previews rendered by shared renderer' );

// Create a table with a preset.
list( $st, $t ) = tx_rest( 'POST', '/tables', array( 'title' => 'Design test', 'preset' => 'ocean', 'data' => array( array( 'Name', 'Price', 'Link' ), array( 'A', '$5', '<a href="https://e.com">go</a>' ), array( 'B', '$9', '' ) ) ) );
$id = (int) $t['id'];
list( $st, $d ) = tx_rest( 'GET', "/tables/{$id}/design" );
tx_eq( 'ocean', $d['style']['preset'], 'create with preset stores style' );
$html = do_shortcode( "[tablix id=\"{$id}\"]" );
tx_ok( false !== strpos( $html, "#tablix-{$id}-wrapper{" ) && false !== strpos( $html, '--tx-accent:#0284c7' ), 'render: scoped CSS variables from preset' );
tx_ok( false !== strpos( $html, 'tx-preset-ocean' ) && false !== strpos( $html, 'tablix-container' ) && false !== strpos( $html, 'tablix-frame' ), 'render: design classes and structure' );

// Update design: tokens sanitized, cache invalidated immediately.
list( $st, $u ) = tx_rest(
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
			'breakpoint'   => 500,
			'sticky_header' => 'yes',
			'custom_css'   => 'selector td{color:#123} </style><script>alert(1)</script> @import url(evil.css);',
		),
	)
);
tx_eq( 200, $st, 'design save: 200' );
tx_eq( '#ff0000', $u['style']['tokens']['accent'], 'design: color normalized' );
tx_ok( ! isset( $u['style']['tokens']['header_text'] ), 'design: invalid color dropped' );
tx_eq( 32, $u['style']['tokens']['radius'], 'design: range clamped' );
tx_ok( ! isset( $u['style']['tokens']['bogus'] ), 'design: unknown token dropped' );
tx_eq( true, $u['style']['tokens']['sticky_header'], 'design: bool sanitized' );
$css = $u['style']['tokens']['custom_css'];
tx_ok( false === strpos( $css, '<' ) && false === stripos( $css, 'script>' ) && false === stripos( $css, '@import' ), 'design: custom CSS stripped of markup/imports' );

$html2 = do_shortcode( "[tablix id=\"{$id}\"]" );
tx_ok( false !== strpos( $html2, '--tx-accent:#ff0000' ) && false !== strpos( $html2, 'tx-head-solid' ) && false !== strpos( $html2, 'tx-sticky' ), 'render reflects design change immediately (cache invalidated)' );
tx_ok( false !== strpos( $html2, "#tablix-{$id}-wrapper td{color:#123}" ), 'custom CSS scoped via "selector"' );
tx_ok( false !== strpos( $html2, '@container tablix (max-width:500px)' ), 'cards mode: container query at breakpoint' );
tx_ok( false !== strpos( $html2, 'data-label="Price"' ), 'cards mode: data-label from header row' );
tx_ok( false === strpos( $html2, '<script' ), 'no script in output' );

// Preview with an unsaved design does not persist.
list( $st, $full ) = tx_rest( 'GET', "/tables/{$id}" );
$full['design']    = array( 'preset' => 'midnight', 'tokens' => array() );
list( $st, $p ) = tx_rest( 'POST', "/tables/{$id}/preview", $full );
tx_ok( false !== strpos( $p['html'], 'tx-preset-midnight' ), 'preview uses unsaved design' );
tx_ok( false === strpos( do_shortcode( "[tablix id=\"{$id}\"]" ), 'tx-preset-midnight' ), 'preview design not persisted' );

// Site defaults apply to tables without their own design.
list( $st, $plain ) = tx_rest( 'POST', '/tables', array( 'title' => 'Plain', 'rows' => 2, 'cols' => 2 ) );
$pid = (int) $plain['id'];
tx_ok( false !== strpos( do_shortcode( "[tablix id=\"{$pid}\"]" ), 'tx-preset-modern' ), 'no design → site default (modern)' );
list( $st, $set ) = tx_rest( 'PUT', '/settings', array( 'design_defaults' => array( 'preset' => 'paper', 'tokens' => array( 'radius' => 3 ) ), 'revisions_keep' => 7 ) );
tx_eq( 'paper', $set['design_defaults']['preset'], 'settings: default preset saved' );
tx_eq( 7, $set['revisions_keep'], 'settings: revisions_keep saved' );
$ph = do_shortcode( "[tablix id=\"{$pid}\"]" );
tx_ok( false !== strpos( $ph, 'tx-preset-paper' ) && false !== strpos( $ph, '--tx-radius:3px' ), 'site default change applies (render cache invalidated)' );
tx_ok( false !== strpos( do_shortcode( "[tablix id=\"{$id}\"]" ), 'tx-preset-ocean' ), 'table with own preset keeps it' );
tx_rest( 'PUT', '/settings', array( 'design_defaults' => array( 'preset' => 'modern' ), 'revisions_keep' => 25 ) );

// Custom presets.
list( $st, $cp ) = tx_rest( 'POST', '/presets', array( 'name' => 'Brand <b>X</b>', 'tokens' => array( 'accent' => '#123456', 'radius' => 4 ) ) );
tx_ok( 200 === $st && 0 === strpos( $cp['slug'], 'custom-' ), 'custom preset created' );
tx_eq( 'Brand X', $cp['label'], 'custom preset name sanitized' );
tx_rest( 'PUT', "/tables/{$pid}/design", array( 'preset' => $cp['slug'], 'tokens' => array() ) );
tx_ok( false !== strpos( do_shortcode( "[tablix id=\"{$pid}\"]" ), '--tx-accent:#123456' ), 'table uses custom preset' );
list( $st ) = tx_rest( 'DELETE', '/presets/' . $cp['id'] );
tx_eq( 200, $st, 'custom preset deleted' );
tx_ok( false !== strpos( do_shortcode( "[tablix id=\"{$pid}\"]" ), 'tx-preset-modern' ), 'deleted preset → table falls back to site default' );

// Duplicate copies the design.
list( $st, $dup ) = tx_rest( 'POST', "/tables/{$id}/duplicate" );
list( $st, $dd ) = tx_rest( 'GET', '/tables/' . $dup['id'] . '/design' );
tx_eq( '#ff0000', $dd['style']['tokens']['accent'] ?? null, 'duplicate keeps design' );

// Elementor widget data mapping (Elementor-independent helpers).
$ov = WidgetData::override_from_settings(
	array(
		'tx_preset'        => 'sunset',
		'tx_accent'        => '#00aa00',
		'tx_header_bg'     => '',
		'tx_radius'        => array( 'unit' => 'px', 'size' => 8 ),
		'tx_cell_py'       => array( 'unit' => 'px', 'size' => '' ),
		'tx_sticky_header' => 'no',
		'tx_highlight_first_col' => 'yes',
		'tx_border_mode'   => '',
	)
);
tx_eq( array( 'preset' => 'sunset', 'tokens' => array( 'accent' => '#00aa00', 'radius' => 8, 'highlight_first_col' => true, 'sticky_header' => false ) ), array( 'preset' => $ov['preset'], 'tokens' => array( 'accent' => $ov['tokens']['accent'], 'radius' => $ov['tokens']['radius'], 'highlight_first_col' => $ov['tokens']['highlight_first_col'], 'sticky_header' => $ov['tokens']['sticky_header'] ) ), 'widget: settings → design override' );
tx_ok( ! isset( $ov['tokens']['header_bg'] ) && ! isset( $ov['tokens']['cell_py'] ) && ! isset( $ov['tokens']['border_mode'] ), 'widget: empty fields inherit' );
tx_eq( array( array( 'a', 'b', 'c' ), array( '1', '2', '' ) ), WidgetData::parse_inline( "a\tb\tc\n1\t2" ), 'widget: TSV paste parsed' );
tx_eq( array( array( 'Feature', 'Basic' ), array( 'Price', '$5' ) ), WidgetData::parse_inline( "Feature | Basic\nPrice | \$5" ), 'widget: pipe rows parsed' );
tx_eq( array( array( 'x,y', 'z' ) ), WidgetData::parse_inline( '"x,y",z' ), 'widget: CSV quoting parsed' );
$r = tx_container()->get( 'renderer' );
$el = $r->render_table( $id, $ov, 'tablix-el-abc123' );
tx_ok( false !== strpos( $el, 'id="tablix-el-abc123-wrapper"' ) && false !== strpos( $el, '--tx-accent:#00aa00' ) && false !== strpos( $el, 'tx-first-col' ), 'widget: render_table applies override with its own scope' );
tx_ok( false !== strpos( $el, '--tx-radius:8px' ), 'widget: widget override wins over table design' );
$inline = $r->render_data( array( 'id' => 0, 'dom_id' => 'tablix-el-x', 'rows' => WidgetData::parse_inline( "H1|H2\nv1|<a href=\"https://e.com\" onclick=\"x()\">l</a>" ), 'settings' => array( 'header_rows' => 1 ), 'design_override' => $ov ) );
tx_ok( false !== strpos( $inline, '<th>H1</th>' ) && false !== strpos( $inline, 'href="https://e.com"' ) && false === strpos( $inline, 'onclick' ), 'widget inline: rendered + sanitized by shared renderer' );
$link = TableSource::first( array( 'source_type' => 'tablepress' ) );
if ( $link ) {
	tx_eq( (int) $link->table_id, WidgetData::tablix_id_for( (string) $link->source_id ), 'TablePress widget compat: TablePress id → Tablix id' );
}
tx_eq( 0, WidgetData::tablix_id_for( '../x' ), 'TablePress widget compat: unknown id → 0' );

// Front-end asset is registered on init (needed for Elementor renders).
tx_ok( wp_style_is( 'tablix', 'registered' ), 'tablix.css registered on init' );

tx_done();
