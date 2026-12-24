/* Photo picker for vehicle galleries and sharing images. */
document.addEventListener( 'click', ( event ) => {
	const box = event.target.closest( '.nccore-media' );
	if ( ! box || ! event.target.matches( 'button' ) ) {
		return;
	}
	const input = box.querySelector( 'input' );
	const thumbs = box.querySelector( '.nccore-thumbs' );
	const changed = () => input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	if ( event.target.matches( '.nccore-clear' ) ) {
		input.value = '';
		thumbs.replaceChildren();
		changed();
		return;
	}
	const frame = window.wp.media( { multiple: box.dataset.multiple ? 'add' : false, library: { type: 'image' }, button: { text: 'Use' } } );
	frame.on( 'open', () => input.value.split( ',' ).filter( Boolean ).forEach( ( id ) => frame.state().get( 'selection' ).add( window.wp.media.attachment( id ) ) ) );
	frame.on( 'select', () => {
		const picked = frame.state().get( 'selection' ).toJSON();
		input.value = picked.map( ( p ) => p.id ).join( ',' );
		thumbs.replaceChildren( ...picked.map( ( p ) => Object.assign( new Image(), { src: p.sizes?.thumbnail?.url ?? p.url, alt: '' } ) ) );
		changed();
	} );
	frame.open();
} );
