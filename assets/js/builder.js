/**
 * Form Studio drag-and-drop builder.
 *
 * State lives in one plain object (`form`: fields, settings, next_id) that is
 * sent to the server as JSON on save. The PHP field types describe their
 * own option controls (B.types[type].options), so this file stays generic.
 *
 * Add-ons extend it through window.FormStudioBuilder:
 *   addFilter( 'preview', fn( html, field ) )              canvas preview of a field type
 *   addAction( 'optionSections', fn( $panel, field, refresh ) )
 *   addFilter( 'settingsSections', fn( sections ) )
 *   addAction( 'settingsSection', fn( key, $panel, settings ) )
 *   addFilter( 'notificationSchema', fn( schema ) )
 *   addAction( 'notificationCard', fn( $body, notification ) )
 *   addAction( 'confirmationCard', fn( $body, confirmation, index ) )
 *   addFilter( 'multipleConfirmations', fn( bool ) )
 *   addAction( 'fieldDeleted', fn( id ) )
 */
( function ( $ ) {
	'use strict';

	var B = window.fstudioBuilder;
	if ( ! B ) {
		return;
	}
	var T = B.i18n;

	/* ------------------------------------------------------------------
	 * Hooks
	 * ---------------------------------------------------------------- */

	var hooks = { actions: {}, filters: {} };
	function addAction( name, fn ) {
		( hooks.actions[ name ] = hooks.actions[ name ] || [] ).push( fn );
	}
	function addFilter( name, fn ) {
		( hooks.filters[ name ] = hooks.filters[ name ] || [] ).push( fn );
	}
	function doAction( name ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		( hooks.actions[ name ] || [] ).forEach( function ( fn ) {
			fn.apply( null, args );
		} );
	}
	function applyFilters( name, value ) {
		var args = Array.prototype.slice.call( arguments, 2 );
		( hooks.filters[ name ] || [] ).forEach( function ( fn ) {
			value = fn.apply( null, [ value ].concat( args ) );
		} );
		return value;
	}

	var form = clone( B.form );
	var title = B.title;
	var selected = null;
	var dirty = false;
	var section = 'general';
	var showValues = {};
	var openSections = { general: true, advanced: false, logic: false };

	var $root, $palette, $fields, $options, $settings, $settingsNav;

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	function clone( o ) {
		return JSON.parse( JSON.stringify( o ) );
	}

	function esc( s ) {
		return String( s === undefined || s === null ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	function type( f ) {
		return B.types[ f.type ] || {};
	}

	function isKnown( f ) {
		return !! B.types[ f.type ];
	}

	function fieldById( id ) {
		id = parseInt( id, 10 );
		for ( var i = 0; i < form.fields.length; i++ ) {
			if ( parseInt( form.fields[ i ].id, 10 ) === id ) {
				return form.fields[ i ];
			}
		}
		return null;
	}

	function indexOfField( id ) {
		id = parseInt( id, 10 );
		for ( var i = 0; i < form.fields.length; i++ ) {
			if ( parseInt( form.fields[ i ].id, 10 ) === id ) {
				return i;
			}
		}
		return -1;
	}

	function money( n ) {
		var v = parseFloat( n ) || 0;
		try {
			return new Intl.NumberFormat( undefined, { style: 'currency', currency: B.currency } ).format( v );
		} catch ( e ) {
			return B.currency + ' ' + v.toFixed( 2 );
		}
	}

	function markDirty() {
		dirty = true;
		$( '#fs-b-status' ).text( '' ).removeClass( 'is-error' );
		$( '#fs-b-save' ).text( T.save ).prop( 'disabled', false );
	}

	function isMulti( f ) {
		return 'checkbox' === f.type || ( 'payment_choice' === f.type && 'checkbox' === f.display );
	}

	function inputFields() {
		return form.fields.filter( function ( f ) {
			return type( f ).has_input;
		} );
	}

	function showIfPasses( opt, obj ) {
		if ( ! opt.show_if ) {
			return true;
		}
		return Object.keys( opt.show_if ).every( function ( k ) {
			var want = opt.show_if[ k ];
			return typeof want === 'boolean' ? !! obj[ k ] === want : String( obj[ k ] ) === String( want );
		} );
	}

	/* Attributes that hold a link; only web, mail and phone links are kept in the preview. */
	var URL_ATTRS = /^(href|src|srcset|action|formaction|xlink:href|poster|background|data|ping|cite|lowsrc|dynsrc)$/i;

	function safeUrl( value ) {
		// Browsers ignore tabs, new lines and control characters in a link ("java&#9;script:"), so do the same before checking it.
		var v = String( value ).replace( /[\u0000-\u0020\u007f-\u009f]/g, '' ).toLowerCase();
		var scheme = v.match( /^([a-z][a-z0-9+.\-]*):/ );
		return ! scheme || /^(https?|mailto|tel)$/.test( scheme[ 1 ] );
	}

	/* Inert HTML preview for the HTML block (no scripts, no handlers, no script links). */
	function safeHtml( html ) {
		var tpl = document.createElement( 'template' );
		tpl.innerHTML = String( html || '' );
		tpl.content.querySelectorAll( 'script,style,iframe,frame,frameset,object,embed,applet,link,meta,base,form,svg,math,noscript,template' ).forEach( function ( n ) {
			n.remove();
		} );
		tpl.content.querySelectorAll( '*' ).forEach( function ( n ) {
			Array.prototype.slice.call( n.attributes ).forEach( function ( a ) {
				if ( /^on/i.test( a.name ) || 'srcdoc' === a.name.toLowerCase() || ( URL_ATTRS.test( a.name ) && ! safeUrl( a.value ) ) ) {
					n.removeAttribute( a.name );
				}
			} );
		} );
		var div = document.createElement( 'div' );
		div.appendChild( tpl.content );
		return div.innerHTML;
	}

	/* ------------------------------------------------------------------
	 * Upgrade dialog (Lite)
	 * ---------------------------------------------------------------- */

	function upsell( name ) {
		var $m = $( '#fs-b-pro-modal' );
		if ( ! $m.length ) {
			$m = $(
				'<div class="fs-b-modal" id="fs-b-pro-modal" hidden><div class="fs-b-modal-box fs-b-pro-box" role="dialog" aria-modal="true" aria-labelledby="fs-b-pro-title">' +
					'<div class="fs-b-pro-icon"><span class="dashicons dashicons-lock"></span></div>' +
					'<h2 id="fs-b-pro-title"></h2><p>' + esc( T.proText ) + '</p>' +
					'<div class="fs-b-pro-actions"><a class="fs-b-tbtn fs-b-tbtn-upgrade" target="_blank" rel="noopener" href="' + esc( B.upgradeUrl ) + '"><span class="dashicons dashicons-star-filled"></span>' + esc( T.proCta ) + '</a>' +
					'<button type="button" class="fs-b-link" data-close>' + esc( T.proLater ) + '</button></div>' +
				'</div></div>'
			).appendTo( $root );
			$m.on( 'click', function ( e ) {
				if ( e.target === this || $( e.target ).is( '[data-close]' ) ) {
					$m.prop( 'hidden', true );
				}
			} );
		}
		$m.find( 'h2' ).text( name + ' ' + T.proTitle );
		$m.prop( 'hidden', false );
		$m.find( '.fs-b-tbtn-upgrade' ).trigger( 'focus' );
	}

	function proLockRow( label, feature ) {
		var $row = $( '<button type="button" class="fs-b-locked-row"><span class="dashicons dashicons-lock"></span><span></span><span class="fs-b-pro-pill">PRO</span></button>' );
		$row.find( 'span' ).eq( 1 ).text( label );
		$row.on( 'click', function () {
			upsell( label );
		} );
		return $row;
	}

	/* ------------------------------------------------------------------
	 * Palette
	 * ---------------------------------------------------------------- */

	function renderPalette() {
		var html = '';
		var locked = B.lockedTypes || {};
		Object.keys( B.groups ).forEach( function ( g ) {
			var items = Object.keys( B.types ).filter( function ( k ) {
				return B.types[ k ].group === g;
			} );
			var lockedItems = Object.keys( locked ).filter( function ( k ) {
				return locked[ k ].group === g;
			} );
			if ( ! items.length && ! lockedItems.length ) {
				return;
			}
			html += '<div class="fs-b-group"><h3>' + esc( B.groups[ g ] ) + '</h3><div class="fs-b-group-items">';
			items.forEach( function ( k ) {
				html += '<button type="button" class="fs-b-add-btn" data-type="' + esc( k ) + '"><span class="dashicons dashicons-' + esc( B.types[ k ].icon ) + '"></span><span>' + esc( B.types[ k ].name ) + '</span></button>';
			} );
			lockedItems.forEach( function ( k ) {
				html += '<button type="button" class="fs-b-add-btn is-locked" data-locked="' + esc( k ) + '"><span class="dashicons dashicons-' + esc( locked[ k ].icon ) + '"></span><span>' + esc( locked[ k ].name ) + '</span><span class="fs-b-pro-pill">PRO</span></button>';
			} );
			html += '</div></div>';
		} );
		$palette.html( html );

		$palette.find( '.fs-b-add-btn:not(.is-locked)' ).draggable( {
			connectToSortable: '#fs-b-fields',
			helper: 'clone',
			revert: 'invalid',
			appendTo: '#fs-builder',
			zIndex: 100000,
			cancel: false,
			start: function ( e, ui ) {
				ui.helper.addClass( 'fs-b-dragging' );
			},
		} );
	}

	/* ------------------------------------------------------------------
	 * Canvas
	 * ---------------------------------------------------------------- */

	function renderCanvas() {
		$( '#fs-b-form-title' ).text( title || T.untitled );
		$( '#fs-b-submit-preview' ).text( form.settings.submit_text || T.submit );

		$fields.children( '.fs-b-field, .fs-b-empty' ).remove();
		if ( ! form.fields.length ) {
			$fields.append( '<div class="fs-b-empty"><span class="dashicons dashicons-move"></span>' + esc( T.emptyCanvas ) + '</div>' );
		}
		form.fields.forEach( function ( f ) {
			$fields.append( fieldElement( f ) );
		} );
		$fields.sortable( 'refresh' );
	}

	function fieldElement( f ) {
		var $el = $( '<div class="fs-b-field" tabindex="0"></div>' )
			.attr( 'data-id', f.id )
			.addClass( 'fs-b-type-' + f.type )
			.toggleClass( 'is-selected', parseInt( selected, 10 ) === parseInt( f.id, 10 ) )
			.toggleClass( 'is-unavailable', ! isKnown( f ) )
			.toggleClass( 'fs-b-size-' + ( f.size || 'medium' ), true )
			.toggleClass( 'fs-half', /(^|\s)fs-half(\s|$)/.test( f.css_class || '' ) )
			.toggleClass( 'fs-third', /(^|\s)fs-third(\s|$)/.test( f.css_class || '' ) )
			.html( preview( f ) );
		$el.append(
			'<div class="fs-b-field-tools">' +
				( isKnown( f ) ? '<button type="button" data-act="dup" title="' + esc( T.duplicate ) + '"><span class="dashicons dashicons-admin-page"></span></button>' : '' ) +
				'<button type="button" data-act="del" title="' + esc( T.delete ) + '"><span class="dashicons dashicons-trash"></span></button>' +
			'</div>'
		);
		return $el;
	}

	function refreshField( f ) {
		var $old = $fields.children( '[data-id="' + f.id + '"]' );
		if ( $old.length ) {
			$old.replaceWith( fieldElement( f ) );
		}
		$( '#fs-b-submit-preview' ).text( form.settings.submit_text || T.submit );
	}

	function labelHtml( f ) {
		return '<div class="fs-b-label' + ( f.hide_label ? ' is-muted' : '' ) + '">' + esc( f.label ) +
			( f.required ? ' <span class="fs-b-req">*</span>' : '' ) +
			applyFilters( 'labelBadges', '', f ) +
			'</div>';
	}

	function preview( f ) {
		if ( ! isKnown( f ) ) {
			return '<div class="fs-b-unavailable"><span class="dashicons dashicons-lock"></span><div><strong>' + esc( f.label || f.type ) + '</strong> <span class="fs-b-pro-pill">PRO</span><p>' + esc( T.proField ) + '</p></div></div>';
		}

		var t = type( f );
		var ph = f.placeholder ? ' placeholder="' + esc( f.placeholder ) + '"' : '';
		var label = t.has_input && 'hidden' !== f.type ? labelHtml( f ) : '';
		var body = null;

		switch ( f.type ) {
			case 'phone':
				if ( 'picker' === f.format ) {
					var pc = ( B.countries || {} )[ f.default_country || B.siteCountry || 'us' ];
					body = '<div class="fs-b-phone"><span class="fs-b-phone-cc">' + ( pc ? '<span class="iti__flag iti__' + esc( f.default_country || B.siteCountry || 'us' ) + '"></span> +' + esc( pc[ 1 ] ) : '+' ) + '</span><input type="text" tabindex="-1" readonly' + ph + '></div>';
					break;
				}
				body = '<input type="text" tabindex="-1" readonly' + ph + ( f.default ? ' value="' + esc( f.default ) + '"' : '' ) + '>';
				break;
			case 'country':
				var cc = ( B.countries || {} )[ f.default_country ];
				body = '<div class="fs-b-country">' + ( cc ? '<span class="iti__flag iti__' + esc( f.default_country ) + '"></span> ' + esc( cc[ 0 ] ) : '<span class="fs-b-muted">' + esc( f.placeholder || '' ) + '</span>' ) + '<span class="dashicons dashicons-arrow-down-alt2"></span></div>';
				break;
			case 'text':
			case 'number':
				body = '<input type="text" tabindex="-1" readonly' + ph + ( f.default ? ' value="' + esc( f.default ) + '"' : '' ) + '>';
				break;
			case 'email':
				body = '<input type="text" tabindex="-1" readonly' + ph + '>';
				if ( f.confirm ) {
					body = '<div class="fs-b-row"><div>' + body + '</div><div><input type="text" tabindex="-1" readonly placeholder="' + esc( f.confirm_label || T.confirmEmail ) + '"></div></div>';
				}
				break;
			case 'textarea':
				body = '<textarea tabindex="-1" readonly rows="' + Math.min( 6, parseInt( f.rows, 10 ) || 4 ) + '"' + ph + '></textarea>';
				break;
			case 'select':
				// Like the live form: the default choice when there is one, otherwise the empty first option.
				var def = ( f.choices || [] ).filter( function ( c ) {
					return c.default;
				} )[ 0 ];
				body = '<select tabindex="-1"' + ( def ? ' class="has-value"' : '' ) + '><option>' + esc( def ? def.label : ( f.placeholder || T.select ) ) + '</option></select>';
				break;
			case 'radio':
			case 'checkbox':
				body = choiceList( f, 'radio' === f.type ? 'radio' : 'checkbox', false );
				break;
			case 'name':
				if ( 'simple' === f.format ) {
					body = '<input type="text" tabindex="-1" readonly>';
				} else {
					var parts = 'first_middle_last' === f.format ? [ T.first, T.middle, T.last ] : [ T.first, T.last ];
					body = '<div class="fs-b-row">' + parts.map( function ( p ) {
						return '<div><input type="text" tabindex="-1" readonly><small>' + esc( p ) + '</small></div>';
					} ).join( '' ) + '</div>';
				}
				break;
			case 'consent':
				body = '<label class="fs-b-consent"><input type="checkbox" tabindex="-1"> <span>' + safeHtml( f.text ) + '</span></label>';
				break;
			case 'hidden':
				body = '<div class="fs-b-hidden"><span class="dashicons dashicons-hidden"></span> <strong>' + esc( f.label ) + '</strong> ' + ( f.default ? '<code>' + esc( f.default ) + '</code>' : '' ) + '</div>';
				break;
			case 'section':
				return applyFilters( 'cornerBadges', '', f ) + '<h3 class="fs-b-section-title">' + esc( f.label ) + '</h3>' + ( f.description ? '<div class="fs-b-desc">' + esc( f.description ) + '</div>' : '' ) + '<hr>';
			case 'html':
				return applyFilters( 'cornerBadges', '', f ) + '<div class="fs-b-html">' + ( safeHtml( f.content ) || '<em>' + esc( T.textBlock ) + '</em>' ) + '</div>';
		}

		if ( null === body ) {
			// Types from add-ons draw themselves; a filter may return the whole field (with label).
			var custom = applyFilters( 'preview', null, f, { label: label, placeholder: ph } );
			if ( custom && 'object' === typeof custom ) {
				return custom.full;
			}
			body = null === custom ? '<input type="text" tabindex="-1" readonly' + ph + '>' : custom;
		}

		var desc = f.description ? '<div class="fs-b-desc">' + esc( f.description ) + '</div>' : '';
		return label + body + desc;
	}

	function choiceList( f, kind, priced ) {
		var cls = 'fs-b-choices-preview fs-b-layout-' + esc( f.layout || 'vertical' );
		return '<ul class="' + cls + '">' + ( f.choices || [] ).map( function ( c ) {
			return '<li><input type="' + kind + '" tabindex="-1"' + ( c.default ? ' checked' : '' ) + '> ' + esc( c.label ) + ( priced ? ' <span class="fs-b-muted">– ' + esc( money( c.price ) ) + '</span>' : '' ) + '</li>';
		} ).join( '' ) + '</ul>';
	}

	/* ------------------------------------------------------------------
	 * Adding, selecting, removing fields
	 * ---------------------------------------------------------------- */

	function addField( typeName, index ) {
		var t = B.types[ typeName ];
		if ( ! t ) {
			return;
		}
		var f = clone( t.defaults );
		f.id = form.next_id++;
		f.type = typeName;
		if ( 'number' === typeof index && index >= 0 && index <= form.fields.length ) {
			form.fields.splice( index, 0, f );
		} else {
			form.fields.push( f );
		}
		markDirty();
		select( f.id );
		renderCanvas();
		var $el = $fields.children( '[data-id="' + f.id + '"]' );
		if ( $el.length && $el[ 0 ].scrollIntoView ) {
			$el[ 0 ].scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
		}
	}

	function duplicateField( id ) {
		var i = indexOfField( id );
		if ( i < 0 || ! isKnown( form.fields[ i ] ) ) {
			return;
		}
		var copy = clone( form.fields[ i ] );
		copy.id = form.next_id++;
		form.fields.splice( i + 1, 0, copy );
		markDirty();
		select( copy.id );
		renderCanvas();
	}

	function deleteField( id ) {
		if ( ! window.confirm( T.confirmDelete ) ) {
			return;
		}
		id = parseInt( id, 10 );
		var i = indexOfField( id );
		if ( i < 0 ) {
			return;
		}
		form.fields.splice( i, 1 );
		doAction( 'fieldDeleted', id );

		if ( parseInt( selected, 10 ) === id ) {
			selected = null;
		}
		markDirty();
		renderCanvas();
		renderOptions();
	}

	function select( id ) {
		selected = id;
		$fields.children( '.fs-b-field' ).removeClass( 'is-selected' );
		$fields.children( '[data-id="' + id + '"]' ).addClass( 'is-selected' );
		switchSub( 'options' );
		renderOptions();
	}

	function switchSub( name ) {
		$root.find( '.fs-b-subtabs button' ).removeClass( 'is-active' ).filter( '[data-sub="' + name + '"]' ).addClass( 'is-active' );
		$root.find( '.fs-b-sub' ).removeClass( 'is-active' ).filter( '[data-sub-panel="' + name + '"]' ).addClass( 'is-active' );
	}

	/* ------------------------------------------------------------------
	 * Generic controls
	 * ---------------------------------------------------------------- */

	/**
	 * Build one option control bound to obj[opt.key].
	 *
	 * @param {Object}   opt      Control description.
	 * @param {Object}   obj      Object holding the value.
	 * @param {Function} onChange Called after the value changed.
	 */
	function control( opt, obj, onChange ) {
		var id = 'fs-b-c-' + Math.random().toString( 36 ).slice( 2, 9 );
		var $wrap = $( '<div class="fs-b-control"></div>' ).attr( 'data-key', opt.key ).addClass( 'fs-b-control-' + opt.type );
		var val = obj[ opt.key ];
		var $input;

		var set = function ( v ) {
			obj[ opt.key ] = v;
			markDirty();
			onChange && onChange( opt.key );
		};

		switch ( opt.type ) {
			case 'checkbox':
				$input = $( '<input type="checkbox">' ).attr( 'id', id ).prop( 'checked', !! val );
				$wrap.append( $( '<label class="fs-b-check"></label>' ).attr( 'for', id ).append( $input, ' ', document.createTextNode( opt.label ) ) );
				$input.on( 'change', function () {
					set( this.checked );
				} );
				break;

			case 'select':
				$input = $( '<select></select>' ).attr( 'id', id );
				$.each( opt.choices || {}, function ( k, v ) {
					$input.append( $( '<option></option>' ).val( k ).text( v ) );
				} );
				$input.val( String( val ) );
				$wrap.append( $( '<label></label>' ).attr( 'for', id ).text( opt.label ), $input );
				$input.on( 'change', function () {
					set( this.value );
				} );
				break;

			case 'textarea':
			case 'html':
				$input = $( '<textarea></textarea>' ).attr( { id: id, rows: 'html' === opt.type ? 8 : 3 } ).val( val || '' );
				if ( 'html' === opt.type ) {
					$input.addClass( 'code' );
				}
				$wrap.append( $( '<label></label>' ).attr( 'for', id ).text( opt.label ), $input );
				$input.on( 'input', function () {
					set( this.value );
				} );
				break;

			case 'number':
				$input = $( '<input type="number" step="any">' ).attr( 'id', id ).val( val === undefined || val === null ? '' : val );
				$wrap.append( $( '<label></label>' ).attr( 'for', id ).text( opt.label ), $input );
				$input.on( 'input', function () {
					set( this.value === '' ? '' : this.value );
				} );
				break;

			case 'choices':
				$wrap.append( $( '<label></label>' ).text( opt.label ), choicesEditor( obj, onChange ) );
				break;

			default:
				$input = $( '<input type="text">' ).attr( 'id', id ).val( val === undefined || val === null ? '' : val );
				$wrap.append( $( '<label></label>' ).attr( 'for', id ).text( opt.label ), $input );
				$input.on( 'input', function () {
					set( this.value );
				} );
		}

		if ( opt.smart_tags && $input ) {
			$wrap.addClass( 'has-tags' ).append( tagButton( $input ) );
		}
		if ( opt.help ) {
			$wrap.append( $( '<p class="fs-b-help"></p>' ).text( opt.help ) );
		}
		return $wrap;
	}

	/** Render a list of controls into $box, keeping show_if in sync. */
	function controls( list, obj, $box, onChange ) {
		var items = [];
		list.forEach( function ( opt ) {
			var $c = control( opt, obj, function ( key ) {
				items.forEach( function ( it ) {
					it.$el.toggle( showIfPasses( it.opt, obj ) );
				} );
				onChange && onChange( key );
			} );
			items.push( { opt: opt, $el: $c } );
			$c.toggle( showIfPasses( opt, obj ) );
			$box.append( $c );
		} );
	}

	/* ------------------------------------------------------------------
	 * Choices editor
	 * ---------------------------------------------------------------- */

	function choicesEditor( f, onChange ) {
		var priced = type( f ).is_payment;
		var $box = $( '<div class="fs-b-choices"></div>' );
		var $list = $( '<ul></ul>' );
		var single = ! isMulti( f );

		var changed = function () {
			markDirty();
			onChange && onChange( 'choices' );
		};

		var draw = function () {
			$list.empty();
			f.choices = f.choices || [];
			f.choices.forEach( function ( c, i ) {
				var $li = $( '<li class="fs-b-choice"></li>' ).attr( 'data-i', i );
				$li.append( '<span class="dashicons dashicons-menu fs-b-handle"></span>' );
				$li.append( $( '<input class="fs-b-def">' ).attr( 'type', single ? 'radio' : 'checkbox' ).attr( 'name', 'fs-b-def-' + f.id ).prop( 'checked', !! c.default ).attr( 'title', T.defaultChoice ) );
				$li.append( $( '<input type="text" class="fs-b-lbl">' ).val( c.label ).attr( 'placeholder', T.label ) );
				if ( showValues[ f.id ] ) {
					$li.append( $( '<input type="text" class="fs-b-val">' ).val( c.value ).attr( 'placeholder', T.value ) );
				}
				if ( priced ) {
					$li.append( $( '<input type="text" class="fs-b-price-in" inputmode="decimal">' ).val( c.price ).attr( 'placeholder', T.price ) );
				}
				$li.append( '<button type="button" class="fs-b-ch-add" title="' + esc( T.addChoice ) + '"><span class="dashicons dashicons-plus"></span></button>' );
				$li.append( '<button type="button" class="fs-b-ch-del" title="' + esc( T.remove ) + '"><span class="dashicons dashicons-minus"></span></button>' );
				$list.append( $li );
			} );
		};

		$list.on( 'input', '.fs-b-lbl', function () {
			var c = f.choices[ $( this ).closest( 'li' ).data( 'i' ) ];
			c.label = this.value;
			if ( ! showValues[ f.id ] ) {
				c.value = this.value;
			}
			changed();
		} );
		$list.on( 'input', '.fs-b-val', function () {
			f.choices[ $( this ).closest( 'li' ).data( 'i' ) ].value = this.value;
			changed();
		} );
		$list.on( 'input', '.fs-b-price-in', function () {
			f.choices[ $( this ).closest( 'li' ).data( 'i' ) ].price = parseFloat( String( this.value ).replace( ',', '.' ) ) || 0;
			changed();
		} );
		$list.on( 'click', '.fs-b-def', function () {
			var i = $( this ).closest( 'li' ).data( 'i' );
			var on = this.checked;
			if ( single ) {
				f.choices.forEach( function ( c, j ) {
					c.default = j === i && on;
				} );
			} else {
				f.choices[ i ].default = on;
			}
			changed();
		} );
		$list.on( 'click', '.fs-b-ch-add', function () {
			var i = $( this ).closest( 'li' ).data( 'i' );
			f.choices.splice( i + 1, 0, { label: '', value: '', price: 0, default: false } );
			draw();
			$list.children().eq( i + 1 ).find( '.fs-b-lbl' ).trigger( 'focus' );
			changed();
		} );
		$list.on( 'click', '.fs-b-ch-del', function () {
			if ( f.choices.length <= 1 ) {
				return;
			}
			f.choices.splice( $( this ).closest( 'li' ).data( 'i' ), 1 );
			draw();
			changed();
		} );
		$list.sortable( {
			handle: '.fs-b-handle',
			axis: 'y',
			update: function () {
				var order = $list.children().map( function () {
					return $( this ).data( 'i' );
				} ).get();
				f.choices = order.map( function ( i ) {
					return f.choices[ i ];
				} );
				draw();
				changed();
			},
		} );

		var $tools = $( '<div class="fs-b-choice-tools"></div>' );
		var $sv = $( '<label class="fs-b-check"><input type="checkbox"> ' + esc( T.showValues ) + '</label>' );
		$sv.find( 'input' ).prop( 'checked', !! showValues[ f.id ] ).on( 'change', function () {
			showValues[ f.id ] = this.checked;
			draw();
		} );
		var $bulkBtn = $( '<button type="button" class="fs-b-link">' + esc( T.bulkAdd ) + '</button>' );
		var $bulk = $( '<div class="fs-b-bulk" hidden><p>' + esc( T.bulkPrompt ) + '</p><textarea rows="5"></textarea><button type="button" class="fs-b-sbtn">' + esc( T.add ) + '</button></div>' );
		$bulkBtn.on( 'click', function () {
			$bulk.prop( 'hidden', ! $bulk.prop( 'hidden' ) );
		} );
		$bulk.find( 'button' ).on( 'click', function () {
			$bulk.find( 'textarea' ).val().split( /\r?\n/ ).forEach( function ( line ) {
				line = line.trim();
				if ( line ) {
					f.choices.push( { label: line, value: line, price: 0, default: false } );
				}
			} );
			$bulk.find( 'textarea' ).val( '' );
			$bulk.prop( 'hidden', true );
			draw();
			changed();
		} );
		$tools.append( $sv, $bulkBtn );

		draw();
		return $box.append( $list, $tools, $bulk );
	}

	/* ------------------------------------------------------------------
	 * Smart tag picker
	 * ---------------------------------------------------------------- */

	var $tagMenu = null;
	var tagTarget = null;

	function tagButton( $input ) {
		var $btn = $( '<button type="button" class="fs-b-tag-btn" title="' + esc( T.insertTag ) + '">{ }</button>' );
		$btn.on( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			openTagMenu( $btn, $input );
		} );
		return $btn;
	}

	function openTagMenu( $btn, $input ) {
		tagTarget = $input;
		if ( ! $tagMenu ) {
			$tagMenu = $( '<div class="fs-b-tag-menu" role="menu"></div>' ).appendTo( $root );
			$tagMenu.on( 'click', 'button', function () {
				insertAtCursor( tagTarget[ 0 ], $( this ).data( 'tag' ) );
				tagTarget.trigger( 'input' );
				$tagMenu.hide();
			} );
			$( document ).on( 'click', function ( e ) {
				if ( $tagMenu && ! $( e.target ).closest( '.fs-b-tag-menu' ).length ) {
					$tagMenu.hide();
				}
			} );
		}
		var html = '';
		var inputs = inputFields();
		if ( inputs.length ) {
			html += '<h4>' + esc( T.fields ) + '</h4>';
			inputs.forEach( function ( f ) {
				html += '<button type="button" data-tag="{field:' + f.id + '}">' + esc( f.label || type( f ).name ) + ' <code>{field:' + f.id + '}</code></button>';
			} );
		}
		html += '<h4>' + esc( T.other ) + '</h4>';
		$.each( B.smartTags, function ( k, v ) {
			html += '<button type="button" data-tag="{' + esc( k ) + '}">' + esc( v ) + ' <code>{' + esc( k ) + '}</code></button>';
		} );
		$tagMenu.html( html ).show();

		var off = $btn.offset();
		var rootOff = $root.offset();
		var left = Math.min( off.left - rootOff.left, $root.width() - 330 );
		$tagMenu.css( { top: off.top - rootOff.top + $btn.outerHeight() + 4, left: Math.max( 8, left ) } );
	}

	function insertAtCursor( el, text ) {
		var start = el.selectionStart !== undefined ? el.selectionStart : el.value.length;
		var end = el.selectionEnd !== undefined ? el.selectionEnd : el.value.length;
		el.value = el.value.slice( 0, start ) + text + el.value.slice( end );
		el.selectionStart = el.selectionEnd = start + text.length;
		el.focus();
	}

	/* ------------------------------------------------------------------
	 * Field options panel
	 * ---------------------------------------------------------------- */

	function renderOptions() {
		$options.empty();
		var f = selected !== null ? fieldById( selected ) : null;
		if ( ! f ) {
			$options.append( $( '<p class="fs-b-hint"></p>' ).text( T.selectField ) );
			return;
		}
		if ( ! isKnown( f ) ) {
			$options.append( $( '<div class="fs-b-notice is-info"></div>' ).text( T.proField ) );
			$options.append( proLockRow( f.label || f.type, 'fields' ) );
			return;
		}
		var t = type( f );
		$options.append( '<div class="fs-b-opt-head"><span class="dashicons dashicons-' + esc( t.icon ) + '"></span><strong>' + esc( t.name ) + '</strong><span class="fs-b-id">' + esc( T.fieldId ) + ' #' + esc( f.id ) + '</span></div>' );

		var refresh = function () {
			refreshField( f );
		};

		[ 'general', 'advanced' ].forEach( function ( sec ) {
			var list = ( t.options || [] ).filter( function ( o ) {
				return o.section === sec;
			} );
			if ( ! list.length ) {
				return;
			}
			var $body = $( '<div class="fs-b-section-body"></div>' );
			controls( list, f, $body, function ( key ) {
				refresh();
				if ( 'display' === key ) {
					renderOptions(); // Single vs multiple default choice changes the editor.
				}
			} );
			$options.append( sectionBox( sec, T[ sec ], $body ) );
		} );

		doAction( 'optionSections', $options, f, refresh );
		if ( ! B.isPro ) {
			$options.append( $( '<div class="fs-b-section fs-b-section-locked"></div>' ).append( proLockRow( T.logic, 'logic' ) ) );
		}
	}

	function sectionBox( key, label, $body ) {
		var $box = $( '<div class="fs-b-section"></div>' ).toggleClass( 'is-open', !! openSections[ key ] );
		var $head = $( '<button type="button" class="fs-b-section-head"></button>' ).text( label ).append( '<span class="dashicons dashicons-arrow-down-alt2"></span>' );
		$head.on( 'click', function () {
			openSections[ key ] = ! openSections[ key ];
			$box.toggleClass( 'is-open', openSections[ key ] );
		} );
		return $box.append( $head, $body );
	}

	/* ------------------------------------------------------------------
	 * Form settings
	 * ---------------------------------------------------------------- */

	function sections() {
		var list = [
			{ key: 'general', icon: 'admin-settings', label: T.general },
			{ key: 'notifications', icon: 'email-alt', label: T.notifications },
			{ key: 'confirmations', icon: 'yes-alt', label: T.confirmations },
			{ key: 'spam', icon: 'shield', label: T.spam },
		];
		list = applyFilters( 'settingsSections', list );
		if ( ! B.isPro && ! list.some( function ( s ) {
			return 'payments' === s.key;
		} ) ) {
			list.push( { key: 'payments', icon: 'money-alt', label: T.payments, locked: true } );
		}
		return list;
	}

	function renderSettingsNav( list ) {
		$settingsNav.html( list.map( function ( s ) {
			return '<button type="button" data-section="' + esc( s.key ) + '" class="' + ( section === s.key ? 'is-active' : '' ) + ( s.locked ? ' is-locked' : '' ) + '"><span class="dashicons dashicons-' + esc( s.icon ) + '"></span> ' + esc( s.label ) + ( s.locked ? ' <span class="fs-b-pro-pill">PRO</span>' : '' ) + '</button>';
		} ).join( '' ) );
	}

	function renderSettings() {
		var list = sections();
		var current = list.filter( function ( x ) {
			return x.key === section;
		} )[ 0 ];
		if ( ! current || current.locked ) {
			section = 'general';
			current = list[ 0 ];
		}
		renderSettingsNav( list );
		$settings.empty();
		var s = form.settings;
		$settings.append( $( '<h2></h2>' ).text( current.label ) );

		if ( 'general' === section ) {
			controls( B.settingsSchema.general, s, $settings, function () {
				renderCanvas();
			} );
		} else if ( 'spam' === section ) {
			var $notice = $( '<div class="fs-b-notice" hidden></div>' );
			var check = function () {
				var c = s.captcha;
				var ok = 'none' === c || B.services.recaptcha;
				$notice.prop( 'hidden', ok ).html( esc( T.serviceMissing ) + ' <a href="' + esc( B.settingsUrl + '&tab=spam' ) + '" target="_blank">→</a>' );
			};
			controls( B.settingsSchema.spam, s, $settings, check );
			$settings.append( $notice );
			check();
		} else if ( 'notifications' === section ) {
			renderNotifications();
		} else if ( 'confirmations' === section ) {
			renderConfirmations();
		}
		doAction( 'settingsSection', section, $settings, s );
	}

	function card( item, list, index, onRedraw, opts ) {
		var $card = $( '<div class="fs-b-card-box"></div>' );
		var $head = $( '<div class="fs-b-card-head"></div>' );
		var $name = $( '<input type="text" class="fs-b-card-name">' ).val( item.name );
		$name.on( 'input', function () {
			item.name = this.value;
			markDirty();
		} );
		$head.append( '<span class="dashicons dashicons-arrow-down-alt2 fs-b-card-toggle"></span>', $name );
		if ( opts.toggle ) {
			var $en = $( '<label class="fs-b-switch"><input type="checkbox"><span></span></label>' ).attr( 'title', T.enabled );
			$en.find( 'input' ).prop( 'checked', !! item.enabled ).on( 'change', function () {
				item.enabled = this.checked;
				markDirty();
			} );
			$head.append( $en );
		}
		if ( opts.canAdd ) {
			var $dup = $( '<button type="button" class="fs-b-icon-btn" title="' + esc( T.duplicate ) + '"><span class="dashicons dashicons-admin-page"></span></button>' );
			$dup.on( 'click', function () {
				var copy = clone( item );
				copy.id = list.reduce( function ( m, x ) {
					return Math.max( m, x.id || 0 );
				}, 0 ) + 1;
				list.splice( index + 1, 0, copy );
				markDirty();
				onRedraw();
			} );
			$head.append( $dup );
		}
		var $del = $( '<button type="button" class="fs-b-icon-btn" title="' + esc( T.delete ) + '"><span class="dashicons dashicons-trash"></span></button>' );
		$del.prop( 'disabled', list.length <= 1 && opts.keepOne ).on( 'click', function () {
			list.splice( index, 1 );
			markDirty();
			onRedraw();
		} );
		$head.append( $del );
		$head.on( 'click', '.fs-b-card-toggle', function () {
			$card.toggleClass( 'is-collapsed' );
		} );

		var $body = $( '<div class="fs-b-card-body"></div>' );
		return { $card: $card.append( $head, $body ), $body: $body };
	}

	function renderNotifications() {
		var list = form.settings.notifications;
		var redraw = function () {
			renderSettings();
		};
		var schema = applyFilters( 'notificationSchema', [
			{ key: 'to', type: 'text', label: T.sendTo, smart_tags: true, help: T.sendToHelp },
			{ key: 'cc', type: 'text', label: T.cc, smart_tags: true },
			{ key: 'bcc', type: 'text', label: T.bcc, smart_tags: true },
			{ key: 'subject', type: 'text', label: T.subject, smart_tags: true },
			{ key: 'from_name', type: 'text', label: T.fromName, smart_tags: true },
			{ key: 'from_email', type: 'text', label: T.fromEmail, smart_tags: true },
			{ key: 'reply_to', type: 'text', label: T.replyTo, smart_tags: true },
			{ key: 'message', type: 'textarea', label: T.message, smart_tags: true, help: T.messageHelp },
		] );
		list.forEach( function ( n, i ) {
			var c = card( n, list, i, redraw, { toggle: true, keepOne: false, canAdd: true } );
			controls( schema, n, c.$body );
			doAction( 'notificationCard', c.$body, n );
			if ( ! B.isPro ) {
				c.$body.append( proLockRow( T.conditionalEmails, 'logic' ) );
			}
			$settings.append( c.$card );
		} );
		var $add = $( '<button type="button" class="fs-b-sbtn fs-b-add-card"><span class="dashicons dashicons-plus-alt2"></span> ' + esc( T.addNotification ) + '</button>' );
		$add.on( 'click', function () {
			var n = clone( list[ 0 ] || {
				to: '{admin_email}', cc: '', bcc: '', subject: '', from_name: '{site_name}', from_email: '{admin_email}', reply_to: '', message: '{all_fields}',
			} );
			n.id = list.length + 1;
			n.name = T.newNotification;
			n.enabled = true;
			delete n.logic;
			list.push( n );
			markDirty();
			redraw();
		} );
		$settings.append( $add );
	}

	function renderConfirmations() {
		var list = form.settings.confirmations;
		var multiple = applyFilters( 'multipleConfirmations', false );
		var redraw = function () {
			renderSettings();
		};
		var pageChoices = { 0: T.select };
		B.pages.forEach( function ( p ) {
			pageChoices[ p.id ] = p.title;
		} );
		var schema = [
			{ key: 'type', type: 'select', label: T.afterSubmit, choices: { message: T.showMessage, page: T.goToPage, redirect: T.goToUrl } },
			{ key: 'message', type: 'textarea', label: T.message, smart_tags: true, show_if: { type: 'message' } },
			{ key: 'page_id', type: 'select', label: T.page, choices: pageChoices, show_if: { type: 'page' } },
			{ key: 'redirect', type: 'text', label: T.webAddress, smart_tags: true, show_if: { type: 'redirect' }, help: T.redirectHelp },
		];
		list.forEach( function ( c, i ) {
			if ( ! multiple && i > 0 ) {
				return; // Lite uses the first confirmation only.
			}
			var box = card( c, list, i, redraw, { toggle: false, keepOne: true, canAdd: multiple } );
			controls( schema, c, box.$body );
			doAction( 'confirmationCard', box.$body, c, i );
			$settings.append( box.$card );
		} );
		if ( multiple ) {
			var $add = $( '<button type="button" class="fs-b-sbtn fs-b-add-card"><span class="dashicons dashicons-plus-alt2"></span> ' + esc( T.addConfirmation ) + '</button>' );
			$add.on( 'click', function () {
				list.push( { id: list.length + 1, name: T.newConfirmation, type: 'message', message: '', page_id: 0, redirect: '' } );
				markDirty();
				redraw();
			} );
			$settings.append( $add );
		} else if ( ! B.isPro ) {
			$settings.append( proLockRow( T.conditionalConfirmations, 'logic' ) );
		}
	}

	/* ------------------------------------------------------------------
	 * Save, preview, embed, exit
	 * ---------------------------------------------------------------- */

	function save() {
		var $btn = $( '#fs-b-save' ).prop( 'disabled', true ).text( T.saving );
		return $.post( B.ajaxUrl, {
			action: 'fstudio_save_form',
			nonce: B.nonce,
			form_id: B.formId,
			title: title,
			data: JSON.stringify( form ),
		} ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				throw new Error( res && res.data && res.data.message ? res.data.message : T.saveFailed );
			}
			form = res.data.form;
			title = res.data.title;
			dirty = false;
			$btn.text( T.saved );
			$( '#fs-b-status' ).text( '' );
			renderCanvas();
			renderOptions();
			if ( $root.find( '[data-panel="settings"]' ).hasClass( 'is-active' ) ) {
				renderSettings();
			}
			setTimeout( function () {
				if ( ! dirty ) {
					$btn.text( T.save ).prop( 'disabled', false );
				}
			}, 1500 );
		} ).fail( function ( xhr ) {
			var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : ( xhr && xhr.message ? xhr.message : T.saveFailed );
			$btn.text( T.save ).prop( 'disabled', false );
			$( '#fs-b-status' ).text( msg ).addClass( 'is-error' );
		} );
	}

	/* ------------------------------------------------------------------
	 * Test tab: the real form in a frame, with the changes on screen.
	 * Nothing is saved or sent; the frame reports what would happen.
	 * ---------------------------------------------------------------- */

	function startTest() {
		var $box = $( '.fs-b-test-frame' ).addClass( 'is-loading' );
		renderReport( null );
		return $.post( B.ajaxUrl, {
			action: 'fstudio_test_draft',
			nonce: B.nonce,
			form_id: B.formId,
			title: title,
			data: JSON.stringify( form ),
		} ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				throw new Error( T.testFailed );
			}
			// The frame says when the form is ready; 'load' also waits for the theme's images and fonts.
			$( '#fs-b-test-frame' ).one( 'load', function () {
				$box.removeClass( 'is-loading' );
			} ).attr( 'src', res.data.url );
		} ).fail( function () {
			$box.removeClass( 'is-loading' );
			$( '#fs-b-test-report' ).html( '<p class="fs-b-test-error">' + esc( T.testFailed ) + '</p>' );
		} );
	}

	function renderReport( r ) {
		var $out = $( '#fs-b-test-report' );
		if ( ! r ) {
			$out.html( '<p class="fs-b-test-empty"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span>' + esc( T.testEmpty ) + '</span></p>' );
			return;
		}
		var html = '<h3>' + esc( T.testTitle ) + '</h3>';

		html += '<div class="fs-b-test-block"><h4><span class="dashicons dashicons-database" aria-hidden="true"></span>' + esc( T.testEntry ) + '</h4>';
		if ( ! r.stored ) {
			html += '<p class="fs-b-test-warn">' + esc( T.testNotStored ) + '</p>';
		}
		html += '<dl class="fs-b-test-entry">' + ( r.entry || [] ).map( function ( row ) {
			return '<dt>' + esc( row.label ) + '</dt><dd' + ( '' === row.value ? ' class="is-blank">' + esc( T.testBlank ) : '>' + esc( row.value ) ) + '</dd>';
		} ).join( '' ) + '</dl></div>';

		html += '<div class="fs-b-test-block"><h4><span class="dashicons dashicons-email" aria-hidden="true"></span>' + esc( T.testEmails ) + '</h4>';
		if ( ! ( r.emails || [] ).length ) {
			html += '<p class="fs-b-muted">' + esc( T.testNoEmails ) + '</p>';
		}
		( r.emails || [] ).forEach( function ( m ) {
			var body;
			if ( 'send' === m.status ) {
				body = '<div><span>' + esc( T.testTo ) + ':</span> ' + esc( m.to ) + '</div><div><span>' + esc( T.testSubject ) + ':</span> ' + esc( m.subject ) + '</div>';
			} else {
				body = '<div class="fs-b-test-warn">' + esc( { off: T.testOff, skipped: T.testSkipped, no_address: T.testNoAddress }[ m.status ] || '' ) + '</div>';
			}
			html += '<div class="fs-b-test-mail is-' + esc( m.status ) + '"><strong>' + esc( m.name ) + '</strong>' + body + '</div>';
		} );
		html += '</div>';

		if ( r.payment > 0 ) {
			html += '<div class="fs-b-test-block"><h4><span class="dashicons dashicons-money-alt" aria-hidden="true"></span>' + esc( T.testPayment ) + '</h4><p>' + esc( T.testPaymentText.replace( '%s', money( r.payment ) ) ) + '</p></div>';
		}

		html += '<div class="fs-b-test-block"><h4><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>' + esc( T.testAfter ) + '</h4><p>' +
			( r.redirect ? esc( T.testRedirect ) + ' ' + ( /^https?:\/\//i.test( r.redirect ) ? '<a href="' + esc( r.redirect ) + '" target="_blank" rel="noopener">' + esc( r.redirect ) + '</a>' : esc( r.redirect ) ) : esc( T.testMessage ) ) + '</p></div>';
		html += '<p class="fs-b-test-note"><span class="dashicons dashicons-shield" aria-hidden="true"></span><span>' + esc( T.testNothing ) + '</span></p>';
		$out.html( html );
	}

	function bindTest() {
		$( '#fs-b-test-restart' ).on( 'click', startTest );
		$root.on( 'click', '.fs-b-devices button', function () {
			$root.find( '.fs-b-devices button' ).removeClass( 'is-active' ).attr( 'aria-pressed', 'false' );
			$( this ).addClass( 'is-active' ).attr( 'aria-pressed', 'true' );
			$( '.fs-b-test-frame' ).attr( 'data-device', $( this ).data( 'device' ) );
		} );
		// Only the test frame is listened to, and only while it shows this site: a link clicked
		// inside it could open another site in the frame, which must not be able to send a report.
		window.addEventListener( 'message', function ( e ) {
			var frame = document.getElementById( 'fs-b-test-frame' );
			if ( ! frame || e.source !== frame.contentWindow || ! e.data || ! frame.getAttribute( 'src' ) ) {
				return;
			}
			if ( e.origin !== new URL( frame.getAttribute( 'src' ), window.location.href ).origin ) {
				return;
			}
			if ( 'fstudio-test-ready' === e.data.type ) {
				$( '.fs-b-test-frame' ).removeClass( 'is-loading' );
			} else if ( 'fstudio-test' === e.data.type ) {
				renderReport( e.data.report );
			}
		} );
	}

	function bindChrome() {
		$root.on( 'click', '.fs-b-tabs button', function () {
			var tab = $( this ).data( 'tab' );
			$root.find( '.fs-b-tabs button' ).removeClass( 'is-active' );
			$( this ).addClass( 'is-active' );
			$root.find( '.fs-b-panel' ).removeClass( 'is-active' ).filter( '[data-panel="' + tab + '"]' ).addClass( 'is-active' );
			if ( 'settings' === tab ) {
				renderSettings();
			} else if ( 'test' === tab ) {
				startTest();
			} else {
				renderCanvas();
				renderOptions();
			}
		} );
		$root.on( 'click', '.fs-b-subtabs button', function () {
			switchSub( $( this ).data( 'sub' ) );
		} );
		$settingsNav.on( 'click', 'button', function () {
			if ( $( this ).hasClass( 'is-locked' ) ) {
				upsell( $( this ).text().replace( 'PRO', '' ).trim() );
				return;
			}
			section = $( this ).data( 'section' );
			renderSettings();
		} );
		$( '#fs-b-title' ).on( 'input', function () {
			title = this.value;
			$( '#fs-b-form-title' ).text( title || T.untitled );
			markDirty();
		} );
		$( '#fs-b-save' ).on( 'click', save );
		$( document ).on( 'keydown', function ( e ) {
			if ( ( e.ctrlKey || e.metaKey ) && 's' === e.key.toLowerCase() ) {
				e.preventDefault();
				save();
			}
		} );
		$( '#fs-b-preview' ).attr( 'href', B.previewUrl ).on( 'click', function ( e ) {
			if ( ! dirty ) {
				return;
			}
			e.preventDefault();
			var w = window.open( 'about:blank', '_blank' );
			save().then( function () {
				if ( w ) {
					w.location = B.previewUrl;
				}
			} );
		} );
		$( '#fs-b-exit' ).attr( 'href', B.exitUrl ).on( 'click', function ( e ) {
			if ( dirty && ! window.confirm( T.unsaved ) ) {
				e.preventDefault();
			} else {
				dirty = false;
			}
		} );
		$( window ).on( 'beforeunload', function () {
			if ( dirty ) {
				return T.unsaved;
			}
		} );

		var $modal = $( '#fs-b-embed-modal' );
		$( '#fs-b-embed' ).on( 'click', function () {
			$modal.prop( 'hidden', false );
		} );
		$modal.on( 'click', function ( e ) {
			if ( e.target === this || $( e.target ).is( '[data-close]' ) ) {
				$modal.prop( 'hidden', true );
			}
		} );
		$( document ).on( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				$root.find( '.fs-b-modal' ).prop( 'hidden', true );
			}
		} );
		$( '#fs-b-new-page' ).on( 'click', function () {
			var $b = $( this );
			var $done = $( '#fs-b-new-page-done' );
			$b.prop( 'disabled', true );
			$done.prop( 'hidden', false ).removeClass( 'is-error' ).text( T.pageCreating );
			$.post( B.ajaxUrl, { action: 'fstudio_create_page', nonce: B.nonce, form_id: B.formId, title: $( '#fs-b-title' ).val() } ).done( function ( res ) {
				if ( ! res || ! res.success ) {
					$done.addClass( 'is-error' ).text( res && res.data && res.data.message ? res.data.message : T.pageFailed );
					$b.prop( 'disabled', false );
					return;
				}
				// A new tab, so unsaved changes here stay put.
				$done.text( T.pageCreated + ' ' ).append( $( '<a target="_blank" rel="noopener"></a>' ).attr( 'href', res.data.edit ).text( T.pageOpen + ' \u2197' ) );
			} ).fail( function ( xhr ) {
				var msg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
				$done.addClass( 'is-error' ).text( msg || T.pageFailed );
				$b.prop( 'disabled', false );
			} );
		} );
		$( '#fs-b-copy' ).on( 'click', function () {
			var $b = $( this );
			var text = $( '#fs-b-shortcode' ).text();
			( navigator.clipboard ? navigator.clipboard.writeText( text ) : Promise.reject() ).then( function () {
				$b.text( T.copied );
				setTimeout( function () {
					$b.text( T.copy );
				}, 1500 );
			} ).catch( function () {
				window.prompt( T.copy, text );
			} );
		} );
	}

	function bindCanvas() {
		$fields.sortable( {
			items: '> .fs-b-field, > .fs-b-add-btn',
			placeholder: 'fs-b-placeholder',
			tolerance: 'pointer',
			cancel: '.fs-b-field-tools button',
			forcePlaceholderSize: true,
			start: function ( e, ui ) {
				ui.placeholder.height( Math.min( ui.item.outerHeight(), 120 ) );
			},
			update: function () {
				absorbDropped();
				var order = $fields.children( '.fs-b-field' ).map( function () {
					return parseInt( $( this ).attr( 'data-id' ), 10 );
				} ).get();
				form.fields.sort( function ( a, b ) {
					return order.indexOf( parseInt( a.id, 10 ) ) - order.indexOf( parseInt( b.id, 10 ) );
				} );
				markDirty();
			},
			stop: absorbDropped,
		} );

		$fields.on( 'click', '.fs-b-field', function ( e ) {
			var id = $( this ).attr( 'data-id' );
			var act = $( e.target ).closest( '[data-act]' ).data( 'act' );
			if ( 'dup' === act ) {
				duplicateField( id );
			} else if ( 'del' === act ) {
				deleteField( id );
			} else {
				select( parseInt( id, 10 ) );
			}
		} );
		$fields.on( 'keydown', '.fs-b-field', function ( e ) {
			if ( 'Enter' === e.key || ' ' === e.key ) {
				e.preventDefault();
				select( parseInt( $( this ).attr( 'data-id' ), 10 ) );
			}
		} );
		$palette.on( 'click', '.fs-b-add-btn', function () {
			if ( $( this ).hasClass( 'is-locked' ) ) {
				upsell( $( this ).find( 'span' ).eq( 1 ).text() );
				return;
			}
			addField( $( this ).data( 'type' ) );
		} );
	}

	/* A palette button dropped onto the canvas becomes a new field at that spot. */
	function absorbDropped() {
		var $btn = $fields.children( '.fs-b-add-btn' );
		if ( ! $btn.length ) {
			return;
		}
		var index = $fields.children( '.fs-b-field, .fs-b-add-btn' ).index( $btn.first() );
		var typeName = $btn.first().data( 'type' );
		$btn.remove();
		addField( typeName, index );
	}

	/* ------------------------------------------------------------------
	 * Public API for add-ons
	 * ---------------------------------------------------------------- */

	window.FormStudioBuilder = {
		addAction: addAction,
		addFilter: addFilter,
		api: {
			B: B,
			T: T,
			form: function () {
				return form;
			},
			esc: esc,
			clone: clone,
			type: type,
			fieldById: fieldById,
			money: money,
			isMulti: isMulti,
			inputFields: inputFields,
			choiceList: choiceList,
			markDirty: markDirty,
			refreshField: refreshField,
			renderCanvas: renderCanvas,
			renderOptions: renderOptions,
			renderSettings: renderSettings,
			control: control,
			controls: controls,
			sectionBox: sectionBox,
			tagButton: tagButton,
			upsell: upsell,
		},
	};

	/* ------------------------------------------------------------------
	 * Boot
	 * ---------------------------------------------------------------- */

	$( function () {
		$root = $( '#fs-builder' );
		$palette = $( '#fs-b-palette' );
		$fields = $( '#fs-b-fields' );
		$options = $( '#fs-b-options' );
		$settings = $( '#fs-b-settings' );
		$settingsNav = $( '#fs-b-settings-nav' );

		bindCanvas();
		renderPalette();
		bindChrome();
		bindTest();
		renderCanvas();
		renderOptions();
		$( '#fs-b-save' ).prop( 'disabled', false );

		// Links from other screens: #test opens the Test tab, #embed the Embed dialog.
		function openFromHash() {
			if ( '#test' === window.location.hash ) {
				$root.find( '.fs-b-tabs [data-tab="test"]' ).trigger( 'click' );
			} else if ( '#embed' === window.location.hash ) {
				$( '#fs-b-embed' ).trigger( 'click' );
			}
		}
		openFromHash();
		$( window ).on( 'hashchange', openFromHash );
	} );
}( jQuery ) );
