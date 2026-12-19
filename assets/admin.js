/* Lean Mail settings: show the settings of the selected provider, and log options only when logging is on. */
( function () {
	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	each( document.querySelectorAll( 'form.lean-mail-form' ), function ( form ) {
		var select = form.querySelector( 'select[data-lean-mail-provider]' );
		var log = form.querySelector( '#lean-mail-log' );

		function update() {
			if ( select ) {
				each( form.querySelectorAll( '.lean-mail-provider' ), function ( section ) {
					section.classList.toggle( 'hidden', section.getAttribute( 'data-provider' ) !== select.value );
				} );
			}
			if ( log ) {
				each( form.querySelectorAll( '.lean-mail-log-option' ), function ( row ) {
					row.classList.toggle( 'hidden', ! log.checked );
				} );
			}
		}

		if ( select ) {
			select.addEventListener( 'change', update );
		}
		if ( log ) {
			log.addEventListener( 'change', update );
		}
		update();
	} );
}() );
