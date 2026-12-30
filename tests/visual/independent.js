// Second, independent check of TASK-022, for what compare.js does not look at: link targets,
// heading levels, image identity, every visible element (not a selector list), pixels with the
// images visible and the gallery in its first state, the real Google fonts on the prototype,
// hover, keyboard focus, the open mobile menu, anchors, narrow screens, image sharpness,
// cookies and third-party requests. It only reads the site.
//
//     NODE_PATH=<folder with playwright>/node_modules node tests/visual/independent.js
//
// Optional: MUDE_URL (default http://localhost:8088), OUT, SUITE (static,hover,keyboard,menu,
// anchors,narrow,sharp,more,privacy), PAGES, LANGUAGES, WIDTHS. Exit code 1 on a failure.
'use strict';
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { pathToFileURL } = require( 'node:url' );
const { chromium } = require( 'playwright' );

const env = process.env;
const SITE = ( env.MUDE_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const PROTO = pathToFileURL( path.resolve( __dirname, '../../prototype/index.html' ) ).href;
const OUT = env.OUT || fs.mkdtempSync( path.join( os.tmpdir(), 'mude-independent-' ) );
const list = ( name, all ) => ( env[ name ] ? env[ name ].split( ',' ) : all );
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
const SUITES = list( 'SUITE', [ 'static', 'hover', 'keyboard', 'menu', 'anchors', 'narrow', 'sharp', 'more', 'privacy' ] );
const protoUrl = ( key, lang, anchor ) => `${ PROTO }?lang=${ lang }#${ PATHS[ key ].route }${ anchor ? '/' + anchor : '' }`;

const failures = [];
const notes = [];
const fail = ( where, what ) => failures.push( `${ where }: ${ what }` );
const check = ( where, name, expected, actual ) => {
	const a = JSON.stringify( expected );
	const b = JSON.stringify( actual );
	if ( a !== b ) {
		let i = 0;
		while ( a[ i ] === b[ i ] ) {
			i++;
		}
		fail( where, `${ name }: expected …${ a.slice( Math.max( 0, i - 80 ), i + 160 ) }… got …${ b.slice( Math.max( 0, i - 80 ), i + 160 ) }…` );
		return false;
	}
	return true;
};

// The prototype with the agreed differences of docs/PRD.md applied, and nothing else.
function agreed() {
	document.querySelectorAll( '.photo' ).forEach( ( area ) => [ ...area.childNodes ].filter( ( n ) => n.nodeType === 3 ).forEach( ( n ) => n.remove() ) );
	document.querySelector( 'footer .end' )?.remove();
	// The empty "coming soon" slot beside the newsletter links: invisible, but 6 to 8px wide.
	document.querySelectorAll( '[data-subnote]:empty' ).forEach( ( slot ) => slot.remove() );
	const privacy = document.querySelector( '[data-page="privasi"] .legal p' );
	if ( privacy ) {
		const sentences = privacy.textContent.trim().match( /[^.]+\./g );
		if ( sentences.length !== 3 ) {
			throw new Error( 'the privacy paragraph of the prototype changed' );
		}
		privacy.textContent = sentences.slice( 0, 2 ).join( '' );
	}
}

const STILL = '*,*::before,*::after{transition:none!important;animation:none!important;caret-color:transparent!important}';

async function open( page, url, proto ) {
	const response = await page.goto( url, { waitUntil: 'load' } );
	if ( ! proto && response.status() !== 200 ) {
		throw new Error( `${ url } answered ${ response.status() }` );
	}
	if ( proto ) {
		await page.evaluate( agreed );
	}
	await page.evaluate( () => document.fonts.ready );
}

async function settle( page ) {
	await page.addStyleTag( { content: STILL } );
	await page.evaluate( async () => {
		for ( const img of document.images ) {
			img.loading = 'eager';
		}
		await Promise.all( [ ...document.images ].filter( ( i ) => i.getBoundingClientRect().width ).map( ( i ) => i.decode().catch( () => {} ) ) );
		await document.fonts.ready;
		await new Promise( ( done ) => setTimeout( done, 150 ) );
	} );
}

function readStatic() {
	const clean = ( t ) => t.replace( /\s+/g, ' ' ).trim();
	const visible = ( e ) => {
		const box = e.getBoundingClientRect();
		return box.width > 0 && box.height > 0 && getComputedStyle( e ).visibility !== 'hidden';
	};
	const props = [ 'display', 'position', 'fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'lineHeight', 'letterSpacing', 'textTransform', 'textAlign', 'textDecorationLine', 'color', 'backgroundColor', 'backgroundImage', 'backgroundSize', 'backgroundPosition',
		'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth', 'borderTopColor', 'borderBottomColor', 'borderTopStyle', 'borderBottomStyle', 'borderTopLeftRadius', 'borderBottomRightRadius', 'boxShadow', 'opacity', 'objectFit', 'objectPosition', 'maskImage', 'filter', 'transform', 'zIndex', 'cursor', 'listStyleType', 'whiteSpace', 'hyphens', 'overflow' ];
	const style = ( e, pseudo ) => {
		const c = getComputedStyle( e, pseudo );
		return Object.fromEntries( props.map( ( p ) => [ p, String( c[ p ] ).replace( /url\([^)]*\)/g, 'url()' ) ] ) );
	};
	const langSwitch = ( e ) => e.matches( '.lang button, .lang a' );
	// [data-page] is the wrapper of one page in the single file of the prototype.
	const all = [ ...document.body.querySelectorAll( '*' ) ].filter( ( e ) => ! e.closest( 'script,style,noscript,dialog,defs,[hidden]' ) && ! e.matches( '[data-page]' ) && visible( e ) );
	const elements = all.map( ( e ) => {
		const box = e.getBoundingClientRect();
		const own = clean( [ ...e.childNodes ].filter( ( n ) => n.nodeType === 3 ).map( ( n ) => n.textContent ).join( ' ' ) );
		const pseudo = {};
		for ( const which of [ '::before', '::after' ] ) {
			const content = getComputedStyle( e, which ).content;
			if ( content !== 'none' && content !== 'normal' ) {
				pseudo[ which ] = { content, ...style( e, which ), width: getComputedStyle( e, which ).width, height: getComputedStyle( e, which ).height };
			}
		}
		return {
			key: `${ langSwitch( e ) ? 'lang' : e.tagName.toLowerCase() }|${ own }`,
			box: [ box.x, box.y + window.scrollY, box.width, box.height ].map( Math.round ),
			style: style( e ),
			pseudo,
		};
	} );
	const words = [];
	const walk = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
	while ( walk.nextNode() ) {
		const node = walk.currentNode;
		const parent = node.parentElement;
		if ( clean( node.textContent ) && ! parent.closest( 'script,style,noscript,dialog,[hidden]' ) && visible( parent ) ) {
			words.push( ...clean( node.textContent ).split( ' ' ) );
		}
	}
	const main = document.querySelector( '[data-page]:not([hidden])' );
	const roots = main ? [ document.querySelector( 'header' ), main, document.querySelector( '#join:not([hidden])' ), document.querySelector( 'footer' ) ].filter( Boolean ) : [ document.body ];
	const inPage = ( selector ) => roots.flatMap( ( root ) => [ ...root.querySelectorAll( selector ) ] ).filter( ( e ) => ! e.closest( 'dialog' ) );
	return {
		elements,
		title: document.title,
		lang: document.documentElement.lang,
		description: document.querySelector( 'meta[name=description]' )?.content ?? '',
		words,
		headings: inPage( 'h1,h2,h3,h4,h5,h6' ).map( ( h ) => `${ h.tagName } ${ clean( h.textContent ) }` ),
		links: inPage( 'a' ).filter( ( a ) => ! a.closest( '.lang' ) && ! a.classList.contains( 'skip' ) ).map( ( a ) => ( {
			text: clean( a.closest( '.photo-gallery' ) ? a.querySelector( 'img' ).alt : a.textContent ),
			href: a.getAttribute( 'href' ),
			target: a.getAttribute( 'target' ) ?? '',
			rel: a.getAttribute( 'rel' ) ?? '',
			current: a.getAttribute( 'aria-current' ) ?? '',
			gallery: !! a.closest( '.photo-gallery' ),
		} ) ),
		images: inPage( 'img' ).map( ( i ) => ( { alt: i.getAttribute( 'alt' ), file: ( i.getAttribute( 'src' ) || '' ).split( '/' ).pop().replace( /(-\d+x\d+)?(-scaled)?\.\w+$/, '' ) } ) ),
		labels: inPage( '[aria-label],[role],[aria-hidden]' ).filter( ( e ) => ! e.closest( 'a:not([href])' ) && ! e.closest( '.lang' ) )
			.map( ( e ) => `${ e.tagName.toLowerCase() } role=${ e.getAttribute( 'role' ) } label=${ e.getAttribute( 'aria-label' ) } hidden=${ e.getAttribute( 'aria-hidden' ) }` ),
		skip: clean( document.querySelector( '.skip' ).textContent ),
		height: document.documentElement.scrollHeight,
		overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
	};
}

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

// What a link of the prototype has to be on the site.
function expectedLink( link, lang ) {
	const out = { ...link };
	if ( link.href?.startsWith( '#' ) ) {
		const [ route, anchor ] = link.href.slice( 1 ).split( '/' );
		const key = Object.keys( PATHS ).find( ( k ) => PATHS[ k ].route === route );
		out.href = SITE + PATHS[ key ][ lang ] + ( anchor ? '#' + anchor : '' );
	}
	return out;
}

async function pixels( [ first, second ] ) {
	const load = async ( data ) => createImageBitmap( await ( await fetch( `data:image/png;base64,${ data }` ) ).blob() );
	const images = [ await load( first ), await load( second ) ];
	const width = Math.max( ...images.map( ( i ) => i.width ) );
	const height = Math.max( ...images.map( ( i ) => i.height ) );
	const data = images.map( ( image ) => {
		const context = new OffscreenCanvas( width, height ).getContext( '2d', { willReadFrequently: true } );
		context.drawImage( image, 0, 0 );
		return context.getImageData( 0, 0, width, height ).data;
	} );
	// Compared at a quarter of the size: that evens out resampled photos and glyph anti-aliasing,
	// and keeps moved, missing or changed content.
	const small = images.map( ( image ) => {
		const context = new OffscreenCanvas( Math.ceil( width / 4 ), Math.ceil( height / 4 ) ).getContext( '2d', { willReadFrequently: true } );
		context.imageSmoothingQuality = 'high';
		context.drawImage( image, 0, 0, image.width / 4, image.height / 4 );
		return context.getImageData( 0, 0, Math.ceil( width / 4 ), Math.ceil( height / 4 ) ).data;
	} );
	let blurred = 0;
	for ( let i = 0; i < small[ 0 ].length; i += 4 ) {
		blurred += [ 0, 1, 2 ].some( ( c ) => Math.abs( small[ 0 ][ i + c ] - small[ 1 ][ i + c ] ) > 48 ) ? 1 : 0;
	}
	let exact = 0;
	for ( let i = 0; i < data[ 0 ].length; i += 4 ) {
		exact += [ 0, 1, 2 ].some( ( c ) => Math.abs( data[ 0 ][ i + c ] - data[ 1 ][ i + c ] ) > 24 ) ? 1 : 0;
	}
	return { blurred, exact, sizes: images.map( ( image ) => [ image.width, image.height ] ) };
}

async function suiteStatic( browser ) {
	const summary = {};
	for ( const width of WIDTHS ) {
		const context = await browser.newContext( { viewport: { width, height: 900 }, reducedMotion: 'reduce' } );
		const canvas = await context.newPage();
		for ( const lang of LANGS ) {
			for ( const key of PAGES ) {
				const where = `static ${ key }-${ lang }-${ width }`;
				const page = await context.newPage();
				const errors = [];
				try {
					const got = {};
					for ( const proto of [ true, false ] ) {
						page.removeAllListeners( 'pageerror' );
						page.removeAllListeners( 'console' );
						if ( ! proto ) {
							page.on( 'pageerror', ( e ) => errors.push( e.message ) );
							page.on( 'console', ( m ) => m.type() === 'error' && errors.push( m.text() ) );
						}
						await open( page, proto ? protoUrl( key, lang ) : SITE + PATHS[ key ][ lang ], proto );
						await settle( page );
						await page.screenshot( { fullPage: true } );
						await page.waitForTimeout( 200 );
						const shot = await page.screenshot( { fullPage: true } );
						got[ proto ? 'proto' : 'site' ] = { ...await page.evaluate( readStatic ), shot };
						fs.writeFileSync( path.join( OUT, `${ key }-${ lang }-${ width }-${ proto ? 'proto' : 'site' }.png` ), shot );
					}
					const { proto, site } = got;
					for ( const name of [ 'title', 'lang', 'description', 'words', 'headings', 'skip', 'labels' ] ) {
						check( where, name, proto[ name ], site[ name ] );
					}
					check( where, 'images', proto.images, site.images );
					const links = proto.links.map( ( l ) => expectedLink( l, lang ) );
					const siteLinks = site.links.map( ( l ) => ( { ...l } ) );
					links.forEach( ( l, i ) => {
						// The prototype links a gallery tile to its file, the site to the upload of that file.
						if ( l.gallery && siteLinks[ i ] ) {
							const base = ( h ) => h.split( '/' ).pop().replace( /(-\d+x\d+)?(-scaled)?\.\w+$/, '' );
							l.href = base( l.href );
							siteLinks[ i ].href = base( siteLinks[ i ].href );
						}
						// A newsletter link without target is what the prototype never has.
						if ( l.href?.startsWith( 'mailto:' ) || /^https?:/.test( l.href ?? '' ) && ! l.href.startsWith( SITE ) ) {
							l.rel = l.rel || 'noopener';
						}
					} );
					check( where, 'links', links, siteLinks );
					const { pairs, onlyA, onlyB } = align( proto.elements, site.elements, ( x, y ) => x.key === y.key );
					const seen = [];
					for ( const i of onlyA ) {
						seen.push( `only prototype ${ proto.elements[ i ].key.slice( 0, 60 ) } [${ proto.elements[ i ].box }]` );
					}
					for ( const i of onlyB ) {
						seen.push( `only site ${ site.elements[ i ].key.slice( 0, 60 ) } [${ site.elements[ i ].box }]` );
					}
					for ( const [ i, j ] of pairs ) {
						const a = proto.elements[ i ];
						const b = site.elements[ j ];
						const lang2 = a.key.startsWith( 'lang|' );
						// A language link of the site is an <a> where the prototype has a <button>.
						const ignore = lang2 ? [ 'display', 'cursor', 'textAlign', 'lineHeight', 'whiteSpace', 'textDecorationLine', 'fontStyle' ] : [];
						const changed = Object.keys( a.style ).filter( ( p ) => ! ignore.includes( p ) && a.style[ p ] !== b.style[ p ] ).map( ( p ) => `${ p } ${ a.style[ p ] } -> ${ b.style[ p ] }` );
						if ( a.box.some( ( v, n ) => Math.abs( v - b.box[ n ] ) > 1 ) ) {
							changed.unshift( `box [${ a.box }] -> [${ b.box }]` );
						}
						if ( JSON.stringify( a.pseudo ) !== JSON.stringify( b.pseudo ) ) {
							changed.push( `pseudo ${ JSON.stringify( a.pseudo ).slice( 0, 120 ) } -> ${ JSON.stringify( b.pseudo ).slice( 0, 120 ) }` );
						}
						if ( changed.length ) {
							seen.push( `${ a.key.slice( 0, 60 ) }: ${ changed.join( '; ' ).slice( 0, 300 ) }` );
						}
					}
					if ( seen.length ) {
						fail( where, `${ seen.length } element differences, e.g.\n    ${ seen.slice( 0, 8 ).join( '\n    ' ) }` );
					}
					const diff = await canvas.evaluate( pixels, [ proto.shot.toString( 'base64' ), site.shot.toString( 'base64' ) ] );
					summary[ `${ key }-${ lang }-${ width }` ] = { elements: [ proto.elements.length, site.elements.length ], height: [ proto.height, site.height ], ...diff };
					if ( diff.blurred > 20 || JSON.stringify( diff.sizes[ 0 ] ) !== JSON.stringify( diff.sizes[ 1 ] ) ) {
						fail( where, `pixels: ${ diff.blurred } differ at a quarter of the size, ${ diff.exact } at full size, sizes ${ JSON.stringify( diff.sizes ) }` );
					}
					if ( site.overflow > 0 ) {
						fail( where, `sideways scroll ${ site.overflow }px` );
					}
					if ( errors.length ) {
						fail( where, `console errors: ${ errors.slice( 0, 3 ).join( ' | ' ) }` );
					}
				} catch ( error ) {
					fail( where, `error ${ error.message }` );
				} finally {
					await page.close();
				}
			}
		}
		await context.close();
	}
	fs.writeFileSync( path.join( OUT, 'static.json' ), JSON.stringify( summary, null, 1 ) );
}

// Both pages with the elements in the same state.
async function both( browser, options, key, lang, run ) {
	const context = await browser.newContext( options );
	const out = {};
	for ( const proto of [ true, false ] ) {
		const page = await context.newPage();
		await open( page, proto ? protoUrl( key, lang ) : SITE + PATHS[ key ][ lang ], proto );
		out[ proto ? 'proto' : 'site' ] = await run( page, proto );
		await page.close();
	}
	await context.close();
	return out;
}

const STATE = () => {
	const target = window.__target;
	const props = [ 'color', 'backgroundColor', 'borderTopColor', 'borderBottomColor', 'borderBottomWidth', 'textDecorationLine', 'textUnderlineOffset', 'filter', 'transform', 'opacity', 'boxShadow', 'outlineStyle', 'outlineColor', 'outlineWidth', 'outlineOffset', 'cursor', 'borderRadius' ];
	return [ target, ...target.querySelectorAll( 'span,small,img,h3,svg' ) ].map( ( e ) => props.map( ( p ) => `${ p }=${ getComputedStyle( e )[ p ] }` ).join( ';' ) );
};

async function suiteHover( browser ) {
	for ( const [ width, lang ] of [ [ 1440, 'id' ], [ 768, 'de' ] ] ) {
		for ( const key of PAGES ) {
			const out = await both( browser, { viewport: { width, height: 900 } }, key, lang, async ( page, proto ) => {
				await page.addStyleTag( { content: '*,*::before,*::after{transition:none!important}' } );
				const states = [];
				const items = await page.$$( 'a, button' );
				for ( const item of items ) {
					const skip = await item.evaluate( ( e ) => ! e.getBoundingClientRect().width || e.getBoundingClientRect().x < 0 || e.closest( '.lang' ) !== null || e.closest( 'dialog,[hidden]' ) !== null || e.id === 'burger' );
					if ( skip ) {
						continue;
					}
					await item.hover( { timeout: 5000 } );
					await item.evaluate( ( e ) => ( window.__target = e.closest( '.photo-gallery figure' ) || e ) );
					states.push( { name: await item.evaluate( ( e ) => ( e.textContent.trim() || e.querySelector( 'img' )?.alt || '' ).replace( /\s+/g, ' ' ).slice( 0, 30 ) ), state: await page.evaluate( STATE ) } );
				}
				for ( const button of await page.$$( '.lang a, .lang button' ) ) {
					await button.hover();
					await button.evaluate( ( e ) => ( window.__target = e ) );
					const state = ( await page.evaluate( STATE ) )[ 0 ];
					states.push( { name: 'lang ' + await button.textContent(), state: [ state.replace( /textUnderlineOffset=[^;]*;|textDecorationLine=[^;]*;/g, '' ) ] } );
				}
				return states;
			} );
			check( `hover ${ key }-${ lang }-${ width }`, 'count', out.proto.length, out.site.length );
			out.proto.forEach( ( a, i ) => check( `hover ${ key }-${ lang }-${ width }`, `"${ a.name }"`, a, out.site[ i ] ) );
		}
	}
}

async function tabThrough( page ) {
	const seen = [];
	for ( let i = 0; i < 120; i++ ) {
		await page.keyboard.press( 'Tab' );
		const item = await page.evaluate( () => {
			const e = document.activeElement;
			if ( ! e || e === document.body ) {
				return null;
			}
			if ( e.dataset.tabbed ) {
				return null;
			}
			e.dataset.tabbed = '1';
			const c = getComputedStyle( e );
			const r = e.getBoundingClientRect();
			const header = document.querySelector( 'header' ).getBoundingClientRect();
			return {
				name: ( e.textContent.trim() || e.querySelector( 'img' )?.alt || e.getAttribute( 'aria-label' ) || e.id ).replace( /\s+/g, ' ' ).slice( 0, 40 ),
				outline: `${ c.outlineStyle } ${ c.outlineWidth } ${ c.outlineColor } ${ c.outlineOffset }`,
				size: [ Math.round( r.width ), Math.round( r.height ) ],
				covered: ! e.closest( 'header' ) && ! e.classList.contains( 'skip' ) && r.bottom <= header.bottom,
			};
		} );
		if ( ! item ) {
			break;
		}
		seen.push( item );
	}
	return seen;
}

async function suiteKeyboard( browser ) {
	for ( const [ width, lang ] of [ [ 1440, 'id' ], [ 375, 'en' ] ] ) {
		for ( const key of PAGES ) {
			const out = await both( browser, { viewport: { width, height: 800 }, reducedMotion: 'reduce' }, key, lang, async ( page ) => {
				const order = await tabThrough( page );
				await page.evaluate( () => scrollTo( 0, 0 ) );
				await page.evaluate( () => document.activeElement.blur() );
				await page.locator( '.skip' ).focus();
				await page.keyboard.press( 'Enter' );
				const main = await page.evaluate( () => document.activeElement.id );
				return { order, main };
			} );
			const where = `keyboard ${ key }-${ lang }-${ width }`;
			check( where, 'number of tab stops', out.proto.order.length, out.site.order.length );
			check( where, 'tab order and focus ring', out.proto.order, out.site.order );
			check( where, 'skip link moves focus to', out.proto.main, out.site.main );
		}
	}
}

async function suiteMenu( browser ) {
	for ( const width of [ 320, 375, 768, 1319 ] ) {
		for ( const lang of LANGS ) {
			for ( const key of [ 'home', 'board' ] ) {
				const where = `menu ${ key }-${ lang }-${ width }`;
				const out = await both( browser, { viewport: { width, height: 800 }, reducedMotion: 'reduce' }, key, lang, async ( page, proto ) => {
					await page.addStyleTag( { content: STILL } );
					const burger = page.locator( '#burger' );
					const read = () => page.evaluate( () => {
						const b = document.getElementById( 'burger' );
						const nav = document.getElementById( 'nav' );
						const box = ( e ) => {
							const r = e.getBoundingClientRect();
							return [ r.x, r.y, r.width, r.height ].map( Math.round );
						};
						return {
							burger: [ b.getAttribute( 'aria-expanded' ), b.getAttribute( 'aria-controls' ), b.textContent, box( b ), getComputedStyle( b, '::before' ).content ],
							nav: [ getComputedStyle( nav ).display, box( nav ) ],
							links: [ ...nav.querySelectorAll( 'a' ) ].map( ( a ) => [ a.textContent, box( a ), a.getAttribute( 'aria-current' ), getComputedStyle( a ).borderBottomColor, getComputedStyle( a ).fontSize ] ),
						};
					} );
					const closed = await read();
					await burger.click();
					await page.mouse.move( 0, 790 );
					const opened = await read();
					const shot = await page.screenshot();
					fs.writeFileSync( path.join( OUT, `menu-${ key }-${ lang }-${ width }-${ proto ? 'proto' : 'site' }.png` ), shot );
					await page.keyboard.press( 'Escape' );
					const escaped = await read();
					await burger.click();
					const after = await read();
					await burger.focus();
					await page.keyboard.press( 'Enter' );
					await page.keyboard.press( 'Space' );
					await page.keyboard.press( 'Enter' );
					const tabs = [];
					for ( let i = 0; i < 7; i++ ) {
						await page.keyboard.press( 'Tab' );
						tabs.push( await page.evaluate( () => document.activeElement.textContent.trim() ) );
					}
					// The open menu scrolls with the sticky header: all entries have to be reachable.
					await page.setViewportSize( { width, height: 420 } );
					await page.mouse.move( width / 2, 300 );
					await page.mouse.wheel( 0, 2000 );
					await page.waitForTimeout( 200 );
					const low = await page.evaluate( () => Math.round( document.querySelector( '#nav a:last-child' ).getBoundingClientRect().bottom ) );
					return { closed, opened, escaped, after, tabs, low };
				} );
				for ( const name of Object.keys( out.proto ) ) {
					check( where, name, out.proto[ name ], out.site[ name ] );
				}
			}
		}
	}
}

async function suiteAnchors( browser ) {
	for ( const width of WIDTHS ) {
		for ( const lang of LANGS ) {
			for ( let n = 1; n <= 6; n++ ) {
				const context = await browser.newContext( { viewport: { width, height: 700 } } );
				const out = {};
				for ( const proto of [ true, false ] ) {
					const page = await context.newPage();
					await page.goto( proto ? protoUrl( 'board', lang ) : `${ SITE }${ PATHS.board[ lang ] }#department-${ n }`, { waitUntil: 'load' } );
					if ( proto ) {
						// On a cold load the prototype scrolls before its fonts are there and lands anywhere.
						// Its intended position is the one of a link followed on the loaded page.
						await page.evaluate( ( hash ) => document.fonts.ready.then( () => ( location.hash = hash ) ), `pengurus/department-${ n }` );
					}
					await page.waitForTimeout( 500 );
					out[ proto ? 'proto' : 'site' ] = await page.evaluate( ( id ) => {
						const e = document.getElementById( id );
						return e && { top: Math.round( e.getBoundingClientRect().top ), name: e.querySelector( 'h3' ).textContent, animation: getComputedStyle( e ).animationName, atEnd: Math.ceil( scrollY + innerHeight ) >= document.documentElement.scrollHeight };
					}, `department-${ n }` );
					await page.close();
				}
				await context.close();
				const where = `anchor department-${ n }-${ lang }-${ width }`;
				const { proto, site } = out;
				if ( ! site ) {
					fail( where, 'no element with that id on the site' );
					continue;
				}
				check( where, 'department', proto.name, site.name );
				check( where, 'highlight', proto.animation, site.animation );
				if ( Math.abs( proto.top - site.top ) > 3 ) {
					fail( where, `the department is ${ site.top }px below the top of the window, prototype ${ proto.top }px${ site.atEnd ? ' (page end)' : '' }` );
				}
			}
		}
	}
}

// Text that leaves the window is cut off (body clips it), so scrollWidth alone says nothing.
const CUT = () => {
	const width = document.documentElement.clientWidth;
	const out = [];
	const walk = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
	while ( walk.nextNode() ) {
		const node = walk.currentNode;
		if ( ! node.textContent.trim() || node.parentElement.closest( '[hidden],script,style,dialog,.skip,#nav' ) ) {
			continue;
		}
		const range = document.createRange();
		range.selectNodeContents( node );
		const right = Math.max( 0, ...[ ...range.getClientRects() ].map( ( r ) => r.right ) );
		if ( right > width + 1 ) {
			out.push( `${ node.textContent.trim().slice( 0, 40 ) } (+${ Math.round( right - width ) }px)` );
		}
	}
	return { cut: out, scroll: document.documentElement.scrollWidth - width };
};

async function suiteNarrow( browser ) {
	for ( const lang of LANGS ) {
		for ( const key of PAGES ) {
			const out = await both( browser, { viewport: { width: 320, height: 700 }, reducedMotion: 'reduce' }, key, lang, async ( page, proto ) => {
				await settle( page );
				const found = await page.evaluate( CUT );
				fs.writeFileSync( path.join( OUT, `narrow-${ key }-${ lang }-${ proto ? 'proto' : 'site' }.png` ), await page.screenshot( { fullPage: true } ) );
				return found;
			} );
			if ( out.site.scroll > 0 || out.site.cut.length ) {
				fail( `narrow ${ key }-${ lang }-320`, `site scroll ${ out.site.scroll }px cut ${ out.site.cut.join( ', ' ) || '-' } | prototype scroll ${ out.proto.scroll }px cut ${ out.proto.cut.join( ', ' ) || '-' }` );
			}
		}
	}
}

// Upscale factor: device pixels that one pixel of the loaded file has to cover (above 1 = blurry).
async function suiteSharp( browser ) {
	const table = [];
	for ( const [ width, dpr ] of [ [ 320, 2 ], [ 375, 1 ], [ 375, 2 ], [ 375, 3 ], [ 414, 3 ], [ 760, 2 ], [ 768, 1 ], [ 768, 2 ], [ 1024, 2 ], [ 1280, 1 ], [ 1440, 1 ], [ 1440, 2 ], [ 1920, 1 ], [ 2560, 1 ] ] ) {
		for ( const proto of [ false, true ] ) {
			const context = await browser.newContext( { viewport: { width, height: 900 }, deviceScaleFactor: dpr, reducedMotion: 'reduce' } );
			const page = await context.newPage();
			await open( page, proto ? protoUrl( 'programme', 'id' ) : SITE + PATHS.programme.id, proto );
			while ( await page.locator( '#load-more' ).isVisible() ) {
				await page.locator( '#load-more' ).click();
			}
			await settle( page );
			await page.waitForTimeout( 500 );
			const rows = await page.evaluate( async () => Promise.all( [ ...document.querySelectorAll( '.photo-gallery img' ) ].map( async ( img, i ) => {
				await img.decode().catch( () => {} );
				const box = img.parentElement.getBoundingClientRect();
				let w = img.naturalWidth;
				let h = img.naturalHeight;
				if ( location.protocol !== 'file:' ) {
					// naturalWidth is corrected by the chosen density: measure the file itself.
					const bitmap = await createImageBitmap( await ( await fetch( img.currentSrc ) ).blob() );
					w = bitmap.width;
					h = bitmap.height;
				}
				return { i, box: [ Math.round( box.width ), Math.round( box.height ) ], file: [ w, h ], name: img.currentSrc.split( '/' ).pop() };
			} ) ) );
			for ( const row of rows ) {
				row.factor = +( Math.max( row.box[ 0 ] / row.file[ 0 ], row.box[ 1 ] / row.file[ 1 ] ) * dpr ).toFixed( 2 );
				table.push( { width, dpr, proto, ...row } );
			}
			await context.close();
		}
	}
	fs.writeFileSync( path.join( OUT, 'sharp.json' ), JSON.stringify( table, null, 1 ) );
	for ( const row of table.filter( ( r ) => ! r.proto ) ) {
		const reference = table.find( ( r ) => r.proto && r.width === row.width && r.dpr === row.dpr && r.i === row.i );
		if ( row.factor > 1.05 && row.factor > reference.factor * 1.1 ) {
			fail( `sharp ${ row.width }@${ row.dpr }x`, `tile ${ row.i + 1 }: box ${ row.box }, file ${ row.file } (${ row.name }) upscaled ${ row.factor }x, prototype ${ reference.factor }x (file ${ reference.file })` );
		}
	}
	notes.push( `sharp: ${ table.length } measurements` );
}

async function suiteMore( browser ) {
	for ( const lang of LANGS ) {
		for ( const width of [ 375, 1440 ] ) {
			const out = await both( browser, { viewport: { width, height: 900 }, reducedMotion: 'reduce' }, 'programme', lang, async ( page ) => {
				const read = () => page.evaluate( () => ( {
					shown: [ ...document.querySelectorAll( '.photo-gallery figure' ) ].filter( ( f ) => ! f.hidden ).length,
					button: document.getElementById( 'load-more' ).hidden ? null : document.getElementById( 'load-more' ).textContent,
					boxes: [ ...document.querySelectorAll( '.photo-gallery figure:not([hidden])' ) ].map( ( f ) => [ f.offsetLeft, f.offsetWidth, f.offsetHeight ] ),
				} ) );
				const steps = [ await read() ];
				await page.locator( '#load-more' ).focus();
				await page.keyboard.press( 'Enter' );
				steps.push( await read() );
				await page.locator( '#load-more' ).click();
				steps.push( await read() );
				return steps;
			} );
			check( `more ${ lang }-${ width }`, 'gallery steps', out.proto, out.site );
			check( `more ${ lang }-${ width }`, 'shown counts', [ 14, 28, 34 ], out.site.map( ( s ) => s.shown ) );
		}
	}
}

async function suitePrivacy( browser ) {
	const context = await browser.newContext( { viewport: { width: 375, height: 800 } } );
	const hosts = new Set();
	context.on( 'request', ( r ) => ! r.url().startsWith( 'data:' ) && hosts.add( new URL( r.url() ).host ) );
	const page = await context.newPage();
	for ( const lang of LANGS ) {
		for ( const key of PAGES ) {
			const response = await page.goto( SITE + PATHS[ key ][ lang ], { waitUntil: 'load' } );
			if ( response.headers()[ 'set-cookie' ] ) {
				fail( `privacy ${ key }-${ lang }`, 'set-cookie header' );
			}
			await page.evaluate( async () => {
				for ( let y = 0; y < document.body.scrollHeight; y += 600 ) {
					scrollTo( 0, y );
					await new Promise( ( done ) => setTimeout( done, 30 ) );
				}
			} );
			const hrefs = await page.locator( '.lang a' ).evaluateAll( ( all ) => all.map( ( a ) => a.href ) );
			check( `language links ${ key }-${ lang }`, 'targets', [ 'id', 'de', 'en' ].map( ( l ) => SITE + PATHS[ key ][ l ] ), hrefs );
		}
	}
	await page.goto( SITE + PATHS.board.id );
	for ( const code of [ 'DE', 'EN', 'ID' ] ) {
		await page.locator( '.lang a', { hasText: code } ).click();
		await page.waitForLoadState( 'load' );
	}
	check( 'privacy', 'url after three language clicks', SITE + PATHS.board.id, page.url() );
	await page.locator( '#burger' ).click();
	await page.goto( SITE + PATHS.programme.id );
	await page.locator( '.photo-gallery a' ).first().click();
	await page.waitForTimeout( 500 );
	check( 'privacy', 'cookies', [], ( await context.cookies() ).map( ( c ) => c.name ) );
	check( 'privacy', 'web storage', [ 0, 0 ], await page.evaluate( () => [ localStorage.length, sessionStorage.length ] ) );
	check( 'privacy', 'request hosts', [ new URL( SITE ).host ], [ ...hosts ] );
	await context.close();
}

( async () => {
	fs.mkdirSync( OUT, { recursive: true } );
	const browser = await chromium.launch( { channel: 'chrome' } );
	const suites = { static: suiteStatic, hover: suiteHover, keyboard: suiteKeyboard, menu: suiteMenu, anchors: suiteAnchors, narrow: suiteNarrow, sharp: suiteSharp, more: suiteMore, privacy: suitePrivacy };
	for ( const name of SUITES ) {
		const before = failures.length;
		const start = Date.now();
		try {
			await suites[ name ]( browser );
		} catch ( error ) {
			fail( name, `suite stopped: ${ error.stack }` );
		}
		console.log( `== ${ name }: ${ failures.length - before } failures, ${ Math.round( ( Date.now() - start ) / 1000 ) }s` );
		failures.slice( before, before + 25 ).forEach( ( line ) => console.log( line.slice( 0, 900 ) ) );
		fs.writeFileSync( path.join( OUT, `failures-${ name }.txt` ), failures.slice( before ).join( '\n' ) );
	}
	await browser.close();
	notes.forEach( ( line ) => console.log( line ) );
	console.log( `${ failures.length } failures. Output: ${ OUT }` );
	process.exit( failures.length ? 1 : 0 );
} )();
