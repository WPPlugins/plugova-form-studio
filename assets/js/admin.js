/* Form Studio admin helpers: click-to-copy and the import file name. */
( function ( $ ) {
	'use strict';

	var L = window.fstudioAdmin || { copied: 'Copied!' };

	$( document ).on( 'click', '.fs-copy', function ( e ) {
		e.preventDefault();
		var $el = $( this );
		var text = $el.data( 'copy' ) || $el.text();
		if ( ! navigator.clipboard ) {
			window.prompt( '', text );
			return;
		}
		navigator.clipboard.writeText( text ).then( function () {
			$el.addClass( 'is-copied' ).attr( 'title', L.copied );
			setTimeout( function () {
				$el.removeClass( 'is-copied' );
			}, 1400 );
		} );
	} );

	$( document ).on( 'change', '.fs-dropzone input[type="file"]', function () {
		var name = this.files && this.files[ 0 ] ? this.files[ 0 ].name : '';
		if ( name ) {
			$( this ).siblings( '.fs-dropzone-text' ).text( name );
		}
	} );
}( jQuery ) );
