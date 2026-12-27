/* Shrinks phone photos before sending, so uploads work on slow mobile data. */
( function () {
	'use strict';
	var T = window.trpfText || {};

	function shrink( file ) {
		return new Promise( function ( done ) {
			if ( ! /^image\//.test( file.type ) || file.size < 600 * 1024 || ! window.DataTransfer || ! HTMLCanvasElement.prototype.toBlob ) {
				return done( file );
			}
			var img = new Image(), url = URL.createObjectURL( file );
			img.onerror = function () { URL.revokeObjectURL( url ); done( file ); };
			img.onload = function () {
				var k = Math.min( 1, 1800 / Math.max( img.naturalWidth, img.naturalHeight ) ), c = document.createElement( 'canvas' );
				c.width = Math.max( 1, Math.round( img.naturalWidth * k ) );
				c.height = Math.max( 1, Math.round( img.naturalHeight * k ) );
				var x = c.getContext( '2d' );
				x.fillStyle = '#fff';
				x.fillRect( 0, 0, c.width, c.height );
				x.drawImage( img, 0, 0, c.width, c.height );
				URL.revokeObjectURL( url );
				c.toBlob( function ( b ) {
					done( b && b.size < file.size ? new File( [ b ], file.name.replace( /\.\w+$/, '' ) + '.jpg', { type: 'image/jpeg' } ) : file );
				}, 'image/jpeg', 0.82 );
			};
			img.src = url;
		} );
	}

	document.addEventListener( 'submit', function ( e ) {
		var f = e.target;
		if ( ! f.classList || ! f.classList.contains( 'trpf-form' ) ) { return; }
		e.preventDefault();
		if ( f.dataset.busy ) { return; }
		var input = f.querySelector( 'input[type=file]' ), msg = f.querySelector( '.trpf-js' ), btn = f.querySelector( 'button[type=submit]' ), label = btn.textContent;
		function fail( t ) { msg.textContent = t; msg.hidden = false; btn.textContent = label; delete f.dataset.busy; btn.removeAttribute( 'aria-disabled' ); }
		msg.hidden = true;
		if ( ! input.files.length ) { return fail( T.none ); }
		f.dataset.busy = '1';
		btn.setAttribute( 'aria-disabled', 'true' );
		btn.textContent = T.sending;
		shrink( input.files[0] ).then( function ( file ) {
			if ( file.size > T.max ) { return fail( T.big ); }
			if ( file !== input.files[0] ) {
				var d = new DataTransfer();
				d.items.add( file );
				input.files = d.files;
			}
			HTMLFormElement.prototype.submit.call( f );
		} );
	} );

	// Coming back with the browser's Back button: make the form usable again.
	window.addEventListener( 'pageshow', function ( e ) {
		if ( e.persisted ) { location.reload(); }
	} );

	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest && e.target.closest( '.trpf-copy' );
		if ( ! b ) { return; }
		var t = b.dataset.copy, old = b.dataset.label || ( b.dataset.label = b.textContent );
		function ok() { b.textContent = T.copied; setTimeout( function () { b.textContent = old; }, 1800 ); }
		if ( navigator.clipboard && window.isSecureContext ) { navigator.clipboard.writeText( t ).then( ok, function () {} ); return; }
		var i = document.createElement( 'textarea' );
		i.value = t; i.style.position = 'fixed'; i.style.opacity = '0';
		document.body.appendChild( i ); i.select();
		try { if ( document.execCommand( 'copy' ) ) { ok(); } } catch ( x ) {} // eslint-disable-line no-empty
		i.remove(); b.focus();
	} );
}() );
