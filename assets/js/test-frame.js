/**
 * Form Studio test mode. Runs only in the builder's Test tab, inside its
 * frame: every submission goes through the form script, and the report of
 * what a real submission would have done is passed up to the builder.
 */
( function () {
	'use strict';

	var C = window.fstudioTest || {};
	if ( ! window.FormStudio || window.parent === window || ! C.origin ) {
		return;
	}

	// Classic (non-AJAX) forms are sent with AJAX here, so the builder gets the report.
	window.FormStudio.on( 'needsAjax', function () {
		return true;
	} );

	// The form is ready (this runs at the end of the page); the theme's images and fonts may still be loading.
	window.parent.postMessage( { type: 'fstudio-test-ready' }, C.origin );

	document.addEventListener( 'formstudio:submitted', function ( e ) {
		var data = e.detail || {};
		window.parent.postMessage( { type: 'fstudio-test', report: data.test || null }, C.origin );
	} );
}() );
