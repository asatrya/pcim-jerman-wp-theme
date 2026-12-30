/* Mobile menu, as in the prototype. */
( () => {
	const nav = document.getElementById( 'nav' );
	const button = document.getElementById( 'burger' );
	if ( ! nav || ! button ) {
		return;
	}
	const toggleMenu = ( open ) => {
		nav.classList.toggle( 'open', open );
		button.setAttribute( 'aria-expanded', open );
		button.textContent = open ? button.dataset.close : button.dataset.menu;
	};
	button.addEventListener( 'click', () => toggleMenu( ! nav.classList.contains( 'open' ) ) );
	// A page that the back button restores from the cache must not keep the menu open.
	window.addEventListener( 'pageshow', ( event ) => event.persisted && toggleMenu( false ) );
} )();
