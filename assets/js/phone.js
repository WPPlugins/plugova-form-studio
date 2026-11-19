/**
 * Form Studio phone picker and country dropdown, for Form Studio and Contact Form 7 forms.
 *
 * Phone: <input type="tel" data-fs-phone-picker data-fs-default-country="in"> with a hidden
 * <input data-fs-phone-country> in the same field. The bundled intl-tel-input library adds the
 * flag and dial code; the hidden input receives the chosen country, and the server builds the
 * full number ("+91 98765 43210"), so it also works when this script does not run.
 *
 * Country: <select data-fs-country> becomes a searchable list with flags. The select stays in
 * the form and keeps the value, so submitting, validation and resetting work as before.
 */
( function () {
	'use strict';

	var cfg = window.fstudioPhone || {};
	var t = cfg.i18n || {};
	var uid = 0;

	function known( code ) {
		if ( ! code || ! window.intlTelInput || ! window.intlTelInput.getAllCountries ) {
			return false;
		}
		return window.intlTelInput.getAllCountries().some( function ( c ) {
			return c.iso2 === code;
		} );
	}

	// The visitor's country from their browser language ("en-IN" -> "in").
	function browserCountry() {
		var langs = navigator.languages && navigator.languages.length ? navigator.languages : [ navigator.language || '' ];
		for ( var i = 0; i < langs.length; i++ ) {
			var part = ( langs[ i ] || '' ).split( '-' )[ 1 ];
			if ( part && known( part.toLowerCase() ) ) {
				return part.toLowerCase();
			}
		}
		return '';
	}

	function fieldOf( el ) {
		return el.closest( '.fs-field, .wpcf7-form-control-wrap' ) || el.parentNode;
	}

	/* ------------------------------------------------------------------ Phone */

	function initPhone( input ) {
		if ( input.hasAttribute( 'data-fs-phone-ready' ) || ! window.intlTelInput ) {
			return;
		}
		input.setAttribute( 'data-fs-phone-ready', '1' );
		var hidden = fieldOf( input ).querySelector( '[data-fs-phone-country]' );
		var wanted = ( input.getAttribute( 'data-fs-default-country' ) || '' ).toLowerCase();
		var country = known( wanted ) ? wanted : ( browserCountry() || ( hidden && known( hidden.value ) ? hidden.value : '' ) || cfg.siteCountry || 'us' );
		var size = ( input.className.match( /\bfs-size-\w+/ ) || [ '' ] )[ 0 ];

		var iti = window.intlTelInput( input, {
			initialCountry: country,
			separateDialCode: true,
			countrySearch: true,
			strictMode: false,
			containerClass: ( 'fs-iti ' + size ).trim(),
			countryNameLocale: cfg.locale || 'en',
			uiTranslations: t.phone || {}
		} );

		function sync() {
			var c = iti.getSelectedCountry();
			if ( hidden && c && c.iso2 ) {
				hidden.value = c.iso2;
			}
		}
		input.addEventListener( 'countrychange', sync );
		sync();
	}

	/* ---------------------------------------------------------------- Country */

	function plain( s ) {
		return ( s || '' ).normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).toLowerCase();
	}

	function codeOf( option ) {
		return ( option.getAttribute( 'data-code' ) || option.value || '' ).toLowerCase();
	}

	function el( tag, cls ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		return e;
	}

	function flag( code ) {
		var f = el( 'span', 'iti__flag iti__' + code );
		f.setAttribute( 'aria-hidden', 'true' );
		return f;
	}

	function initCountry( select ) {
		if ( select.hasAttribute( 'data-fs-country-ready' ) ) {
			return;
		}
		select.setAttribute( 'data-fs-country-ready', '1' );
		var id = 'fs-csel-' + ( ++uid );

		var wrap = el( 'div', 'fs-csel' );
		select.parentNode.insertBefore( wrap, select );
		wrap.appendChild( select );
		select.classList.add( 'fs-csel-native' );
		select.tabIndex = -1;
		select.setAttribute( 'aria-hidden', 'true' );

		var btn = el( 'button', 'fs-csel-btn' );
		btn.type = 'button';
		btn.id = id + '-btn';
		btn.setAttribute( 'aria-haspopup', 'listbox' );
		btn.setAttribute( 'aria-expanded', 'false' );
		btn.setAttribute( 'aria-controls', id + '-list' );
		var label = select.id ? document.querySelector( 'label[for="' + select.id + '"]' ) : null;
		if ( label ) {
			label.htmlFor = btn.id;
			label.id = label.id || id + '-label';
			btn.setAttribute( 'aria-labelledby', label.id + ' ' + btn.id );
		}
		if ( select.required || 'true' === select.getAttribute( 'aria-required' ) ) {
			btn.setAttribute( 'aria-required', 'true' );
		}
		wrap.insertBefore( btn, select );

		var pop = el( 'div', 'fs-csel-pop' );
		pop.hidden = true;
		var search = el( 'input', 'fs-csel-search' );
		search.type = 'search';
		search.placeholder = t.search || 'Search';
		search.setAttribute( 'aria-label', t.search || 'Search' );
		search.setAttribute( 'aria-controls', id + '-list' );
		search.setAttribute( 'autocomplete', 'off' );
		var list = el( 'ul', 'fs-csel-list' );
		list.id = id + '-list';
		list.setAttribute( 'role', 'listbox' );
		list.setAttribute( 'aria-label', t.countries || 'Countries' );
		var empty = el( 'div', 'fs-csel-empty' );
		empty.textContent = t.noResults || 'No results found';
		empty.hidden = true;
		pop.appendChild( search );
		pop.appendChild( list );
		pop.appendChild( empty );
		wrap.appendChild( pop );

		var items = [];
		Array.prototype.forEach.call( select.options, function ( option, index ) {
			if ( '' === option.value ) {
				return; // The placeholder is the button text, not a choice.
			}
			var li = el( 'li' );
			li.id = id + '-o' + index;
			li.setAttribute( 'role', 'option' );
			li.setAttribute( 'data-index', index );
			li.appendChild( flag( codeOf( option ) ) );
			var name = el( 'span', 'fs-csel-name' );
			name.textContent = option.text;
			li.appendChild( name );
			list.appendChild( li );
			items.push( { li: li, index: index, text: plain( option.text ) } );
		} );

		var active = -1;
		function visible() {
			return items.filter( function ( it ) {
				return ! it.li.hidden;
			} );
		}
		function setActive( i ) {
			var shown = visible();
			items.forEach( function ( it ) {
				it.li.classList.remove( 'is-active' );
			} );
			if ( ! shown.length ) {
				active = -1;
				search.removeAttribute( 'aria-activedescendant' );
				return;
			}
			active = Math.max( 0, Math.min( i, shown.length - 1 ) );
			shown[ active ].li.classList.add( 'is-active' );
			search.setAttribute( 'aria-activedescendant', shown[ active ].li.id );
			shown[ active ].li.scrollIntoView( { block: 'nearest' } );
		}
		function filter() {
			var q = plain( search.value.trim() );
			var count = 0;
			items.forEach( function ( it ) {
				var show = ! q || it.text.indexOf( q ) !== -1;
				it.li.hidden = ! show;
				count += show ? 1 : 0;
			} );
			empty.hidden = count > 0;
			setActive( 0 );
		}
		function render() {
			var option = select.options[ select.selectedIndex ];
			btn.textContent = '';
			if ( option && '' !== option.value ) {
				btn.appendChild( flag( codeOf( option ) ) );
				var name = el( 'span', 'fs-csel-name' );
				name.textContent = option.text;
				btn.appendChild( name );
			} else {
				var ph = el( 'span', 'fs-csel-placeholder' );
				ph.textContent = option ? option.text : ( t.select || 'Select a country' );
				btn.appendChild( ph );
			}
			items.forEach( function ( it ) {
				it.li.setAttribute( 'aria-selected', it.index === select.selectedIndex ? 'true' : 'false' );
			} );
		}
		function open() {
			if ( ! pop.hidden ) {
				return;
			}
			pop.hidden = false;
			wrap.classList.add( 'is-open' );
			btn.setAttribute( 'aria-expanded', 'true' );
			search.value = '';
			filter();
			var shown = visible();
			for ( var i = 0; i < shown.length; i++ ) {
				if ( shown[ i ].index === select.selectedIndex ) {
					setActive( i );
					break;
				}
			}
			search.focus();
			document.addEventListener( 'mousedown', outside, true );
		}
		function close( refocus ) {
			if ( pop.hidden ) {
				return;
			}
			pop.hidden = true;
			wrap.classList.remove( 'is-open' );
			btn.setAttribute( 'aria-expanded', 'false' );
			document.removeEventListener( 'mousedown', outside, true );
			if ( refocus ) {
				btn.focus();
			}
		}
		function outside( e ) {
			if ( ! wrap.contains( e.target ) ) {
				close( false );
			}
		}
		function choose( index ) {
			if ( select.selectedIndex !== index ) {
				select.selectedIndex = index;
				select.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
			render();
			close( true );
		}

		btn.addEventListener( 'click', function () {
			if ( pop.hidden ) {
				open();
			} else {
				close( true );
			}
		} );
		btn.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				open();
			}
		} );
		search.addEventListener( 'input', filter );
		search.addEventListener( 'keydown', function ( e ) {
			var shown = visible();
			if ( 'ArrowDown' === e.key ) {
				e.preventDefault();
				setActive( active + 1 );
			} else if ( 'ArrowUp' === e.key ) {
				e.preventDefault();
				setActive( active - 1 );
			} else if ( 'Enter' === e.key ) {
				e.preventDefault();
				if ( shown[ active ] ) {
					choose( shown[ active ].index );
				}
			} else if ( 'Escape' === e.key ) {
				e.preventDefault();
				close( true );
			} else if ( 'Tab' === e.key ) {
				close( false );
			}
		} );
		list.addEventListener( 'click', function ( e ) {
			var li = e.target.closest( 'li[data-index]' );
			if ( li ) {
				choose( parseInt( li.getAttribute( 'data-index' ), 10 ) );
			}
		} );
		select.addEventListener( 'change', render );
		if ( select.form ) {
			select.form.addEventListener( 'reset', function () {
				setTimeout( render, 0 );
			} );
		}
		// Mirror Contact Form 7's and Form Studio's error state on the button.
		new MutationObserver( function () {
			btn.classList.toggle( 'is-invalid', select.classList.contains( 'wpcf7-not-valid' ) || 'true' === select.getAttribute( 'aria-invalid' ) );
		} ).observe( select, { attributes: true, attributeFilter: [ 'class', 'aria-invalid' ] } );

		render();
	}

	function init( root ) {
		root = root || document;
		Array.prototype.forEach.call( root.querySelectorAll( 'input[data-fs-phone-picker]' ), initPhone );
		Array.prototype.forEach.call( root.querySelectorAll( 'select[data-fs-country]' ), initCountry );
	}

	window.fstudioPhoneInit = init;
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init();
		} );
	} else {
		init();
	}
}() );
