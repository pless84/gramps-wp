/**
 * Editor side of the Gramps blocks. All four are rendered by PHP; the editor
 * shows a server-side preview and the settings in the sidebar.
 * Plain script (no build step) using the wp.* globals.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, TextControl, SelectControl, RangeControl, Placeholder } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const { __ } = wp.i18n;

	function preview( name, attributes, emptyLabel, needsId ) {
		if ( needsId && ! attributes.id ) {
			return el( Placeholder, { icon: 'groups', label: emptyLabel, instructions: __( 'Enter a Gramps ID (for example I0044) in the block settings.', 'gramps-wp' ) } );
		}
		return el( ServerSideRender, { block: name, attributes } );
	}

	function idControl( attributes, setAttributes ) {
		return el( TextControl, {
			label: __( 'Gramps ID of the person', 'gramps-wp' ),
			help: __( 'Shown on the person\'s page in Gramps, e.g. I0044.', 'gramps-wp' ),
			value: attributes.id,
			onChange: ( id ) => setAttributes( { id: id.trim().toUpperCase() } ),
		} );
	}

	registerBlockType( 'gramps-wp/person', {
		edit( { attributes, setAttributes } ) {
			return el( 'div', useBlockProps(),
				el( InspectorControls, null, el( PanelBody, { title: __( 'Person', 'gramps-wp' ) }, idControl( attributes, setAttributes ) ) ),
				preview( 'gramps-wp/person', attributes, __( 'Gramps person', 'gramps-wp' ), true )
			);
		},
		save: () => null,
	} );

	registerBlockType( 'gramps-wp/tree', {
		edit( { attributes, setAttributes } ) {
			return el( 'div', useBlockProps(),
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Chart', 'gramps-wp' ) },
						idControl( attributes, setAttributes ),
						el( SelectControl, {
							label: __( 'Show', 'gramps-wp' ),
							value: attributes.type,
							options: [
								{ label: __( 'Ancestors', 'gramps-wp' ), value: 'ancestors' },
								{ label: __( 'Descendants', 'gramps-wp' ), value: 'descendants' },
							],
							onChange: ( type ) => setAttributes( { type } ),
						} ),
						el( RangeControl, {
							label: __( 'Generations', 'gramps-wp' ),
							min: 1, max: 6,
							value: attributes.generations,
							onChange: ( generations ) => setAttributes( { generations } ),
						} )
					)
				),
				preview( 'gramps-wp/tree', attributes, __( 'Gramps family tree chart', 'gramps-wp' ), true )
			);
		},
		save: () => null,
	} );

	[ 'gramps-wp/search', 'gramps-wp/surnames' ].forEach( ( name ) => {
		registerBlockType( name, {
			edit( { attributes } ) {
				return el( 'div', useBlockProps(), preview( name, attributes, '', false ) );
			},
			save: () => null,
		} );
	} );
} )( window.wp );
