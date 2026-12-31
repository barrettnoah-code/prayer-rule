/* Whose profile is shown: the member's own or a child's (class-people.php). One choice for the Daily
   Rule, the Bible reader and the Commandments plugin, kept for the browser tab; the names are known to
   this browser from the time the parent's private rule was open in it (the site does not have them).
   On a child's device (opened by a parent's link) there is only that child.
   Event on document when it changes: "prayer-rule-person". */
( function () {
	'use strict';
	if ( window.prayerRulePeople ) return;                         // the homepage bar brings a second part of the page
	var C = window.prayerRuleWho || {}, user = +C.user || 0;
	var CHILD = 'prayerRule.child', NAME = 'prayerRule.child.name', NAMES = 'prayerRule.people.', ONE = 'prayerRule.person.' + user;
	var memo = {}, strips = [], said = '';

	function get( box, k ) { try { return box().getItem( k ); } catch ( e ) { return null; } }
	function put( box, k, v ) { try { if ( v ) box().setItem( k, v ); else box().removeItem( k ); } catch ( e ) { /* private window */ } }
	function local() { return localStorage; }
	function session() { return sessionStorage; }

	/* A child's device: #child=<id>.<token>.<key> (class-children.php), kept in this browser until it is left. */
	var kid = ( function () {
		var is = /^(\d+)\.([\w-]{43})\.([\w-]{43})$/, m = /^#child=(.+)$/.exec( location.hash ), x;
		if ( m && is.test( m[ 1 ] ) && get( local, CHILD ) !== m[ 1 ] ) { put( local, CHILD, m[ 1 ] ); put( local, NAME, null ); }
		x = is.exec( get( local, CHILD ) || '' );
		if ( ! x && m ) x = is.exec( m[ 1 ] );                    // a browser that keeps nothing: for this visit
		else if ( m ) history.replaceState( null, '', location.pathname + location.search );
		return x && { id: x[ 1 ], token: x[ 2 ], key: x[ 3 ] };
	} )();
	window.addEventListener( 'hashchange', function () { if ( /^#child=/.test( location.hash ) ) location.reload(); } );

	if ( ! user ) {                                              // logged out: the children's names do not stay behind
		try { Object.keys( localStorage ).forEach( function ( k ) { if ( k.indexOf( NAMES ) === 0 ) localStorage.removeItem( k ); } ); } catch ( e ) { /* private window */ }
	}

	function list() {
		if ( kid || ! user ) return [];
		if ( memo.names ) return memo.names;
		try { return JSON.parse( get( local, NAMES + user ) ) || []; } catch ( e ) { return []; }
	}
	/** Whose: '' for the reader's own, or the child's id. */
	function id() {
		if ( kid ) return kid.id;
		var x = memo.one == null ? get( session, ONE ) || '' : memo.one;
		return list().some( function ( c ) { return c.id === x; } ) ? x : '';
	}
	function name() {
		if ( kid ) return memo.name || get( local, NAME ) || '';
		var x = id(), c = list().filter( function ( p ) { return p.id === x; } )[ 0 ];
		return c ? c.n : '';
	}
	function set( to ) {
		if ( kid || id() === ( to || '' ) ) return;
		memo.one = to || ''; put( session, ONE, to );
		said = ''; draw();
		document.dispatchEvent( new Event( 'prayer-rule-person' ) );
	}
	/** The children, from the parent's private rule once it is open: [ { id, n } ]; null when it is locked by hand. */
	function learn( names ) {
		if ( kid || ! user ) return;
		var was = id();
		memo.names = ( names || [] ).map( function ( c ) { return { id: String( c.id ), n: c.n }; } );
		put( local, NAMES + user, memo.names.length ? JSON.stringify( memo.names ) : null );
		if ( ! id() ) { memo.one = ''; put( session, ONE, null ); }
		draw();
		if ( was !== id() ) document.dispatchEvent( new Event( 'prayer-rule-person' ) );
	}

	/* ── the strip of names ───────────────────────────────────────────────── */

	function el( tag, cls, text ) { var e = document.createElement( tag ); if ( cls ) e.className = cls; if ( text != null ) e.textContent = text; return e; }
	function drawOne( s ) {
		var had = s.box.contains( document.activeElement ), now = s.now ? s.now() : id(), row, all = list(), who = '';
		s.box.replaceChildren();
		if ( ! kid && ! all.length ) {
			if ( +C.children && memo.names === undefined && C.page && ! s.now ) {
				var p = el( 'p', 'pr-people-said' ), a = el( 'a', '', 'Open your Daily Rule' );
				a.href = C.page;
				p.append( a, ' to choose a child’s profile here.' );
				s.box.append( p );
			}
			return;
		}
		if ( ! kid ) {
			row = el( 'div', 'pr-people-row' );
			row.setAttribute( 'role', 'group' ); row.setAttribute( 'aria-label', 'Whose profile' );
			[ { id: '', n: 'Me' } ].concat( all ).forEach( function ( c ) {
				var b = el( 'button', 'pr-person' ), face = el( 'span', 'pr-person-face', Array.from( c.n )[ 0 ].toUpperCase() ), on = c.id === now;
				b.type = 'button'; b.title = c.n;
				b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
				face.setAttribute( 'aria-hidden', 'true' );
				b.append( face, el( 'span', 'pr-person-name', c.n ) );
				b.addEventListener( 'click', function () { if ( ! on ) ( s.pick || set )( c.id ); } );
				if ( on ) who = c.id ? c.n : '';
				row.append( b );
			} );
			s.box.append( row );
		} else who = name();
		if ( ! kid || who ) s.box.append( el( 'p', 'pr-people-title', ( who ? who + '’s ' : 'My ' ) + s.what ) );
		if ( said ) s.box.append( el( 'p', 'pr-people-said', said ) );
		if ( had && row ) row.querySelector( '[aria-pressed=true]' ).focus( { preventScroll: true } );
	}
	function draw() { strips.forEach( drawOne ); }
	/** what: "rule", "Bible reading". o.now: whose is shown, when that is not simply id(); o.pick: what a click does instead of set(). */
	function strip( what, o ) {
		var s = { box: el( 'div', 'pr-people' ), what: what, now: o && o.now, pick: o && o.pick };
		strips.push( s ); drawOne( s );
		return s.box;
	}

	window.addEventListener( 'storage', function ( e ) {               // another tab of the parent
		if ( e.key !== NAMES + user || kid ) return;
		var was = id();
		delete memo.names; draw();
		if ( was !== id() ) document.dispatchEvent( new Event( 'prayer-rule-person' ) );
	} );

	window.prayerRulePeople = {
		kid: kid, id: id, name: name, set: set, learn: learn, strip: strip, draw: draw,
		/** After "Mark as read", when a parent marks it in a child's profile. */
		forWhom: function () { return ! kid && id() ? ' for ' + name() : ''; },
		named: function ( n ) { memo.name = n; put( local, NAME, n ); draw(); },
		handOver: function ( link, n ) { localStorage.setItem( CHILD, link ); put( local, NAME, n ); },       // throws in a browser that keeps nothing
		leave: function () { put( local, CHILD, null ); put( local, NAME, null ); },
		/** Header and query of a request for whoever is shown; nonce: the caller's. */
		headers: function ( nonce, x ) {
			var h = x || {};
			if ( kid ) h[ 'X-Prayer-Child' ] = kid.id + '.' + kid.token; else if ( nonce ) h[ 'X-WP-Nonce' ] = nonce;
			return h;
		},
		/** A child's progress could not be had: { status } from the site, or nothing when offline. */
		failed: function ( r ) {
			var s = r && r.status;
			said = kid && s === 401 ? 'This link no longer opens the profile. Ask your parent for a new one.'
				: s === 404 ? 'This profile has been removed.' : 'What has been marked could not be loaded. Please check the connection and open the page again.';
			draw();
		}
	};
} )();
