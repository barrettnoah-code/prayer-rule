/* What has been read in the Bible reader: "Mark as read" under a chapter, and how much is read in
   the menus, on a book's page and on the list of books. The page's HTML is the same for everyone;
   this fills it in (prbProgress.draw), again after each page bible.js brings.
   A visitor's list is kept in this browser. A member's is kept with the account: the page brings
   it, and each change waits in the browser until the site has it (class-bible-progress.php). */
( function () {
	'use strict';
	var cfg = window.prbBible;
	if ( ! cfg || ! window.fetch ) return;
	var W = cfg.words;
	var user = +cfg.user, kept = cfg.read || { round: 0, ids: [] };
	var LIST = 'prbBibleRead', WAIT = 'prbBibleWaiting-' + user, memo = {}, sending = false, undo = null;

	function read( k, none ) { try { return JSON.parse( localStorage.getItem( k ) ) || memo[ k ] || none; } catch ( e ) { return memo[ k ] || none; } }
	function write( k, v ) { memo[ k ] = v; try { if ( v ) localStorage.setItem( k, JSON.stringify( v ) ); else localStorage.removeItem( k ); } catch ( e ) { /* private window */ } }
	function without( list, gone ) { var g = new Set( gone ); return list.filter( function ( x ) { return ! g.has( x ); } ); }
	function waiting() { var w = read( WAIT, {} ); return { add: w.add || [], remove: w.remove || [], restart: w.restart == null ? null : w.restart }; }

	/** The places read, as a Set. */
	function places() {
		if ( ! user ) return new Set( read( LIST, [] ) );
		var w = waiting();
		return new Set( without( ( w.restart === kept.round ? [] : kept.ids ).concat( w.add ), w.remove ) );
	}

	function change( add, remove, restart ) {
		if ( ! user ) {
			write( LIST, restart ? null : without( Array.from( places() ), add.concat( remove ) ).concat( add ) );
		} else {
			var w = restart ? { add: [], remove: [], restart: kept.round } : waiting();
			w.add = without( w.add, add.concat( remove ) ).concat( add );
			w.remove = without( w.remove, add.concat( remove ) ).concat( remove );
			write( WAIT, w );
			send();
		}
		drawAll();
	}

	function send() {
		var w = waiting();
		if ( sending || ( ! w.add.length && ! w.remove.length && w.restart === null ) ) return;
		sending = true;                                       // one at a time, so that they arrive in order
		fetch( cfg.rest + 'read', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce }, body: JSON.stringify( w ) } )
			.then( function ( r ) { if ( ! r.ok ) throw new Error( r.status ); return r.json(); } )
			.then( function ( r ) {
				var now = waiting();                              // more may have been marked meanwhile
				kept = r;
				now.add = without( now.add, w.add );
				now.remove = without( now.remove, w.remove );
				if ( now.restart === w.restart ) now.restart = null;
				write( WAIT, now.add.length || now.remove.length || now.restart !== null ? now : null );
				sending = false;
				drawAll();
				send();
			} ).catch( function () { sending = false; /* it waits for the next page */ } );
	}

	/* ── counting ─────────────────────────────────────────────────────────── */

	/** The places of a chapter: "MAT", 5 in the numbering named by key. */
	function of( key, code, c ) { return ( cfg.map[ key ] || {} )[ code + ' ' + c ] || [ code + ' ' + c ]; }
	function has( set, key, code, c ) { return of( key, code, c ).every( function ( p ) { return set.has( p ); } ); }
	function chapters( a ) {
		if ( a.dataset.list ) return a.dataset.list.split( ',' ).map( Number );
		var out = [];
		for ( var i = 0; i < +a.dataset.n; i++ ) out.push( +a.dataset.first + i );
		return out;
	}
	/** Every book of the Bible being read, from the book menu: { code: { name, done, n, own } }. */
	function count( root, set ) {
		var box = root.querySelector( '.prb-pick-books' ), out = { books: {}, parts: {}, done: 0, n: 0 };
		if ( ! box ) return null;
		out.key = box.dataset.prbKey;
		box.querySelectorAll( '.prb-pick-book' ).forEach( function ( a ) {
			var list = chapters( a ), code = a.dataset.code, part = a.closest( '.prb-pick-list' ).dataset.prbPart;
			var b = { name: a.dataset.name, list: list, n: list.length, done: list.filter( function ( c ) { return has( set, out.key, code, c ); } ).length };
			var p = out.parts[ part ] = out.parts[ part ] || { n: 0, done: 0 };
			out.books[ code ] = b;
			p.n += b.n; p.done += b.done;
			if ( part !== 'deutero' ) { out.n += b.n; out.done += b.done; }     // the KJV's Apocrypha is counted apart
		} );
		return out;
	}

	/* ── drawing ──────────────────────────────────────────────────────────── */

	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) e.className = cls;
		if ( text != null ) e.textContent = text;
		return e;
	}
	function button( cls, text, act, press ) {
		var b = el( 'button', cls, text );
		b.type = 'button';
		b.dataset.act = act;
		b.addEventListener( 'click', function () { press( b ); } );
		return b;
	}
	function num( n ) { return n.toLocaleString( 'en-US' ); }
	function say( words, done, n, name ) { return words.replace( '%1$s', num( done ) ).replace( '%2$s', num( n ) ).replace( '%3$s', name || '' ); }
	/** Fill a place anew, keeping the focus on the button pressed or on what took its place. */
	function fill( box, parts ) {
		var was = box.contains( document.activeElement );
		box.replaceChildren.apply( box, parts.filter( Boolean ) );
		if ( was ) { var b = box.querySelector( 'button' ); if ( b ) b.focus( { preventScroll: true } ); }
	}
	function meter( done, n ) {
		var m = el( 'span', 'prb-meter' ), i = el( 'span' );
		m.setAttribute( 'aria-hidden', 'true' );
		i.style.width = ( n ? Math.min( 100, 100 * done / n ) : 0 ) + '%';
		m.appendChild( i );
		return m;
	}
	/** "Start again", which asks first. */
	function restart( box, again ) {
		return button( 'prb-link', W.restart, 'restart', function () {
			fill( box, [
				el( 'span', 'prb-ask', W.sure ),
				button( 'prb-link', W.keep, 'keep', again ),
				button( 'prb-link', W.clear, 'clear', function () { undo = null; change( [], [], true ); } )
			] );
		} );
	}
	function whole( box, all, set ) {
		fill( box, [ el( 'span', 'prb-tally', all.done === all.n ? say( W.all, all.done, all.n ) : say( W.some, all.done, all.n ) ), set.size ? restart( box, function () { whole( box, all, set ); } ) : null, meter( all.done, all.n ) ] );
	}
	function mark( e, done, n ) {
		e.classList.toggle( 'is-read', done === n );
		var c = e.querySelector( '.prb-count' );
		if ( ! done ) { if ( c ) c.remove(); return; }
		if ( ! c ) { c = el( 'span', 'prb-count' ); e.append( ' ', c ); }
		c.textContent = done === n ? '✓' : done + '/' + n;
		c.setAttribute( 'aria-label', done === n ? W.read : say( W.some, done, n ) );
		c.setAttribute( 'role', 'img' );
	}

	function draw( root ) {
		var set = places(), all = count( root, set );
		if ( ! all ) return;
		root.querySelectorAll( '[data-prb-whole]' ).forEach( function ( box ) { whole( box, all, set ); } );
		root.querySelectorAll( '[data-prb-tally]' ).forEach( function ( s ) {
			var p = all.parts[ s.dataset.prbTally ];
			s.textContent = p && p.done ? num( p.done ) + '/' + num( p.n ) : '';
		} );
		root.querySelectorAll( 'a[data-code]' ).forEach( function ( a ) {
			var b = all.books[ a.dataset.code ];
			if ( b ) mark( a, b.done, b.n );
		} );
		root.querySelectorAll( '[data-prb-nums]' ).forEach( function ( ul ) {
			ul.querySelectorAll( 'a' ).forEach( function ( a ) {
				var c = parseInt( a.textContent, 10 ), yes = has( set, all.key, ul.dataset.prbNums, c );
				a.classList.toggle( 'is-read', yes );
				if ( yes ) a.setAttribute( 'aria-label', c + ', ' + W.read ); else a.removeAttribute( 'aria-label' );
			} );
		} );
		root.querySelectorAll( '[data-prb-book]' ).forEach( function ( box ) {
			var code = box.dataset.prbBook, b = all.books[ code ];
			if ( ! b ) return;
			var left = [];
			b.list.forEach( function ( c ) { of( all.key, code, c ).forEach( function ( p ) { if ( ! set.has( p ) ) left.push( p ); } ); } );
			fill( box, [
				el( 'span', 'prb-tally', b.done === b.n ? say( W.all, b.done, b.n ) : say( W.some, b.done, b.n ) ),
				left.length ? button( 'prb-link', W.book, 'book', function () { undo = { code: code, ids: left }; change( left, [] ); } )
					: undo && undo.code === code ? button( 'prb-link', W.undo, 'undo', function () { var ids = undo.ids; undo = null; change( [], ids ); } ) : null,
				meter( b.done, b.n )
			] );
		} );
		root.querySelectorAll( '[data-prb-mark]' ).forEach( function ( box ) {
			var at = box.dataset.prbMark.split( ' ' ), b = all.books[ at[ 0 ] ], ids = of( all.key, at[ 0 ], at[ 1 ] );
			var yes = has( set, all.key, at[ 0 ], at[ 1 ] ), end = el( 'p', 'prb-progress' );
			if ( yes && all.done === all.n ) whole( end, all, set ); else end = null;
			fill( box, [
				yes ? el( 'span', 'prb-is-read', '✓ ' + W.read ) : button( 'prb-mark-btn', W.mark, 'mark', function () { change( ids, [] ); } ),
				yes ? button( 'prb-link', W.undo, 'undo', function () { change( [], ids ); } ) : null,
				b && b.n > 1 ? el( 'span', 'prb-tally', say( W.inbook, b.done, b.n, b.name ) ) : null,
				end
			] );
		} );
	}
	function drawAll() { document.querySelectorAll( '.pr-bible[data-prb]' ).forEach( draw ); }

	if ( user ) {
		var before = read( LIST, [] );                        // read here before logging in
		if ( before.length ) { write( LIST, null ); change( before, [] ); } else send();
	}
	window.addEventListener( 'storage', function ( e ) { if ( e.key === LIST || e.key === WAIT ) drawAll(); } );   // another tab

	window.prbProgress = { draw: draw };
} )();
