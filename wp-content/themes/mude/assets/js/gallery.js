/* "Load more" and photo popup of the gallery, as in the prototype. inc/blocks.php prints this file
   right after the gallery, so that the later photos are hidden before the browser can load them.
   It sits in the page content, whose filters take a "less than" sign for the start of a tag. */
( () => {
	const BATCH = 14;
	const DELAY = 2000;
	const photos = [ ...document.querySelectorAll( '.photo-gallery figure' ) ];
	const loadMore = document.getElementById( 'load-more' );

	photos.forEach( ( figure, number ) => ( figure.hidden = number >= BATCH ) );
	loadMore.hidden = BATCH >= photos.length;

	// The spinner stays until the photo is there, and for at least DELAY.
	const show = ( figure ) => {
		const image = figure.querySelector( 'img' );
		figure.classList.add( 'loading' );
		figure.hidden = false;
		const loaded = new Promise( ( resolve ) => {
			if ( image.naturalWidth ) {
				resolve();
			} else {
				image.onload = image.onerror = resolve;
			}
		} );
		Promise.all( [ loaded, new Promise( ( resolve ) => setTimeout( resolve, DELAY ) ) ] ).then( () => figure.classList.remove( 'loading' ) );
	};
	loadMore.addEventListener( 'click', () => {
		photos.filter( ( figure ) => figure.hidden ).slice( 0, BATCH ).forEach( show );
		loadMore.hidden = ! photos.some( ( figure ) => figure.hidden );
	} );

	// The dialog comes with the footer. Until then the link opens the file.
	const popup = () => document.getElementById( 'pop' );
	photos.forEach( ( figure ) => {
		const link = figure.querySelector( 'a' );
		link.addEventListener( 'click', ( event ) => {
			const pop = popup();
			if ( ! pop || event.ctrlKey || event.metaKey || event.shiftKey ) {
				return;
			}
			event.preventDefault();
			// The file of the tile shows at once, at the size of the full file, which replaces it
			// when it has arrived. A new element: a reused one keeps showing the previous photo.
			const thumbnail = link.querySelector( 'img' );
			const { width, height } = link.dataset;
			const large = new Image();
			large.alt = thumbnail.alt;
			large.style.width = `min(100%, ${ width }px, (100dvh - 160px) * ${ width / height })`;
			large.style.aspectRatio = `${ width } / ${ height }`;
			large.src = thumbnail.currentSrc || thumbnail.src;
			const preload = new Image();
			preload.onload = () => ( large.src = link.href );
			preload.src = link.href;
			pop.querySelector( 'img' ).replaceWith( large );
			pop.querySelector( 'p' ).textContent = figure.querySelector( 'figcaption' ).textContent;
			// A click beside the photo hits the dialog itself. The listener is on the dialog:
			// iOS Safari does not pass such a tap on to the document. It must return nothing,
			// because "false" would cancel the click on the close button.
			pop.onclick = ( click ) => {
				if ( click.target === pop ) {
					pop.close();
				}
			};
			pop.showModal();
		} );
	} );
	// A page that the back button restores from the cache must not keep the popup open.
	window.addEventListener( 'pageshow', ( event ) => event.persisted && popup()?.close() );
} )();
