/* "Form Studio form" block: pick a form, preview it with server-side rendering. */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var forms = window.fstudioBlockForms || [];

	wp.blocks.registerBlockType( 'formstudio/form', {
		apiVersion: 3,
		title: __( 'Form Studio form', 'plugova-form-studio' ),
		description: __( 'Add a form built with Form Studio.', 'plugova-form-studio' ),
		category: 'widgets',
		icon: 'feedback',
		keywords: [ 'form', 'contact', 'survey' ],
		attributes: {
			formId: { type: 'number', default: 0 },
			showTitle: { type: 'boolean', default: false },
		},
		edit: function ( props ) {
			var a = props.attributes;
			var options = [ { label: __( '— Select a form —', 'plugova-form-studio' ), value: 0 } ].concat(
				forms.map( function ( f ) {
					return { label: f.title, value: f.id };
				} )
			);
			var picker = el( c.SelectControl, {
				label: __( 'Form', 'plugova-form-studio' ),
				value: a.formId,
				options: options,
				onChange: function ( v ) {
					props.setAttributes( { formId: parseInt( v, 10 ) || 0 } );
				},
				__nextHasNoMarginBottom: true,
			} );

			return el(
				'div',
				be.useBlockProps(),
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Form', 'plugova-form-studio' ) },
						picker,
						el( c.ToggleControl, {
							label: __( 'Show form title', 'plugova-form-studio' ),
							checked: a.showTitle,
							onChange: function ( v ) {
								props.setAttributes( { showTitle: v } );
							},
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				a.formId ?
					el( 'div', { style: { pointerEvents: 'none' } }, el( wp.serverSideRender, { block: 'formstudio/form', attributes: a } ) ) :
					el( c.Placeholder, { icon: 'feedback', label: __( 'Form Studio form', 'plugova-form-studio' ), instructions: forms.length ? __( 'Choose which form to show.', 'plugova-form-studio' ) : __( 'Create a form under Form Studio → Add New first.', 'plugova-form-studio' ) }, forms.length ? picker : null )
			);
		},
		save: function () {
			return null;
		},
	} );
}( window.wp ) );
