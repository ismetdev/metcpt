/**
 * MetCPT: modern single tender and career page.
 *
 * Reads each table in the page content, tags its kind for the stylesheet, and
 * copies the column names onto the cells (data-label) so that on a phone, where
 * cells stack, every value shows its column name above it. The content itself is
 * not changed.
 */
( function () {
	'use strict';

	function text( node ) {
		return ( node.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}

	/** True when every cell of a row is a th, or is fully wrapped in strong or b. */
	function looksLikeHeader( row ) {
		var cells = row.cells;
		if ( ! cells.length ) {
			return false;
		}

		var allTh = true;
		var allBold = true;

		Array.prototype.forEach.call( cells, function ( cell ) {
			if ( cell.tagName !== 'TH' ) {
				allTh = false;
			}
			var t = text( cell );
			var bold = Array.prototype.map.call( cell.querySelectorAll( 'strong, b, th' ), text ).join( ' ' ).replace( /\s+/g, ' ' ).trim();
			if ( t === '' || bold !== t ) {
				allBold = false;
			}
		} );

		return allTh || allBold;
	}

	function prepare( table ) {
		var rows = table.rows;
		if ( ! rows.length ) {
			return;
		}

		var headerRow = null;
		if ( table.tHead && table.tHead.rows.length ) {
			headerRow = table.tHead.rows[ 0 ];
		} else if ( rows.length > 1 && looksLikeHeader( rows[ 0 ] ) ) {
			headerRow = rows[ 0 ];
		}

		var cols = 0;
		Array.prototype.forEach.call( rows, function ( row ) {
			cols = Math.max( cols, row.cells.length );
		} );

		if ( headerRow ) {
			table.classList.add( 'mxs-t-head' );
			headerRow.classList.add( 'mxs-hr' );

			var labels = Array.prototype.map.call( headerRow.cells, text );
			Array.prototype.forEach.call( rows, function ( row ) {
				if ( row === headerRow ) {
					return;
				}
				Array.prototype.forEach.call( row.cells, function ( cell, i ) {
					if ( labels[ i ] ) {
						cell.setAttribute( 'data-label', labels[ i ] );
					}
				} );
			} );
		} else if ( cols === 2 ) {
			table.classList.add( 'mxs-t-label' );
		} else {
			table.classList.add( 'mxs-t-grid' );
		}
	}

	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '.mxs-prose table' ), prepare );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
