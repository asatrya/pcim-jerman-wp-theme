// TASK-023, optional: the gallery in a browser. Needs Playwright and Google Chrome.
//
//     MUDE_URL=http://localhost:8088 NODE_PATH=<folder with playwright>/node_modules \
//       node tests/gallery/browser_test.js
//
// It only reads the site, which must hold the imported photos. Expected values come from the
// prototype: 14 photos at a time, a spinner for at least 2 seconds, popup with button, Escape
// and backdrop.
'use strict';
const assert = require( 'node:assert/strict' );
const { chromium } = require( 'playwright' );

const SITE = ( process.env.MUDE_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const PAGES = {
	id: { path: '/program-galeri/', more: 'Muat lebih banyak', close: 'Tutup', first: 'Pengukuhan PRIM Austria' },
	de: { path: '/de/programm-galerie/', more: 'Mehr laden', close: 'Schließen', first: 'Amtseinführung der PRIM Österreich' },
	en: { path: '/en/programme-gallery/', more: 'Load more', close: 'Close', first: 'Inauguration of PRIM Austria' },
};
const DESKTOP = { viewport: { width: 1440, height: 900 } };
const PHONE = { viewport: { width: 375, height: 812 }, hasTouch: true, isMobile: true };
let browser;
let failed = 0;

async function check( name, options, language, body ) {
	const context = await browser.newContext( options );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	page.setDefaultNavigationTimeout( 60000 ); // An emulated server is slow with several pages at once.
	const problems = [];
	const images = [];
	page.on( 'pageerror', ( e ) => problems.push( e.message ) );
	page.on( 'console', ( m ) => m.type() === 'error' && ! ( body === noFullFile && m.text().includes( 'ERR_FAILED' ) ) && problems.push( m.text() ) );
	page.on( 'request', ( r ) => {
		if ( r.resourceType() === 'image' ) images.push( r.url() );
		if ( ! r.url().startsWith( SITE + '/' ) && ! r.url().startsWith( 'data:' ) ) problems.push( 'other host: ' + r.url() );
	} );
	try {
		await page.goto( SITE + PAGES[ language ].path, { waitUntil: 'load' } );
		await body( page, PAGES[ language ], images );
		assert.deepEqual( problems, [] );
		assert.deepEqual( await context.cookies(), [] );
		console.log( `ok   ${ language } ${ options.viewport.width } ${ name }` );
	} catch ( error ) {
		failed++;
		console.log( `FAIL ${ language } ${ options.viewport.width } ${ name }\n     ${ error.message.split( '\n' ).slice( 0, 8 ).join( '\n     ' ) }` );
	}
	await context.close();
}

const state = ( page ) => page.evaluate( () => ( {
	figures: document.querySelectorAll( '.photo-gallery figure' ).length,
	shown: [ ...document.querySelectorAll( '.photo-gallery figure' ) ].filter( ( f ) => f.offsetParent ).length,
	spinners: document.querySelectorAll( '.photo-gallery figure.loading' ).length,
	button: !! document.getElementById( 'load-more' ).offsetParent,
} ) );
const isOpen = ( page ) => page.evaluate( () => document.getElementById( 'pop' ).open );
const focusedPhoto = ( page ) => page.evaluate( () => [ ...document.querySelectorAll( '.photo-gallery a' ) ].indexOf( document.activeElement ) );
const photo = ( page, number ) => page.locator( '.photo-gallery a' ).nth( number );
const scrollY = ( page ) => page.evaluate( () => Math.round( window.scrollY ) );

async function loadMore( page, text, images ) {
	assert.deepEqual( await state( page ), { figures: 34, shown: 14, spinners: 0, button: true } );
	assert.equal( await page.locator( '#load-more' ).textContent(), text.more );

	// Hidden photos are not downloaded, even with the end of the gallery on screen.
	await page.locator( '#load-more' ).scrollIntoViewIfNeeded();
	await page.waitForTimeout( 700 );
	const stem = ( url ) => url.split( '/' ).pop().replace( /(-\d+x\d+)?\.webp$/, '' );
	const hidden = ( await page.$$eval( '.photo-gallery figure[hidden] a', ( links ) => links.map( ( a ) => a.href ) ) ).map( stem );
	assert.equal( hidden.length, 20 );
	assert.deepEqual( images.map( stem ).filter( ( name ) => hidden.includes( name ) ), [] );

	const before = await scrollY( page );
	await page.evaluate( () => {
		const button = document.getElementById( 'load-more' );
		button.addEventListener( 'click', () => ( window.clicked = performance.now() ), { capture: true, once: true } );
		new MutationObserver( () => {
			if ( ! window.spun && ! document.querySelector( '.photo-gallery figure.loading' ) ) window.spun = performance.now() - window.clicked;
		} ).observe( document.querySelector( '.photo-gallery' ), { subtree: true, attributeFilter: [ 'class' ] } );
	} );
	await page.locator( '#load-more' ).click();
	assert.deepEqual( await state( page ), { figures: 34, shown: 28, spinners: 14, button: true } );
	assert.equal( await scrollY( page ), before, 'the page must not scroll' );
	const spinner = await page.$eval( '.photo-gallery figure.loading', ( f ) => [ getComputedStyle( f, '::after' ).width, getComputedStyle( f, '::after' ).animationName, getComputedStyle( f.querySelector( 'img' ) ).opacity ] );
	assert.deepEqual( spinner.slice( 0, 2 ), [ '40px', 'spin' ] );
	for ( const tile of await page.locator( '.photo-gallery figure.loading' ).all() ) await tile.scrollIntoViewIfNeeded();
	await page.waitForFunction( () => window.spun );
	const spun = await page.evaluate( () => window.spun );
	assert.ok( spun >= 1990, `spinner gone after ${ spun } ms, expected at least 2000` );

	await page.locator( '#load-more' ).click();
	assert.deepEqual( await state( page ), { figures: 34, shown: 34, spinners: 6, button: false } );
}

async function popup( page, text ) {
	await photo( page, 0 ).scrollIntoViewIfNeeded();
	const before = await scrollY( page );
	await photo( page, 0 ).click();
	await page.waitForFunction( () => document.querySelector( '#pop img' ).src === document.querySelector( '.photo-gallery a' ).href && document.querySelector( '#pop img' ).complete );
	const shown = await page.evaluate( () => {
		const pop = document.getElementById( 'pop' );
		const image = pop.querySelector( 'img' );
		return {
			caption: pop.querySelector( 'p' ).textContent,
			alt: image.alt,
			fullFile: image.src === document.querySelector( '.photo-gallery a' ).href,
			close: document.activeElement.getAttribute( 'aria-label' ),
			overflow: getComputedStyle( document.documentElement ).overflow,
			fits: image.getBoundingClientRect().bottom <= innerHeight && image.getBoundingClientRect().right <= innerWidth,
		};
	} );
	assert.deepEqual( shown, { caption: text.first, alt: text.first, fullFile: true, close: text.close, overflow: 'hidden', fits: true } );

	await page.locator( '#pop img' ).click();
	assert.equal( await isOpen( page ), true, 'a click on the photo keeps the popup open' );
	await page.locator( '#pop button' ).click();
	assert.deepEqual( [ await isOpen( page ), await focusedPhoto( page ), await scrollY( page ) ], [ false, 0, before ] );
	await photo( page, 0 ).click();
	await page.keyboard.press( 'Escape' );
	assert.deepEqual( [ await isOpen( page ), await focusedPhoto( page ) ], [ false, 0 ] );
	await photo( page, 0 ).click();
	await page.mouse.click( 3, 3 );
	assert.equal( await isOpen( page ), false, 'a click on the backdrop closes the popup' );
}

async function keyboard( page ) {
	await photo( page, 1 ).focus();
	await page.keyboard.press( 'Shift+Tab' );
	assert.equal( await focusedPhoto( page ), 0 );
	await page.keyboard.press( 'Enter' );
	assert.equal( await isOpen( page ), true );
	await page.keyboard.press( 'Enter' ); // The close button has the focus.
	assert.deepEqual( [ await isOpen( page ), await focusedPhoto( page ) ], [ false, 0 ] );
	await page.locator( '#load-more' ).focus();
	await page.keyboard.press( 'Space' );
	assert.equal( ( await state( page ) ).shown, 28 );
}

async function touch( page ) {
	await photo( page, 2 ).tap();
	assert.equal( await isOpen( page ), true );
	await page.locator( '#pop button' ).tap();
	assert.equal( await isOpen( page ), false );
	await photo( page, 2 ).tap();
	// iOS Safari needs the listener on the dialog itself.
	assert.equal( await page.evaluate( () => typeof document.getElementById( 'pop' ).onclick ), 'function' );
	await page.touchscreen.tap( 6, 40 );
	assert.equal( await isOpen( page ), false, 'a tap on the backdrop closes the popup' );
	await page.locator( '#load-more' ).tap();
	assert.equal( ( await state( page ) ).shown, 28 );
}

async function leftToTheBrowser( page ) {
	for ( const key of [ 'ctrlKey', 'metaKey', 'shiftKey' ] ) {
		const prevented = await page.evaluate( ( name ) => {
			let result;
			document.addEventListener( 'click', ( e ) => {
				result = e.defaultPrevented;
				e.preventDefault();
			}, { once: true } );
			document.querySelector( '.photo-gallery a' ).dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true, [ name ]: true } ) );
			return result;
		}, key );
		assert.deepEqual( [ prevented, await isOpen( page ) ], [ false, false ], key );
	}
	// A page restored by the back button must not keep the popup open.
	await photo( page, 0 ).click();
	await page.evaluate( () => dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
	assert.equal( await isOpen( page ), false );
}

async function noScript( page ) {
	assert.equal( await page.locator( '.photo-gallery figure:visible' ).count(), 34 );
	assert.equal( await page.locator( '#load-more' ).isVisible(), false );
	assert.equal( await page.locator( '#pop' ).isVisible(), false );
	const link = await photo( page, 0 ).getAttribute( 'href' );
	await Promise.all( [ page.waitForURL( link ), photo( page, 0 ).click() ] );
}

// Two screenshots of the same photo can differ in single pixels, so compare the average.
const meanDifference = ( page, a, b ) => page.evaluate( async ( sources ) => {
	const [ x, y ] = await Promise.all( sources.map( async ( source ) => {
		const image = new Image();
		image.src = 'data:image/png;base64,' + source;
		await image.decode();
		const canvas = new OffscreenCanvas( image.width, image.height );
		const context = canvas.getContext( '2d' );
		context.drawImage( image, 0, 0 );
		return context.getImageData( 0, 0, image.width, image.height ).data;
	} ) );
	return x.reduce( ( sum, value, i ) => sum + Math.abs( value - y[ i ] ), 0 ) / x.length;
}, [ a.toString( 'base64' ), b.toString( 'base64' ) ] );

// The prototype's popup shows the file its tile has already loaded. Here the popup asks for a
// larger one: while it is on the way the popup shows the file of the tile, in the place the large
// one will take, and never the photo opened before.
async function slowLine( page ) {
	await photo( page, 0 ).scrollIntoViewIfNeeded();
	await photo( page, 0 ).click();
	await page.waitForFunction( () => document.querySelector( '#pop img' ).src === document.querySelector( '.photo-gallery a' ).href && document.querySelector( '#pop img' ).complete );
	await page.keyboard.press( 'Escape' );

	const links = await page.$$eval( '.photo-gallery figure:not([hidden])', ( all ) => all.map( ( f ) => ( { href: f.querySelector( 'a' ).href, caption: f.textContent } ) ) );
	// A tile can be large enough to take the full file itself. Take one that does not.
	let number = 0;
	let tile;
	do {
		number++;
		assert.ok( number < links.length, 'no other photo with a smaller file in its tile than in the popup' );
		await photo( page, number ).scrollIntoViewIfNeeded();
		await page.waitForFunction( ( n ) => document.querySelectorAll( '.photo-gallery img' )[ n ].naturalWidth, number );
		tile = await page.$$eval( '.photo-gallery img', ( all, n ) => all[ n ].currentSrc, number );
	} while ( tile === links[ number ].href || links[ number ].caption === links[ 0 ].caption );
	let release;
	const held = new Promise( ( resolve ) => ( release = resolve ) );
	await page.route( links[ number ].href, async ( route ) => {
		await held;
		await route.continue();
	} );
	const spot = await photo( page, number ).boundingBox();
	// Both clicks of a double click land in the middle of the window, where the photo appears.
	await page.evaluate( ( y ) => scrollBy( 0, y - innerHeight / 2 ), spot.y + spot.height / 2 );
	const at = await photo( page, number ).boundingBox();
	const x = Math.max( at.x + 5, Math.min( at.x + at.width - 5, page.viewportSize().width / 2 ) );
	await page.mouse.dblclick( x, page.viewportSize().height / 2 );
	assert.equal( await isOpen( page ), true, 'a double click keeps the popup open' );
	const read = () => page.$eval( '#pop img', ( image ) => {
		const box = image.getBoundingClientRect();
		return { src: image.src, loaded: image.complete && image.naturalWidth > 0, box: [ box.x, box.y, box.width, box.height ].map( Math.round ) };
	} );
	await page.waitForFunction( () => document.querySelector( '#pop img' ).complete );
	const waiting = await read();
	assert.deepEqual( [ waiting.src, waiting.loaded ], [ tile, true ] );
	release();
	await page.waitForFunction( ( href ) => document.querySelector( '#pop img' ).src === href && document.querySelector( '#pop img' ).complete, links[ number ].href );
	const arrived = await read();
	assert.deepEqual( arrived.box, waiting.box, 'the large file must not move or resize the photo' );
	assert.ok( arrived.box[ 2 ] > 200 && arrived.box[ 3 ] > 150, `popup photo is ${ arrived.box }` );
}

// The large file never arrives: the tile file stays.
async function noFullFile( page ) {
	const href = await photo( page, 0 ).getAttribute( 'href' );
	await page.route( href, ( route ) => route.abort() );
	await photo( page, 0 ).scrollIntoViewIfNeeded();
	await page.waitForFunction( () => document.querySelector( '.photo-gallery img' ).naturalWidth );
	await photo( page, 0 ).click();
	await page.waitForTimeout( 1000 );
	const shown = await page.$eval( '#pop img', ( image ) => [ image.src === document.querySelector( '.photo-gallery img' ).currentSrc, image.naturalWidth > 0 ] );
	assert.deepEqual( shown, [ true, true ] );
}

( async () => {
	browser = await chromium.launch( { channel: 'chrome' } );
	// Each check has its own context, so they can run side by side.
	await Promise.all( Object.keys( PAGES ).map( async ( language ) => {
		await check( 'load more', DESKTOP, language, loadMore );
		await check( 'popup', DESKTOP, language, popup );
		await check( 'popup', PHONE, language, popup );
		await check( 'without JavaScript', { ...DESKTOP, javaScriptEnabled: false }, language, noScript );
	} ) );
	await Promise.all( [
		check( 'load more', PHONE, 'id', loadMore ),
		check( 'keyboard', DESKTOP, 'id', keyboard ),
		check( 'touch', PHONE, 'id', touch ),
		check( 'modified clicks and restored page', DESKTOP, 'id', leftToTheBrowser ),
	] );
	await check( 'slow line', DESKTOP, 'id', slowLine );
	await check( 'slow line', PHONE, 'id', slowLine );
	await check( 'large file fails', DESKTOP, 'id', noFullFile );
	await browser.close();
	console.log( failed ? `${ failed } FAILED` : 'ALL PASSED' );
	process.exitCode = failed ? 1 : 0;
} )();
