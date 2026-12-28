/* Mobile menu, as in the prototype. */
( () => {
	const nav = document.getElementById( 'nav' );
	const tombol = document.getElementById( 'burger' );
	if ( ! nav || ! tombol ) {
		return;
	}
	const menu = ( buka ) => {
		nav.classList.toggle( 'open', buka );
		tombol.setAttribute( 'aria-expanded', buka );
		tombol.textContent = buka ? tombol.dataset.tutup : tombol.dataset.menu;
	};
	tombol.addEventListener( 'click', () => menu( ! nav.classList.contains( 'open' ) ) );
	// A page that the back button restores from the cache must not keep the menu open.
	window.addEventListener( 'pageshow', ( peristiwa ) => peristiwa.persisted && menu( false ) );
} )();
