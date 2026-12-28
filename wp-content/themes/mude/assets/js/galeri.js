/* "Load more" and photo popup of the gallery, as in the prototype. inc/blok.php prints this file
   right after the gallery, so that the later photos are hidden before the browser can load them.
   It sits in the page content, whose filters take a "less than" sign for the start of a tag. */
( () => {
	const SEKALI = 14;
	const JEDA = 2000;
	const foto = [ ...document.querySelectorAll( '.galeri figure' ) ];
	const lagi = document.getElementById( 'lagi' );

	foto.forEach( ( kotak, nomor ) => ( kotak.hidden = nomor >= SEKALI ) );
	lagi.hidden = SEKALI >= foto.length;

	// The spinner stays until the photo is there, and for at least JEDA.
	const tampil = ( kotak ) => {
		const gambar = kotak.querySelector( 'img' );
		kotak.classList.add( 'muat' );
		kotak.hidden = false;
		const dimuat = new Promise( ( selesai ) => {
			if ( gambar.naturalWidth ) {
				selesai();
			} else {
				gambar.onload = gambar.onerror = selesai;
			}
		} );
		Promise.all( [ dimuat, new Promise( ( selesai ) => setTimeout( selesai, JEDA ) ) ] ).then( () => kotak.classList.remove( 'muat' ) );
	};
	lagi.addEventListener( 'click', () => {
		foto.filter( ( kotak ) => kotak.hidden ).slice( 0, SEKALI ).forEach( tampil );
		lagi.hidden = ! foto.some( ( kotak ) => kotak.hidden );
	} );

	// The dialog comes with the footer. Until then the link opens the file.
	const popup = () => document.getElementById( 'pop' );
	foto.forEach( ( kotak ) => {
		const tautan = kotak.querySelector( 'a' );
		tautan.addEventListener( 'click', ( peristiwa ) => {
			const pop = popup();
			if ( ! pop || peristiwa.ctrlKey || peristiwa.metaKey || peristiwa.shiftKey ) {
				return;
			}
			peristiwa.preventDefault();
			// The file of the tile shows at once, at the size of the full file, which replaces it
			// when it has arrived. A new element: a reused one keeps showing the previous photo.
			const kecil = tautan.querySelector( 'img' );
			const { lebar, tinggi } = tautan.dataset;
			const besar = new Image();
			besar.alt = kecil.alt;
			besar.style.width = `min(100%, ${ lebar }px, (100dvh - 160px) * ${ lebar / tinggi })`;
			besar.style.aspectRatio = `${ lebar } / ${ tinggi }`;
			besar.src = kecil.currentSrc || kecil.src;
			const penuh = new Image();
			penuh.onload = () => ( besar.src = tautan.href );
			penuh.src = tautan.href;
			pop.querySelector( 'img' ).replaceWith( besar );
			pop.querySelector( 'p' ).textContent = kotak.querySelector( 'figcaption' ).textContent;
			// A click beside the photo hits the dialog itself. The listener is on the dialog:
			// iOS Safari does not pass such a tap on to the document. It must return nothing,
			// because "false" would cancel the click on the close button.
			pop.onclick = ( klik ) => {
				if ( klik.target === pop ) {
					pop.close();
				}
			};
			pop.showModal();
		} );
	} );
	// A page that the back button restores from the cache must not keep the popup open.
	window.addEventListener( 'pageshow', ( peristiwa ) => peristiwa.persisted && popup()?.close() );
} )();
