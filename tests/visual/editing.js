// TASK-022 with content that the prototype does not have: an Editor adds board members (with and
// without photo, long names and titles) and departments without chair and members; the
// administrator fills the legal data and the privacy text. It checks the pages in three languages,
// narrow screens and the sharpness of the card photos. It WRITES to the local site and removes
// everything it made. Never point it at a site with real content.
//
//     NODE_PATH=<folder with playwright>/node_modules node tests/visual/editing.js
//
// Optional: MUDE_URL (default http://localhost:8088), OUT, COMPOSE_PROJECT_NAME. It reads the
// account passwords from .env and never prints them. Exit code 1 on a failure.
'use strict';
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { chromium } = require( 'playwright' );

const ROOT = path.resolve( __dirname, '../..' );
const SITE = ( process.env.MUDE_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const OUT = process.env.OUT || fs.mkdtempSync( path.join( os.tmpdir(), 'mude-editing-' ) );
if ( ! [ 'localhost', '127.0.0.1' ].includes( new URL( SITE ).hostname ) ) {
	throw new Error( 'only for a local site' );
}
const env = Object.fromEntries( fs.readFileSync( path.join( ROOT, '.env' ), 'utf8' ).split( '\n' ).filter( ( l ) => l.includes( '=' ) ).map( ( l ) => [ l.slice( 0, l.indexOf( '=' ) ), l.slice( l.indexOf( '=' ) + 1 ) ] ) );
const wp = ( args, input ) => execFileSync( path.join( ROOT, 'bin/wp.sh' ), args, { input: input ?? '', encoding: 'utf8' } ).trim();

const BOARD = { id: '/pengurus/', de: '/de/vorstand/', en: '/en/board/' };
const HOME = { id: '/', de: '/de/', en: '/en/' };
const IMPRESSUM = { id: '/informasi-hukum/', de: '/de/impressum/', en: '/en/legal-notice/' };
const PRIVACY = { id: '/privasi/', de: '/de/datenschutz/', en: '/en/privacy/' };
const EMPTY_CHAIR = { id: 'Belum diisi', de: 'Noch offen', en: 'Not yet filled in' };

const LONG = {
	name: 'TEST Prof. Dr. dr. med. Habibullahmuhammadsyahrurramadhan Wiedenbrueckensteinsohn, S.Kom., M.T., Ph.D.',
	role: {
		id: 'TEST Koordinator pertanggungjawabkeorganisasian dan kerja sama internasional',
		de: 'TEST Öffentlichkeitsarbeitsverantwortlicher für Zusammenarbeitsangelegenheiten',
		en: 'TEST Head of intergovernmental communications and international cooperation',
	},
	department: {
		id: 'TEST Majelis pertanggungjawabkeorganisasian tanpa ketua',
		de: 'TEST Öffentlichkeitsarbeitskoordinierungsbereich ohne Vorsitz',
		en: 'TEST Intergovernmental telecommunications department without chair',
	},
};

const failures = [];
const notes = [];
const fail = ( where, what ) => failures.push( `${ where }: ${ what }` );
const check = ( where, expected, actual ) => {
	if ( JSON.stringify( expected ) !== JSON.stringify( actual ) ) {
		fail( where, `expected ${ JSON.stringify( expected ) } got ${ JSON.stringify( actual ) }` );
	}
};

const created = { posts: [], files: [] };

async function login( browser, user, password ) {
	const context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	context.setDefaultTimeout( 90000 );
	const page = await context.newPage();
	await page.goto( `${ SITE }/wp-login.php` );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', password );
	await Promise.all( [ page.waitForURL( /wp-admin/ ), page.click( '#wp-submit' ) ] );
	return page;
}

async function publish( page, where ) {
	await Promise.all( [ page.waitForURL( /post\.php\?post=\d+&action=edit/ ), page.click( '#publish' ) ] );
	const id = Number( new URL( page.url() ).searchParams.get( 'post' ) );
	check( `${ where } status`, 'publish', await page.inputValue( '#original_post_status' ) );
	return id;
}

async function addMember( page, name, rows, photo ) {
	await page.goto( `${ SITE }/wp-admin/post-new.php?post_type=mude_board_member` );
	created.posts.push( Number( await page.inputValue( '#post_ID' ) ) );
	await page.fill( '#title', name );
	for ( const [ i, row ] of rows.entries() ) {
		if ( i ) {
			await page.click( '#mude-add-position' );
		}
		await page.selectOption( `[name="mude_positions[${ i }][group]"]`, row.group );
		for ( const lang of [ 'id', 'de', 'en' ] ) {
			await page.fill( `[name="mude_positions[${ i }][role][${ lang }]"]`, row[ lang ] );
		}
	}
	if ( photo ) {
		await page.click( '#set-post-thumbnail' );
		await page.click( '#menu-item-upload' );
		const [ chooser ] = await Promise.all( [ page.waitForEvent( 'filechooser' ), page.click( '.media-modal .upload-ui button.browser' ) ] );
		await chooser.setFiles( photo );
		await page.waitForSelector( '.media-modal .attachment.selected:not(.uploading) img' );
		await page.click( '.media-modal .media-button-select' );
		await page.waitForSelector( '#set-post-thumbnail img' );
		created.files.push( Number( await page.inputValue( '#_thumbnail_id' ) ) );
	}
	return publish( page, `member ${ name.slice( 0, 30 ) }` );
}

async function addDepartment( page, name, chair, members ) {
	await page.goto( `${ SITE }/wp-admin/post-new.php?post_type=mude_department` );
	created.posts.push( Number( await page.inputValue( '#post_ID' ) ) );
	for ( const lang of [ 'id', 'de', 'en' ] ) {
		await page.fill( `[name="mude_department[name][${ lang }]"]`, name[ lang ] );
	}
	await page.fill( '#mude-department-chair', chair );
	await page.fill( '#mude-department-members', members );
	return publish( page, `department ${ name.id }` );
}

// A drawn test picture: no real person.
async function picture( browser, width, height, file ) {
	const page = await browser.newPage( { viewport: { width, height } } );
	await page.setContent( '<body style="margin:0;height:100vh;background:repeating-linear-gradient(45deg,#9bd,#9bd 12px,#247 12px,#247 24px)"><div style="position:absolute;left:35%;top:12%;width:30%;aspect-ratio:1;border-radius:50%;background:#fc6"></div>' );
	await page.screenshot( { path: file } );
	await page.close();
	return file;
}

// Sideways scroll, and text that leaves the window or its own box (both are clipped, not scrolled).
const OVERFLOW = () => {
	const width = document.documentElement.clientWidth;
	const bad = [];
	const walk = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
	while ( walk.nextNode() ) {
		const node = walk.currentNode;
		if ( ! node.textContent.trim() || node.parentElement.closest( '[hidden],script,style,dialog,.skip,#nav' ) ) {
			continue;
		}
		const range = document.createRange();
		range.selectNodeContents( node );
		const right = Math.max( 0, ...[ ...range.getClientRects() ].map( ( r ) => r.right ) );
		const box = node.parentElement.closest( '.card,.tiles article,.legal,li,figure' );
		const limit = Math.min( width, box ? box.getBoundingClientRect().right : width );
		if ( right > limit + 1 ) {
			bad.push( `"${ node.textContent.trim().slice( 0, 45 ) }" +${ Math.round( right - limit ) }px` );
		}
	}
	return { scroll: document.documentElement.scrollWidth - width, bad };
};

async function layout( page, url, where ) {
	for ( const width of [ 320, 375, 768, 1440 ] ) {
		await page.setViewportSize( { width, height: 800 } );
		await page.goto( url, { waitUntil: 'load' } );
		await page.evaluate( () => document.fonts.ready );
		const found = await page.evaluate( OVERFLOW );
		if ( found.scroll > 0 || found.bad.length ) {
			fail( `${ where } at ${ width }px`, `sideways scroll ${ found.scroll }px, clipped ${ found.bad.slice( 0, 6 ).join( ', ' ) || '-' }` );
		}
		if ( 320 === width || 1440 === width ) {
			await page.screenshot( { fullPage: true, path: path.join( OUT, `${ where.replace( /\W+/g, '-' ) }-${ width }.png` ) } );
		}
	}
}

const cards = () => [ ...document.querySelectorAll( '.card' ) ].map( ( card ) => ( {
	group: card.closest( '.cards' ).id,
	name: card.querySelector( 'h3' ).textContent,
	roles: [ ...card.querySelectorAll( 'p' ) ].map( ( p ) => p.textContent ),
	alt: card.querySelector( 'img' )?.alt ?? null,
	emblem: !! card.querySelector( '.photo .star' ),
	photoText: card.querySelector( '.photo' ).textContent.trim(),
} ) );

async function board( browser, visitor ) {
	const editor = await login( browser, 'editor', env.MUDE_EDITOR_PASSWORD );
	const before = Number( wp( [ 'post', 'list', '--post_type=mude_board_member', '--post_status=publish', '--format=count' ] ) );
	const tall = await picture( browser, 1000, 1400, path.join( OUT, 'test-tall.png' ) );
	const wide = await picture( browser, 1400, 900, path.join( OUT, 'test-wide.png' ) );
	await addMember( editor, LONG.name, [ { group: 'chair', id: 'Vorsitzender', de: 'Vorsitzender', en: 'Chair of the board' }, { group: 'executive', ...LONG.role } ], tall );
	await addMember( editor, 'TEST Tanpa Foto', [ { group: 'executive', id: 'TEST Anggota', de: 'TEST Mitglied', en: 'TEST Member' } ] );
	await addMember( editor, 'TEST Foto Lebar', [ { group: 'executive', id: 'TEST Anggota', de: 'TEST Mitglied', en: 'TEST Member' } ], wide );
	await addDepartment( editor, LONG.department, '', '' );
	await addDepartment( editor, { id: 'TEST Tanpa anggota', de: 'TEST Ohne Mitglieder', en: 'TEST Without members' }, 'TEST Ketuadengannamayangsangatpanjangsekalitanpaspasi, M.Sc.', '' );

	const forbidden = await editor.goto( `${ SITE }/wp-admin/options-general.php?page=mude_settings` );
	check( 'editor on the legal data screen', 403, forbidden.status() );
	await editor.context().close();

	for ( const lang of [ 'id', 'de', 'en' ] ) {
		await visitor.goto( SITE + BOARD[ lang ], { waitUntil: 'load' } );
		const all = await visitor.evaluate( cards );
		const own = all.filter( ( c ) => c.name.startsWith( 'TEST' ) );
		const card = ( group, name, roles, alt ) => ( { group, name, roles, alt, emblem: true, photoText: '' } );
		check( `board ${ lang } new cards`, [
			card( 'chairs', LONG.name, [ { id: 'Vorsitzender', de: 'Vorsitzender', en: 'Chair of the board' }[ lang ] ], LONG.name ),
			card( 'executives', LONG.name, [ LONG.role[ lang ] ], LONG.name ),
			card( 'executives', 'TEST Tanpa Foto', [ { id: 'TEST Anggota', de: 'TEST Mitglied', en: 'TEST Member' }[ lang ] ], null ),
			card( 'executives', 'TEST Foto Lebar', [ { id: 'TEST Anggota', de: 'TEST Mitglied', en: 'TEST Member' }[ lang ] ], 'TEST Foto Lebar' ),
		], own );
		const departments = await visitor.evaluate( () => [ ...document.querySelectorAll( '.tiles article' ) ].map( ( a ) => ( {
			name: a.querySelector( 'h3' ).textContent,
			terms: a.querySelectorAll( 'dt' ).length,
			chair: a.querySelector( 'dd' ).textContent,
			blank: !! a.querySelector( 'dd .blank' ),
		} ) ).filter( ( d ) => d.name.startsWith( 'TEST' ) ) );
		check( `board ${ lang } new departments`, [
			{ name: LONG.department[ lang ], terms: 1, chair: EMPTY_CHAIR[ lang ], blank: true },
			{ name: { id: 'TEST Tanpa anggota', de: 'TEST Ohne Mitglieder', en: 'TEST Without members' }[ lang ], terms: 1, chair: 'TEST Ketuadengannamayangsangatpanjangsekalitanpaspasi, M.Sc.', blank: false },
		], departments );
		await layout( visitor, SITE + BOARD[ lang ], `board ${ lang }` );
		await visitor.goto( SITE + HOME[ lang ], { waitUntil: 'load' } );
		check( `home ${ lang } summary has each new person once`, [ 'TEST Foto Lebar', LONG.name, 'TEST Tanpa Foto' ].sort(), ( await visitor.evaluate( cards ) ).map( ( c ) => c.name ).filter( ( n ) => n.startsWith( 'TEST' ) ).sort() );
		await layout( visitor, SITE + HOME[ lang ], `home ${ lang }` );
	}
	check( 'published members', before + 3, Number( wp( [ 'post', 'list', '--post_type=mude_board_member', '--post_status=publish', '--format=count' ] ) ) );

	for ( const [ width, dpr ] of [ [ 320, 2 ], [ 375, 3 ], [ 768, 2 ], [ 1024, 2 ], [ 1440, 1 ], [ 1440, 2 ] ] ) {
		for ( const url of [ SITE + BOARD.id, SITE + HOME.id ] ) {
			const context = await browser.newContext( { viewport: { width, height: 900 }, deviceScaleFactor: dpr } );
			const page = await context.newPage();
			await page.goto( url, { waitUntil: 'load' } );
			const rows = await page.evaluate( async () => Promise.all( [ ...document.querySelectorAll( '.card img' ) ].map( async ( img ) => {
				img.loading = 'eager';
				await img.decode();
				const file = await createImageBitmap( await ( await fetch( img.currentSrc ) ).blob() );
				const full = img.srcset.split( ',' ).map( ( s ) => parseInt( s.trim().split( ' ' )[ 1 ], 10 ) );
				const box = img.getBoundingClientRect();
				return { name: img.alt.slice( 0, 14 ), box: [ Math.round( box.width ), Math.round( box.height ) ], file: [ file.width, file.height ], largest: Math.max( ...full ) };
			} ) ) );
			for ( const row of rows ) {
				const factor = Math.max( row.box[ 0 ] / row.file[ 0 ], row.box[ 1 ] / row.file[ 1 ] ) * dpr;
				notes.push( `card ${ row.name } ${ width }@${ dpr } ${ url.slice( SITE.length ) }: box ${ row.box } file ${ row.file } factor ${ factor.toFixed( 2 ) }` );
				// Blurry only counts when a larger file was there to be chosen.
				if ( factor > 1.05 && row.file[ 0 ] < row.largest ) {
					fail( `card ${ row.name } ${ width }@${ dpr }x`, `upscaled ${ factor.toFixed( 2 ) }x although a ${ row.largest }px file exists` );
				}
			}
			await context.close();
		}
	}
}

async function legal( browser, visitor ) {
	const admin = await login( browser, 'admin', env.MUDE_ADMIN_PASSWORD );
	const save = async ( fields ) => {
		await admin.goto( `${ SITE }/wp-admin/options-general.php?page=mude_settings` );
		for ( const [ name, value ] of Object.entries( fields ) ) {
			await admin.fill( `[name="mude_settings${ name }"]`, value );
		}
		await Promise.all( [ admin.waitForURL( /settings-updated=true/ ), admin.click( '#submit' ) ] );
	};
	const link = 'https://example.org/datenschutz/test-alamat-halaman-yang-sangat-panjang-tanpa-spasi-sama-sekali';
	const privacy = { id: `TEST privasi satu.\n\nTEST privasi dua: ${ link }`, de: `TEST Datenschutz eins.\n\nTEST Datenschutz zwei: ${ link }`, en: `TEST privacy one.\n\nTEST privacy two: ${ link }` };
	const mail = 'test-penanggung-jawab-isi-situs-web@muhammadiyah-deutschland-test.example';
	await save( {
		'[term_of_office]': '2031-2033',
		'[board_members]': 'TEST Nama Satu\nTEST <b>Nama</b> Dua',
		'[register_court]': 'TEST Pengadilan',
		'[register_number]': 'TEST VR 0',
		'[content_responsible]': `TEST Nama\n${ mail }`,
		'[privacy][id]': privacy.id,
		'[privacy][de]': privacy.de,
		'[privacy][en]': privacy.en,
	} );

	const legalText = () => visitor.evaluate( () => ( {
		paragraphs: [ ...document.querySelectorAll( '.legal p' ) ].map( ( p ) => p.innerText ),
		blank: document.querySelectorAll( '.legal .blank' ).length,
		tags: document.querySelectorAll( '.legal b' ).length,
	} ) );
	for ( const lang of [ 'id', 'de', 'en' ] ) {
		await visitor.goto( SITE + IMPRESSUM[ lang ] );
		let got = await legalText();
		check( `impressum ${ lang } filled`, [ 'TEST Nama Satu\nTEST Nama Dua', 'TEST Pengadilan\nTEST VR 0', `TEST Nama\n${ mail }` ], got.paragraphs.slice( 1 ) );
		check( `impressum ${ lang } placeholders and markup`, [ 0, 0 ], [ got.blank, got.tags ] );
		await layout( visitor, SITE + IMPRESSUM[ lang ], `impressum ${ lang } filled` );
		await visitor.goto( SITE + PRIVACY[ lang ] );
		got = await legalText();
		check( `privacy ${ lang } filled`, privacy[ lang ].split( '\n\n' ), got.paragraphs.slice( -2 ) );
		check( `privacy ${ lang } placeholders`, 0, got.blank );
		await layout( visitor, SITE + PRIVACY[ lang ], `privacy ${ lang } filled` );
		await visitor.goto( SITE + BOARD[ lang ] );
		let text = await visitor.evaluate( () => document.body.innerText );
		check( `board ${ lang } new term`, [ true, false ], [ text.includes( '2031–2033' ), text.includes( '2025–2027' ) ] );
		await visitor.goto( SITE + HOME[ lang ] );
		text = await visitor.evaluate( () => document.body.innerText );
		check( `home ${ lang } new term`, [ true, true, false ], [ text.includes( '2031–2033' ), /\b2031\n/.test( text ), text.includes( '2025' ) ] );
	}

	await save( { '[privacy][en]': '', '[register_number]': '' } );
	for ( const lang of [ 'id', 'de', 'en' ] ) {
		await visitor.goto( SITE + PRIVACY[ lang ] );
		let got = await legalText();
		check( `privacy ${ lang } with English missing: no own text, one placeholder`, [ false, 1 ], [ got.paragraphs.join().includes( 'TEST' ), got.blank ] );
		await visitor.goto( SITE + IMPRESSUM[ lang ] );
		got = await legalText();
		check( `impressum ${ lang } without register number`, [ true, 1 ], [ got.paragraphs.includes( 'TEST Pengadilan' ), got.blank ] );
	}
	await admin.goto( `${ SITE }/wp-admin/index.php` );
	check( 'admin warning', 1, await admin.locator( '#mude-legal-data-missing' ).count() );
	await admin.context().close();
}

( async () => {
	fs.mkdirSync( OUT, { recursive: true } );
	const settings = wp( [ 'option', 'get', 'mude_settings', '--format=json' ] );
	const browser = await chromium.launch( { channel: 'chrome' } );
	try {
		const visitor = await browser.newPage();
		visitor.setDefaultTimeout( 90000 );
		for ( const [ name, run ] of [ [ 'board', board ], [ 'legal', legal ] ] ) {
			try {
				await run( browser, visitor );
			} catch ( error ) {
				fail( name, `stopped: ${ error.message.split( '\n' ).slice( 0, 4 ).join( ' ' ) }` );
			}
		}
	} finally {
		await browser.close();
		wp( [ 'option', 'update', 'mude_settings', '--format=json' ], settings );
		for ( const id of [ ...created.posts, ...created.files ] ) {
			try {
				wp( [ 'post', 'delete', String( id ), '--force' ] );
			} catch ( error ) {
				fail( 'clean up', `post ${ id } is still there` );
			}
		}
		check( 'settings restored', JSON.parse( settings ), JSON.parse( wp( [ 'option', 'get', 'mude_settings', '--format=json' ] ) ) );
		notes.push( `removed posts ${ created.posts.join( ' ' ) } and files ${ created.files.join( ' ' ) }` );
	}
	notes.forEach( ( line ) => console.log( line ) );
	console.log( `\n${ failures.length } failures` );
	failures.forEach( ( line ) => console.log( line.slice( 0, 700 ) ) );
	console.log( `Screenshots: ${ OUT }` );
	process.exit( failures.length ? 1 : 0 );
} )();
