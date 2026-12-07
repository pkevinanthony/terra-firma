/* global TFSEO, jQuery, wp */
/**
 * Terra Firma SEO editor panel: live search preview, character counters,
 * content score (mirrors includes/seo/class-tf-seo-analyzer.php) and AI buttons.
 */
( function ( $ ) {
	'use strict';
	var $box = $( '.tf-seo' );
	if ( ! $box.length || typeof TFSEO === 'undefined' ) {
		return;
	}
	var t = TFSEO.i18n;

	/* ---------------- Reading the post ---------------- */
	function blockEditor() {
		return window.wp && wp.data && wp.data.select && wp.data.select( 'core/editor' ) && typeof wp.data.select( 'core/editor' ).getEditedPostContent === 'function';
	}
	function post() {
		if ( blockEditor() ) {
			var ed = wp.data.select( 'core/editor' );
			return {
				title: ed.getEditedPostAttribute( 'title' ) || '',
				content: ed.getEditedPostContent() || '',
				slug: ed.getEditedPostAttribute( 'slug' ) || '',
				excerpt: ed.getEditedPostAttribute( 'excerpt' ) || ''
			};
		}
		var content = '';
		if ( window.tinymce && tinymce.get( 'content' ) && ! tinymce.get( 'content' ).isHidden() ) {
			content = tinymce.get( 'content' ).getContent();
		} else {
			content = $( '#content' ).val() || '';
		}
		return {
			title: $( '#title' ).val() || '',
			content: content,
			slug: $( '#post_name' ).val() || ( $( '#editable-post-name-full' ).text() || '' ),
			excerpt: $( '#excerpt' ).val() || ''
		};
	}

	function strip( html ) {
		var d = document.createElement( 'div' );
		d.innerHTML = String( html ).replace( /<!--[\s\S]*?-->/g, ' ' );
		return ( d.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}
	function trimText( text, max ) {
		if ( text.length <= max ) { return text; }
		var cut = text.slice( 0, max );
		var sp = cut.lastIndexOf( ' ' );
		return ( sp > 0 ? cut.slice( 0, sp ) : cut ).replace( /[\s,.;:-]+$/, '' ) + '…';
	}
	function render( tpl, p ) {
		var sep = TFSEO.sep;
		var out = String( tpl )
			.split( '%title%' ).join( p.title )
			.split( '%sitename%' ).join( TFSEO.siteName )
			.split( '%sep%' ).join( sep )
			.split( '%year%' ).join( String( new Date().getFullYear() ) )
			.replace( /%[a-z]+%/g, '' );
		var q = sep.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
		out = out.replace( new RegExp( '\\s*(' + q + '\\s*){2,}', 'g' ), ' ' + sep + ' ' );
		out = out.replace( new RegExp( '^\\s*' + q + '\\s*|\\s*' + q + '\\s*$', 'g' ), '' );
		return out.replace( /\s{2,}/g, ' ' ).trim();
	}

	/* ---------------- Analysis (keep in step with the PHP analyzer) ---------------- */
	function analyze( d ) {
		var html = d.content, text = strip( html );
		var words = text ? text.split( /\s+/ ) : [];
		var wc = words.length;
		var kw = ( d.keyword.split( ',' )[ 0 ] || '' ).trim().toLowerCase();
		var lower = text.toLowerCase();
		var title = d.title, desc = d.description;
		var tl = title.length, dl = desc.length;
		var checks = [];
		function add( id, w, status, msg ) { checks.push( { id: id, weight: w, status: status, message: msg } ); }
		var headings = html.match( /<h[2-4][^>]*>[\s\S]*?<\/h[2-4]>/gi ) || [];

		if ( ! kw ) {
			add( 'kw_set', 10, 'fail', 'Set a focus keyword to get keyword checks.' );
		} else {
			var tpos = title.toLowerCase().indexOf( kw );
			add( 'kw_title', 10, tpos > -1 ? 'pass' : 'fail', tpos > -1 ? 'Focus keyword is in the SEO title.' : 'Add the focus keyword to the SEO title.' );
			if ( tpos > -1 ) {
				var early = tpos <= Math.max( 10, Math.floor( tl * 0.5 ) );
				add( 'kw_title_start', 3, early ? 'pass' : 'warn', early ? 'Focus keyword appears early in the title.' : 'Move the focus keyword closer to the start of the title.' );
			}
			var inDesc = desc.toLowerCase().indexOf( kw ) > -1;
			add( 'kw_desc', 6, inDesc ? 'pass' : 'fail', inDesc ? 'Focus keyword is in the meta description.' : 'Use the focus keyword in the meta description.' );
			var slugKw = kw.normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' );
			var inSlug = slugKw && d.slug.indexOf( slugKw ) > -1;
			add( 'kw_slug', 5, inSlug ? 'pass' : 'warn', inSlug ? 'Focus keyword is in the URL.' : 'Include the focus keyword in the URL slug.' );
			var intro = lower.slice( 0, Math.max( 300, Math.floor( lower.length * 0.1 ) ) );
			var inIntro = intro.indexOf( kw ) > -1;
			add( 'kw_intro', 6, inIntro ? 'pass' : 'warn', inIntro ? 'Focus keyword appears in the introduction.' : 'Mention the focus keyword in the first paragraph.' );
			var inSub = headings.some( function ( h ) { return strip( h ).toLowerCase().indexOf( kw ) > -1; } );
			add( 'kw_subheading', 5, inSub ? 'pass' : 'warn', inSub ? 'Focus keyword is used in a subheading.' : 'Use the focus keyword in at least one subheading (H2–H4).' );
			var count = wc ? lower.split( kw ).length - 1 : 0;
			var kwWords = Math.max( 1, kw.split( /\s+/ ).length );
			var density = wc ? Math.round( count * kwWords / wc * 10000 ) / 100 : 0;
			if ( density < 0.5 ) {
				add( 'kw_density', 5, 'warn', 'Keyword density is ' + density + '% — aim for 0.5–2.5%.' );
			} else if ( density > 2.5 ) {
				add( 'kw_density', 5, 'fail', 'Keyword density is ' + density + '% — that reads as stuffing. Aim for 0.5–2.5%.' );
			} else {
				add( 'kw_density', 5, 'pass', 'Keyword density is ' + density + '%.' );
			}
			var more = d.keyword.toLowerCase().split( ',' ).map( function ( k ) { return k.trim(); } ).filter( Boolean ).slice( 1, 5 );
			if ( more.length ) {
				var missing = more.filter( function ( k ) { return lower.indexOf( k ) === -1 && ( title + ' ' + desc ).toLowerCase().indexOf( k ) === -1; } );
				add( 'kw_related', 3, missing.length ? 'warn' : 'pass', missing.length ? 'Related keywords not used yet: ' + missing.join( ', ' ) + '.' : 'All related keywords are used.' );
			}
		}

		if ( tl < 30 ) {
			add( 'title_len', 8, tl ? 'warn' : 'fail', 'SEO title is ' + tl + ' characters — aim for 30–60.' );
		} else if ( tl > 60 ) {
			add( 'title_len', 8, 'warn', 'SEO title is ' + tl + ' characters and may be cut off in search results.' );
		} else {
			add( 'title_len', 8, 'pass', 'SEO title length is good (' + tl + ' characters).' );
		}
		if ( ! dl ) {
			add( 'desc_len', 8, 'fail', 'Write a meta description (120–158 characters).' );
		} else if ( dl < 120 || dl > 158 ) {
			add( 'desc_len', 8, 'warn', 'Meta description is ' + dl + ' characters — aim for 120–158.' );
		} else {
			add( 'desc_len', 8, 'pass', 'Meta description length is good (' + dl + ' characters).' );
		}

		if ( wc < 300 ) {
			add( 'length', 8, 'fail', 'Only ' + wc + ' words. Pages under 300 words rarely rank.' );
		} else if ( wc < 600 ) {
			add( 'length', 8, 'warn', wc + ' words. 600+ words tends to do better for competitive topics.' );
		} else {
			add( 'length', 8, 'pass', wc + ' words — good length.' );
		}

		var internal = 0, external = 0, m, re = /<a\s[^>]*href=["']([^"']+)["']/gi;
		while ( ( m = re.exec( html ) ) ) {
			var href = m[ 1 ];
			if ( /^(https?:)?\/\//i.test( href ) ) {
				var host = '';
				try { host = new URL( href, TFSEO.home ).hostname; } catch ( e ) {}
				if ( host && host.toLowerCase() === TFSEO.host.toLowerCase() ) { internal++; } else { external++; }
			} else if ( href && href[ 0 ] !== '#' && ! /^(mailto|tel):/i.test( href ) ) {
				internal++;
			}
		}
		add( 'internal_links', 5, internal ? 'pass' : 'warn', internal ? internal + ' internal link' + ( internal > 1 ? 's.' : '.' ) : 'Add a link to another page on your site.' );
		add( 'external_links', 3, external ? 'pass' : 'warn', external ? external + ' outbound link' + ( external > 1 ? 's.' : '.' ) : 'Link to a helpful outside source.' );

		var imgs = html.match( /<img\s[^>]*>/gi ) || [];
		var noAlt = imgs.filter( function ( tag ) { return ! /\salt=["'][^"']+["']/i.test( tag ); } ).length;
		if ( ! imgs.length ) {
			add( 'images', 4, 'warn', 'Add at least one image.' );
		} else if ( noAlt ) {
			add( 'images', 4, 'fail', noAlt + ( noAlt > 1 ? ' images are' : ' image is' ) + ' missing alt text.' );
		} else {
			add( 'images', 4, 'pass', 'All images have alt text.' );
		}

		if ( wc >= 300 && headings.length < Math.max( 1, Math.floor( wc / 300 ) ) ) {
			add( 'subheadings', 4, 'warn', 'Break the text up with more subheadings (about one every 300 words).' );
		} else {
			add( 'subheadings', 4, 'pass', 'Good use of subheadings.' );
		}

		var paras = html.match( /<p[^>]*>[\s\S]*?<\/p>/gi ) || html.split( /\n\s*\n/ );
		var longP = paras.filter( function ( p ) { var s = strip( p ); return s && s.split( /\s+/ ).length > 150; } ).length;
		add( 'paragraphs', 3, longP ? 'warn' : 'pass', longP ? longP + ( longP > 1 ? ' paragraphs are' : ' paragraph is' ) + ' over 150 words.' : 'Paragraphs are a comfortable length.' );

		var sentences = text.split( /(?<=[.!?])\s+/ ).filter( Boolean );
		var longS = sentences.filter( function ( s ) { return s.trim().split( /\s+/ ).length > 20; } ).length;
		var ratio = sentences.length ? longS / sentences.length : 0;
		add( 'sentences', 3, ratio > 0.25 ? 'warn' : 'pass', ratio > 0.25 ? Math.round( ratio * 100 ) + '% of sentences are over 20 words. Try to keep it under 25%.' : 'Sentence length is easy to read.' );

		var total = 0, got = 0;
		checks.forEach( function ( c ) { total += c.weight; got += c.status === 'pass' ? c.weight : ( c.status === 'warn' ? c.weight * 0.5 : 0 ); } );
		return { score: total ? Math.round( got / total * 100 ) : 0, checks: checks };
	}

	/* ---------------- UI updates ---------------- */
	var $title = $( '#tf_seo_title' ), $desc = $( '#tf_seo_desc' ), $kw = $( '#tf_seo_kw' );

	function update() {
		var p = post();
		var seoTitle = render( $title.val().trim() || TFSEO.template, p );
		var text = strip( p.content );
		var seoDesc = $desc.val().trim() || trimText( strip( p.excerpt ) || text, 155 );
		var slug = p.slug || '';

		$box.find( '.tf-seo-serp-url' ).text( TFSEO.home.replace( /^https?:\/\//, '' ).replace( /\/$/, '' ) + ( slug ? ' › ' + slug : '' ) );
		$box.find( '.tf-seo-serp-title' ).text( seoTitle.length > 60 ? seoTitle.slice( 0, 58 ) + '…' : seoTitle );
		$box.find( '.tf-seo-serp-desc' ).text( seoDesc.length > 158 ? seoDesc.slice( 0, 156 ) + '…' : seoDesc );
		$box.find( '.tf-seo-count' ).each( function () {
			var $c = $( this ), $f = $( '#' + $c.data( 'for' ) );
			var n = $c.data( 'for' ) === 'tf_seo_title' ? seoTitle.length : ( $desc.val().trim() ? $desc.val().trim().length : 0 );
			var min = +$c.data( 'min' ), max = +$c.data( 'max' );
			$c.text( n + ' / ' + max ).attr( 'class', 'tf-seo-count ' + ( n >= min && n <= max ? 'is-good' : ( n === 0 ? 'is-bad' : 'is-ok' ) ) );
			$f.toggleClass( 'tf-seo-long', n > max );
		} );

		if ( ! TFSEO.score ) { return; }
		var res = analyze( { title: seoTitle, description: $desc.val().trim(), keyword: $kw.val(), slug: slug, content: p.content } );
		var grade = res.score >= 80 ? 'good' : ( res.score >= 50 ? 'ok' : 'bad' );
		$box.find( '.tf-seo-score' ).attr( 'class', 'tf-seo-score is-' + grade ).attr( 'title', t[ grade ] );
		$box.find( '.tf-seo-score-n' ).text( res.score );
		var order = { fail: 0, warn: 1, pass: 2 };
		res.checks.sort( function ( a, b ) { return order[ a.status ] - order[ b.status ]; } );
		var issues = res.checks.filter( function ( c ) { return c.status !== 'pass'; } ).length;
		$box.find( '.tf-seo-issues' ).text( issues ? issues : '' ).toggle( issues > 0 );
		var $ul = $box.find( '.tf-seo-checks' ).empty();
		res.checks.forEach( function ( c ) {
			$( '<li>' ).addClass( 'is-' + c.status ).append( $( '<span class="tf-seo-dot" aria-hidden="true">' ) ).append( $( '<span>' ).text( c.message ) ).appendTo( $ul );
		} );
	}

	var timer;
	function schedule() { clearTimeout( timer ); timer = setTimeout( update, 250 ); }
	$box.on( 'input change', 'input, textarea', schedule );
	$( document ).on( 'input', '#title, #content, #post_name', schedule );
	if ( blockEditor() && wp.data.subscribe ) {
		var last = '';
		wp.data.subscribe( function () {
			var ed = wp.data.select( 'core/editor' );
			var sig = ( ed.getEditedPostAttribute( 'title' ) || '' ).length + ':' + ( ed.getEditedPostContent() || '' ).length + ':' + ( ed.getEditedPostAttribute( 'slug' ) || '' );
			if ( sig !== last ) { last = sig; schedule(); }
		} );
	}
	$( window ).on( 'load', function () {
		if ( window.tinymce && tinymce.get( 'content' ) ) { tinymce.get( 'content' ).on( 'keyup change', schedule ); }
	} );
	setTimeout( update, 400 );

	/* ---------------- Tabs ---------------- */
	$box.on( 'click', '.tf-seo-tab', function () {
		var tab = $( this ).data( 'tab' );
		$box.find( '.tf-seo-tab' ).removeClass( 'is-active' ).attr( 'aria-selected', 'false' );
		$( this ).addClass( 'is-active' ).attr( 'aria-selected', 'true' );
		$box.find( '.tf-seo-pane' ).removeClass( 'is-active' ).filter( '[data-pane="' + tab + '"]' ).addClass( 'is-active' );
	} );

	/* ---------------- Media picker ---------------- */
	var frame;
	$box.on( 'click', '.tf-seo-pick', function () {
		frame = frame || wp.media( { library: { type: 'image' }, multiple: false } );
		frame.off( 'select' ).on( 'select', function () {
			$( '#tf_seo_og_image' ).val( frame.state().get( 'selection' ).first().toJSON().url ).trigger( 'change' );
		} );
		frame.open();
	} );

	/* ---------------- AI ---------------- */
	$box.on( 'click', '.tf-seo-ai-btn', function () {
		var $b = $( this ), task = $b.data( 'task' ), p = post();
		var $out = $box.find( '.tf-seo-ai-out' ).empty().append( $( '<p class="tf-seo-thinking">' ).text( t.thinking ) );
		$box.find( '.tf-seo-ai-btn' ).prop( 'disabled', true );
		$.post( TFSEO.ajax, {
			action: 'tf_seo_ai',
			nonce: TFSEO.nonce,
			task: task,
			post_id: TFSEO.postId,
			title: p.title,
			content: p.content,
			keyword: $kw.val(),
			seo_title: $title.val(),
			seo_description: $desc.val()
		} ).done( function ( r ) {
			$out.empty();
			if ( ! r || ! r.success ) {
				$out.append( $( '<p class="tf-seo-err">' ).text( ( r && r.data && r.data.message ) || t.aiError ) );
				return;
			}
			if ( task === 'suggest' ) {
				( r.data.options || [] ).forEach( function ( o ) {
					var $o = $( '<div class="tf-seo-opt">' );
					$o.append( $( '<div class="tf-seo-opt-title">' ).text( o.title ) );
					$o.append( $( '<div class="tf-seo-opt-desc">' ).text( o.description ) );
					if ( o.focus_keyword ) { $o.append( $( '<div class="tf-seo-opt-kw">' ).text( 'Keyword: ' + o.focus_keyword ) ); }
					$( '<button type="button" class="button button-small">' ).text( t.use ).on( 'click', function () {
						$title.val( o.title );
						$desc.val( o.description );
						if ( o.focus_keyword && ! $kw.val() ) { $kw.val( o.focus_keyword ); }
						update();
					} ).appendTo( $o );
					$out.append( $o );
				} );
			} else {
				var $ul = $( '<ul class="tf-seo-review">' );
				( r.data.points || [] ).forEach( function ( pt ) { $( '<li>' ).text( pt ).appendTo( $ul ); } );
				$out.append( $ul );
			}
		} ).fail( function ( xhr ) {
			var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
			$out.empty().append( $( '<p class="tf-seo-err">' ).text( msg || t.aiError ) );
		} ).always( function () {
			$box.find( '.tf-seo-ai-btn' ).prop( 'disabled', false );
		} );
	} );
} )( jQuery );
