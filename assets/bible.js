/* The Bible reader (Prayer Rule): turns the Bible page's links into in-place reading.
   Every link inside the reader that leads to another Bible address is fetched from the REST
   route bible/view and swapped in (toolbar and content), with the address and the browser's
   Back button kept right. The picker opens a book's chapter numbers in place, "Go to" reads a
   typed reference (bible/goto) and goes to the verse, ← and → turn the chapter, and /bible/
   reopens where the reader last was. Without this script every control is a plain link.
   On another plugin's page (cfg.embed) the address, the title and the Back button are left alone. */
( function () {
	'use strict';
	var cfg = window.prbBible;
	var root = document.querySelector( '.pr-bible[data-prb]' );
	if ( ! cfg || ! root || ! window.fetch || ! window.history.pushState ) return;
	var bar = root.querySelector( '.prb-bar' );
	var content = root.querySelector( '.prb-content' );
	var LAST = 'prbBibleLast';
	var progress = window.prbProgress || { draw: function () {} };   // what has been read (bible-progress.js)
	var busy = null;

	/* The toolbar's height, so a verse scrolled to is not hidden under it. */
	function barHeight() {
		root.style.setProperty( '--prb-bar-h', bar.offsetHeight + 'px' );
		var go = bar.querySelector( '[name="go"]' );                // a narrow box gets the short hint
		if ( go ) {
			go.dataset.long = go.dataset.long || go.placeholder;
			go.placeholder = go.offsetWidth && go.offsetWidth < 200 ? go.dataset.long.replace( /\s*e\.g\..*$/, '' ) : go.dataset.long;
		}
	}
	barHeight();
	if ( window.ResizeObserver ) new ResizeObserver( barHeight ).observe( bar );
	else window.addEventListener( 'resize', barHeight );

	/* On small screens (phones either way up, tablets up to 900 px) the toolbar slides away while reading on, and comes
	   back on scrolling up, at the top of the reader, or while one of its menus or Go to is in
	   use. On larger screens it always stays. */
	var small = window.matchMedia( '(max-width: 900px), (max-height: 600px)' );   // phones either way up, tablets
	var lastY = window.pageYOffset;
	var still = 0;                                         // scrolling done by the reader itself, until this time
	var ticking = false;

	function setBar( hidden ) {
		if ( hidden === root.classList.contains( 'is-bar-hidden' ) ) return;
		root.classList.toggle( 'is-bar-hidden', hidden );
		bar.toggleAttribute( 'inert', hidden );
	}
	function inUse() {
		return !! root.querySelector( 'details.prb-menu[open]' ) || bar.contains( document.activeElement ) && document.activeElement.tagName === 'INPUT';
	}
	function onScroll() {
		ticking = false;
		var y = window.pageYOffset;
		var dy = y - lastY;
		if ( ! small.matches || inUse() ) { setBar( false ); lastY = y; return; }
		var readerTop = root.getBoundingClientRect().top + y;
		if ( y <= readerTop + 4 ) setBar( false );            // at the top of the reader
		else if ( Date.now() < still ) setBar( false );        // the reader scrolled to a verse
		else if ( dy > 6 ) setBar( true );                     // reading on
		else if ( dy < -6 ) setBar( false );                   // scrolling back up
		else return;                                           // small jiggles: keep lastY for the next
		lastY = y;
	}
	window.addEventListener( 'scroll', function () {
		if ( ! ticking ) { ticking = true; window.requestAnimationFrame( onScroll ); }
	}, { passive: true } );
	if ( small.addEventListener ) small.addEventListener( 'change', function () { setBar( false ); } );
	/** The reader is about to scroll itself (to a verse or the top): keep the toolbar shown. */
	function holdBar() { still = Date.now() + 600; setBar( false ); }

	function store( key, val ) { try { if ( val === null ) localStorage.removeItem( key ); else localStorage.setItem( key, val ); } catch ( e ) {} }
	function stored( key ) { try { return localStorage.getItem( key ); } catch ( e ) { return null; } }

	function api( path ) {
		return fetch( cfg.rest + path, { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } )
			.then( function ( r ) { if ( ! r.ok ) throw new Error( r.status ); return r.json(); } );
	}

	/** Is this link a Bible address the reader can open in place? */
	function isBible( a ) {
		if ( ! a || ! a.href || a.target || a.hasAttribute( 'download' ) || a.closest( '[data-pcomm-book]' ) ) return false;
		var u = new URL( a.href, location.href );
		if ( u.origin !== location.origin ) return false;
		if ( u.pathname === location.pathname && u.search === location.search && u.hash ) return false;   // a verse on this page
		return u.pathname.indexOf( cfg.base ) === 0 || ( u.searchParams.has( 'prb_t' ) );
	}

	/* ── verses ───────────────────────────────────────────────────────────── */

	function highlight( v1, v2 ) {
		root.querySelectorAll( '.is-hl' ).forEach( function ( el ) { el.classList.remove( 'is-hl' ); } );
		if ( ! v1 ) return null;
		var first = null;
		for ( var v = v1; v <= ( v2 || v1 ); v++ ) {
			var el = content.querySelector( '[id="v' + v + '"]' );
			if ( el ) { el.classList.add( 'is-hl' ); first = first || el; }
		}
		return first;
	}

	function verseFromHash( hash ) {
		var m = /^#v(\d+)(?:-(\d+))?$/.exec( hash || '' );
		return m ? [ parseInt( m[ 1 ], 10 ), m[ 2 ] ? parseInt( m[ 2 ], 10 ) : 0 ] : null;
	}

	function toTop() {
		holdBar();
		var adminBar = window.innerWidth > 600 ? ( parseInt( getComputedStyle( document.documentElement ).getPropertyValue( '--wp-admin--admin-bar--height' ), 10 ) || 0 ) : 0;   // it scrolls away below 600 px
		var top = root.getBoundingClientRect().top + window.pageYOffset - adminBar - 8;
		if ( window.pageYOffset > top ) window.scrollTo( { top: top } );
	}

	/* ── loading a page in place ──────────────────────────────────────────── */

	function load( url, opts ) {
		opts = opts || {};
		var u = new URL( url, location.href );
		var verse = opts.verse || verseFromHash( u.hash );
		closeMenus();
		root.setAttribute( 'aria-busy', 'true' );
		root.classList.add( 'is-loading' );
		var mine = busy = {};
		return api( 'view?path=' + encodeURIComponent( u.pathname + u.search ) ).then( function ( d ) {
			if ( mine !== busy ) return;                                  // a later click won
			if ( d.locked ) { location.href = u.href; return; }
			bar.innerHTML = d.toolbar;
			barHeight();
			content.innerHTML = d.content;
			progress.draw( root );
			addRemove( content );
			root.classList.toggle( 'is-two', !! d.two );
			if ( d.landing ) root.setAttribute( 'data-prb-landing', '' ); else root.removeAttribute( 'data-prb-landing' );
			if ( ! cfg.embed ) document.title = d.doc_title;
			var addr = u.origin + u.pathname + u.search;                   // as asked: keeps ?with= and ?numbering=
			var shown = addr + ( verse ? '#v' + verse[ 0 ] + ( verse[ 1 ] ? '-' + verse[ 1 ] : '' ) : '' );
			if ( cfg.embed ) { /* the address is the other page's */ }
			else if ( opts.replace ) history.replaceState( { prb: 1 }, '', shown );
			else if ( opts.push !== false ) history.pushState( { prb: 1 }, '', shown );
			if ( d.type === 'chapter' && ! d.landing ) store( LAST, addr );
			var el = verse && highlight( verse[ 0 ], verse[ 1 ] );
			if ( el ) { holdBar(); el.scrollIntoView( { block: 'start' } ); }
			else if ( opts.scroll !== false ) toTop();
			if ( opts.focus ) {
				var h = content.querySelector( '.prb-heading' );
				if ( h ) { h.setAttribute( 'tabindex', '-1' ); h.focus( { preventScroll: true } ); }
			}
		} ).catch( function () {
			if ( mine === busy ) location.href = u.href;                 // let the server show it
		} ).then( function () {
			if ( mine === busy ) { root.removeAttribute( 'aria-busy' ); root.classList.remove( 'is-loading' ); }
		} );
	}

	/* ── menus (picker, translation, compare) ─────────────────────────────── */

	function closeMenus( except ) {
		root.querySelectorAll( 'details.prb-menu[open]' ).forEach( function ( d ) { if ( d !== except ) d.open = false; } );
	}

	root.addEventListener( 'toggle', function ( e ) {
		var d = e.target;
		if ( ! d.classList || ! d.classList.contains( 'prb-menu' ) || ! d.open ) return;
		closeMenus( d );
		if ( d.classList.contains( 'prb-picker' ) ) {
			showBooks( d );
			var cur = d.querySelector( '.prb-pick-book.is-current' );
			var panel = d.querySelector( '.prb-panel' );
			if ( cur && panel ) panel.scrollTop = Math.max( 0, cur.offsetTop - panel.clientHeight / 2 );   // the panel only, not the page
		}
		if ( d.classList.contains( 'prb-chapter' ) ) {
			typed = '';
			var here = d.querySelector( '.prb-chap-nums a.is-current' );
			var box = d.querySelector( '.prb-panel' );
			if ( here && box ) box.scrollTop = Math.max( 0, here.offsetTop - box.clientHeight / 2 );
			if ( here && e.target.querySelector( 'summary' ) === document.activeElement && ! d.dataset.byPointer ) here.focus( { preventScroll: true } );
			delete d.dataset.byPointer;
		}
	}, true );

	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target.closest( '.prb-menu' ) ) closeMenus();
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' ) {
			var open = root.querySelector( 'details.prb-menu[open]' );
			if ( open ) { open.open = false; open.querySelector( 'summary' ).focus(); }
		}
	} );

	/* The chapter menu: typing a number jumps to it (1, 1-1, 1-1-8 for Psalm 118); arrows move round the grid. */
	var typed = '', typedAt = 0;
	root.addEventListener( 'pointerdown', function ( e ) {
		var s = e.target.closest( '.prb-chapter > summary' );
		if ( s ) s.parentNode.dataset.byPointer = '1';
	} );
	root.addEventListener( 'keydown', function ( e ) {
		var d = e.target.closest && e.target.closest( 'details.prb-chapter[open]' );
		if ( ! d || e.altKey || e.ctrlKey || e.metaKey ) return;
		var links = Array.prototype.slice.call( d.querySelectorAll( '.prb-chap-nums a' ) );
		var at = links.indexOf( document.activeElement );
		if ( /^[0-9]$/.test( e.key ) ) {
			e.preventDefault();
			typed = ( Date.now() - typedAt < 900 ? typed : '' ) + e.key;
			typedAt = Date.now();
			var hit = links.filter( function ( a ) { return a.textContent === typed; } )[ 0 ]
				|| links.filter( function ( a ) { return a.textContent.indexOf( typed ) === 0; } )[ 0 ];
			if ( hit ) { hit.focus( { preventScroll: true } ); hit.scrollIntoView( { block: 'nearest' } ); }
			return;
		}
		if ( at < 0 || [ 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End' ].indexOf( e.key ) < 0 ) return;
		e.preventDefault();
		var to = at;
		if ( e.key === 'ArrowLeft' ) to = at - 1;
		else if ( e.key === 'ArrowRight' ) to = at + 1;
		else if ( e.key === 'Home' ) to = 0;
		else if ( e.key === 'End' ) to = links.length - 1;
		else {                                                  // the nearest number in the row above or below
			var r = links[ at ].getBoundingClientRect(), best = null, bestD = Infinity;
			links.forEach( function ( a, i ) {
				var q = a.getBoundingClientRect();
				if ( e.key === 'ArrowDown' ? q.top <= r.top + 2 : q.top >= r.top - 2 ) return;
				var dist = Math.abs( q.top - r.top ) * 1000 + Math.abs( q.left - r.left );
				if ( dist < bestD ) { bestD = dist; best = i; }
			} );
			if ( best === null ) return;
			to = best;
		}
		to = Math.max( 0, Math.min( links.length - 1, to ) );
		links[ to ].focus( { preventScroll: true } );
		links[ to ].scrollIntoView( { block: 'nearest' } );
	} );

	function showBooks( picker ) {
		picker.querySelector( '.prb-pick-books' ).hidden = false;
		picker.querySelector( '.prb-pick-chapters' ).hidden = true;
	}

	/* The picker: a book opens its chapter numbers in place (a one-chapter book opens at once). */
	function showChapters( a, byKeyboard ) {
		var picker = a.closest( '.prb-picker' );
		var list = a.dataset.list ? a.dataset.list.split( ',' ).map( Number ) : [];
		if ( ! list.length ) {
			for ( var i = 0, f = parseInt( a.dataset.first, 10 ); i < parseInt( a.dataset.n, 10 ); i++ ) list.push( f + i );
		}
		var url = function ( n ) { return a.dataset.pattern.replace( '99999', n ); };
		if ( list.length === 1 ) { load( url( list[ 0 ] ), { focus: true } ); return; }
		var box = picker.querySelector( '.prb-pick-chapters' );
		var cur = ( root.querySelector( '.prb-here' ) || { dataset: {} } ).dataset.label || '';
		box.innerHTML = '';
		var head = document.createElement( 'div' );
		head.className = 'prb-pick-chead';
		var back = document.createElement( 'button' );
		back.type = 'button';
		back.className = 'prb-pick-back';
		back.textContent = '‹ ' + ( picker.dataset.booksLabel || 'Books' );
		back.addEventListener( 'click', function () { showBooks( picker ); } );
		var name = document.createElement( 'a' );
		name.className = 'prb-pick-name';
		name.href = a.href;
		name.textContent = a.dataset.name;
		head.appendChild( back );
		head.appendChild( name );
		box.appendChild( head );
		var ul = document.createElement( 'ul' );
		ul.className = 'prb-pick-nums';
		ul.dataset.prbNums = a.dataset.code;
		list.forEach( function ( n ) {
			var li = document.createElement( 'li' );
			var link = document.createElement( 'a' );
			link.href = url( n );
			link.textContent = n;
			if ( a.classList.contains( 'is-current' ) && cur === cur.replace( /\d+$/, '' ) + n ) link.className = 'is-current';
			li.appendChild( link );
			ul.appendChild( li );
		} );
		box.appendChild( ul );
		progress.draw( root );
		picker.querySelector( '.prb-pick-books' ).hidden = true;
		box.hidden = false;
		box.closest( '.prb-panel' ).scrollTop = 0;
		var first = box.querySelector( '.is-current' ) || box.querySelector( '.prb-pick-nums a' );
		if ( first && byKeyboard ) first.focus( { preventScroll: true } );
	}

	/* ── clicks ───────────────────────────────────────────────────────────── */

	/* ── the site's articles and canons on a verse (class-articles.php) ───── */

	function closeArticles( panel ) {
		var b = content.querySelector( 'button.prb-art[aria-expanded="true"]' );
		if ( b ) b.setAttribute( 'aria-expanded', 'false' );
		panel = panel || content.querySelector( '.prb-art-panel' );
		if ( panel ) panel.remove();
		if ( b && b.textContent === '0' ) { b.remove(); return null; }      // its last passage was removed
		return b;
	}

	/* For editors (cfg.off): "Remove" under each passage, and "Undo" in its place. The passage leaves the
	   reader under every verse it speaks of; the numbers of the other verses follow at the next opening. */
	function addRemove( box ) {
		if ( ! cfg.off || ! box ) return;
		box.querySelectorAll( 'li[data-passage]' ).forEach( function ( li ) {
			if ( li.querySelector( '.prb-art-off' ) ) return;
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'prb-art-off';
			b.textContent = 'Remove from the reader';
			li.append( b );
		} );
	}

	function setPassage( li, off ) {
		var b = li.querySelector( off ? '.prb-art-off' : '.prb-art-gone button' );
		var panel = li.closest( '.prb-art-panel' );
		b.disabled = true;
		fetch( cfg.off + li.dataset.passage, {
			method: 'POST', credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
			body: JSON.stringify( { 'do': off ? 'remove' : 'back' } )
		} ).then( function ( r ) {
			return r.json().then( function ( d ) { if ( ! r.ok ) throw new Error( d.message ); } );
		} ).then( function () {
			b.disabled = false;
			li.classList.toggle( 'is-off', off );
			var gone = li.querySelector( '.prb-art-gone' );
			if ( gone ) gone.remove();
			if ( off ) {
				gone = document.createElement( 'p' );
				gone.className = 'prb-art-gone';
				gone.innerHTML = 'Removed from the reader. <button type="button" class="prb-art-off">Undo</button>';
				li.append( gone );
				gone.querySelector( 'button' ).focus();
			} else {
				li.querySelector( '.prb-art-off' ).focus();
			}
			recount( panel );
		} ).catch( function ( e ) {
			b.disabled = false;
			b.textContent = ( e.message || 'That was not saved.' ) + ' Try again';
		} );
	}

	/** The number after the verse, once a passage was removed or put back. */
	function recount( panel ) {
		var b = panel && content.querySelector( 'button.prb-art[aria-expanded="true"]' );
		if ( ! b ) return;
		api( 'articles?' + b.closest( '[data-prb-at]' ).dataset.prbAt + '&v=' + encodeURIComponent( b.dataset.verse ) ).then( function ( d ) {
			b.textContent = d.n;
		} ).catch( function () {} );
	}

	function openArticles( button ) {
		var was = button.getAttribute( 'aria-expanded' ) === 'true';
		closeArticles();
		if ( was ) return;
		button.setAttribute( 'aria-expanded', 'true' );
		var at = button.closest( '[data-prb-at]' );
		var panel = document.createElement( 'section' );
		panel.className = 'prb-comm prb-arts prb-art-panel';
		panel.setAttribute( 'aria-label', button.getAttribute( 'aria-label' ) );
		panel.textContent = '…';
		( button.closest( '.prb-row' ) || button.closest( '.prb-v' ) ).after( panel );
		api( 'articles?' + at.dataset.prbAt + '&v=' + encodeURIComponent( button.dataset.verse ) ).then( function ( d ) {
			panel.innerHTML = '<button type="button" class="prb-art-close">Close</button>' + d.html;
			addRemove( panel );
		} ).catch( function () {
			panel.innerHTML = '<button type="button" class="prb-art-close">Close</button><p>These could not be opened. Try again.</p>';
		} );
	}

	content.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( 'button' );
		if ( ! b ) return;
		if ( b.classList.contains( 'prb-art' ) ) openArticles( b );
		else if ( b.classList.contains( 'prb-art-off' ) ) setPassage( b.closest( 'li' ), ! b.closest( '.prb-art-gone' ) );
		else if ( b.classList.contains( 'prb-art-close' ) ) {
			var from = closeArticles( b.parentNode );
			if ( from ) from.focus();
		} else if ( b.classList.contains( 'prb-art-all' ) ) {
			b.previousElementSibling.querySelectorAll( 'li[hidden]' ).forEach( function ( li ) { li.hidden = false; } );
			b.remove();
		}
	} );

	root.addEventListener( 'click', function ( e ) {
		if ( e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ) return;
		var a = e.target.closest( 'a' );
		if ( ! a || ! root.contains( a ) ) return;
		if ( a.classList.contains( 'prb-pick-book' ) ) { e.preventDefault(); showChapters( a, e.detail === 0 ); return; }
		if ( ! isBible( a ) ) return;
		e.preventDefault();
		load( a.href, { focus: !! a.closest( '.prb-menu' ) } );
	} );

	/** On another page the keys are the reader's only while it is shown and nothing outside it has the focus. */
	function keysOurs( e ) {
		return ! cfg.embed || root.offsetParent !== null && ( e.target === document.body || root.contains( e.target ) );
	}

	/* ← and → turn the chapter (not while typing or with a menu open). */
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey ) return;
		if ( e.key !== 'ArrowLeft' && e.key !== 'ArrowRight' || ! keysOurs( e ) ) return;
		var t = e.target;
		if ( t && ( t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test( t.tagName ) ) ) return;
		if ( root.querySelector( 'details.prb-menu[open]' ) || document.querySelector( 'dialog[open]' ) ) return;
		var a = bar.querySelector( e.key === 'ArrowLeft' ? '[data-prb-prev]' : '[data-prb-next]' );
		if ( a ) { e.preventDefault(); load( a.href ); }
	} );

	if ( ! cfg.embed ) window.addEventListener( 'popstate', function () {
		load( location.href, { push: false, scroll: ! verseFromHash( location.hash ) } );
	} );

	/* ── Go to ────────────────────────────────────────────────────────────── */

	var hintTimer = null;
	var asked = 0;

	function goParams( form, q ) {
		var p = new URLSearchParams();
		p.set( 'q', q );
		[ 't', 'at', 'with', 'numbering' ].forEach( function ( k ) {
			var f = form.querySelector( '[name="' + k + '"]' );
			if ( f && f.value ) p.set( k, f.value );
		} );
		return p.toString();
	}

	function hint( form, text, kind, other ) {
		var p = form.querySelector( '.prb-go-hint' );
		p.className = 'prb-go-hint' + ( kind ? ' is-' + kind : '' );
		p.textContent = text || '';
		if ( other ) {
			var a = document.createElement( 'a' );
			a.href = other;
			a.textContent = ' ' + ( cfg.openThere || 'Open it there' ) + ' ›';
			p.appendChild( a );
		}
	}

	root.addEventListener( 'input', function ( e ) {
		if ( e.target.name !== 'go' ) return;
		var form = e.target.form;
		var q = e.target.value.trim();
		clearTimeout( hintTimer );
		if ( q.length < 2 ) { hint( form, '' ); return; }
		hintTimer = setTimeout( function () {
			var n = ++asked;
			api( 'goto?' + goParams( form, q ) ).then( function ( r ) {
				if ( n !== asked ) return;
				if ( r.ok ) hint( form, '↵ ' + r.label + ( r.note ? ' — ' + r.note : '' ), 'ok' );
				else hint( form, r.error, 'error', r.other );
			} ).catch( function () {} );
		}, 250 );
	} );

	root.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( ! form.classList.contains( 'prb-goto' ) ) return;
		e.preventDefault();
		var input = form.querySelector( '[name="go"]' );
		var q = input.value.trim();
		if ( ! q ) { input.focus(); return; }
		clearTimeout( hintTimer );
		api( 'goto?' + goParams( form, q ) ).then( function ( r ) {
			if ( ! r.ok ) { hint( form, r.error, 'error', r.other ); input.focus(); return; }
			input.value = '';
			load( r.url, { verse: r.v1 ? [ r.v1, r.v2 ] : null } );
		} ).catch( function () { form.submit(); } );
	} );

	/* "/" puts the cursor in Go to, as on many reading sites. */
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || ! keysOurs( e ) ) return;
		var t = e.target;
		if ( t && ( t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test( t.tagName ) ) ) return;
		var input = bar.querySelector( '[name="go"]' );
		if ( input ) { e.preventDefault(); input.focus(); }
	} );

	/* ── on arrival ───────────────────────────────────────────────────────── */

	progress.draw( root );
	addRemove( content );
	if ( ! cfg.embed ) history.replaceState( { prb: 1 }, '', location.href );
	var v = ! cfg.embed && verseFromHash( location.hash );
	if ( v ) {
		var el = highlight( v[ 0 ], v[ 1 ] );
		if ( el ) setTimeout( function () { holdBar(); el.scrollIntoView( { block: 'start' } ); }, 0 );
	}
	var last = stored( LAST );
	if ( root.hasAttribute( 'data-prb-landing' ) && ( cfg.embed || ! location.search && ! location.hash ) && last && last.indexOf( cfg.home ) === 0 ) {
		load( last, { replace: true, scroll: false } );          // /bible/ reopens where the reader was
	} else if ( ! root.hasAttribute( 'data-prb-landing' ) && content.querySelector( '.prb-text, .prb-rows, .prb-cols' ) ) {
		store( LAST, location.origin + location.pathname + location.search );
	}
} )();
