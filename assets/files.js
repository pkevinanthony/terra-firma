/* Terra Firma file manager. Talks to admin-ajax (action tf_fm) only. */
( function () {
	'use strict';
	var S = window.tfFiles;
	var root = document.getElementById( 'tf-fm' );
	if ( ! S || ! root ) {
		return;
	}
	var T = S.i18n;
	var $ = function ( sel, el ) { return ( el || root ).querySelector( sel ); };
	var $$ = function ( sel, el ) { return Array.prototype.slice.call( ( el || root ).querySelectorAll( sel ) ); };
	var tbody = $( '.tf-fm-table tbody' );
	var modal = document.getElementById( 'tf-fm-modal' );
	var state = { path: '', items: [], searching: false, editor: null, dirty: false, file: null };

	var esc = function ( s ) {
		return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } );
	};
	var size = function ( b ) {
		if ( b == null ) { return ''; }
		var u = [ 'B', 'KB', 'MB', 'GB' ], i = 0;
		while ( b >= 1024 && i < 3 ) { b /= 1024; i++; }
		return ( i ? b.toFixed( b < 10 ? 1 : 0 ) : b ) + ' ' + u[ i ];
	};
	var when = function ( t ) {
		var d = new Date( t * 1000 );
		return d.toLocaleDateString() + ' ' + d.toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } );
	};
	var icon = function ( it ) {
		if ( it.type === 'dir' ) { return '📁'; }
		var e = it.ext;
		if ( /^(jpe?g|png|gif|webp|avif|svg|ico)$/.test( e ) ) { return '🖼️'; }
		if ( /^(zip|gz|tar|wpress)$/.test( e ) ) { return '🗜️'; }
		if ( /^(php|js|css|html?|json|xml|scss|ts|jsx|tsx|twig)$/.test( e ) ) { return '📜'; }
		return '📄';
	};
	var status = function ( msg, bad ) {
		var el = $( '.tf-fm-status' );
		el.textContent = msg || '';
		el.classList.toggle( 'is-bad', !! bad );
	};

	function call( op, data ) {
		var body = new FormData();
		body.append( 'action', 'tf_fm' );
		body.append( 'nonce', S.nonce );
		body.append( 'op', op );
		Object.keys( data || {} ).forEach( function ( k ) {
			body.append( k, typeof data[ k ] === 'object' ? JSON.stringify( data[ k ] ) : data[ k ] );
		} );
		return fetch( S.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json().catch( function () { return { success: false, data: { message: 'HTTP ' + r.status } }; } ); } )
			.then( function ( r ) {
				if ( ! r.success ) {
					var m = ( r.data && r.data.message ) || 'Error';
					if ( r.data && r.data.locked ) { locked(); }
					var e = new Error( m );
					e.data = r.data && r.data.data;
					throw e;
				}
				return r.data;
			} );
	}

	function locked() {
		status( T.locked, true );
		$$( 'button, input' ).forEach( function ( b ) { b.disabled = true; } );
	}

	/* ---------- Listing ---------- */

	function crumbs( path ) {
		var nav = $( '.tf-fm-crumbs' ), parts = path ? path.split( '/' ) : [], acc = '';
		var html = '<a href="#" data-go="">' + esc( T.root ) + '</a>';
		parts.forEach( function ( p ) {
			acc = acc ? acc + '/' + p : p;
			html += '<span class="sep">/</span><a href="#" data-go="' + esc( acc ) + '">' + esc( p ) + '</a>';
		} );
		if ( state.searching ) { html += '<span class="sep">·</span><span class="tf-muted">' + esc( state.searching ) + '</span>'; }
		nav.innerHTML = html;
	}

	function load( path ) {
		status( '…' );
		state.searching = false;
		return call( 'list', { path: path } ).then( function ( d ) {
			state.path = d.path;
			state.items = d.items;
			try {
				var u = new URL( location.href );
				if ( d.path ) { u.searchParams.set( 'dir', d.path ); } else { u.searchParams.delete( 'dir' ); }
				u.hash = '';
				history.replaceState( null, '', u.toString() );
			} catch ( e ) {}
			render();
			status( '' );
		} ).catch( function ( e ) { status( e.message, true ); } );
	}

	function render() {
		crumbs( state.path );
		var rows = state.items.map( function ( it, i ) {
			var acts = [];
			if ( it.type === 'file' ) {
				acts.push( '<button data-a="open">' + ( S.canEdit && it.writable ? 'Edit' : 'View' ) + '</button>' );
				acts.push( '<button data-a="dl">Download</button>' );
				if ( it.ext === 'zip' && ! S.readOnly ) { acts.push( '<button data-a="unzip">Unzip</button>' ); }
			}
			if ( ! S.readOnly ) {
				acts.push( '<button data-a="rename">Rename</button>' );
				acts.push( '<button data-a="del" class="is-danger">Delete</button>' );
			}
			var shown = state.searching ? it.path : it.name;
			return '<tr data-i="' + i + '"><td class="tf-fm-cb"><input type="checkbox" class="tf-fm-pick" aria-label="Select ' + esc( it.name ) + '"></td>'
				+ '<td><div class="tf-fm-name"><span class="tf-fm-ico" aria-hidden="true">' + icon( it ) + '</span>'
				+ ( it.type === 'dir' ? '<a href="#" data-a="cd">' + esc( shown ) + '</a>' : '<button type="button" class="tf-fm-open" data-a="open">' + esc( shown ) + '</button>' )
				+ ( it.critical ? ' <span class="tf-fm-pill">critical</span>' : '' ) + ( it.link ? ' <span class="tf-muted tf-small">↪ link</span>' : '' ) + '</div></td>'
				+ '<td class="tf-fm-hide">' + ( it.type === 'dir' ? '—' : size( it.size ) ) + '</td>'
				+ '<td class="tf-fm-hide">' + when( it.modified ) + '</td>'
				+ '<td class="tf-fm-hide"><code>' + esc( it.perms ) + '</code>' + ( it.writable ? '' : ' <span class="tf-muted tf-small">read-only</span>' ) + '</td>'
				+ '<td class="tf-fm-acts">' + acts.join( '' ) + '</td></tr>';
		} );
		tbody.innerHTML = rows.length ? rows.join( '' ) : '<tr><td colspan="6" class="tf-muted" style="padding:24px">' + esc( state.searching ? 'No matches.' : T.empty ) + '</td></tr>';
		$( '.tf-fm-all' ).checked = false;
		selection();
	}

	function picked() {
		return $$( '.tf-fm-pick:checked' ).map( function ( c ) { return state.items[ +c.closest( 'tr' ).dataset.i ]; } );
	}

	function selection() {
		var n = picked().length;
		$( '.tf-fm-sel' ).hidden = ! n;
		$( '.tf-fm-count' ).textContent = n + ' selected';
		$$( 'tbody tr' ).forEach( function ( tr ) { var c = $( '.tf-fm-pick', tr ); tr.classList.toggle( 'is-sel', !! ( c && c.checked ) ); } );
	}

	/* ---------- Actions ---------- */

	function confirmDelete( items ) {
		var crit = items.some( function ( it ) { return it.critical; } );
		var names = items.slice( 0, 8 ).map( function ( it ) { return '• ' + it.path; } ).join( '\n' ) + ( items.length > 8 ? '\n…' : '' );
		return window.confirm( ( crit ? T.critical + '\n\n' : '' ) + T.confirmDel + '\n\n' + names );
	}

	function act( a, it ) {
		if ( a === 'cd' ) { return load( it.path ); }
		if ( a === 'open' ) { return openFile( it ); }
		if ( a === 'dl' ) { return download( [ it.path ] ); }
		if ( a === 'unzip' ) {
			status( '…' );
			return call( 'unzip', { path: it.path } ).then( function ( r ) { status( 'Extracted to ' + r.path ); reload(); } ).catch( function ( e ) { status( e.message, true ); } );
		}
		if ( a === 'rename' ) {
			var n = window.prompt( T.renameTo, it.name );
			if ( ! n || n === it.name ) { return; }
			if ( it.critical && ! window.confirm( T.critical ) ) { return; }
			return call( 'rename', { path: it.path, name: n } ).then( function () { reload(); } ).catch( function ( e ) { status( e.message, true ); } );
		}
		if ( a === 'del' ) {
			if ( ! confirmDelete( [ it ] ) ) { return; }
			return call( 'delete', { paths: [ it.path ] } ).then( function ( r ) { done( r ); } ).catch( function ( e ) { status( e.message, true ); } );
		}
	}

	function done( r ) {
		var msg = ( r.done ? r.done.length : 0 ) + ' done';
		if ( r.failed && r.failed.length ) { msg += ', failed: ' + r.failed.join( ', ' ); }
		status( msg, r.failed && r.failed.length );
		reload();
	}

	function reload() {
		return state.searching ? search( state.searching ) : load( state.path );
	}

	function download( paths ) {
		var u = S.download + '?action=tf_fm_download&_wpnonce=' + encodeURIComponent( S.dlNonce ) + '&paths=' + encodeURIComponent( JSON.stringify( paths ) );
		window.location.href = u;
	}

	function search( q ) {
		status( '…' );
		return call( 'search', { path: state.path, q: q } ).then( function ( d ) {
			state.searching = q;
			state.items = d.items;
			render();
			status( d.items.length + ' found' + ( d.truncated ? ' (first ' + d.items.length + ')' : '' ) );
		} ).catch( function ( e ) { status( e.message, true ); } );
	}

	function bulk( a ) {
		var items = picked(), paths = items.map( function ( it ) { return it.path; } );
		if ( ! paths.length ) { return; }
		if ( a === 'download' ) { return download( paths ); }
		if ( a === 'delete' ) {
			if ( ! confirmDelete( items ) ) { return; }
			return call( 'delete', { paths: paths } ).then( done ).catch( function ( e ) { status( e.message, true ); } );
		}
		if ( a === 'move' || a === 'copy' ) {
			var dest = window.prompt( a === 'move' ? T.moveTo : T.copyTo, state.path );
			if ( dest === null ) { return; }
			return call( a, { paths: paths, dest: dest } ).then( done ).catch( function ( e ) { status( e.message, true ); } );
		}
		if ( a === 'zip' ) {
			var name = window.prompt( T.zipName, ( items.length === 1 ? items[ 0 ].name : 'archive' ) + '.zip' );
			if ( ! name ) { return; }
			return call( 'zip', { paths: paths, path: state.path, name: name } ).then( function ( r ) { status( 'Created ' + r.name ); reload(); } ).catch( function ( e ) { status( e.message, true ); } );
		}
	}

	/* ---------- Upload ---------- */

	function upload( files ) {
		files = Array.prototype.slice.call( files || [] );
		if ( ! files.length || S.readOnly ) { return; }
		var i = 0, ok = 0, bad = [];
		var next = function () {
			if ( i >= files.length ) {
				status( ok + ' uploaded' + ( bad.length ? '; failed: ' + bad.join( '; ' ) : '' ), bad.length );
				return reload();
			}
			var f = files[ i++ ];
			if ( f.size > S.maxUp ) { bad.push( f.name + ' ' + T.tooBig ); return next(); }
			status( 'Uploading ' + f.name + ' (' + i + '/' + files.length + ')…' );
			var fd = new FormData();
			fd.append( 'action', 'tf_fm_upload' );
			fd.append( 'nonce', S.nonce );
			fd.append( 'path', state.path );
			fd.append( 'file', f );
			fetch( S.ajax, { method: 'POST', credentials: 'same-origin', body: fd } ).then( function ( r ) { return r.json(); } ).then( function ( r ) {
				if ( r.success ) { ok++; } else { bad.push( f.name + ': ' + ( ( r.data && r.data.message ) || 'error' ) ); }
				next();
			} ).catch( function () { bad.push( f.name ); next(); } );
		};
		next();
	}

	/* ---------- Modal: editor, image, trash, activity ---------- */

	function openModal( title, sub, bodyHtml, actionsHtml ) {
		$( '#tf-fm-modal-title', modal ).textContent = title;
		$( '.tf-fm-modal-sub', modal ).textContent = sub || '';
		$( '.tf-fm-dialog-body', modal ).innerHTML = bodyHtml || '';
		$( '.tf-fm-modal-actions', modal ).innerHTML = actionsHtml || '';
		modal.hidden = false;
		document.body.style.overflow = 'hidden';
	}

	function closeModal( force ) {
		if ( ! force && state.dirty && ! window.confirm( T.unsaved ) ) { return; }
		modal.hidden = true;
		document.body.style.overflow = '';
		state.editor = null;
		state.dirty = false;
		state.file = null;
	}

	function mode( ext ) {
		return {
			php: 'application/x-httpd-php', phtml: 'application/x-httpd-php', inc: 'application/x-httpd-php',
			css: 'text/css', scss: 'text/x-scss', less: 'text/x-less',
			js: 'text/javascript', mjs: 'text/javascript', jsx: 'text/jsx', ts: 'text/typescript',
			json: 'application/json', html: 'text/html', htm: 'text/html', twig: 'text/html',
			xml: 'application/xml', svg: 'application/xml', md: 'text/x-markdown', sql: 'text/x-sql',
			yml: 'text/x-yaml', yaml: 'text/x-yaml', sh: 'text/x-sh', htaccess: 'text/plain'
		}[ ext ] || 'text/plain';
	}

	function openFile( it ) {
		if ( /^(jpe?g|png|gif|webp|avif|ico)$/.test( it.ext ) ) {
			var src = S.download + '?action=tf_fm_download&inline=1&_wpnonce=' + encodeURIComponent( S.dlNonce ) + '&path=' + encodeURIComponent( it.path );
			state.file = { path: it.path, editable: false };
			return openModal( it.name, size( it.size ) + ' · ' + it.path, '<img alt="" src="' + esc( src ) + '">', '<button class="tf-btn tf-btn-sm" data-m="dl">Download</button>' );
		}
		status( '…' );
		call( 'read', { path: it.path } ).then( function ( f ) {
			status( '' );
			state.file = f;
			if ( f.content === null ) {
				return openModal( f.name, size( f.size ) + ' · ' + f.path, '<p style="padding:24px">' + esc( f.reason ) + '</p>', '<button class="tf-btn tf-btn-sm" data-m="dl">Download</button>' );
			}
			var editable = !! f.editable;
			var vers = ( f.versions || [] ).length;
			openModal(
				f.name,
				f.path + ' · ' + size( f.size ) + ( editable ? '' : ' · read-only' ) + ( f.critical ? ' · ' + T.critical : '' ),
				'<div class="tf-fm-lint" hidden></div><textarea id="tf-fm-code" aria-label="File content"></textarea>',
				( vers ? '<button class="tf-btn tf-btn-sm" data-m="versions">Earlier versions (' + vers + ')</button>' : '' )
					+ '<button class="tf-btn tf-btn-sm" data-m="dl">Download</button>'
					+ ( editable ? '<button class="tf-btn tf-btn-sm tf-btn-primary" data-m="save">Save</button>' : '' )
			);
			var ta = document.getElementById( 'tf-fm-code' );
			ta.value = f.content;
			if ( S.cm && window.wp && wp.codeEditor ) {
				var cfg = JSON.parse( JSON.stringify( S.cm ) );
				cfg.codemirror = Object.assign( {}, cfg.codemirror || {}, { mode: mode( f.ext || ( f.name === '.htaccess' ? 'htaccess' : '' ) ), readOnly: ! editable, lint: false, gutters: [ 'CodeMirror-linenumbers' ] } );
				var ed = wp.codeEditor.initialize( ta, cfg ).codemirror;
				state.editor = ed;
				ed.on( 'change', function () { state.dirty = true; } );
				ed.setOption( 'extraKeys', { 'Ctrl-S': save, 'Cmd-S': save } );
				setTimeout( function () { ed.refresh(); ed.focus(); }, 30 );
			} else {
				ta.style.cssText = 'width:100%;height:70vh;font-family:monospace;border:0;padding:12px;box-sizing:border-box';
				ta.readOnly = ! editable;
				ta.addEventListener( 'input', function () { state.dirty = true; } );
			}
		} ).catch( function ( e ) { status( e.message, true ); } );
	}

	function content() {
		return state.editor ? state.editor.getValue() : document.getElementById( 'tf-fm-code' ).value;
	}

	function save() {
		var f = state.file;
		if ( ! f || ! f.editable ) { return; }
		var lint = $( '.tf-fm-lint', modal );
		var btn = $( '[data-m="save"]', modal );
		if ( btn ) { btn.disabled = true; btn.textContent = '…'; }
		call( 'save', { path: f.path, content: content(), mtime: f.modified } ).then( function ( info ) {
			f.modified = info.modified;
			state.dirty = false;
			lint.hidden = true;
			$( '.tf-fm-modal-sub', modal ).textContent = f.path + ' · ' + size( info.size ) + ' · ' + T.saved + ' ' + new Date().toLocaleTimeString();
			reload();
		} ).catch( function ( e ) {
			lint.hidden = false;
			lint.textContent = e.message;
			if ( e.data && e.data.line && state.editor ) {
				state.editor.setCursor( e.data.line - 1, 0 );
				state.editor.focus();
			}
		} ).then( function () {
			if ( btn ) { btn.disabled = false; btn.textContent = 'Save'; }
		} );
	}

	function versions() {
		var f = state.file;
		var html = '<div style="padding:16px 18px"><table class="tf-table"><thead><tr><th>Saved</th><th>Size</th><th></th></tr></thead><tbody>'
			+ f.versions.map( function ( v ) { return '<tr><td>' + when( v.saved ) + '</td><td>' + size( v.size ) + '</td><td style="text-align:right"><button class="tf-btn tf-btn-xs" data-ver="' + esc( v.id ) + '">Load into editor</button></td></tr>'; } ).join( '' )
			+ '</tbody></table></div>';
		var keep = $( '.tf-fm-dialog-body', modal );
		var box = document.createElement( 'div' );
		box.innerHTML = html;
		keep.insertBefore( box, keep.firstChild );
		box.addEventListener( 'click', function ( e ) {
			var id = e.target.getAttribute( 'data-ver' );
			if ( ! id || ! window.confirm( T.restoreVer ) ) { return; }
			call( 'version', { path: f.path, id: id } ).then( function ( r ) {
				if ( state.editor ) { state.editor.setValue( r.content ); } else { document.getElementById( 'tf-fm-code' ).value = r.content; }
				state.dirty = true;
				box.remove();
			} ).catch( function ( err ) { window.alert( err.message ); } );
		} );
	}

	function trash() {
		call( 'trash' ).then( function ( d ) {
			var rows = d.items.map( function ( t ) {
				return '<tr><td>' + ( t.dir ? '📁 ' : '📄 ' ) + esc( t.path ) + '</td><td>' + when( t.time ) + '</td><td style="text-align:right">' + ( S.readOnly ? '' : '<button class="tf-btn tf-btn-xs" data-restore="' + esc( t.id ) + '">Restore</button>' ) + '</td></tr>';
			} );
			openModal( 'Trash', 'Deleted files are kept for ' + d.days + ' days, then removed for good.',
				'<div style="padding:8px 0"><table class="tf-table"><thead><tr><th>Item</th><th>Deleted</th><th></th></tr></thead><tbody>' + ( rows.join( '' ) || '<tr><td colspan="3" class="tf-muted">Trash is empty.</td></tr>' ) + '</tbody></table></div>',
				d.items.length && ! S.readOnly ? '<button class="tf-btn tf-btn-sm tf-btn-danger" data-m="empty">Empty Trash</button>' : '' );
		} ).catch( function ( e ) { status( e.message, true ); } );
	}

	function activity() {
		call( 'activity' ).then( function ( d ) {
			var rows = d.items.map( function ( a ) {
				return '<tr><td style="white-space:nowrap">' + when( a.t ) + '</td><td>' + esc( a.user ) + '</td><td><strong>' + esc( a.action ) + '</strong></td><td style="word-break:break-all">' + esc( a.path ) + ( a.detail ? ' <span class="tf-muted">' + esc( a.detail ) + '</span>' : '' ) + '</td><td class="tf-muted">' + esc( a.ip ) + '</td></tr>';
			} );
			openModal( 'Activity', 'Every unlock, view, change and download in the file manager (newest first).',
				'<div style="padding:8px 0"><table class="tf-table"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>File</th><th>IP</th></tr></thead><tbody>' + ( rows.join( '' ) || '<tr><td colspan="5" class="tf-muted">Nothing yet.</td></tr>' ) + '</tbody></table></div>' );
		} ).catch( function ( e ) { status( e.message, true ); } );
	}

	/* ---------- Wiring ---------- */

	root.addEventListener( 'click', function ( e ) {
		var go = e.target.closest( '[data-go]' );
		if ( go ) { e.preventDefault(); return load( go.getAttribute( 'data-go' ) ); }
		var a = e.target.closest( '[data-a]' );
		if ( a ) {
			e.preventDefault();
			return act( a.getAttribute( 'data-a' ), state.items[ +a.closest( 'tr' ).dataset.i ] );
		}
		var b = e.target.closest( '[data-act]' );
		if ( ! b ) { return; }
		var k = b.getAttribute( 'data-act' );
		if ( k === 'up' ) { return load( state.path.split( '/' ).slice( 0, -1 ).join( '/' ) ); }
		if ( k === 'newdir' || k === 'newfile' ) {
			var n = window.prompt( k === 'newdir' ? T.newFolder : T.newFile );
			if ( ! n ) { return; }
			return call( k, { path: state.path, name: n } ).then( function ( r ) { reload(); if ( k === 'newfile' ) { openFile( r ); } } ).catch( function ( err ) { status( err.message, true ); } );
		}
		if ( k === 'trash' ) { return trash(); }
		if ( k === 'activity' ) { return activity(); }
		bulk( k );
	} );
	root.addEventListener( 'change', function ( e ) {
		if ( e.target.classList.contains( 'tf-fm-all' ) ) {
			$$( '.tf-fm-pick' ).forEach( function ( c ) { c.checked = e.target.checked; } );
		}
		if ( e.target.classList.contains( 'tf-fm-upload' ) ) {
			upload( e.target.files );
			e.target.value = '';
		}
		selection();
	} );
	$( '.tf-fm-search' ).addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		var q = $( 'input', e.currentTarget ).value.trim();
		return q ? search( q ) : load( state.path );
	} );

	modal.addEventListener( 'click', function ( e ) {
		if ( e.target === modal || e.target.closest( '.tf-fm-close' ) ) { return closeModal(); }
		var m = e.target.closest( '[data-m]' );
		var r = e.target.closest( '[data-restore]' );
		if ( r ) {
			return call( 'restore', { id: r.getAttribute( 'data-restore' ) } ).then( function ( info ) { status( 'Restored ' + info.path ); trash(); reload(); } ).catch( function ( err ) { window.alert( err.message ); } );
		}
		if ( ! m ) { return; }
		var k = m.getAttribute( 'data-m' );
		if ( k === 'save' ) { return save(); }
		if ( k === 'dl' && state.file ) { return download( [ state.file.path ] ); }
		if ( k === 'versions' ) { return versions(); }
		if ( k === 'empty' && window.confirm( T.emptyTrash ) ) {
			return call( 'empty_trash' ).then( function () { trash(); } ).catch( function ( err ) { window.alert( err.message ); } );
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' && ! modal.hidden ) { closeModal(); }
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( state.dirty ) { e.preventDefault(); e.returnValue = ''; }
	} );

	// Drag files onto the page to upload.
	if ( ! S.readOnly ) {
		var drop = $( '.tf-fm-drop' ), depth = 0;
		document.addEventListener( 'dragenter', function ( e ) { if ( e.dataTransfer && Array.prototype.indexOf.call( e.dataTransfer.types, 'Files' ) > -1 ) { depth++; drop.hidden = false; } } );
		document.addEventListener( 'dragleave', function () { if ( --depth <= 0 ) { depth = 0; drop.hidden = true; } } );
		document.addEventListener( 'dragover', function ( e ) { e.preventDefault(); } );
		document.addEventListener( 'drop', function ( e ) { e.preventDefault(); depth = 0; drop.hidden = true; upload( e.dataTransfer.files ); } );
	}
	if ( S.readOnly ) { $$( '.tf-fm-write' ).forEach( function ( el ) { el.hidden = true; } ); }

	// Countdown to the automatic lock.
	var timer = $( '.tf-fm-timer' );
	var tick = function () {
		var left = S.until - Math.floor( Date.now() / 1000 );
		if ( left <= 0 ) { timer.textContent = ''; return locked(); }
		timer.textContent = 'Locks in ' + Math.floor( left / 60 ) + ':' + ( '0' + ( left % 60 ) ).slice( -2 );
		setTimeout( tick, 1000 );
	};
	tick();

	var start = '';
	try { start = new URL( location.href ).searchParams.get( 'dir' ) || ''; } catch ( e ) {}
	load( start ).then( function () {
		if ( start && state.path !== start ) { load( '' ); }
	} );
}() );
