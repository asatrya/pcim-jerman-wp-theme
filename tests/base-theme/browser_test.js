// TASK-020, optional: what only a browser shows. Needs Playwright and Google Chrome.
//
//     MUDE_URL=http://localhost:8088 NODE_PATH=<folder with playwright>/node_modules \
//       node tests/base-theme/browser_test.js
//
// It only reads the site. Expected values come from the prototype.
'use strict';
const assert = require( 'node:assert/strict' );
const { chromium } = require( 'playwright' );

const URL_SITE = ( process.env.MUDE_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const HOMES = { id: '/', de: '/de/', en: '/en/' };
const BURGER = { id: [ 'Menu', 'Tutup' ], de: [ 'Menü', 'Schließen' ], en: [ 'Menu', 'Close' ] };
const WIDTHS = [ 350, 375, 760, 768, 1320, 1321, 1440 ];

const state = ( page ) => page.evaluate( () => {
	const nav = document.getElementById( 'nav' );
	const button = document.getElementById( 'burger' );
	return {
		nav: getComputedStyle( nav ).display,
		button: getComputedStyle( button ).display,
		expanded: button.getAttribute( 'aria-expanded' ),
		label: button.textContent,
	};
} );

async function menu( page, width, language ) {
	const [ shut, open ] = BURGER[ language ];
	const closed = { nav: 'none', button: 'block', expanded: 'false', label: shut };
	const opened = { nav: 'flex', button: 'block', expanded: 'true', label: open };
	if ( width > 1320 ) {
		assert.deepEqual( await state( page ), { nav: 'flex', button: 'none', expanded: 'false', label: shut } );
		return;
	}
	assert.deepEqual( await state( page ), closed );
	for ( const act of [ () => page.click( '#burger' ), () => page.tap( '#burger' ) ] ) {
		await act();
		assert.deepEqual( await state( page ), opened );
		await act();
		assert.deepEqual( await state( page ), closed );
	}
	await page.focus( '#burger' );
	await page.keyboard.press( 'Enter' );
	assert.deepEqual( await state( page ), opened );
	await page.keyboard.press( 'Tab' );
	assert.equal( await page.evaluate( () => document.activeElement.parentElement.id ), 'nav', 'Tab goes into the open menu' );
	for ( const link of await page.locator( '#nav a' ).all() ) {
		assert.ok( ( await link.boundingBox() ).height >= 44, 'menu links are at least 44px high' );
	}
	await page.focus( '#burger' );
	await page.keyboard.press( 'Space' );
	assert.deepEqual( await state( page ), closed );
	assert.ok( ( await page.locator( '#burger' ).boundingBox() ).height >= 44 );
}

async function keyboard( page ) {
	await page.keyboard.press( 'Tab' );
	const skip = await page.evaluate( () => {
		const element = document.activeElement;
		const box = element.getBoundingClientRect();
		return { skip: element.classList.contains( 'skip' ), left: box.left, top: box.top, outline: getComputedStyle( element ).outlineStyle };
	} );
	assert.deepEqual( skip, { skip: true, left: 12, top: 12, outline: 'solid' } );
	await page.keyboard.press( 'Enter' );
	assert.equal( await page.evaluate( () => document.activeElement.id ), 'content' );
}

async function focusRings( page ) {
	// Without the fragment this is a new page load, so Tab starts at the top again.
	await page.goto( page.url().split( '#' )[ 0 ], { waitUntil: 'load' } );
	const seen = [];
	for ( let i = 0; i < 60; i++ ) {
		await page.keyboard.press( 'Tab' );
		const item = await page.evaluate( () => {
			const element = document.activeElement;
			const style = getComputedStyle( element );
			const box = element.getBoundingClientRect();
			return element === document.body ? null : {
				part: element.closest( '.top' ) ? 'header' : element.closest( 'footer' ) ? 'footer' : 'other',
				ring: `${ style.outlineStyle } ${ style.outlineWidth } ${ style.outlineColor }`,
				visible: box.width > 0 && box.height > 0 && box.right > 0 && box.bottom > 0 && box.top < innerHeight,
			};
		} );
		if ( ! item ) {
			break;
		}
		assert.equal( item.ring, 'solid 3px rgb(236, 120, 46)' );
		assert.ok( item.visible, 'the focused element is on screen' );
		seen.push( item.part );
	}
	assert.ok( seen.includes( 'header' ) && seen.includes( 'footer' ), 'Tab reaches header and footer' );
}

( async () => {
	const browser = await chromium.launch( { channel: 'chrome' } );
	let failures = 0;
	for ( const width of WIDTHS ) {
		for ( const [ language, path ] of Object.entries( HOMES ) ) {
			const context = await browser.newContext( { viewport: { width, height: 800 }, hasTouch: true } );
			const page = await context.newPage();
			page.setDefaultTimeout( 90000 );
			const problems = [];
			const hosts = new Set();
			context.on( 'request', ( request ) => request.url().startsWith( 'data:' ) || hosts.add( new URL( request.url() ).host ) );
			page.on( 'console', ( message ) => message.type() === 'error' && problems.push( message.text() ) );
			page.on( 'pageerror', ( error ) => problems.push( error.message ) );
			try {
				await page.goto( URL_SITE + path, { waitUntil: 'networkidle' } );
				const fonts = await page.evaluate( async () => {
					await document.fonts.ready;
					return [ ...document.fonts ].filter( ( face ) => face.status === 'loaded' ).map( ( face ) => face.family.replace( /"/g, '' ) );
				} );
				assert.ok( fonts.includes( 'El Messiri' ) && fonts.includes( 'Alegreya Sans' ), 'both fonts load' );
				const wide = await page.evaluate( () => [ ...document.querySelectorAll( '.top *, footer *' ) ]
					.filter( ( element ) => ! element.closest( 'svg' ) )
					.map( ( element ) => element.getBoundingClientRect() )
					.filter( ( box ) => box.width && ( box.right > document.documentElement.clientWidth + 0.5 || box.left < -0.5 ) ).length );
				assert.equal( wide, 0, 'nothing in header or footer sticks out' );
				await keyboard( page );
				await focusRings( page );
				await page.goto( URL_SITE + path, { waitUntil: 'networkidle' } );
				await menu( page, width, language );
				assert.deepEqual( [ ...hosts ], [ new URL( URL_SITE ).host ], 'requests go to the own host only' );
				assert.deepEqual( await context.cookies(), [] );
				assert.deepEqual( problems, [], 'no console errors' );
				console.log( `ok   ${ width } ${ language }` );
			} catch ( error ) {
				failures++;
				console.log( `FAIL ${ width } ${ language }: ${ error.message }` );
			}
			await context.close();
		}
	}
	await browser.close();
	process.exitCode = failures ? 1 : 0;
} )();
