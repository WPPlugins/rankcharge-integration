( function () {
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target && e.target.closest ? e.target.closest( '.rc-copy' ) : null;
		if ( ! btn ) {
			return;
		}
		e.preventDefault();
		var el = document.querySelector( btn.getAttribute( 'data-copy-target' ) );
		if ( ! el ) {
			return;
		}
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( el.value || '' );
		}
		var old = btn.textContent;
		btn.textContent = btn.getAttribute( 'data-copied-label' ) || old;
		setTimeout( function () {
			btn.textContent = old;
		}, 1200 );
	} );

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		var question = form && form.getAttribute ? form.getAttribute( 'data-confirm' ) : null;
		if ( question && ! window.confirm( question ) ) {
			e.preventDefault();
		}
	} );
} )();
