// Visual match: every page of the site against the prototype, in three languages and three widths
// (docs/TEST_PLAN.md, "Visual Match"). It only reads the site, which needs the imported content.
// Needs Google Chrome and, only for this script, Playwright.
//
//     MUDE_URL=http://localhost:8088 NODE_PATH=<folder with playwright>/node_modules \
//       node tests/visual/compare.js
//
// Optional: PROTO_URL (default: prototype/index.html of this repository), OUT (folder for
// screenshots, diff images and report.json; default: a new temporary folder), PAGES (page
// keys), LANGUAGES, WIDTHS, all comma separated.
//
// Compared per page: title, lang, description, visible text, alt and aria-label texts, box and
// computed style of the elements, and the pixels of the full page. Image contents are hidden on
// both sides, because the site serves other files than the prototype. Exit code 1 on a difference.
//
// The agreed differences of docs/PRD.md are removed from the prototype before comparing: "Area
// foto" on the board cards, the footer note "Prototype desain..." and the privacy sentence about
// the stored language. The fonts that the prototype loads from Google are answered with the font
// files of the theme, so the run needs no third party and glyph shapes do not differ
// (GOOGLE_FONTS=1 keeps the real ones). Also removed: the empty "coming soon" slot next to the
// newsletter links, which is invisible but 8px wide. All gallery photos are shown on both sides,
// without the "load more" button.
'use strict';
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { pathToFileURL } = require( 'node:url' );
const { chromium } = require( 'playwright' );

const env = process.env;
const SITE = ( env.MUDE_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const PROTO = env.PROTO_URL || pathToFileURL( path.resolve( __dirname, '../../prototype/index.html' ) ).href;
const OUT = env.OUT || fs.mkdtempSync( path.join( os.tmpdir(), 'mude-visual-' ) );
const list = ( name, all ) => ( env[ name ] ? env[ name ].split( ',' ) : all );

const FONTS = path.resolve( __dirname, '../../wp-content/themes/mude/assets' );

async function ownFonts( context ) {
	const css = fs.readFileSync( path.join( FONTS, 'css/mude.css' ), 'utf8' );
	const faces = css.match( /@font-face\s*{[^}]*}/g ).join( '\n' ).replaceAll( '../fonts/', 'https://fonts.gstatic.com/mude/' );
	const headers = { 'Access-Control-Allow-Origin': '*' };
	await context.route( 'https://fonts.googleapis.com/**', ( route ) => route.fulfill( { contentType: 'text/css', headers, body: faces } ) );
	await context.route( 'https://fonts.gstatic.com/mude/*', ( route ) => route.fulfill( {
		contentType: 'font/woff2',
		headers,
		path: path.join( FONTS, 'fonts', path.basename( route.request().url() ) ),
	} ) );
}

const PATHS = {
	home: { route: 'beranda', id: '/', de: '/de/', en: '/en/' },
	about: { route: 'tentang', id: '/tentang/', de: '/de/ueber-uns/', en: '/en/about-us/' },
	foundations: { route: 'landasan', id: '/landasan/', de: '/de/grundlagen/', en: '/en/foundations/' },
	history: { route: 'sejarah', id: '/sejarah/', de: '/de/geschichte/', en: '/en/history/' },
	board: { route: 'pengurus', id: '/pengurus/', de: '/de/vorstand/', en: '/en/board/' },
	programme: { route: 'program', id: '/program-galeri/', de: '/de/programm-galerie/', en: '/en/programme-gallery/' },
	contact: { route: 'kontak', id: '/kontak/', de: '/de/kontakt/', en: '/en/contact/' },
	'legal-notice': { route: 'impressum', id: '/informasi-hukum/', de: '/de/impressum/', en: '/en/legal-notice/' },
	privacy: { route: 'privasi', id: '/privasi/', de: '/de/datenschutz/', en: '/en/privacy/' },
};
const PAGES = list( 'PAGES', Object.keys( PATHS ) );
const LANGS = list( 'LANGUAGES', [ 'id', 'de', 'en' ] );
const WIDTHS = list( 'WIDTHS', [ '375', '768', '1440' ] ).map( Number );

// Runs in the page. Removes the agreed differences and what would make two runs differ.
function normalise( proto ) {
	const style = document.createElement( 'style' );
	style.textContent = 'img{visibility:hidden!important}*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important}#load-more{display:none!important}';
	document.head.append( style );
	document.querySelectorAll( '.photo-gallery figure' ).forEach( ( figure ) => {
		figure.hidden = false;
		figure.classList.remove( 'loading' );
	} );
	if ( ! proto ) {
		return;
	}
	document.querySelectorAll( '.photo' ).forEach( ( area ) => {
		[ ...area.childNodes ].filter( ( node ) => node.nodeType === 3 ).forEach( ( node ) => node.remove() );
	} );
	document.querySelector( 'footer .end' )?.remove();
	document.querySelectorAll( '[data-subnote]:empty' ).forEach( ( slot ) => slot.remove() );
	const privacy = document.querySelector( '[data-page="privasi"] .legal p' );
	if ( privacy ) {
		privacy.textContent = privacy.textContent.trim().replace( /\s*[^.]+\.$/, '' );
	}
}

// Runs in the page. Everything that the comparison reads.
function read() {
	const visible = ( element ) => {
		const box = element.getBoundingClientRect();
		return box.width > 0 && box.height > 0 && getComputedStyle( element ).visibility !== 'hidden';
	};
	const clean = ( text ) => text.replace( /\s+/g, ' ' ).trim();
	// Not visible(): normalise() hides the images, which keep their boxes.
	const shown = ( element ) => element.getBoundingClientRect().width > 0;
	const selector = 'header,footer,aside,section,article,figure,figcaption,h1,h2,h3,h4,p,li,dt,dd,a,button,time,blockquote,svg,img,small,' +
		'.star,.sign,.bar,.tab,.photo,.cards,.card,.tiles,.photo-gallery,.programs,.road,.time,.rows,.chronicle,.traits,.points,.names,.legal,.contacts,.links,.duo,.cta,.wrap,.two,.emblem';
	const props = [ 'fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'lineHeight', 'color', 'backgroundColor', 'backgroundImage', 'textDecorationLine', 'textAlign',
		'marginTop', 'marginBottom', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'borderTopWidth', 'borderTopColor', 'borderTopStyle', 'borderRadius', 'opacity', 'objectFit', 'maskImage' ];
	const elements = [ ...document.querySelectorAll( selector ) ].filter( ( element ) => element.tagName === 'IMG' ? shown( element ) : visible( element ) ).map( ( element ) => {
		const box = element.getBoundingClientRect();
		const computed = getComputedStyle( element );
		// The language buttons of the prototype are links on the site.
		const tag = element.matches( '.lang button' ) ? 'a' : element.tagName.toLowerCase();
		return {
			key: `${ tag } ${ element.textContent.replace( /\s+/g, '' ).slice( 0, 60 ) }`,
			box: [ box.x, box.y + window.scrollY, box.width, box.height ].map( Math.round ),
			style: Object.fromEntries( props.map( ( prop ) => [ prop, computed[ prop ].replace( /url\([^)]*\)/g, 'url()' ) ] ) ),
		};
	} );
	return {
		title: document.title,
		lang: document.documentElement.lang,
		description: document.querySelector( 'meta[name=description]' )?.content ?? '',
		words: clean( document.body.innerText ).split( ' ' ),
		labels: [ ...document.querySelectorAll( '[aria-label],img[alt]' ) ]
			.filter( ( element ) => element.tagName === 'IMG' ? element.closest( '.photo-gallery' ) && shown( element ) : visible( element ) )
			.map( ( element ) => element.getAttribute( 'aria-label' ) ?? element.getAttribute( 'alt' ) ),
		elements,
		height: document.documentElement.scrollHeight,
		overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
		fonts: [ ...new Set( [ ...document.fonts ].filter( ( font ) => font.status === 'loaded' ).map( ( font ) => font.family.replace( /"/g, '' ) ) ) ].sort(),
	};
}

// Longest common subsequence: returns matched index pairs and the items on one side only.
function align( a, b, same ) {
	const size = b.length + 1;
	const table = new Uint32Array( ( a.length + 1 ) * size );
	for ( let i = a.length - 1; i >= 0; i-- ) {
		for ( let j = b.length - 1; j >= 0; j-- ) {
			table[ i * size + j ] = same( a[ i ], b[ j ] ) ? table[ ( i + 1 ) * size + j + 1 ] + 1 : Math.max( table[ ( i + 1 ) * size + j ], table[ i * size + j + 1 ] );
		}
	}
	const pairs = [];
	const onlyA = [];
	const onlyB = [];
	let i = 0;
	let j = 0;
	while ( i < a.length || j < b.length ) {
		if ( i < a.length && j < b.length && same( a[ i ], b[ j ] ) ) {
			pairs.push( [ i++, j++ ] );
		} else if ( j >= b.length || ( i < a.length && table[ ( i + 1 ) * size + j ] >= table[ i * size + j + 1 ] ) ) {
			onlyA.push( i++ );
		} else {
			onlyB.push( j++ );
		}
	}
	return { pairs, onlyA, onlyB };
}

function compare( proto, site ) {
	const differences = [];
	for ( const name of [ 'title', 'lang', 'description' ] ) {
		if ( proto[ name ] !== site[ name ] ) {
			differences.push( `${ name }: prototype "${ proto[ name ] }", site "${ site[ name ] }"` );
		}
	}
	for ( const name of [ 'words', 'labels' ] ) {
		const { onlyA, onlyB } = align( proto[ name ], site[ name ], ( x, y ) => x === y );
		if ( onlyA.length || onlyB.length ) {
			const show = ( items, indexes ) => indexes.slice( 0, 30 ).map( ( index ) => items[ index ] ).join( name === 'words' ? ' ' : ' | ' );
			differences.push( `${ name } only in the prototype: ${ show( proto[ name ], onlyA ) || '-' }` );
			differences.push( `${ name } only on the site: ${ show( site[ name ], onlyB ) || '-' }` );
		}
	}
	const { pairs, onlyA, onlyB } = align( proto.elements, site.elements, ( x, y ) => x.key === y.key );
	for ( const index of onlyA ) {
		differences.push( `element only in the prototype: ${ proto.elements[ index ].key } [${ proto.elements[ index ].box }]` );
	}
	for ( const index of onlyB ) {
		differences.push( `element only on the site: ${ site.elements[ index ].key } [${ site.elements[ index ].box }]` );
	}
	for ( const [ i, j ] of pairs ) {
		const a = proto.elements[ i ];
		const b = site.elements[ j ];
		const changed = Object.keys( a.style ).filter( ( prop ) => a.style[ prop ] !== b.style[ prop ] ).map( ( prop ) => `${ prop } ${ a.style[ prop ] } -> ${ b.style[ prop ] }` );
		if ( a.box.some( ( value, n ) => Math.abs( value - b.box[ n ] ) > 1 ) ) {
			changed.unshift( `box [${ a.box }] -> [${ b.box }]` );
		}
		if ( changed.length ) {
			differences.push( `${ a.key }: ${ changed.join( '; ' ) }` );
		}
	}
	if ( site.overflow > 0 ) {
		differences.push( `the site scrolls sideways by ${ site.overflow }px` );
	}
	return differences;
}

// Runs in a blank page: a canvas compares the two screenshots, without an image library.
async function pixels( [ first, second ] ) {
	const load = async ( data ) => createImageBitmap( await ( await fetch( `data:image/png;base64,${ data }` ) ).blob() );
	const images = [ await load( first ), await load( second ) ];
	const width = Math.max( ...images.map( ( image ) => image.width ) );
	const height = Math.max( ...images.map( ( image ) => image.height ) );
	const data = images.map( ( image ) => {
		const context = new OffscreenCanvas( width, height ).getContext( '2d', { willReadFrequently: true } );
		context.drawImage( image, 0, 0 );
		return context.getImageData( 0, 0, width, height ).data;
	} );
	const canvas = Object.assign( document.createElement( 'canvas' ), { width, height } );
	const context = canvas.getContext( '2d' );
	const out = context.createImageData( width, height );
	let count = 0;
	let top = height;
	let bottom = 0;
	for ( let i = 0; i < out.data.length; i += 4 ) {
		const differs = [ 0, 1, 2, 3 ].some( ( n ) => Math.abs( data[ 0 ][ i + n ] - data[ 1 ][ i + n ] ) > 24 );
		if ( differs ) {
			count++;
			const y = Math.floor( i / 4 / width );
			top = Math.min( top, y );
			bottom = Math.max( bottom, y );
		}
		out.data.set( differs ? [ 255, 0, 255, 255 ] : [ 0, 1, 2 ].map( ( n ) => 170 + data[ 0 ][ i + n ] / 3 ).concat( 255 ), i );
	}
	context.putImageData( out, 0, 0 );
	return { count, rows: count ? [ top, bottom ] : null, image: count ? canvas.toDataURL( 'image/png' ).split( ',' )[ 1 ] : null };
}

async function capture( page, url, proto ) {
	const response = await page.goto( url, { waitUntil: 'load' } );
	if ( ! proto && response.status() !== 200 ) {
		throw new Error( `${ url } answered ${ response.status() }` );
	}
	await page.evaluate( normalise, proto );
	await page.evaluate( () => document.fonts.ready.then( () => new Promise( ( done ) => requestAnimationFrame( () => requestAnimationFrame( done ) ) ) ) );
	const found = await page.evaluate( read );
	// Chrome may paint the emblem mask at low quality at first: only the second screenshot is stable.
	await page.screenshot( { fullPage: true } );
	return { ...found, shot: await page.screenshot( { fullPage: true } ) };
}

async function compareCase( context, canvas, key, lang, name ) {
	const page = await context.newPage();
	try {
		const proto = await capture( page, `${ PROTO }?lang=${ lang }#${ PATHS[ key ].route }`, true );
		const site = await capture( page, SITE + PATHS[ key ][ lang ], false );
		const diff = await canvas.evaluate( pixels, [ proto.shot.toString( 'base64' ), site.shot.toString( 'base64' ) ] );
		fs.writeFileSync( path.join( OUT, `${ name }-prototype.png` ), proto.shot );
		fs.writeFileSync( path.join( OUT, `${ name }-site.png` ), site.shot );
		fs.rmSync( path.join( OUT, `${ name }-diff.png` ), { force: true } );
		if ( diff.image ) {
			fs.writeFileSync( path.join( OUT, `${ name }-diff.png` ), Buffer.from( diff.image, 'base64' ) );
		}
		const differences = compare( proto, site );
		if ( diff.count ) {
			differences.push( `pixels: ${ diff.count } differ, rows ${ diff.rows.join( ' to ' ) }` );
		}
		return { differences, onlyPixels: diff.count > 0 && differences.length === 1, height: [ proto.height, site.height ], fonts: [ proto.fonts, site.fonts ] };
	} finally {
		await page.close();
	}
}

async function run( browser, width, report ) {
	const context = await browser.newContext( { viewport: { width, height: 900 }, deviceScaleFactor: 1, reducedMotion: 'reduce' } );
	context.setDefaultTimeout( 90000 ); // A local site under emulation can be slow.
	if ( ! env.GOOGLE_FONTS ) {
		await ownFonts( context );
	}
	const canvas = await context.newPage();
	for ( const lang of LANGS ) {
		for ( const key of PAGES ) {
			const name = `${ key }-${ lang }-${ width }`;
			try {
				// Chrome does not always scale the emblem mask the same way, so a difference in pixels
				// alone has to show in three captures. A real one does.
				for ( let attempt = 0; attempt < 3; attempt++ ) {
					report[ name ] = await compareCase( context, canvas, key, lang, name );
					if ( ! report[ name ].onlyPixels ) {
						break;
					}
				}
			} catch ( error ) {
				report[ name ] = { differences: [ `error: ${ error.message }` ] };
			}
		}
	}
	await context.close();
}

( async () => {
	fs.mkdirSync( OUT, { recursive: true } );
	const browser = await chromium.launch( { channel: 'chrome', args: [ '--disable-gpu', '--disable-checker-imaging', '--disable-partial-raster', '--run-all-compositor-stages-before-draw' ] } );
	const report = {};
	await Promise.all( WIDTHS.map( ( width ) => run( browser, width, report ) ) );
	await browser.close();

	fs.writeFileSync( path.join( OUT, 'report.json' ), JSON.stringify( report, null, '\t' ) );
	const names = Object.keys( report ).sort();
	const failed = names.filter( ( name ) => report[ name ].differences.length );
	for ( const name of failed ) {
		const { differences } = report[ name ];
		console.log( `\n${ name } (${ differences.length })` );
		differences.slice( 0, 12 ).forEach( ( line ) => console.log( `  ${ line.slice( 0, 300 ) }` ) );
	}
	console.log( `\n${ names.length - failed.length } of ${ names.length } pages match. Screenshots and report.json: ${ OUT }` );
	process.exit( failed.length ? 1 : 0 );
} )();
