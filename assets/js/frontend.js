/**
 * Form Studio front end: validation and AJAX submission. No dependencies.
 * The server re-checks everything; this is about instant feedback.
 *
 * Add-ons extend every form through window.FormStudio.on( name, fn ):
 *   init( form )                 form was set up
 *   change( form, event )        any input changed
 *   check( form, wrap )          return an error string to override validation
 *   focus( form, wrap )          a field is about to be focused (e.g. switch step)
 *   beforeSend( form )           return a Promise to wait for (payments, tokens)
 *   response( form, data )       return a Promise to take over a failed response
 *   needsAjax( form )            return true to force AJAX submission
 */
( function () {
	'use strict';

	var G = window.fstudioFront || { i18n: {}, currency: 'USD', locale: 'en-US', ajaxUrl: '' };
	var I = G.i18n;
	var handlers = {};

	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return String( str || '' ).replace( /\{(\d)\}/g, function ( m, i ) {
			return args[ i ] !== undefined ? args[ i ] : m;
		} );
	}

	/* ------------------------------------------------------------------
	 * One form
	 * ---------------------------------------------------------------- */

	function FsForm( el ) {
		this.el = el;
		this.config = {};
		try {
			this.config = JSON.parse( el.getAttribute( 'data-config' ) || '{}' );
		} catch ( e ) {}
		this.busy = false;
		this.init();
	}

	/** Call every handler; returns their results. */
	FsForm.prototype.hook = function ( name ) {
		var args = [ this ].concat( Array.prototype.slice.call( arguments, 1 ) );
		return ( handlers[ name ] || [] ).map( function ( fn ) {
			return fn.apply( null, args );
		} );
	};

	FsForm.prototype.init = function () {
		var self = this;
		var el = this.el;
		el.classList.add( 'fs-js' );

		[ 'input', 'change' ].forEach( function ( type ) {
			el.addEventListener( type, function ( e ) {
				var wrap = e.target.closest( '.fs-field' );
				if ( wrap && wrap.classList.contains( 'fs-has-error' ) ) {
					self.validate( wrap );
				}
				self.hook( 'change', e );
			} );
		} );
		el.addEventListener( 'submit', function ( e ) {
			self.onSubmit( e );
		} );

		this.hook( 'init' );
	};

	FsForm.prototype.wraps = function () {
		return Array.prototype.slice.call( this.el.querySelectorAll( '.fs-field[data-field-id]' ) );
	};

	FsForm.prototype.wrap = function ( id ) {
		return this.el.querySelector( '.fs-field[data-field-id="' + id + '"]' );
	};

	FsForm.prototype.inputs = function ( wrap ) {
		var id = wrap.getAttribute( 'data-field-id' );
		return Array.prototype.slice.call( wrap.querySelectorAll( 'input,select,textarea' ) ).filter( function ( i ) {
			var n = i.getAttribute( 'name' ) || '';
			return n.indexOf( 'fstudio[fields][' + id + ']' ) === 0 || n === 'fstudio[fields][' + id + '_confirm]' || n === 'fstudio_file_' + id + '[]';
		} );
	};

	/** A field's value: string, or array for checkboxes. */
	FsForm.prototype.value = function ( wrap ) {
		var type = wrap.getAttribute( 'data-type' );
		var inputs = this.inputs( wrap ).filter( function ( i ) {
			return ! i.hasAttribute( 'data-fs-confirm' );
		} );
		if ( ! inputs.length ) {
			return '';
		}
		if ( 'consent' === type ) {
			return inputs[ 0 ].checked ? 'checked' : '';
		}
		if ( 'checkbox' === inputs[ 0 ].type ) {
			return inputs.filter( function ( i ) {
				return i.checked;
			} ).map( function ( i ) {
				return i.value;
			} );
		}
		if ( 'radio' === inputs[ 0 ].type ) {
			var on = inputs.filter( function ( i ) {
				return i.checked;
			} )[ 0 ];
			return on ? on.value : '';
		}
		if ( inputs.length > 1 ) {
			return inputs.map( function ( i ) {
				return i.value.trim();
			} ).filter( Boolean ).join( 'address' === type ? ', ' : ' ' );
		}
		return inputs[ 0 ].value;
	};

	/* ------------------------------------------------------------------
	 * Validation
	 * ---------------------------------------------------------------- */

	FsForm.prototype.setError = function ( wrap, msg ) {
		if ( ! wrap ) {
			return;
		}
		var box = wrap.querySelector( '.fs-error' );
		wrap.classList.toggle( 'fs-has-error', !! msg );
		if ( box ) {
			box.textContent = msg || '';
			box.hidden = ! msg;
		}
		this.inputs( wrap ).forEach( function ( i ) {
			if ( msg ) {
				i.setAttribute( 'aria-invalid', 'true' );
			} else {
				i.removeAttribute( 'aria-invalid' );
			}
		} );
	};

	/** @return {string} Error message or ''. */
	FsForm.prototype.check = function ( wrap ) {
		var custom = this.hook( 'check', wrap ).filter( function ( r ) {
			return 'string' === typeof r;
		} );
		if ( custom.length ) {
			return custom[ 0 ];
		}

		var type = wrap.getAttribute( 'data-type' );
		var inputs = this.inputs( wrap );
		var required = wrap.classList.contains( 'fs-required' );
		if ( ! inputs.length ) {
			return '';
		}

		var first = inputs[ 0 ];
		if ( 'radio' === first.type || 'checkbox' === first.type ) {
			var checked = inputs.filter( function ( i ) {
				return i.checked;
			} );
			if ( required && ! checked.length ) {
				return I.required;
			}
			var list = wrap.querySelector( '[data-max]' );
			if ( list && checked.length > parseInt( list.getAttribute( 'data-max' ), 10 ) ) {
				return fmt( I.maxChoices, list.getAttribute( 'data-max' ) );
			}
			return '';
		}

		// Text-like inputs (one or several, e.g. name parts).
		for ( var i = 0; i < inputs.length; i++ ) {
			var input = inputs[ i ];
			var v = String( input.value || '' ).trim();
			if ( ! v ) {
				if ( input.required ) {
					return I.required;
				}
				continue;
			}
			if ( 'email' === type ) {
				if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( v ) ) {
					return I.email;
				}
				var confirmOf = input.getAttribute( 'data-fs-confirm' );
				if ( confirmOf ) {
					var main = this.el.querySelector( '#' + confirmOf );
					if ( main && main.value.trim().toLowerCase() !== v.toLowerCase() ) {
						return I.emailMatch;
					}
				}
			}
			if ( 'number' === input.type ) {
				if ( isNaN( v.replace( ',', '.' ) ) ) {
					return I.number;
				}
				var n = parseFloat( v.replace( ',', '.' ) );
				if ( input.min !== '' && n < parseFloat( input.min ) ) {
					return fmt( I.min, input.min );
				}
				if ( input.max !== '' && n > parseFloat( input.max ) ) {
					return fmt( I.max, input.max );
				}
			}
		}
		return '';
	};

	FsForm.prototype.validate = function ( wrap ) {
		var msg = wrap.hidden ? '' : this.check( wrap );
		this.setError( wrap, msg );
		return ! msg;
	};

	/**
	 * Validate the fields matching a test (all fields when omitted) and
	 * focus the first problem.
	 *
	 * @param {Function} [test] wrap => bool.
	 * @return {boolean} True when valid.
	 */
	FsForm.prototype.validateAll = function ( test ) {
		var self = this;
		var firstBad = null;
		this.wraps().forEach( function ( w ) {
			if ( test && ! test( w ) ) {
				return;
			}
			if ( ! self.validate( w ) && ! firstBad ) {
				firstBad = w;
			}
		} );
		if ( firstBad ) {
			this.focusWrap( firstBad );
		}
		return ! firstBad;
	};

	FsForm.prototype.focusWrap = function ( wrap ) {
		this.hook( 'focus', wrap );
		var input = this.inputs( wrap )[ 0 ];
		if ( wrap.scrollIntoView ) {
			wrap.scrollIntoView( { block: 'center', behavior: 'smooth' } );
		}
		if ( input && input.focus ) {
			input.focus( { preventScroll: true } );
		}
	};

	FsForm.prototype.formError = function ( msg ) {
		var box = this.el.querySelector( '.fs-form-error' );
		if ( box ) {
			box.textContent = msg || '';
			box.hidden = ! msg;
		}
	};

	/* ------------------------------------------------------------------
	 * Submit
	 * ---------------------------------------------------------------- */

	FsForm.prototype.onSubmit = function ( e ) {
		if ( this.busy ) {
			e.preventDefault();
			return;
		}
		this.hook( 'change', e );
		if ( ! this.validateAll() ) {
			e.preventDefault();
			this.formError( I.fixErrors );
			return;
		}
		this.formError( '' );
		var forced = this.hook( 'needsAjax' ).some( Boolean );
		if ( ! this.config.ajax && ! forced && 'recaptcha_v3' !== ( this.config.captcha || {} ).type ) {
			this.setBusy( true ); // Classic POST.
			return;
		}
		e.preventDefault();
		this.submitAjax();
	};

	FsForm.prototype.setBusy = function ( on ) {
		this.busy = on;
		var btn = this.el.querySelector( '.fs-submit' );
		if ( ! btn ) {
			return;
		}
		if ( on ) {
			btn.setAttribute( 'data-label', btn.textContent );
			btn.textContent = btn.getAttribute( 'data-processing' ) || btn.textContent;
			btn.disabled = true;
		} else {
			btn.textContent = btn.getAttribute( 'data-label' ) || btn.textContent;
			btn.disabled = false;
		}
		this.el.classList.toggle( 'fs-busy', on );
	};

	/** Set a hidden fstudio[name] input. */
	FsForm.prototype.hidden = function ( name, value ) {
		var input = this.el.querySelector( 'input[name="fstudio[' + name + ']"]' );
		if ( input ) {
			input.value = value;
		}
	};

	FsForm.prototype.submitAjax = function () {
		var self = this;
		this.setBusy( true );

		var steps = [ this.captchaToken.bind( this ) ].concat(
			( handlers.beforeSend || [] ).map( function ( fn ) {
				return function () {
					return fn( self );
				};
			} )
		);
		steps.reduce( function ( p, step ) {
			return p.then( step );
		}, Promise.resolve() )
			.then( function () {
				return self.send();
			} )
			.catch( function ( err ) {
				self.fail( err && err.message ? err.message : I.network );
			} );
	};

	FsForm.prototype.captchaToken = function () {
		var c = this.config.captcha || {};
		var self = this;
		if ( 'recaptcha_v3' !== c.type || ! c.siteKey || ! window.grecaptcha ) {
			return Promise.resolve();
		}
		return new Promise( function ( resolve ) {
			window.grecaptcha.ready( function () {
				window.grecaptcha.execute( c.siteKey, { action: 'submit' } ).then( function ( token ) {
					self.hidden( 'captcha', token );
					resolve();
				}, function () {
					resolve();
				} );
			} );
		} );
	};

	FsForm.prototype.send = function ( retried ) {
		var self = this;
		var data = new FormData( this.el );
		data.append( 'action', 'fstudio_submit' );

		return fetch( G.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				if ( res && res.success ) {
					return self.done( res.data );
				}
				var d = ( res && res.data ) || {};
				// The page came from a cache and its nonce had expired: send once more with the fresh one.
				var nonceField = self.el.querySelector( 'input[name="fstudio_nonce"]' );
				if ( d.nonce_expired && d.nonce && nonceField && ! retried ) {
					nonceField.value = d.nonce;
					return self.send( true );
				}
				var takeover = self.hook( 'response', d ).filter( function ( r ) {
					return r && 'function' === typeof r.then;
				} )[ 0 ];
				if ( takeover ) {
					return takeover;
				}
				var first = null;
				Object.keys( d.errors || {} ).forEach( function ( id ) {
					var w = self.wrap( id );
					self.setError( w, d.errors[ id ] );
					first = first || w;
				} );
				if ( first ) {
					self.focusWrap( first );
				}
				self.fail( d.form_error || I.fixErrors );
			} );
	};

	FsForm.prototype.fail = function ( msg ) {
		this.setBusy( false );
		this.formError( msg );
		if ( window.grecaptcha && this.el.querySelector( '.g-recaptcha' ) ) {
			try {
				window.grecaptcha.reset();
			} catch ( e ) {}
		}
	};

	FsForm.prototype.done = function ( data ) {
		var container = this.el.closest( '.fs-container' ) || this.el.parentNode;
		this.el.dispatchEvent( new CustomEvent( 'formstudio:submitted', { bubbles: true, detail: data } ) );
		if ( data.redirect ) {
			window.location.href = data.redirect;
			return;
		}
		var box = document.createElement( 'div' );
		box.className = 'fs-confirmation';
		box.setAttribute( 'role', 'status' );
		box.setAttribute( 'tabindex', '-1' );
		box.innerHTML = data.confirmation || '';
		container.innerHTML = '';
		container.appendChild( box );
		box.focus( { preventScroll: true } );
		if ( box.getBoundingClientRect().top < 0 && box.scrollIntoView ) {
			box.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	};

	/* ------------------------------------------------------------------
	 * Boot + public API
	 * ---------------------------------------------------------------- */

	function boot() {
		document.querySelectorAll( 'form.fs-form:not(.fs-js)' ).forEach( function ( el ) {
			el.formstudio = new FsForm( el );
		} );
	}

	window.FormStudio = {
		Form: FsForm,
		settings: G,
		fmt: fmt,
		on: function ( name, fn ) {
			( handlers[ name ] = handlers[ name ] || [] ).push( fn );
		},
	};
	window.formstudioInit = boot;

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		// Let add-on scripts printed after this one register first.
		setTimeout( boot, 0 );
	}
}() );
