/* Editor side of every NYC Comfort block: a live preview plus plain settings on the right. */
( function ( wp ) {
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, InnerBlocks, useBlockProps } = wp.blockEditor;
	const { PanelBody, TextControl, TextareaControl, SelectControl, ToggleControl, Disabled } = wp.components;
	const Preview = wp.serverSideRender;

	function control( key, c, value, set ) {
		const props = { key, label: c.label, value, onChange: ( v ) => set( { [ key ]: v } ), __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
		if ( c.type === 'toggle' ) {
			return el( ToggleControl, { key, label: c.label, checked: !! value, onChange: props.onChange, __nextHasNoMarginBottom: true } );
		}
		if ( c.type === 'number' ) {
			return el( TextControl, { ...props, type: 'number', min: 1, onChange: ( v ) => set( { [ key ]: parseInt( v, 10 ) || 1 } ) } );
		}
		if ( c.type === 'select' ) {
			return el( SelectControl, { ...props, options: c.choices } );
		}
		return el( c.type === 'textarea' ? TextareaControl : TextControl, c.type === 'textarea' ? { ...props, rows: 5 } : props );
	}

	Object.entries( window.nccoreBlocks || {} ).forEach( ( [ name, block ] ) => {
		const controls = Object.entries( block.controls );
		const scene = name === 'scene';
		const pinned = [ 'page-hero', 'page-index', 'vehicle', 'header-actions', 'map-credit' ].includes( name );
		wp.blocks.registerBlockType( 'nyc-comfort/' + name, {
			title: block.title,
			edit( { attributes, setAttributes, context } ) {
				const props = useBlockProps( { className: scene ? 'nccore-scene' : 'nccore-preview' } );
				const panel = controls.length ? el( InspectorControls, {}, el( PanelBody, { title: block.title }, controls.map( ( [ key, c ] ) => control( key, c, attributes[ key ], setAttributes ) ) ) ) : null;
				if ( scene ) {
					return el( Fragment, {}, panel, el( 'div', props, el( 'div', { className: 'sheet' }, el( InnerBlocks, { template: [ [ 'core/heading', { level: 2 } ], [ 'core/paragraph' ] ] } ) ) ) );
				}
				return el( Fragment, {}, panel, el( 'div', props, el( Disabled, {}, el( Preview, { block: 'nyc-comfort/' + name, attributes, urlQueryArgs: context && context.postId ? { post_id: context.postId } : {}, EmptyResponsePlaceholder: () => el( 'p', { className: 'nccore-empty' }, pinned ? block.title + ': shown on the page itself.' : block.title + ': nothing to show yet. Choose the settings on the right.' ) } ) ) ) );
			},
			save: () => ( scene ? el( InnerBlocks.Content ) : null ),
		} );
	} );
} )( window.wp );
