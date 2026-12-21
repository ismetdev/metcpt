/**
 * MetCPT: modern events list, client-side filtering.
 *
 * Works on every .mev-wrap[data-mev] block. Items are filtered by tab (upcoming,
 * past, all), search text and year. No page reload.
 */
( function () {
	'use strict';

	function init( wrap ) {
		var tabs      = Array.prototype.slice.call( wrap.querySelectorAll( '.mev-tab' ) );
		var search    = wrap.querySelector( '.mev-search' );
		var year      = wrap.querySelector( '.mev-year' );
		var count     = wrap.querySelector( '.mev-count' );
		var panel     = wrap.querySelector( '.mev-panel' );
		var items     = Array.prototype.slice.call( wrap.querySelectorAll( '.mev-item' ) );
		var groups    = Array.prototype.slice.call( wrap.querySelectorAll( '.mev-group' ) );
		var months    = Array.prototype.slice.call( wrap.querySelectorAll( '.mev-month' ) );
		var emptyUp   = wrap.querySelector( '.mev-empty-upcoming' );
		var noResults = wrap.querySelector( '.mev-noresults' );

		var state = {
			tab: wrap.getAttribute( 'data-tab' ) || 'all',
			q: '',
			year: ''
		};

		function apply() {
			var visible = 0;

			items.forEach( function ( item ) {
				var status = item.getAttribute( 'data-status' );
				var show   = ( state.tab === 'all' || state.tab === status ) &&
					( state.year === '' || item.getAttribute( 'data-year' ) === state.year ) &&
					( state.q === '' || ( item.getAttribute( 'data-search' ) || '' ).indexOf( state.q ) > -1 );

				item.hidden = ! show;
				if ( show ) {
					visible++;
				}
			} );

			// A month divider goes away when none of its rows are shown.
			months.forEach( function ( month ) {
				month.hidden = ! month.querySelector( '.mev-item:not([hidden])' );
			} );

			groups.forEach( function ( group ) {
				var name = group.getAttribute( 'data-group' );
				group.hidden = ! ( state.tab === 'all' || state.tab === name ) ||
					! group.querySelector( '.mev-item:not([hidden])' );
			} );

			var showEmptyUp = !! emptyUp && state.tab === 'upcoming';
			if ( emptyUp ) {
				emptyUp.hidden = ! showEmptyUp;
			}
			if ( noResults ) {
				noResults.hidden = ! ( visible === 0 && ! showEmptyUp );
			}

			wrap.setAttribute( 'data-tab', state.tab );
			if ( count ) {
				count.textContent = 'Showing ' + ( visible === 1 ? '1 event' : visible + ' events' );
			}
		}

		function setTab( name, focus ) {
			state.tab = name;
			tabs.forEach( function ( tab ) {
				var on = tab.getAttribute( 'data-tab' ) === name;
				tab.classList.toggle( 'is-active', on );
				tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				if ( on ) {
					if ( panel ) {
						panel.setAttribute( 'aria-labelledby', tab.id );
					}
					if ( focus ) {
						tab.focus();
					}
				}
			} );
			closeMenus();
			apply();
		}

		tabs.forEach( function ( tab, index ) {
			tab.addEventListener( 'click', function () {
				setTab( tab.getAttribute( 'data-tab' ), false );
			} );

			// Arrow keys move between tabs, as in the ARIA tabs pattern.
			tab.addEventListener( 'keydown', function ( event ) {
				var target = null;
				if ( event.key === 'ArrowRight' ) {
					target = tabs[ ( index + 1 ) % tabs.length ];
				} else if ( event.key === 'ArrowLeft' ) {
					target = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
				} else if ( event.key === 'Home' ) {
					target = tabs[ 0 ];
				} else if ( event.key === 'End' ) {
					target = tabs[ tabs.length - 1 ];
				}
				if ( target ) {
					event.preventDefault();
					setTab( target.getAttribute( 'data-tab' ), true );
				}
			} );
		} );

		if ( search ) {
			search.addEventListener( 'input', function () {
				state.q = search.value.toLowerCase().trim();
				apply();
			} );
		}

		if ( year ) {
			year.addEventListener( 'change', function () {
				state.year = year.value;
				apply();
			} );
		}

		Array.prototype.forEach.call( wrap.querySelectorAll( '[data-goto]' ), function ( button ) {
			button.addEventListener( 'click', function () {
				setTab( button.getAttribute( 'data-goto' ), true );
			} );
		} );

		// ── Add to calendar menus (details elements) ──────────────────────────
		function closeMenus( except ) {
			Array.prototype.forEach.call( wrap.querySelectorAll( '.mev-cal[open]' ), function ( menu ) {
				if ( menu !== except ) {
					menu.removeAttribute( 'open' );
				}
			} );
		}

		Array.prototype.forEach.call( wrap.querySelectorAll( '.mev-cal' ), function ( menu ) {
			menu.addEventListener( 'toggle', function () {
				if ( menu.open ) {
					closeMenus( menu );
				}
			} );
		} );

		document.addEventListener( 'click', function ( event ) {
			if ( ! event.target.closest || ! event.target.closest( '.mev-cal' ) ) {
				closeMenus();
			}
		} );

		wrap.addEventListener( 'keydown', function ( event ) {
			if ( event.key !== 'Escape' ) {
				return;
			}
			var open = wrap.querySelector( '.mev-cal[open]' );
			if ( open ) {
				open.removeAttribute( 'open' );
				var summary = open.querySelector( 'summary' );
				if ( summary ) {
					summary.focus();
				}
			}
		} );

		apply();
	}

	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '.mev-wrap[data-mev]' ), init );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
