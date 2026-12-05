/**
 * Advercio Editorial Tools — admin interactions.
 *
 * Uses wp.apiFetch, which sends the REST nonce automatically, so every request
 * is CSRF-protected and authorised on the server.
 */
( function () {
	'use strict';

	var cfg = window.aetAdmin || {};
	var i18n = cfg.i18n || {};
	var apiFetch = window.wp && window.wp.apiFetch;
	var NS = '/' + ( cfg.restNamespace || 'advercio-editorial/v1' );

	function $( sel, ctx ) { return ( ctx || document ).querySelector( sel ); }
	function $$( sel, ctx ) { return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) ); }
	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( 'className' === k ) { node.className = attrs[ k ]; } else { node.setAttribute( k, attrs[ k ] ); }
		} );
		if ( undefined !== text && null !== text ) { node.textContent = String( text ); }
		return node;
	}
	function errorMessage( err ) {
		return ( err && err.message ) ? err.message : ( i18n.error || 'Error' );
	}
	function api( path, method, data ) {
		return apiFetch( { path: NS + path, method: method || 'GET', data: data } );
	}

	/* Confirm destructive buttons. */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest && e.target.closest( '[data-aet-confirm]' );
		if ( btn && ! window.confirm( i18n.confirm || 'Are you sure?' ) ) {
			e.preventDefault();
		}
	} );

	/* Settings tabs (all panels live in one form). */
	function initTabs() {
		var tabs = $$( '[data-aet-tab]' );
		if ( ! tabs.length ) { return; }
		function show( key ) {
			tabs.forEach( function ( t ) {
				var on = t.getAttribute( 'data-aet-tab' ) === key;
				t.classList.toggle( 'nav-tab-active', on );
				t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			} );
			$$( '.aet-tab-panel' ).forEach( function ( p ) {
				var on = p.id === 'aet-tab-' + key;
				p.hidden = ! on;
				p.classList.toggle( 'is-active', on );
			} );
		}
		tabs.forEach( function ( t ) {
			t.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var key = t.getAttribute( 'data-aet-tab' );
				show( key );
				if ( window.history && window.history.replaceState ) { window.history.replaceState( null, '', '#aet-tab-' + key ); }
			} );
		} );
		var hash = ( window.location.hash || '' ).replace( '#aet-tab-', '' );
		if ( hash && $( '[data-aet-tab="' + hash + '"]' ) ) { show( hash ); }
	}

	/* Progress slider output. */
	function initRange() {
		var range = $( '#aet-progress' );
		var out = $( '#aet-progress-out' );
		if ( range && out ) {
			range.addEventListener( 'input', function () { out.textContent = range.value + '%'; } );
		}
	}

	/* Supporting documents via the Media Library. */
	function initAttachments() {
		var addBtn = $( '#aet-add-attachment' );
		var input = $( '#aet-attachments' );
		var list = $( '#aet-attachment-list' );
		if ( ! input || ! list ) { return; }
		function sync() {
			input.value = $$( 'li', list ).map( function ( li ) { return li.getAttribute( 'data-id' ); } ).join( ',' );
		}
		list.addEventListener( 'click', function ( e ) {
			if ( e.target.classList.contains( 'aet-remove-attachment' ) ) {
				e.target.closest( 'li' ).remove();
				sync();
			}
		} );
		if ( ! addBtn || ! window.wp || ! window.wp.media ) { return; }
		var frame;
		addBtn.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( { multiple: true } );
				frame.on( 'select', function () {
					frame.state().get( 'selection' ).each( function ( att ) {
						var id = String( att.get( 'id' ) );
						if ( $( 'li[data-id="' + id + '"]', list ) ) { return; }
						var li = el( 'li', { 'data-id': id } );
						var a = el( 'a', { href: att.get( 'url' ), target: '_blank', rel: 'noopener' }, att.get( 'title' ) || att.get( 'filename' ) );
						var rm = el( 'button', { type: 'button', className: 'button-link aet-remove-attachment' }, '×' );
						li.appendChild( a );
						li.appendChild( document.createTextNode( ' ' ) );
						li.appendChild( rm );
						list.appendChild( li );
					} );
					sync();
				} );
			}
			frame.open();
		} );
	}

	/* Workflow meta box on the article editor. */
	function initWorkflowBox() {
		var box = $( '.aet-wf' );
		if ( ! box || ! apiFetch ) { return; }
		var postId = box.getAttribute( 'data-post' );
		var status = $( '.aet-wf__status', box );
		function field( name ) {
			var f = $( '[data-aet-field="' + name + '"]', box );
			if ( ! f ) { return ''; }
			if ( 'checkbox' === f.type ) { return f.checked; }
			return f.value;
		}
		function say( msg, isError ) {
			if ( ! status ) { return; }
			status.textContent = msg;
			status.classList.toggle( 'is-error', !! isError );
		}
		function editorIsDirty() {
			try {
				var sel = window.wp && window.wp.data && window.wp.data.select( 'core/editor' );
				return !! ( sel && sel.isEditedPostDirty && sel.isEditedPostDirty() );
			} catch ( err ) {
				return false;
			}
		}
		var routes = {
			submit: function () { return [ '/articles/' + postId + '/submit', { note: field( 'note' ) } ]; },
			'start-review': function () { return [ '/articles/' + postId + '/start-review', {} ]; },
			reviewer: function () { return [ '/articles/' + postId + '/reviewer', { reviewer_id: field( 'reviewer_id' ) } ]; },
			approve: function () { return [ '/articles/' + postId + '/approve', { comment: field( 'comment' ) } ]; },
			reject: function () { return [ '/articles/' + postId + '/reject', { reason: field( 'comment' ) } ]; },
			revision: function () { return [ '/articles/' + postId + '/revisions', { summary: field( 'summary' ), instructions: field( 'instructions' ), deadline: field( 'deadline' ) } ]; },
			schedule: function () { return [ '/articles/' + postId + '/schedule', { date: field( 'date' ) } ]; },
			comment: function () { return [ '/articles/' + postId + '/comments', { content: field( 'content' ), visibility: field( 'private' ) ? 'private' : 'shared' } ]; }
		};
		box.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '[data-aet-action]' );
			if ( ! btn ) { return; }
			e.preventDefault();
			var action = btn.getAttribute( 'data-aet-action' );
			if ( ! routes[ action ] ) { return; }
			if ( 'reject' === action && ! String( field( 'comment' ) ).trim() ) { say( i18n.reasonReq, true ); return; }
			if ( 'revision' === action && ! String( field( 'instructions' ) ).trim() ) { say( i18n.instrReq, true ); return; }
			if ( 'submit' === action && editorIsDirty() && ! window.confirm( i18n.confirm ) ) { return; }
			var route = routes[ action ]();
			btn.disabled = true;
			say( i18n.loading );
			api( route[ 0 ], 'POST', route[ 1 ] ).then( function () {
				if ( 'comment' === action ) {
					say( i18n.saved );
					var c = $( '[data-aet-field="content"]', box );
					if ( c ) { c.value = ''; }
					btn.disabled = false;
					loadTimeline( true );
					return;
				}
				say( i18n.reload );
				window.location.reload();
			} ).catch( function ( err ) {
				btn.disabled = false;
				say( errorMessage( err ), true );
			} );
		} );

		var timeline = $( '[data-aet-timeline]', box );
		var loaded = false;
		function loadTimeline( force ) {
			if ( ( loaded && ! force ) || ! timeline ) { return; }
			loaded = true;
			var list = $( '[data-aet-timeline-list]', timeline );
			api( '/articles/' + postId + '/timeline' ).then( function ( events ) {
				list.textContent = '';
				if ( ! events.length ) { list.appendChild( el( 'li', { className: 'aet-muted' }, '—' ) ); return; }
				events.forEach( function ( ev ) {
					var li = el( 'li', { className: 'aet-timeline__item' + ( ev.private ? ' is-private' : '' ) } );
					li.appendChild( el( 'span', { className: 'aet-timeline__dot', 'aria-hidden': 'true' } ) );
					var body = el( 'div' );
					body.appendChild( el( 'strong', {}, ev.label ) );
					body.appendChild( el( 'span', { className: 'aet-meta' }, ev.user + ' · ' + ev.time_local ) );
					if ( ev.content ) {
						// Server already sanitised with wp_kses_post; render as text to be safe.
						var tmp = document.createElement( 'div' );
						tmp.innerHTML = ev.content;
						body.appendChild( el( 'div', {}, tmp.textContent ) );
					}
					Object.keys( ev.details || {} ).forEach( function ( k ) {
						body.appendChild( el( 'div', { className: 'aet-meta' }, k + ': ' + ev.details[ k ] ) );
					} );
					li.appendChild( body );
					list.appendChild( li );
				} );
			} ).catch( function ( err ) {
				list.textContent = '';
				list.appendChild( el( 'li', { className: 'aet-muted' }, errorMessage( err ) ) );
			} );
		}
		if ( timeline ) {
			timeline.addEventListener( 'toggle', function () { if ( timeline.open ) { loadTimeline(); } } );
		}
	}

	/* Corrections meta box. */
	function initCorrections() {
		var box = $( '.aet-corrections-box' );
		var btn = box && $( '[data-aet-corr-save]', box );
		if ( ! btn || ! apiFetch ) { return; }
		var statusEl = $( '.aet-corr-status', box );
		btn.addEventListener( 'click', function () {
			function v( name ) {
				var f = $( '[data-aet-corr="' + name + '"]', box );
				return f ? ( 'checkbox' === f.type ? f.checked : f.value ) : '';
			}
			btn.disabled = true;
			statusEl.textContent = i18n.loading;
			api( '/articles/' + box.getAttribute( 'data-post' ) + '/corrections', 'POST', {
				reason: v( 'reason' ),
				description: v( 'description' ),
				is_public: v( 'is_public' ),
				bump_modified: v( 'bump_modified' )
			} ).then( function () {
				statusEl.textContent = i18n.reload;
				window.location.reload();
			} ).catch( function ( err ) {
				btn.disabled = false;
				statusEl.textContent = errorMessage( err );
				statusEl.classList.add( 'is-error' );
			} );
		} );
	}

	/* Mark a notification read when its link is followed. */
	function initNotifications() {
		var list = $( '[data-aet-notifications]' );
		if ( ! list || ! apiFetch ) { return; }
		list.addEventListener( 'click', function ( e ) {
			var link = e.target.closest( '[data-aet-read]' );
			if ( ! link || e.metaKey || e.ctrlKey ) { return; }
			e.preventDefault();
			var go = function () { window.location.href = link.href; };
			api( '/notifications/read', 'POST', { ids: [ parseInt( link.getAttribute( 'data-aet-read' ), 10 ) ] } ).then( go, go );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Editorial calendar.                                                  */
	/* ------------------------------------------------------------------ */

	function parseYmd( s ) {
		var p = String( s ).split( '-' );
		return new Date( Date.UTC( +p[ 0 ], +p[ 1 ] - 1, +p[ 2 ] ) );
	}
	function ymd( d ) {
		return d.getUTCFullYear() + '-' + String( d.getUTCMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getUTCDate() ).padStart( 2, '0' );
	}
	function addDays( d, n ) { return new Date( d.getTime() + n * 86400000 ); }
	function startOfWeek( d, sow ) {
		var diff = ( d.getUTCDay() - sow + 7 ) % 7;
		return addDays( d, -diff );
	}

	function initCalendar() {
		var root = $( '#aet-calendar' );
		if ( ! root || ! apiFetch ) { return; }
		var body = $( '.aet-calendar__body', root );
		var title = $( '.aet-calendar__title', root );
		var statusEl = $( '.aet-calendar__status', root );
		var sow = parseInt( cfg.startOfWeek, 10 ) || 0;
		var todayStr = cfg.today || ymd( new Date() );
		var state = { view: cfg.calendarView || 'month', cursor: parseYmd( todayStr ) };
		var locale = document.documentElement.lang || undefined;
		var fmtMonth = new Intl.DateTimeFormat( locale, { month: 'long', year: 'numeric', timeZone: 'UTC' } );
		var fmtDay = new Intl.DateTimeFormat( locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' } );
		var fmtWeekday = new Intl.DateTimeFormat( locale, { weekday: 'short', timeZone: 'UTC' } );
		var fmtShort = new Intl.DateTimeFormat( locale, { day: 'numeric', month: 'short', timeZone: 'UTC' } );

		function range() {
			var c = state.cursor;
			if ( 'week' === state.view ) {
				var s = startOfWeek( c, sow );
				return [ s, addDays( s, 6 ) ];
			}
			if ( 'day' === state.view ) { return [ c, c ]; }
			var first = new Date( Date.UTC( c.getUTCFullYear(), c.getUTCMonth(), 1 ) );
			var last = new Date( Date.UTC( c.getUTCFullYear(), c.getUTCMonth() + 1, 0 ) );
			if ( 'list' === state.view ) { return [ first, last ]; }
			var gs = startOfWeek( first, sow );
			return [ gs, addDays( gs, 41 ) ];
		}
		function filters() {
			var q = {};
			$$( '[data-filter]', root ).forEach( function ( s ) { if ( s.value ) { q[ s.getAttribute( 'data-filter' ) ] = s.value; } } );
			var cat = $( '.aet-cal-category', root );
			if ( cat && '0' !== cat.value ) { q.category = cat.value; }
			return q;
		}
		function setTitle() {
			var r = range();
			if ( 'month' === state.view || 'list' === state.view ) { title.textContent = fmtMonth.format( state.cursor ); }
			else if ( 'week' === state.view ) { title.textContent = fmtShort.format( r[ 0 ] ) + ' – ' + fmtShort.format( r[ 1 ] ); }
			else { title.textContent = fmtDay.format( state.cursor ); }
			$$( '[data-view]', $( '.aet-calendar__views', root ) ).forEach( function ( b ) {
				b.classList.toggle( 'is-active', b.getAttribute( 'data-view' ) === state.view );
				b.setAttribute( 'aria-pressed', b.getAttribute( 'data-view' ) === state.view ? 'true' : 'false' );
			} );
		}
		function eventNode( ev ) {
			var a = el( 'a', {
				className: 'aet-cal-event aet-cal-event--' + ev.type,
				href: ev.url,
				title: ev.title + ' — ' + ev.state + ( ev.meta ? ' — ' + ev.meta : '' )
			}, ( ev.time ? ev.time + ' ' : '' ) + ev.title );
			if ( ev.draggable && cfg.canDrag ) {
				a.setAttribute( 'draggable', 'true' );
				a.addEventListener( 'dragstart', function ( e ) {
					e.dataTransfer.effectAllowed = 'move';
					e.dataTransfer.setData( 'text/plain', JSON.stringify( { kind: ev.kind, id: ev.object_id } ) );
				} );
			}
			return a;
		}
		function dropTarget( cell, date ) {
			cell.addEventListener( 'dragover', function ( e ) { e.preventDefault(); cell.classList.add( 'is-drop' ); } );
			cell.addEventListener( 'dragleave', function () { cell.classList.remove( 'is-drop' ); } );
			cell.addEventListener( 'drop', function ( e ) {
				e.preventDefault();
				cell.classList.remove( 'is-drop' );
				var data;
				try { data = JSON.parse( e.dataTransfer.getData( 'text/plain' ) ); } catch ( err ) { return; }
				statusEl.textContent = i18n.loading;
				api( '/calendar/move', 'POST', { kind: data.kind, object_id: data.id, date: date } ).then( function () {
					statusEl.textContent = i18n.moved;
					load();
				} ).catch( function ( err ) {
					statusEl.textContent = errorMessage( err );
				} );
			} );
		}
		function byDay( events ) {
			var map = {};
			events.forEach( function ( ev ) {
				var d = String( ev.start ).slice( 0, 10 );
				( map[ d ] = map[ d ] || [] ).push( ev );
			} );
			return map;
		}
		function renderGrid( events, r ) {
			var map = byDay( events );
			var grid = el( 'div', { className: 'aet-cal-grid' + ( 'week' === state.view ? ' aet-cal-week' : '' ), role: 'grid' } );
			for ( var h = 0; h < 7; h++ ) {
				grid.appendChild( el( 'div', { className: 'aet-cal-grid__head', role: 'columnheader' }, fmtWeekday.format( addDays( r[ 0 ], h ) ) ) );
			}
			var month = state.cursor.getUTCMonth();
			for ( var d = r[ 0 ]; d <= r[ 1 ]; d = addDays( d, 1 ) ) {
				var key = ymd( d );
				var cell = el( 'div', { className: 'aet-cal-day', role: 'gridcell', 'data-date': key } );
				if ( 'month' === state.view && d.getUTCMonth() !== month ) { cell.classList.add( 'is-outside' ); }
				if ( key === todayStr ) { cell.classList.add( 'is-today' ); }
				var num = el( 'div', { className: 'aet-cal-day__num' } );
				num.appendChild( el( 'span', {}, d.getUTCDate() ) );
				if ( cfg.newAssignment && key >= todayStr ) {
					var add = el( 'a', { className: 'aet-cal-day__add', href: cfg.newAssignment + '&deadline=' + key, title: i18n.newHere, 'aria-label': i18n.newHere + ' ' + key }, '+' );
					num.appendChild( add );
				}
				cell.appendChild( num );
				( map[ key ] || [] ).forEach( function ( ev ) { cell.appendChild( eventNode( ev ) ); } );
				dropTarget( cell, key );
				grid.appendChild( cell );
			}
			body.appendChild( grid );
		}
		function renderList( events ) {
			if ( ! events.length ) { body.appendChild( el( 'p', { className: 'aet-cal-empty' }, i18n.noEvents ) ); return; }
			var map = byDay( events );
			var ul = el( 'ul', { className: 'aet-cal-list' } );
			Object.keys( map ).sort().forEach( function ( day ) {
				ul.appendChild( el( 'li', { className: 'aet-cal-list__day' }, fmtDay.format( parseYmd( day ) ) ) );
				map[ day ].forEach( function ( ev ) {
					var li = el( 'li', { className: 'aet-cal-list__item' } );
					li.appendChild( el( 'span', { className: 'aet-meta' }, ev.time ) );
					li.appendChild( el( 'span', { className: 'aet-dot aet-dot--' + ev.type, 'aria-hidden': 'true' } ) );
					var main = el( 'div' );
					main.appendChild( el( 'a', { href: ev.url }, ev.title ) );
					main.appendChild( el( 'div', { className: 'aet-meta' }, ev.meta ) );
					li.appendChild( main );
					li.appendChild( el( 'span', { className: 'aet-badge aet-badge--' + ev.type }, ev.state ) );
					ul.appendChild( li );
				} );
			} );
			body.appendChild( ul );
		}
		function renderDay( events ) {
			renderList( events );
			if ( cfg.newAssignment && ymd( state.cursor ) >= todayStr ) {
				var p = el( 'p', { className: 'aet-cal-empty' } );
				p.appendChild( el( 'a', { className: 'button', href: cfg.newAssignment + '&deadline=' + ymd( state.cursor ) }, i18n.newHere ) );
				body.appendChild( p );
			}
		}
		function load() {
			var r = range();
			setTitle();
			statusEl.textContent = i18n.loading;
			var q = filters();
			q.from = ymd( r[ 0 ] );
			q.to = ymd( r[ 1 ] );
			var qs = Object.keys( q ).map( function ( k ) { return encodeURIComponent( k ) + '=' + encodeURIComponent( q[ k ] ); } ).join( '&' );
			api( '/calendar?' + qs ).then( function ( res ) {
				body.textContent = '';
				statusEl.textContent = '';
				var events = res.events || [];
				if ( 'list' === state.view ) { renderList( events ); }
				else if ( 'day' === state.view ) { renderDay( events ); }
				else { renderGrid( events, r ); }
			} ).catch( function ( err ) {
				statusEl.textContent = errorMessage( err );
			} );
		}
		function move( dir ) {
			var c = state.cursor;
			if ( 'week' === state.view ) { state.cursor = addDays( c, 7 * dir ); }
			else if ( 'day' === state.view ) { state.cursor = addDays( c, dir ); }
			else { state.cursor = new Date( Date.UTC( c.getUTCFullYear(), c.getUTCMonth() + dir, 1 ) ); }
			load();
		}
		root.addEventListener( 'click', function ( e ) {
			var nav = e.target.closest( '[data-cal]' );
			if ( nav ) {
				var a = nav.getAttribute( 'data-cal' );
				if ( 'today' === a ) { state.cursor = parseYmd( todayStr ); load(); }
				else { move( 'next' === a ? 1 : -1 ); }
				return;
			}
			var v = e.target.closest( '.aet-calendar__views [data-view]' );
			if ( v ) { state.view = v.getAttribute( 'data-view' ); load(); }
		} );
		$$( '[data-filter], .aet-cal-category', root ).forEach( function ( s ) { s.addEventListener( 'change', load ); } );
		load();
	}

	function ready( fn ) {
		if ( 'loading' !== document.readyState ) { fn(); } else { document.addEventListener( 'DOMContentLoaded', fn ); }
	}
	ready( function () {
		initTabs();
		initRange();
		initAttachments();
		initWorkflowBox();
		initCorrections();
		initNotifications();
		initCalendar();
	} );
}() );
