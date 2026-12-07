/* Terra Firma — Login & Admin Theme studio: template gallery, accent swatches, live preview. */
( function ( $ ) {
	'use strict';

	var timer = null;
	var view = 'login';

	function form() {
		return $( '.tf-drawer .tf-module-form[data-module="brand_theme"]' );
	}

	function val( $f, key ) {
		var $el = $f.find( '[name$="[' + key + ']"]' );
		if ( ! $el.length ) { return null; }
		if ( $el.is( ':radio' ) ) { return $el.filter( ':checked' ).val() || ''; }
		if ( $el.is( ':checkbox' ) ) { return $el.filter( ':checkbox' ).is( ':checked' ) ? '1' : '0'; }
		return $el.last().val();
	}

	function url( $f ) {
		var $p = $f.find( '.tfb-preview' );
		var base = $p.data( view === 'admin' ? 'admin' : 'login' );
		var q = {
			tpl: val( $f, 'template' ),
			accent: val( $f, 'accent' ),
			logo: val( $f, 'logo' ),
			logo_alt: val( $f, 'logo_alt' ),
			bg: val( $f, 'bg' ),
			heading: val( $f, 'heading' ),
			tagline: val( $f, 'tagline' ),
			font: val( $f, 'font' ),
			lw: val( $f, 'logo_width' ),
			ld: val( $f, 'logo_dark' ),
			ml: val( $f, 'menu_logo' ),
			af: val( $f, 'admin_font' ),
			v: Date.now()
		};
		var parts = [];
		$.each( q, function ( k, v ) {
			if ( v !== null && v !== undefined ) { parts.push( k + '=' + encodeURIComponent( v ) ); }
		} );
		return base + ( base.indexOf( '?' ) > -1 ? '&' : '?' ) + parts.join( '&' );
	}

	function fit( $f ) {
		var $frame = $f.find( '.tfb-frame' );
		var w = $frame.width();
		if ( ! w ) { return; }
		var vw = view === 'admin' ? 1440 : 1280;
		var s = w / vw;
		$frame.css( 'height', Math.round( 820 * s ) + 'px' );
		$frame.find( 'iframe' ).css( { width: vw + 'px', height: '820px', transform: 'scale(' + s + ')' } );
	}

	function refresh( now ) {
		clearTimeout( timer );
		timer = setTimeout( function () {
			var $f = form();
			if ( ! $f.length ) { return; }
			var $frame = $f.find( '.tfb-frame' ).addClass( 'is-loading' );
			var iframe = $frame.find( 'iframe' )[ 0 ];
			iframe.onload = function () { $frame.removeClass( 'is-loading' ); };
			iframe.src = url( $f );
			fit( $f );
		}, now ? 0 : 450 );
	}

	$( document ).on( 'tf:drawer-open', function ( e, id ) {
		if ( id !== 'brand_theme' ) { return; }
		view = 'login';
		form().find( '.tfb-tab' ).removeClass( 'is-on' ).filter( '[data-view="login"]' ).addClass( 'is-on' );
		setTimeout( function () { refresh( true ); }, 60 );
	} );

	$( window ).on( 'resize', function () { var $f = form(); if ( $f.length ) { fit( $f ); } } );

	// Gallery.
	$( document ).on( 'change', '.tf-drawer .tfb-card input', function () {
		var $g = $( this ).closest( '.tfb-gallery' );
		$g.find( '.tfb-card' ).removeClass( 'is-on' );
		$( this ).closest( '.tfb-card' ).addClass( 'is-on' );
		var ac = $( this ).closest( '.tfb-card' ).data( 'accent' );
		form().find( '.tfb-sw-auto span' ).css( 'background', ac );
		refresh( true );
	} );

	// Accent swatches.
	function setAccent( $box, c ) {
		$box.find( '.tfb-accent-val' ).val( c ).trigger( 'change' );
		$box.find( '.tfb-sw' ).removeClass( 'is-on' );
		if ( ! c ) {
			$box.find( '.tfb-sw-auto' ).addClass( 'is-on' );
		} else {
			var $m = $box.find( '.tfb-sw[data-c="' + c.toLowerCase() + '"]' );
			( $m.length ? $m : $box.find( '.tfb-sw-pick' ) ).addClass( 'is-on' );
		}
	}
	$( document ).on( 'click', '.tf-drawer .tfb-sw[data-c]', function () {
		setAccent( $( this ).closest( '.tfb-accent' ), String( $( this ).data( 'c' ) || '' ) );
	} );
	$( document ).on( 'input change', '.tf-drawer .tfb-sw-pick input', function ( e ) {
		e.stopPropagation();
		setAccent( $( this ).closest( '.tfb-accent' ), this.value );
	} );

	// Tabs.
	$( document ).on( 'click', '.tf-drawer .tfb-tab', function () {
		view = $( this ).data( 'view' );
		$( this ).addClass( 'is-on' ).siblings( '.tfb-tab' ).removeClass( 'is-on' );
		refresh( true );
	} );

	// Any other change re-renders the preview.
	$( document ).on( 'input change', '.tf-drawer .tf-module-form[data-module="brand_theme"] :input', function ( e ) {
		if ( $( e.target ).closest( '.tfb-gallery, .tfb-sw-pick' ).length ) { return; }
		refresh( e.type === 'change' );
	} );
} )( jQuery );
