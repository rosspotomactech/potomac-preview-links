( function () {
	'use strict';

	document.addEventListener( 'click', function ( e ) {
		var target = e.target;
		if ( ! target || ! target.closest ) {
			return;
		}

		var revoke = target.closest( '.ptpl-revoke' );
		if ( revoke && window.ptplAdmin && ! window.confirm( window.ptplAdmin.confirmRevoke ) ) {
			e.preventDefault();
			return;
		}

		var button = target.closest( '.ptpl-copy' );
		if ( ! button ) {
			return;
		}
		var input = button.parentNode.querySelector( 'input' );
		if ( ! input ) {
			return;
		}

		var original = button.textContent;
		var done = function () {
			button.textContent = button.getAttribute( 'data-copied' ) || 'Copied';
			setTimeout( function () {
				button.textContent = original;
			}, 1500 );
		};
		var fallback = function () {
			input.select();
			try {
				if ( document.execCommand( 'copy' ) ) {
					done();
				}
			} catch ( err ) {
				// The field stays selected so the link can be copied manually.
			}
		};

		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( input.value ).then( done, fallback );
		} else {
			fallback();
		}
	} );

	document.addEventListener( 'focusin', function ( e ) {
		if ( e.target && e.target.classList && e.target.classList.contains( 'ptpl-url-input' ) ) {
			e.target.select();
		}
	} );
}() );
