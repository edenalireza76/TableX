<?php
/**
 * Seeds TablePress tables through TablePress' own model API (works on 1.x–3.x).
 * Run: wp eval-file /tests/seed.php --user=admin
 */

require __DIR__ . '/lib.php';

$model   = tbx_tp_model();
$version = defined( 'TablePress::version' ) ? TablePress::version : '0';
$is_v3   = version_compare( $version, '3.0', '>=' );
echo "TablePress {$version}\n";

function tbx_seed_table( $model, string $name, string $desc, array $data, array $options = array(), array $visibility = array() ) {
	$t                = $model->get_table_template();
	$t['name']        = $name;
	$t['description'] = $desc;
	$t['data']        = $data;
	$rows             = count( $data );
	$cols             = count( $data[0] );
	$t['number']      = array( 'rows' => $rows, 'columns' => $cols );
	$t['visibility']  = array(
		'rows'    => $visibility['rows'] ?? array_fill( 0, $rows, 1 ),
		'columns' => $visibility['columns'] ?? array_fill( 0, $cols, 1 ),
	);
	$t['options']     = array_merge( $t['options'], $options );
	$id               = $model->add( $t );
	if ( is_wp_error( $id ) ) {
		echo 'SEED ERROR ' . $name . ': ' . $id->get_error_message() . "\n";
		exit( 1 );
	}
	echo "seeded {$name} => {$id}\n";
	return $id;
}

// A: hard content.
tbx_seed_table(
	$model,
	'Unicode & HTML',
	'توضیح جدول با ایموجی 😀 و <strong>HTML</strong>',
	array(
		array( 'نام', 'Link', 'Image', 'Note' ),
		array( 'سلام دنیا 🇮🇷👨‍👩‍👧', '<a href="https://example.com/?a=1&amp;b=2" target="_blank" rel="noopener">لینک فارسی</a>', '<img src="https://example.com/i.jpg" alt="تصویر" width="10">', "line1\nline2\r\nline3" ),
		array( '', '#colspan#', '=1+2', "  spaces  " ),
		array( 'quotes " \' \\ / {"a":1}', '[caption]x[/caption]', '‏RTL‎ mark ZWJ‍x', '<em>مورب</em> &nbsp; &lt;tag&gt;' ),
		array( '#rowspan#', 'end', '', '0' ),
	),
	array( 'extra_css_classes' => 'my-class other', 'print_name' => true )
);

// B: large table for batching.
$big = array( array( 'ID', 'Col B', 'Col C', 'Col D', 'Col E', 'Col F', 'Col G', 'Col H' ) );
for ( $r = 1; $r <= 1500; $r++ ) {
	$big[] = array( (string) $r, "ردیف {$r}", 'b' . $r, '<a href="/p/' . $r . '">p' . $r . '</a>', str_repeat( 'x', $r % 50 ), '', '۱۲۳', 'z' );
}
tbx_seed_table( $model, 'Big table', '', $big );

// C: options + visibility.
tbx_seed_table(
	$model,
	'Options table',
	'desc',
	array(
		array( 'H1a', 'H1b', 'H1c' ),
		array( 'H2a', 'H2b', 'H2c' ),
		array( 'b1', 'hidden-col', 'b3' ),
		array( 'hidden-row', 'x', 'y' ),
		array( 'F1', 'F2', 'F3' ),
	),
	array(
		'table_head'                  => $is_v3 ? 2 : true,
		'table_foot'                  => $is_v3 ? 1 : true,
		'use_datatables'              => false,
		'datatables_paginate_entries' => 25,
		'alternating_row_colors'      => false,
		'print_description'           => true,
		'print_description_position'  => 'above',
	),
	array(
		'rows'    => array( 1, 1, 1, 0, 1 ),
		'columns' => array( 1, 0, 1 ),
	)
);

// D: minimal.
tbx_seed_table( $model, 'Empty 1x1', '', array( array( '' ) ) );

echo "SEED_OK\n";
