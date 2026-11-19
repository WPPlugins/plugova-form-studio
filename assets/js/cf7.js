/**
 * Form Studio for Contact Form 7 forms: go to the payment page when the form
 * takes a payment, otherwise redirect after sending; and a fresh reCAPTCHA
 * checkbox after every attempt (each answer can only be used once).
 * Contact Form 7 fires its events on the <form>; they bubble to the document.
 */
( function () {
	'use strict';

	// Google numbers auto-rendered widgets in page order.
	function widgetId( box ) {
		return Array.prototype.indexOf.call( document.querySelectorAll( '.g-recaptcha' ), box );
	}

	function payUrl( event ) {
		var r = event.detail && event.detail.apiResponse;
		return r && 'string' === typeof r.fstudio_pay_url && /^https:\/\//.test( r.fstudio_pay_url ) ? r.fstudio_pay_url : '';
	}

	document.addEventListener( 'wpcf7submit', function ( event ) {
		var form = event.target;
		var box = form && form.querySelector ? form.querySelector( '.fstudio-cf7-captcha .g-recaptcha' ) : null;
		if ( ! box || ! window.grecaptcha || ! window.grecaptcha.reset ) {
			return;
		}
		try {
			window.grecaptcha.reset( widgetId( box ) );
		} catch ( e ) {
			// Widget not rendered yet; nothing to reset.
		}
	} );

	// The payment page comes first, also when the notification email failed.
	function goPay( event ) {
		var url = payUrl( event );
		if ( url ) {
			window.location.href = url;
			return true;
		}
		return false;
	}

	document.addEventListener( 'wpcf7mailsent', function ( event ) {
		if ( goPay( event ) ) {
			return;
		}
		var form = event.target;
		var url = form && form.getAttribute ? form.getAttribute( 'data-fstudio-redirect' ) : '';
		if ( url ) {
			window.location.href = url;
		}
	} );

	document.addEventListener( 'wpcf7mailfailed', goPay );
}() );
