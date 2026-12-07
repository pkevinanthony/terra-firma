/* global TF, jQuery */
( function ( $ ) {
	'use strict';

	var $app = $( '.tf-app' );
	if ( ! $app.length || typeof TF === 'undefined' ) {
		return;
	}
	var t = TF.i18n;
	function fmt( s, v ) { return String( s ).replace( '%s', v ); }

	function post( data ) {
		data.nonce = TF.nonce;
		return $.post( TF.ajax, data );
	}

	/* ---------------- Toast ---------------- */
	var $toast = $app.find( '.tf-toast' );
	var toastTimer;
	function toast( text, undo, isError ) {
		clearTimeout( toastTimer );
		$toast.find( '.tf-toast-text' ).text( text );
		$toast.toggleClass( 'is-error', !! isError );
		var $u = $toast.find( '.tf-toast-undo' );
		$u.off( 'click' );
		if ( undo ) {
			$u.prop( 'hidden', false ).text( t.undo ).on( 'click', function () { undo(); $toast.prop( 'hidden', true ); } );
		} else {
			$u.prop( 'hidden', true );
		}
		$toast.prop( 'hidden', false );
		toastTimer = setTimeout( function () { $toast.prop( 'hidden', true ); }, 6000 );
	}
	function fail( xhr ) {
		var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
		toast( msg || t.error, null, true );
	}

	/* ---------------- Search ---------------- */
	var $search = $app.find( '.tf-search' );
	var onModules = !! $app.find( '.tf-modules' ).length;
	$( document ).on( 'keydown', function ( e ) {
		var tag = ( e.target.tagName || '' ).toLowerCase();
		if ( e.key === '/' && ! e.metaKey && ! e.ctrlKey && tag !== 'input' && tag !== 'textarea' && tag !== 'select' && ! e.target.isContentEditable ) {
			e.preventDefault();
			$search.trigger( 'focus' );
		}
		if ( e.key === 'Escape' && ! $drawer.prop( 'hidden' ) ) {
			closeDrawer();
		}
	} );
	if ( ! onModules ) {
		$search.on( 'keydown', function ( e ) {
			if ( e.key === 'Enter' && this.value.trim() ) {
				window.location = $( this ).data( 'target' ) + '&q=' + encodeURIComponent( this.value.trim() );
			}
		} );
	}

	/* ---------------- Module list filtering ---------------- */
	var state = { cat: '', filter: 'all', q: '' };
	var $rows = $app.find( '.tf-row-module' );

	function matches( $r, ignoreFilter ) {
		var d = $r.data();
		if ( state.cat && d.cat !== state.cat ) { return false; }
		if ( state.q && String( $r.attr( 'data-search' ) ).indexOf( state.q ) === -1 ) { return false; }
		if ( ignoreFilter ) { return true; }
		var on = $r.attr( 'data-on' ) === '1';
		switch ( state.filter ) {
			case 'on': return on;
			case 'off': return ! on;
			case 'risky': return $r.attr( 'data-risky' ) === '1';
			case 'recent': return $r.attr( 'data-recent' ) === '1';
		}
		return true;
	}

	function applyFilter() {
		var shown = 0;
		var counts = { all: 0, on: 0, off: 0, risky: 0, recent: 0 };
		$rows.each( function () {
			var $r = $( this );
			if ( matches( $r, true ) ) {
				counts.all++;
				counts[ $r.attr( 'data-on' ) === '1' ? 'on' : 'off' ]++;
				if ( $r.attr( 'data-risky' ) === '1' ) { counts.risky++; }
				if ( $r.attr( 'data-recent' ) === '1' ) { counts.recent++; }
			}
			var ok = matches( $r, false );
			$r.toggleClass( 'is-hidden', ! ok );
			shown += ok ? 1 : 0;
		} );
		$app.find( '.tf-chip' ).each( function () {
			$( this ).find( '.tf-chip-n' ).text( counts[ $( this ).data( 'filter' ) ] );
		} );
		$app.find( '.tf-nomatch' ).prop( 'hidden', shown > 0 );
	}

	if ( onModules ) {
		var params = new URLSearchParams( window.location.search );
		if ( params.get( 'q' ) ) {
			state.q = params.get( 'q' ).toLowerCase();
			$search.val( params.get( 'q' ) );
		}
		$search.on( 'input', function () {
			state.q = this.value.trim().toLowerCase();
			if ( state.q ) {
				state.cat = '';
				$app.find( '.tf-cat' ).removeClass( 'is-active' ).filter( '[data-cat=""]' ).addClass( 'is-active' );
			}
			applyFilter();
		} );
		$app.on( 'click', '.tf-cat', function () {
			state.cat = $( this ).data( 'cat' ) || '';
			$app.find( '.tf-cat' ).removeClass( 'is-active' ).removeAttr( 'aria-current' );
			$( this ).addClass( 'is-active' ).attr( 'aria-current', 'true' );
			applyFilter();
		} );
		$app.on( 'click', '.tf-chip', function () {
			state.filter = $( this ).data( 'filter' );
			$app.find( '.tf-chip' ).removeClass( 'is-active' ).attr( 'aria-pressed', 'false' );
			$( this ).addClass( 'is-active' ).attr( 'aria-pressed', 'true' );
			applyFilter();
		} );
		applyFilter();
	}

	/* ---------------- Switches ---------------- */
	function setRowState( $row, on ) {
		$row.attr( 'data-on', on ? '1' : '0' );
		$row.find( '.tf-switch' ).attr( 'aria-checked', on ? 'true' : 'false' );
		$row.addClass( 'is-flash' );
		setTimeout( function () { $row.removeClass( 'is-flash' ); }, 1200 );
		applyFilter();
	}

	function toggle( $row, on, confirmed ) {
		var $sw = $row.find( '.tf-switch' ).addClass( 'is-busy' );
		var title = $row.find( '.tf-module-title' ).text();
		return post( { action: 'tf_toggle_module', module: $row.data( 'id' ), enabled: on ? 1 : 0, confirmed: confirmed ? 1 : 0 } )
			.done( function ( r ) {
				setRowState( $row, r.data.enabled );
				toast( fmt( r.data.enabled ? t.on : t.off, title ), function () {
					toggle( $row, ! r.data.enabled, true );
				} );
			} )
			.fail( fail )
			.always( function () { $sw.removeClass( 'is-busy' ); } );
	}

	$app.on( 'click', '.tf-switch', function () {
		var $row = $( this ).closest( '.tf-row-module' );
		var turningOn = $( this ).attr( 'aria-checked' ) !== 'true';
		if ( turningOn && $row.attr( 'data-risky' ) === '1' ) {
			openDrawer( $row, true );
			return;
		}
		toggle( $row, turningOn, false );
	} );

	/* ---------------- Drawer ---------------- */
	var $drawer = $app.find( '.tf-drawer' );
	var $overlay = $app.find( '.tf-overlay' );
	var current = null; // { $row, node, backup, enabling, dirty }
	var lastFocus = null;

	function openDrawer( $row, enabling ) {
		if ( current ) { closeDrawer( true ); }
		var node = $row.find( '.tf-settings-src' )[ 0 ];
		if ( ! node ) { return; }
		lastFocus = document.activeElement;
		current = { $row: $row, node: node, backup: node.cloneNode( true ), enabling: !! enabling, dirty: false };
		var isOn = $row.attr( 'data-on' ) === '1';
		if ( ! isOn ) { current.enabling = true; }

		$drawer.find( '.tf-drawer-cat' ).text( $row.data( 'cat-label' ) );
		$drawer.find( '#tf-drawer-title' ).text( $row.find( '.tf-module-title' ).text() );
		$drawer.find( '.tf-drawer-desc' ).html( $row.find( '.tf-module-desc' ).html() );
		$drawer.find( '.tf-drawer-msg' ).text( '' );
		$drawer.find( '.tf-drawer-body' ).empty().append( node );
		node.hidden = false;
		$drawer.toggleClass( 'is-wide', $row.attr( 'data-wide' ) === '1' );
		$( document ).trigger( 'tf:drawer-open', [ $row.data( 'id' ), node ] );

		var $save = $drawer.find( '.tf-drawer-save' ).text( current.enabling ? t.saveOn : t.save );
		var $confirm = $( node ).find( '.tf-confirm' );
		$confirm.toggle( current.enabling );
		$save.prop( 'disabled', current.enabling && $confirm.length > 0 );

		if ( $.fn.sortable ) {
			$( node ).find( '.tf-sortable' ).sortable( { handle: '.tf-handle', axis: 'y', update: function () { if ( current ) { current.dirty = true; } } } );
		}
		$overlay.prop( 'hidden', false );
		$drawer.prop( 'hidden', false );
		$drawer.find( '.tf-drawer-close' ).trigger( 'focus' );
		if ( history.replaceState ) { history.replaceState( null, '', '#module-' + $row.data( 'id' ) ); }
	}

	function closeDrawer( force, saved ) {
		if ( ! current ) { return; }
		if ( ! force && ! saved && current.dirty && ! window.confirm( t.unsaved ) ) { return; }
		var $src = current.$row;
		if ( saved ) {
			current.node.hidden = true;
			$src.append( current.node );
		} else {
			current.backup.hidden = true;
			$( current.node ).remove();
			$src.append( current.backup );
		}
		current = null;
		$drawer.prop( 'hidden', true );
		$overlay.prop( 'hidden', true );
		if ( history.replaceState ) { history.replaceState( null, '', window.location.pathname + window.location.search ); }
		if ( lastFocus ) { $( lastFocus ).trigger( 'focus' ); }
	}

	$app.on( 'click', '.tf-open', function () { openDrawer( $( this ).closest( '.tf-row-module' ), false ); } );
	$app.on( 'click', '.tf-drawer-close, .tf-drawer-cancel', function () { closeDrawer( false ); } );
	$overlay.on( 'click', function () { closeDrawer( false ); } );
	$drawer.on( 'input change', 'input, select, textarea', function () {
		if ( current && ! $( this ).hasClass( 'tf-confirm-box' ) ) { current.dirty = true; }
	} );
	$drawer.on( 'change', '.tf-confirm-box', function () {
		$drawer.find( '.tf-drawer-save' ).prop( 'disabled', ! this.checked );
	} );
	$drawer.on( 'click', '.tf-copy', function () {
		var $b = $( this );
		var text = $b.data( 'copy' );
		var done = function () { $b.text( t.copied ); };
		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( text ).then( done );
		} else {
			var $tmp = $( '<textarea>' ).val( text ).appendTo( 'body' ).trigger( 'select' );
			document.execCommand( 'copy' );
			$tmp.remove();
			done();
		}
	} );

	$drawer.on( 'click', '.tf-drawer-save', function () {
		if ( ! current ) { return; }
		var $btn = $( this ).prop( 'disabled', true );
		var form = $( current.node ).find( '.tf-module-form' )[ 0 ];
		var data = new FormData( form );
		data.append( 'action', 'tf_save_module' );
		data.append( 'module', current.$row.data( 'id' ) );
		data.append( 'nonce', TF.nonce );
		if ( current.enabling ) {
			data.append( 'enable', '1' );
			data.append( 'confirmed', $( current.node ).find( '.tf-confirm-box' ).is( ':checked' ) ? '1' : '' );
		}
		var $row = current.$row;
		var title = $row.find( '.tf-module-title' ).text();
		$.ajax( { url: TF.ajax, method: 'POST', data: data, processData: false, contentType: false } )
			.done( function ( r ) {
				var reload = $row.data( 'id' ) === 'admin_menu_organizer' || $row.data( 'id' ) === 'wider_admin_menu';
				// Password fields never echo back; clear what was typed.
				$( current.node ).find( 'input[type="password"]' ).val( '' );
				closeDrawer( true, true );
				setRowState( $row, r.data.enabled );
				toast( fmt( t.saved, title ) );
				if ( reload ) { window.location.reload(); }
			} )
			.fail( function ( xhr ) {
				var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
				$drawer.find( '.tf-drawer-msg' ).text( msg || t.error );
			} )
			.always( function () { $btn.prop( 'disabled', false ); } );
	} );

	// Keep keyboard focus inside the open drawer.
	$drawer.on( 'keydown', function ( e ) {
		if ( e.key !== 'Tab' ) { return; }
		var $f = $drawer.find( 'a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select, textarea' ).filter( ':visible' );
		if ( ! $f.length ) { return; }
		var first = $f[ 0 ], last = $f[ $f.length - 1 ];
		if ( e.shiftKey && document.activeElement === first ) { e.preventDefault(); last.focus(); }
		else if ( ! e.shiftKey && document.activeElement === last ) { e.preventDefault(); first.focus(); }
	} );

	// Open a module from a link like #module-change_login_url.
	if ( onModules && /^#module-[a-z0-9_]+$/.test( window.location.hash ) ) {
		var $target = $( window.location.hash );
		if ( $target.length ) {
			setTimeout( function () {
				if ( $target.find( '.tf-settings-src' ).length && ( $target.find( '.tf-open' ).length || $target.attr( 'data-risky' ) === '1' ) ) {
					openDrawer( $target, false );
				} else {
					$target[ 0 ].scrollIntoView( { block: 'center' } );
					$target.addClass( 'is-flash' );
				}
			}, 50 );
		}
	}

	/* ---------------- Repeater rows ---------------- */
	$( document ).on( 'click', '.tf-rep-add', function () {
		var $btn = $( this );
		var $f = $btn.closest( '.tf-field' );
		var next = parseInt( $btn.attr( 'data-next' ), 10 ) || 0;
		$f.find( '.tf-repeater tbody' ).append( $f.find( 'template.tf-rep-tpl' ).html().replace( /__i__/g, String( next ) ) );
		$btn.attr( 'data-next', next + 1 );
		if ( current ) { current.dirty = true; }
	} );
	$( document ).on( 'click', '.tf-rep-del', function () {
		$( this ).closest( 'tr' ).remove();
		if ( current ) { current.dirty = true; }
	} );

	/* ---------------- Overview quick fixes ---------------- */
	$app.on( 'click', '.tf-fix', function () {
		var $b = $( this );
		var msg = $b.data( 'confirm' );
		if ( msg && ! window.confirm( msg ) ) { return; }
		$b.prop( 'disabled', true );
		post( { action: 'tf_quick_fix', fix: $b.data( 'fix' ) } )
			.done( function () { window.location.reload(); } )
			.fail( function ( xhr ) { $b.prop( 'disabled', false ); fail( xhr ); } );
	} );

	/* Image fields: Media Library picker, direct upload, paste a URL. */
	function setImage( $box, url ) {
		var $input = $box.find( '.tf-image-url' );
		$input.val( url || '' ).trigger( 'input' ).trigger( 'change' );
		var $prev = $box.find( '.tf-image-preview' ).empty().toggleClass( 'is-empty', ! url );
		if ( url ) { $( '<img alt="">' ).attr( 'src', url ).appendTo( $prev ); } else { $prev.text( t.noImage ); }
		$box.find( '.tf-image-remove' ).prop( 'hidden', ! url );
	}
	$( document ).on( 'click', '.tf-image-library', function ( e ) {
		e.preventDefault();
		var $box = $( this ).closest( '.tf-image' );
		if ( ! window.wp || ! wp.media ) { $box.find( '.tf-image-manual' ).prop( 'open', true ); return; }
		var frame = $box.data( 'frame' );
		if ( ! frame ) {
			// The library frame also has an “Upload files” tab.
			frame = wp.media( { title: $box.data( 'title' ) || '', button: { text: t.useImage }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON();
				setImage( $box, a.url );
			} );
			$box.data( 'frame', frame );
		}
		frame.open();
	} );
	$( document ).on( 'click', '.tf-image-upload', function ( e ) {
		e.preventDefault();
		$( this ).closest( '.tf-image' ).find( '.tf-image-file' ).trigger( 'click' );
	} );
	$( document ).on( 'change', '.tf-image-file', function () {
		var file = this.files && this.files[0], $box = $( this ).closest( '.tf-image' ), $st = $box.find( '.tf-image-status' ), input = this;
		if ( ! file ) { return; }
		var fd = new FormData();
		fd.append( 'action', 'tf_upload_image' ); fd.append( 'nonce', TF.nonce ); fd.append( 'file', file );
		$st.removeClass( 'is-error' ).text( t.uploading );
		$box.find( 'button' ).prop( 'disabled', true );
		$.ajax( { url: TF.ajax, method: 'POST', data: fd, processData: false, contentType: false } )
			.done( function ( r ) {
				if ( r && r.success ) { setImage( $box, r.data.url ); $st.text( '' ); return; }
				$st.addClass( 'is-error' ).text( ( r && r.data && r.data.message ) || t.error );
			} )
			.fail( function ( x ) { $st.addClass( 'is-error' ).text( ( x.responseJSON && x.responseJSON.data && x.responseJSON.data.message ) || t.error ); } )
			.always( function () { $box.find( 'button' ).prop( 'disabled', false ); input.value = ''; } );
	} );
	$( document ).on( 'click', '.tf-image-remove', function ( e ) {
		e.preventDefault();
		setImage( $( this ).closest( '.tf-image' ), '' );
	} );
	$( document ).on( 'change', '.tf-image-url', function () {
		var $box = $( this ).closest( '.tf-image' ), url = $.trim( this.value );
		var $prev = $box.find( '.tf-image-preview' ).empty().toggleClass( 'is-empty', ! url );
		if ( url ) { $( '<img alt="">' ).attr( 'src', url ).appendTo( $prev ); } else { $prev.text( t.noImage ); }
		$box.find( '.tf-image-remove' ).prop( 'hidden', ! url );
	} );
} )( jQuery );
