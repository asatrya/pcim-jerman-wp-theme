// TASK-021, optional: seeded random actions on locked pages, as the user "editor". After every
// action the blocks must be as before: names, nesting and every attribute apart from the texts.
// Then each page must save, and every text must still take typing. Needs Playwright, Google
// Chrome and macOS keys.
//
//     MUDE_URL=http://localhost:8088 NODE_PATH=<folder with playwright>/node_modules \
//       node tests/patterns/random_test.js [seed ...]
//
// Default seeds: 1 2 3. PAGES=home,foundations picks pages, STEPS=120 sets the actions per run.
// Another instance: also set COMPOSE_PROJECT_NAME. The script makes temporary copies of the
// Indonesian pages and deletes them at the end. It takes several minutes under emulation.
'use strict';
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( 'playwright' );

const ROOT = path.resolve( __dirname, '../..' );
const URL_SITE = ( process.env.MUDE_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const TAG = 'a' + Date.now().toString( 36 );
const STEPS = Number( process.env.STEPS || 120 );
const PAGES = ( process.env.PAGES || 'home,foundations,about,contact,history' ).split( ',' );

function password( name ) {
	if ( process.env[ name ] ) {
		return process.env[ name ];
	}
	const lines = fs.readFileSync( path.join( ROOT, '.env' ), 'utf8' ).split( '\n' );
	return lines.filter( ( line ) => line.startsWith( name + '=' ) ).pop().slice( name.length + 1 );
}

const wp = ( code ) => execFileSync( path.join( ROOT, 'bin/wp.sh' ), [ 'eval', code ], { encoding: 'utf8' } );

const createPages = () => JSON.parse( wp( `
	wp_set_current_user( get_user_by( 'login', 'admin' )->ID );
	$out = array();
	foreach ( apply_filters( 'mude_core_initial_pages', array() ) as $p ) {
		if ( 'id' !== $p['language'] ) { continue; }
		$id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $p['title'],
			'post_name' => 'test-pattern-${ TAG }-' . $p['key'], 'post_content' => $p['content'],
			'meta_input' => array( 'mude_page_key' => $p['key'], 'mude_test_pattern' => '${ TAG }' ) ) ), true );
		pll_set_post_language( $id, $p['language'] );
		$out[ $p['key'] ] = $id;
	}
	echo wp_json_encode( $out );
` ) );

const deletePages = () => wp( `
	foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array_values( get_post_stati() ), 'numberposts' => -1, 'lang' => '',
		'meta_key' => 'mude_test_pattern', 'meta_value' => '${ TAG }', 'fields' => 'ids' ) ) as $id ) { wp_delete_post( $id, true ); }
` );

// Everything of a block except its text.
const shape = ( page ) => page.evaluate( () => {
	const walk = ( blocks ) => blocks.map( ( b ) => {
		const a = JSON.parse( JSON.stringify( b.attributes ) );
		for ( const k of [ 'content', 'text', 'ig', 'yt', 'nl' ] ) {
			delete a[ k ];
		}
		if ( a.metadata ) {
			delete a.metadata.noteId;
			if ( ! Object.keys( a.metadata ).length ) {
				delete a.metadata;
			}
		}
		return [ b.name, Object.keys( a ).sort().map( ( k ) => [ k, a[ k ] ] ), walk( b.innerBlocks ) ];
	} );
	return JSON.stringify( walk( window.wp.data.select( 'core/block-editor' ).getBlocks() ) );
} );

async function edit( page, id ) {
	await page.goto( `${ URL_SITE }/wp-admin/post.php?post=${ id }&action=edit`, { waitUntil: 'domcontentloaded' } );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' )?.getBlocks().length > 0 );
	await page.evaluate( () => {
		const preferences = window.wp.data.dispatch( 'core/preferences' );
		preferences.set( 'core/edit-post', 'welcomeGuide', false );
		preferences.set( 'core', 'enableChoosePatternModal', false );
	} );
	await page.waitForSelector( 'iframe[name="editor-canvas"]' );
	const frame = page.frame( { name: 'editor-canvas' } );
	await frame.waitForSelector( '[data-block]' );
	await page.waitForTimeout( 1000 );
	return frame;
}

// The status of the save, or 'clean' when there is nothing to save.
async function save( page, id ) {
	await page.waitForFunction( () => ! window.wp.data.select( 'core/editor' ).isSavingPost(), null, { timeout: 30000 } ).catch( () => {} );
	if ( ! await page.evaluate( () => window.wp.data.select( 'core/editor' ).isEditedPostDirty() ) ) {
		return 'clean';
	}
	const response = page.waitForResponse( ( r ) => r.request().method() === 'POST' &&
		new RegExp( `wp/v2/pages/${ id }(\\?|&|$)` ).test( decodeURIComponent( r.url() ) ), { timeout: 60000 } ).catch( () => null );
	await page.evaluate( () => {
		window.wp.data.dispatch( 'core/editor' ).savePost();
	} );
	const answer = await response;
	return answer ? answer.status() : 'not sent';
}

const TEXT = '[data-type="core/paragraph"], [data-type="core/heading"], [data-type="core/list-item"]';
const focus = ( block ) => block.click( { timeout: 3000 } ).catch( () => block.focus( { timeout: 3000 } ).catch( () => {} ) );

// A seeded generator, so that a failed run can be repeated.
function random( seed ) {
	let a = seed >>> 0;
	return () => {
		a = ( a + 0x6D2B79F5 ) | 0;
		let t = Math.imul( a ^ ( a >>> 15 ), 1 | a );
		t = ( t + Math.imul( t ^ ( t >>> 7 ), 61 | t ) ) ^ t;
		return ( ( t ^ ( t >>> 14 ) ) >>> 0 ) / 4294967296;
	};
}

const KEYS = [ 'Enter', 'Shift+Enter', 'Backspace', 'Delete', 'Tab', 'Shift+Tab', 'Space', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'Home', 'End',
	'Shift+ArrowUp', 'Shift+ArrowDown', 'Shift+ArrowRight', 'Shift+Home', 'Shift+End', 'Meta+a', 'Meta+x', 'Meta+c', 'Meta+v', 'Meta+z',
	'Meta+Shift+z', 'Escape', 'Meta+b', 'Meta+i', 'Meta+Shift+d', 'Meta+Alt+t', 'Meta+Alt+y', 'Meta+g', 'Alt+ArrowUp', 'Meta+Shift+Alt+t',
	'Meta+Shift+Alt+y', 'Control+Alt+1', 'Control+Alt+2', 'Control+Alt+0', 'Meta+Alt+l', 'Meta+Alt+c', 'Meta+Alt+r' ];
const TYPED = [ 'a', ' ', '- ', '1. ', '## ', '> ', '/', '---', '2008 ', '[', '``` ', '<!-- wp:html -->', '**x** ' ];
const CLIPS = [
	{ text: 'satu' },
	{ text: 'satu\ndua' },
	{ text: 'satu\r\n\r\ndua' },
	{ text: 'a b', html: '<ul><li>a<ul><li>b</li></ul></li></ul>' },
	{ text: 'h p', html: '<h2 style="color:red" class="has-text-align-center">h</h2><p>p</p>' },
	{ text: 'x', html: '<p style="text-align:center"><img src="x.png">x</p>' },
	{ text: '<!-- wp:paragraph --><p>m</p><!-- /wp:paragraph -->' },
];

// One random action. Returns after writing what it did into the log.
async function act( { page, frame, next, state, log } ) {
	const pick = ( list ) => list[ Math.floor( next() * list.length ) ];
	const dice = next();
	if ( ! state.block || dice < 0.18 ) {
		// Half of the picks go to list items, where Indent once copied a line.
		const items = state.lists && next() < 0.5 ? frame.locator( '[data-type="core/list-item"]' ) : frame.locator( TEXT );
		const index = Math.floor( next() * await items.count() );
		state.block = items.nth( index );
		await state.block.scrollIntoViewIfNeeded().catch( () => {} );
		if ( next() < 0.2 ) {
			log.push( `shift-click ${ index }` );
			await state.block.click( { modifiers: [ 'Shift' ], timeout: 3000 } ).catch( () => {} );
		} else {
			log.push( `click ${ index }` );
			await focus( state.block );
		}
		const where = pick( [ 'Home', 'End', null ] );
		if ( where ) {
			log.push( where );
			await page.keyboard.press( where );
		}
	} else if ( dice < 0.62 ) {
		const key = pick( KEYS );
		log.push( key );
		await page.keyboard.press( key );
	} else if ( dice < 0.78 ) {
		const typed = pick( TYPED );
		log.push( `type ${ JSON.stringify( typed ) }` );
		await page.keyboard.type( typed );
	} else if ( dice < 0.9 ) {
		const clip = pick( CLIPS );
		log.push( `paste ${ JSON.stringify( clip.text ) }` );
		await page.evaluate( async ( c ) => {
			const data = { 'text/plain': new Blob( [ c.text ], { type: 'text/plain' } ) };
			if ( c.html ) {
				data[ 'text/html' ] = new Blob( [ c.html ], { type: 'text/html' } );
			}
			await navigator.clipboard.write( [ new window.ClipboardItem( data ) ] );
		}, clip );
		await page.keyboard.press( 'Meta+v' );
	} else {
		const name = pick( [ 'Indent', 'Outdent', 'Move up', 'Move down', 'Options' ] );
		log.push( `toolbar ${ name }` );
		const button = page.locator( '.block-editor-block-toolbar' ).getByRole( 'button', { name, exact: true } ).first();
		if ( await button.count() ) {
			await button.click( { timeout: 1500 } ).catch( () => {} );
			if ( name === 'Options' ) {
				const items = page.getByRole( 'menu' ).getByRole( 'menuitem' );
				const n = await items.count();
				if ( n ) {
					const item = items.nth( Math.floor( next() * n ) );
					log.push( `menu ${ ( await item.innerText().catch( () => '?' ) ).split( '\n' )[ 0 ] }` );
					await item.click( { timeout: 1500 } ).catch( () => {} );
				}
				await page.keyboard.press( 'Escape' );
			}
		}
	}
	await page.waitForTimeout( 60 );
	if ( await page.locator( '.components-modal__frame' ).count() ) {
		await page.keyboard.press( 'Escape' );
	}
}

// Returns what went wrong, or null.
async function run( { page, id, seed, key, log } ) {
	const next = random( seed * 1000 + key.length );
	const frame = await edit( page, id );
	const before = await shape( page );
	const count = await frame.locator( TEXT ).count();
	const state = { block: null, lists: await frame.locator( '[data-type="core/list-item"]' ).count() };

	for ( let step = 0; step < STEPS; step++ ) {
		await act( { page, frame, next, state, log } );
		if ( await shape( page ) !== before ) {
			return 'structure or design changed';
		}
		if ( await frame.locator( TEXT ).count() !== count ) {
			return 'number of text blocks on screen changed';
		}
		if ( await frame.locator( '.block-editor-warning' ).count() ) {
			return 'block warning';
		}
		if ( await frame.locator( TEXT ).and( frame.locator( '[inert]' ) ).count() ) {
			return 'a text block became inert';
		}
	}

	const first = await save( page, id );
	if ( first !== 200 && first !== 'clean' ) {
		return `save ${ first }`;
	}
	const dead = [];
	await page.keyboard.press( 'Escape' );
	for ( let i = 0; i < count; i++ ) {
		const one = frame.locator( TEXT ).nth( i );
		await one.scrollIntoViewIfNeeded().catch( () => {} );
		await focus( one );
		await page.keyboard.press( 'End' );
		await page.keyboard.type( 'Zz9' );
		if ( ! ( await one.innerText() ).includes( 'Zz9' ) ) {
			dead.push( i );
		}
	}
	if ( dead.length ) {
		return `text blocks that take no typing: ${ dead.join( ',' ) }`;
	}
	if ( await shape( page ) !== before ) {
		return 'structure changed while retyping';
	}
	const last = await save( page, id );
	return last === 200 ? null : `final save ${ last }`;
}

( async () => {
	const seeds = process.argv.length > 2 ? process.argv.slice( 2 ).map( Number ) : [ 1, 2, 3 ];
	let failed = 0;
	const pages = createPages();
	const browser = await chromium.launch( { channel: 'chrome' } );
	try {
		const context = await browser.newContext( { viewport: { width: 1400, height: 1000 }, permissions: [ 'clipboard-read', 'clipboard-write' ] } );
		await context.request.get( URL_SITE + '/wp-login.php', { timeout: 180000 } );
		const login = await context.request.post( URL_SITE + '/wp-login.php', {
			form: { log: 'editor', pwd: password( 'MUDE_EDITOR_PASSWORD' ), testcookie: '1' },
			maxRedirects: 0,
			timeout: 180000,
		} );
		if ( login.status() !== 302 ) {
			throw new Error( 'login as editor failed' );
		}
		const page = await context.newPage();
		page.setDefaultTimeout( 90000 );
		page.on( 'dialog', ( dialog ) => dialog.accept().catch( () => {} ) );

		for ( const key of PAGES ) {
			for ( const seed of seeds ) {
				const log = [];
				const problem = await run( { page, id: pages[ key ], seed, key, log } )
					.catch( ( error ) => error.message.split( '\n' )[ 0 ] );
				console.log( `${ problem ? 'FAIL' : 'ok  ' } ${ key } seed ${ seed }: ${ log.length } actions` );
				if ( problem ) {
					failed++;
					console.log( `     ${ problem }; last actions: ${ log.slice( -8 ).join( ' ; ' ) }` );
				}
			}
		}
	} finally {
		await browser.close();
		deletePages();
	}
	console.log( `${ failed } failed runs` );
	process.exitCode = failed ? 1 : 0;
} )();
