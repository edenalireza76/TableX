<?php
/**
 * Parses the first <table> in an HTML string into a TableX matrix.
 *
 * - thead / tbody / tfoot order is preserved; header and footer row counts are detected.
 * - colspan / rowspan become TablePress-compatible merge markers
 *   (#colspan#, #rowspan#, #span#), so merged cells survive.
 * - Cell inner HTML (links, images, formatting) is kept; sanitization happens
 *   on save through the normal editor path (KSES for users without unfiltered_html).
 *
 * @package TableX
 */

namespace TableX\Services\Html;

defined( 'ABSPATH' ) || exit;

final class HtmlTableParser {

	private const MAX_SPAN = 100;

	/**
	 * @return array{data: array<int, string[]>, header_rows:int, footer_rows:int, caption:string}|\WP_Error
	 */
	public static function parse( string $html ) {
		$html = trim( $html );
		if ( '' === $html || false === stripos( $html, '<table' ) ) {
			return new \WP_Error( 'tablex_no_table', __( 'No <table> element was found in the HTML.', 'tablex' ), array( 'status' => 400 ) );
		}
		if ( ! class_exists( '\DOMDocument' ) ) {
			return new \WP_Error( 'tablex_no_dom', __( 'The PHP DOM extension is required to import HTML.', 'tablex' ), array( 'status' => 500 ) );
		}

		$doc      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$table = $doc->getElementsByTagName( 'table' )->item( 0 );
		if ( ! $table ) {
			return new \WP_Error( 'tablex_no_table', __( 'No <table> element was found in the HTML.', 'tablex' ), array( 'status' => 400 ) );
		}

		// Collect rows in display order, remembering their section.
		$rows = array();
		foreach ( $table->childNodes as $child ) {
			if ( ! $child instanceof \DOMElement ) {
				continue;
			}
			$tag = strtolower( $child->tagName );
			if ( 'tr' === $tag ) {
				$rows[] = array( 'body', $child );
			} elseif ( in_array( $tag, array( 'thead', 'tbody', 'tfoot' ), true ) ) {
				foreach ( $child->childNodes as $tr ) {
					if ( $tr instanceof \DOMElement && 'tr' === strtolower( $tr->tagName ) ) {
						$rows[] = array( substr( $tag, 1 ), $tr ); // head | body | foot
					}
				}
			}
		}
		// Footers render last, wherever they appear in the source.
		usort(
			$rows,
			static function ( $a, $b ) {
				$order = array( 'head' => 0, 'body' => 1, 'foot' => 2 );
				return $order[ $a[0] ] <=> $order[ $b[0] ];
			}
		);
		if ( ! $rows ) {
			return new \WP_Error( 'tablex_empty_table', __( 'The table has no rows.', 'tablex' ), array( 'status' => 400 ) );
		}

		$grid  = array();
		$width = 0;
		foreach ( $rows as $r => $entry ) {
			$c = 0;
			foreach ( $entry[1]->childNodes as $cell ) {
				if ( ! $cell instanceof \DOMElement || ! in_array( strtolower( $cell->tagName ), array( 'td', 'th' ), true ) ) {
					continue;
				}
				while ( isset( $grid[ $r ][ $c ] ) ) {
					++$c; // Skip slots taken by a rowspan from above.
				}
				$colspan = max( 1, min( self::MAX_SPAN, (int) $cell->getAttribute( 'colspan' ) ) );
				$rowspan = max( 1, min( self::MAX_SPAN, (int) $cell->getAttribute( 'rowspan' ) ) );
				for ( $dr = 0; $dr < $rowspan; $dr++ ) {
					for ( $dc = 0; $dc < $colspan; $dc++ ) {
						if ( 0 === $dr && 0 === $dc ) {
							$grid[ $r ][ $c ] = self::inner_html( $doc, $cell );
						} else {
							$grid[ $r + $dr ][ $c + $dc ] = 0 === $dr ? '#colspan#' : ( 0 === $dc ? '#rowspan#' : '#span#' );
						}
					}
				}
				$c    += $colspan;
				$width = max( $width, $c );
			}
		}

		$data = array();
		for ( $r = 0, $n = max( array_keys( $grid ) ) + 1; $r < $n; $r++ ) {
			$row = array();
			for ( $c = 0; $c < $width; $c++ ) {
				$row[] = isset( $grid[ $r ][ $c ] ) ? (string) $grid[ $r ][ $c ] : '';
			}
			$data[] = $row;
		}

		$head = count( array_filter( $rows, static fn( $e ) => 'head' === $e[0] ) );
		if ( 0 === $head ) {
			// No <thead>: treat a first row made only of <th> as the header.
			$first = $rows[0][1];
			$only  = true;
			$any   = false;
			foreach ( $first->childNodes as $cell ) {
				if ( $cell instanceof \DOMElement ) {
					$any  = true;
					$only = $only && 'th' === strtolower( $cell->tagName );
				}
			}
			$head = $any && $only ? 1 : 0;
		}

		$caption = '';
		foreach ( $table->childNodes as $child ) {
			if ( $child instanceof \DOMElement && 'caption' === strtolower( $child->tagName ) ) {
				$caption = trim( wp_strip_all_tags( self::inner_html( $doc, $child ) ) );
			}
		}

		return array(
			'data'        => $data,
			'header_rows' => $head,
			'footer_rows' => count( array_filter( $rows, static fn( $e ) => 'foot' === $e[0] ) ),
			'caption'     => $caption,
		);
	}

	private static function inner_html( \DOMDocument $doc, \DOMElement $el ): string {
		$html = '';
		foreach ( $el->childNodes as $child ) {
			$html .= $doc->saveHTML( $child );
		}
		return trim( $html );
	}
}
