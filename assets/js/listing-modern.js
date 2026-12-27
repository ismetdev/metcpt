/**
 * MetCPT: modern tender and career lists.
 *
 * Works out status, days left, tab counts and order from the visitor's clock,
 * so a page served from a cache is still correct. Then filters by tab and
 * search. Needs no library.
 */
( function () {
	'use strict';

	var DAY = 86400000;

	/**
	 * Today's calendar date in the site time zone, as a UTC midnight timestamp.
	 */
	function todayInSiteZone( now, tz, offsetSeconds ) {
		var year;
		var month;
		var day;

		if ( tz && window.Intl && Intl.DateTimeFormat ) {
			try {
				var parts = new Intl.DateTimeFormat( 'en-CA', {
					timeZone: tz,
					year: 'numeric',
					month: '2-digit',
					day: '2-digit'
				} ).formatToParts( new Date( now ) );
				var map = {};
				parts.forEach( function ( p ) {
					map[ p.type ] = p.value;
				} );
				year = parseInt( map.year, 10 );
				month = parseInt( map.month, 10 );
				day = parseInt( map.day, 10 );
				return Date.UTC( year, month - 1, day );
			} catch ( e ) {
				// Fall through to the fixed offset.
			}
		}

		var shifted = new Date( now + offsetSeconds * 1000 );
		return Date.UTC( shifted.getUTCFullYear(), shifted.getUTCMonth(), shifted.getUTCDate() );
	}

	function dateToUtc( ymd ) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec( ymd || '' );
		return m ? Date.UTC( parseInt( m[ 1 ], 10 ), parseInt( m[ 2 ], 10 ) - 1, parseInt( m[ 3 ], 10 ) ) : null;
	}

	function init( wrap ) {
		var tabs      = Array.prototype.slice.call( wrap.querySelectorAll( '.mxl-tab' ) );
		var search    = wrap.querySelector( '.mxl-search' );
		var body      = wrap.querySelector( '.mxl-body' );
		var rows      = Array.prototype.slice.call( wrap.querySelectorAll( '.mxl-item' ) );
		var live      = wrap.querySelector( '.mxl-sr' );
		var empty     = wrap.querySelector( '.mxl-empty' );
		var noResult  = wrap.querySelector( '.mxl-noresult' );
		var soonDays  = parseInt( wrap.getAttribute( 'data-soon' ), 10 ) || 7;
		var tz        = wrap.getAttribute( 'data-tz' ) || '';
		var offset    = parseInt( wrap.getAttribute( 'data-offset' ), 10 ) || 0;
		var noun      = wrap.getAttribute( 'data-type' ) === 'careers' ? 'positions' : 'tenders';

		var state = { tab: 'open', q: '' };

		/** Recalculate status for every row from the current time. */
		function recalc() {
			var now   = Date.now();
			var today = todayInSiteZone( now, tz, offset );
			var counts = { open: 0, closed: 0 };

			rows.forEach( function ( row ) {
				var ts      = row.getAttribute( 'data-close-ts' );
				var dateUtc = dateToUtc( row.getAttribute( 'data-close-date' ) );
				var status  = 'open';
				var days    = null;

				if ( ts !== '' && ts !== null ) {
					if ( now > parseInt( ts, 10 ) * 1000 ) {
						status = 'closed';
					} else if ( dateUtc !== null ) {
						days = Math.round( ( dateUtc - today ) / DAY );
						if ( days <= soonDays ) {
							status = 'soon';
						}
					}
				}

				row.setAttribute( 'data-status', status );
				row.setAttribute( 'data-state', status === 'closed' ? 'closed' : 'open' );
				counts[ status === 'closed' ? 'closed' : 'open' ]++;

				var cell = row.querySelector( '.mxl-c-close' );
				var pill = row.querySelector( '.mxl-pill' );
				var label = '';
				if ( status === 'soon' && days !== null ) {
					label = days <= 0 ? 'Closes today' : ( days === 1 ? '1 day left' : days + ' days left' );
				}
				if ( label ) {
					if ( ! pill && cell ) {
						pill = document.createElement( 'span' );
						pill.className = 'mxl-pill';
						cell.appendChild( pill );
					}
					if ( pill ) {
						pill.textContent = label;
					}
				} else if ( pill && pill.parentNode ) {
					pill.parentNode.removeChild( pill );
				}
			} );

			// Order: open by nearest closing time, then closed by latest first.
			var order = rows.slice().sort( function ( a, b ) {
				var sa = a.getAttribute( 'data-state' ) === 'closed' ? 1 : 0;
				var sb = b.getAttribute( 'data-state' ) === 'closed' ? 1 : 0;
				if ( sa !== sb ) {
					return sa - sb;
				}
				var ta = a.getAttribute( 'data-close-ts' );
				var tb = b.getAttribute( 'data-close-ts' );
				var na = ta === '' ? null : parseInt( ta, 10 );
				var nb = tb === '' ? null : parseInt( tb, 10 );
				if ( sa === 0 ) {
					return ( na === null ? Infinity : na ) - ( nb === null ? Infinity : nb ) || 0;
				}
				return ( nb === null ? 0 : nb ) - ( na === null ? 0 : na );
			} );
			if ( body ) {
				order.forEach( function ( row ) {
					body.appendChild( row );
				} );
			}

			tabs.forEach( function ( tab ) {
				var key = tab.getAttribute( 'data-tab' );
				tab.textContent = tab.getAttribute( 'data-label' ) + ' (' + counts[ key ] + ')';
			} );

			return counts;
		}

		function apply( announce ) {
			var counts = recalc();
			var visible = 0;
			var first = null;

			rows.forEach( function ( row ) {
				row.classList.remove( 'mxl-first' );
				var show = row.getAttribute( 'data-state' ) === state.tab &&
					( state.q === '' || ( row.getAttribute( 'data-search' ) || '' ).indexOf( state.q ) > -1 );
				row.hidden = ! show;
				if ( show ) {
					visible++;
					if ( ! first ) {
						first = row;
					}
				}
			} );

			if ( first ) {
				first.classList.add( 'mxl-first' );
			}

			var tabTotal = counts[ state.tab ];
			var none = visible === 0;

			if ( empty ) {
				empty.hidden = ! ( none && tabTotal === 0 );
				empty.textContent = state.tab === 'closed'
					? wrap.getAttribute( 'data-empty-closed' )
					: wrap.getAttribute( 'data-empty-open' );
			}
			if ( noResult ) {
				noResult.hidden = ! ( none && tabTotal > 0 );
			}

			wrap.classList.toggle( 'is-none', none );
			wrap.classList.remove( 'is-empty' );

			tabs.forEach( function ( tab ) {
				tab.setAttribute( 'aria-pressed', tab.getAttribute( 'data-tab' ) === state.tab ? 'true' : 'false' );
				tab.classList.toggle( 'is-active', tab.getAttribute( 'data-tab' ) === state.tab );
			} );

			if ( live && announce ) {
				live.textContent = visible === 0
					? 'No results'
					: visible + ( visible === 1 ? ' result' : ' results' ) + ' in ' + noun;
			}
		}

		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				state.tab = tab.getAttribute( 'data-tab' );
				apply( true );
			} );
		} );

		if ( search ) {
			search.addEventListener( 'input', function () {
				state.q = search.value.toLowerCase().trim();
				apply( true );
			} );
		}

		apply( false );

		// Keep a tab that stays open for a long time correct.
		window.setInterval( function () {
			apply( false );
		}, 60000 );
	}

	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '.mxl-wrap[data-mxl]' ), init );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
