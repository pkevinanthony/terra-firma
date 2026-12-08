/* global jQuery, wp, TFHero */
( function ( $ ) {
	'use strict';

	var $box = $( '#tf_hero' );
	if ( ! $box.length ) {
		return;
	}
	function dirtyPreview() { $box.find( '.tfh-preview-bar .description' ).addClass( 'is-stale' ); }

	/* Colour pickers and opacity sliders */
	function pickers( $scope ) {
		$scope.find( '.tfh-color' ).not( '.wp-color-picker' ).wpColorPicker( { change: dirtyPreview, clear: dirtyPreview } );
	}
	pickers( $box.find( '.tfh-sec' ).not( 'template' ) );
	$box.on( 'input', '.tfh-range input', function () {
		$( this ).next( 'output' ).text( Math.round( this.value * 100 ) + '%' );
	} );

	/* Video: a pasted link picks its own type */
	$box.on( 'input change', '#tfh-video', function () {
		var v = this.value, $t = $( '#tfh-vtype' );
		if ( /vimeo\.com\//i.test( v ) ) { $t.val( 'vimeo' ); }
		else if ( /youtu\.?be/i.test( v ) ) { $t.val( 'youtube' ); }
		else if ( /^https?:\/\/.+\.(mp4|webm|mov)(\?|$)/i.test( v ) ) { $t.val( 'file' ); }
	} );

	/* Picture from the Media Library */
	var frame;
	$box.on( 'click', '.tfh-pick', function ( e ) {
		e.preventDefault();
		if ( ! frame ) {
			frame = wp.media( { title: TFHero.choose, button: { text: TFHero.use }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON();
				$( '#tfh-poster' ).val( a.url ).trigger( 'change' );
			} );
		}
		frame.open();
	} );
	$box.on( 'change', '#tfh-poster', function () {
		var $t = $box.find( '.tfh-pic-thumb' ).empty();
		if ( this.value ) { $( '<img alt="">' ).attr( 'src', this.value ).appendTo( $t ); }
	} );

	/* Height: show the fixed height box and header field only when they apply */
	function heightMode() {
		var m = $( '#tfh-hmode' ).val();
		$box.find( '.tfh-fixed' ).toggle( m === 'fixed' );
		$box.find( '.tfh-for-full' ).toggle( m === 'fullscreen' );
	}
	$box.on( 'change', '#tfh-hmode', heightMode );
	heightMode();

	/* Text, buttons and shapes */
	var $list = $box.find( '.tfh-layers' );
	function renumber() {
		$list.children( '.tfh-layer' ).each( function ( i ) {
			$( this ).find( '[name^="tn[layers]["]' ).each( function () {
				this.name = this.name.replace( /^tn\[layers\]\[[^\]]+\]/, 'tn[layers][' + i + ']' );
			} );
		} );
	}
	function buttonLook( $layer ) {
		var own = ! $.trim( $layer.find( '.tfh-btnclass' ).val() || '' );
		$layer.find( '.tfh-own' ).toggle( own );
	}
	$list.children( '.tfh-layer[data-type="button"]' ).each( function () { buttonLook( $( this ) ); } );
	$box.on( 'input', '.tfh-btnclass', function () { buttonLook( $( this ).closest( '.tfh-layer' ) ); } );
	$box.on( 'input', '.tfh-html', function () {
		$( this ).closest( '.tfh-layer' ).find( '.tfh-sum' ).text( this.value.replace( /\s+/g, ' ' ).slice( 0, 60 ) );
	} );

	$box.on( 'click', '.tfh-toggle', function () {
		var $l = $( this ).closest( '.tfh-layer' ), $b = $l.find( '.tfh-layer-body' ), open = $b.prop( 'hidden' );
		$b.prop( 'hidden', ! open );
		$( this ).attr( 'aria-expanded', open ? 'true' : 'false' );
		$l.toggleClass( 'is-open', open );
	} );
	$box.on( 'click', '.tfh-up', function () {
		var $l = $( this ).closest( '.tfh-layer' );
		$l.prev( '.tfh-layer' ).before( $l );
		renumber(); dirtyPreview();
	} );
	$box.on( 'click', '.tfh-down', function () {
		var $l = $( this ).closest( '.tfh-layer' );
		$l.next( '.tfh-layer' ).after( $l );
		renumber(); dirtyPreview();
	} );
	$box.on( 'click', '.tfh-del', function () {
		if ( window.confirm( TFHero.remove ) ) {
			$( this ).closest( '.tfh-layer' ).remove();
			renumber(); dirtyPreview();
		}
	} );
	$box.on( 'click', '[data-add]', function () {
		var html = $box.find( 'template.tfh-tpl[data-type="' + $( this ).data( 'add' ) + '"]' ).html();
		var $l = $( html.replace( /__i__/g, String( $list.children().length ) ) ).appendTo( $list );
		pickers( $l );
		if ( $l.data( 'type' ) === 'button' ) { buttonLook( $l ); }
		$l.find( '.tfh-toggle' ).trigger( 'click' );
		$l.find( 'textarea, input[type="text"]' ).first().trigger( 'focus' );
		renumber(); dirtyPreview();
	} );
	$box.on( 'input change', 'input, select, textarea', dirtyPreview );

	/* Live preview at each screen size */
	var $stage = $box.find( '.tfh-stage' ), $frame = $stage.find( 'iframe' ), dev = 0;
	function fit() {
		if ( ! $frame.length ) { return; }
		var w = TFHero.widths[ dev ], avail = $stage.width(), s = Math.min( 1, avail / w ), h = Math.round( ( dev === 3 ? 700 : 620 ) );
		$frame.css( { width: w + 'px', height: Math.round( h / s ) + 'px', transform: 'scale(' + s + ')' } );
		$stage.css( 'height', h + 'px' );
	}
	$box.on( 'click', '.tfh-devices button', function () {
		dev = $( this ).data( 'i' );
		$box.find( '.tfh-devices button' ).removeClass( 'is-active' ).attr( 'aria-pressed', 'false' );
		$( this ).addClass( 'is-active' ).attr( 'aria-pressed', 'true' );
		fit();
	} );
	$( window ).on( 'resize', fit );
	fit();

	/* Copy the shortcode */
	$( document ).on( 'click', '.tfh-copy', function () {
		var $b = $( this ), text = $b.data( 'copy' );
		var done = function () { $b.text( TFHero.copied ); };
		if ( navigator.clipboard ) { navigator.clipboard.writeText( text ).then( done ); } else { done(); }
	} );
} )( jQuery );
