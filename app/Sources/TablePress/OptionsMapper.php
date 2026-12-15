<?php
/**
 * Maps TablePress table options (3.x keys, with 1.x/2.x boolean head/foot
 * compatibility) to Tablix content settings.
 *
 * Unknown keys (e.g. from TablePress premium modules or other extensions) are
 * not dropped: the full raw options are stored in the `source` scope and the
 * unmapped keys are reported to the user.
 *
 * @package Tablix
 */

namespace Tablix\Sources\TablePress;

defined( 'ABSPATH' ) || exit;

final class OptionsMapper {

	/** TablePress key => Tablix content setting key. */
	private const MAP = array(
		'table_head'                  => 'header_rows',
		'table_foot'                  => 'footer_rows',
		'alternating_row_colors'      => 'striped_rows',
		'row_hover'                   => 'row_hover',
		'print_name'                  => 'show_title',
		'print_name_position'         => 'title_position',
		'print_description'           => 'show_description',
		'print_description_position'  => 'description_position',
		'extra_css_classes'           => 'css_classes',
		'use_datatables'              => 'interactive',
		'datatables_sort'             => 'sorting',
		'datatables_filter'           => 'search',
		'datatables_paginate'         => 'pagination',
		'datatables_lengthchange'     => 'page_length_change',
		'datatables_paginate_entries' => 'page_length',
		'datatables_info'             => 'info',
		'datatables_scrollx'          => 'scroll_x',
		'datatables_custom_commands'  => 'custom_js_commands',
		'last_editor'                 => 'source_last_editor',
	);

	/**
	 * @param array<string, mixed> $options
	 * @param array<string, mixed> $visibility
	 * @return array{settings: array<string, mixed>, unmapped: string[]}
	 */
	public static function map( array $options, array $visibility ): array {
		$settings = array();
		$unmapped = array();

		foreach ( $options as $key => $value ) {
			if ( ! isset( self::MAP[ $key ] ) ) {
				$unmapped[] = (string) $key;
				continue;
			}
			$settings[ self::MAP[ $key ] ] = self::convert( (string) $key, $value );
		}

		$settings['visibility'] = array(
			'rows'    => array_map( 'intval', array_values( (array) ( $visibility['rows'] ?? array() ) ) ),
			'columns' => array_map( 'intval', array_values( (array) ( $visibility['columns'] ?? array() ) ) ),
		);

		return array(
			'settings' => $settings,
			'unmapped' => $unmapped,
		);
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private static function convert( string $key, $value ) {
		switch ( $key ) {
			case 'table_head':
			case 'table_foot':
				// 1.x/2.x stored booleans, 3.x stores the number of rows.
				return is_bool( $value ) ? (int) $value : absint( $value );
			case 'datatables_paginate_entries':
			case 'last_editor':
				return absint( $value );
			case 'print_name_position':
			case 'print_description_position':
				return 'above' === $value ? 'above' : 'below';
			case 'extra_css_classes':
			case 'datatables_custom_commands':
				return (string) $value;
			default:
				return (bool) $value;
		}
	}
}
