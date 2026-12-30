// TASK-021 and TASK-027, optional: what only the block editor shows. Needs Playwright and Google Chrome.
//
//     MUDE_URL=http://localhost:8088 NODE_PATH=<folder with playwright>/node_modules \
//       node tests/patterns/browser_test.js [part of a check name ...]
//
// Another instance: also set COMPOSE_PROJECT_NAME. The script makes temporary copies of the
// 27 pages of the filter mude_core_initial_pages, works on those as the user "editor" and
// deletes them at the end. It takes several minutes under emulation.
'use strict';
const assert = require( 'node:assert/strict' );
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( 'playwright' );

const ROOT = path.resolve( __dirname, '../..' );
const URL_SITE = ( process.env.MUDE_URL || 'http://localhost:8088' ).replace( /\/$/, '' );
const TAG = 'b' + Date.now().toString( 36 );
const MARK = 'Ubah77';
const VIEWPORT = { width: 1400, height: 1000 };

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
		$id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $p['title'],
			'post_name' => 'test-pattern-${ TAG }-' . $p['key'] . '-' . $p['language'], 'post_content' => $p['content'],
			'meta_input' => array( 'mude_page_key' => $p['key'], 'mude_test_pattern' => '${ TAG }' ) ) ), true );
		pll_set_post_language( $id, $p['language'] );
		$out[] = array( 'id' => $id, 'key' => $p['key'], 'language' => $p['language'], 'content' => get_post( $id )->post_content, 'url' => get_permalink( $id ) );
	}
	echo wp_json_encode( $out );
` ) );

const deletePages = () => wp( `
	foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array_values( get_post_stati() ), 'numberposts' => -1, 'lang' => '',
		'meta_key' => 'mude_test_pattern', 'meta_value' => '${ TAG }', 'fields' => 'ids' ) ) as $id ) { wp_delete_post( $id, true ); }
` );

// Names, classes and nesting of the blocks in the editor.
const shape = ( page ) => page.evaluate( () => {
	const walk = ( blocks ) => blocks.map( ( b ) => [ b.name, b.attributes.className || '', walk( b.innerBlocks ) ] );
	return JSON.stringify( walk( window.wp.data.select( 'core/block-editor' ).getBlocks() ) );
} );
const serialized = ( page ) => page.evaluate( () => window.wp.blocks.serialize( window.wp.data.select( 'core/block-editor' ).getBlocks() ) );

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

async function save( page, id ) {
	const response = page.waitForResponse( ( r ) => r.request().method() === 'POST' &&
		new RegExp( `wp/v2/pages/${ id }(\\?|&|$)` ).test( decodeURIComponent( r.url() ) ) );
	await page.getByRole( 'button', { name: /^(Simpan|Save)$/ } ).first().click();
	const panel = page.locator( '.editor-entities-saved-states__panel' ).getByRole( 'button', { name: /^(Simpan|Save)$/ } );
	await page.waitForTimeout( 1000 );
	if ( await panel.count() ) {
		await panel.first().click();
	}
	return ( await response ).status();
}

const TEXT_BLOCKS = '[data-type="core/paragraph"], [data-type="core/heading"], [data-type="core/list-item"]';
// The texts of the theme blocks, typed in place.
const THEME_FIELDS = '[data-type^="mude/"] [contenteditable="true"]';

// The runs of items of the page in the editor, by the table of inc/lock.php.
const runs = ( page ) => page.evaluate( () => {
	const rules = window.wp.data.select( 'core/editor' ).getEditorSettings().mude.items;
	const classes = ( b ) => String( b.attributes.className || '' ).split( /\s+/ ).filter( Boolean );
	const fits = ( want, b ) => want === '*' || ( want === '' ? ! classes( b ).length : classes( b ).includes( want ) );
	const kind = ( parent, child ) => rules.findIndex( ( r ) => parent.name === r[ 0 ] && child.name === r[ 2 ] && fits( r[ 1 ], parent ) && fits( r[ 3 ], child ) );
	const text = ( b ) => [ 'core/paragraph', 'core/heading', 'core/list-item' ].includes( b.name ) ? b.clientId : b.innerBlocks.map( text ).find( Boolean );
	const out = [];
	const walk = ( parent ) => {
		const here = [];
		let last = -1;
		for ( const child of parent.innerBlocks ) {
			const k = kind( parent, child );
			if ( k >= 0 ) {
				if ( k !== last ) {
					here.push( { parent: parent.clientId, name: rules[ k ][ 4 ], first: text( child ), size: 0 } );
				}
				Object.assign( here[ here.length - 1 ], { last: text( child ), size: here[ here.length - 1 ].size + 1 } );
			}
			last = k;
		}
		out.push( ...here );
		parent.innerBlocks.forEach( walk );
	};
	window.wp.data.select( 'core/block-editor' ).getBlocks().forEach( walk );
	return out;
} );

// Clicks a text and picks an entry of the menu "Butir". False if the entry is disabled.
async function menu( page, id, name ) {
	// The toolbar of the selected block covers the text above it, so drop the selection first.
	await page.evaluate( () => {
		const document_ = document.querySelector( 'iframe[name="editor-canvas"]' ).contentDocument;
		document_.getSelection().removeAllRanges();
		document_.activeElement.blur();
		window.wp.data.dispatch( 'core/block-editor' ).clearSelectedBlock();
	} );
	const block = page.frame( { name: 'editor-canvas' } ).locator( '#block-' + id );
	await block.evaluate( ( element ) => element.scrollIntoView( { block: 'center' } ) );
	await page.mouse.move( 5, 5 );
	await block.click( { timeout: 10000 } );
	await page.mouse.move( 420, 90 );
	await page.getByRole( 'button', { name: /^Butir/ } ).first().click( { timeout: 10000 } );
	const item = page.getByRole( 'menuitem', { name } ).first();
	if ( await item.isDisabled() ) {
		await page.keyboard.press( 'Escape' );
		return false;
	}
	await item.click();
	await page.waitForTimeout( 500 );
	return true;
}

const checks = {
	async 'no invalid block in any of the 27 pages'( { page, pages } ) {
		await edit( page, pages[ 0 ].id );
		const invalid = await page.evaluate( ( all ) => {
			const out = [];
			const walk = ( key, blocks ) => blocks.forEach( ( b ) => {
				if ( ! b.isValid || b.name === 'core/missing' || b.name === 'core/freeform' ) {
					out.push( `${ key }: ${ b.name }` );
				}
				walk( key, b.innerBlocks );
			} );
			all.forEach( ( p ) => walk( `${ p.key } ${ p.language }`, window.wp.blocks.parse( p.content ) ) );
			return out;
		}, pages );
		assert.deepEqual( invalid, [] );
	},

	async 'the editor changes every text of the nine pages and saves'( { page, visitor, pages } ) {
		const failures = [];
		for ( const one of pages.filter( ( p ) => p.language === 'id' ) ) {
			const frame = await edit( page, one.id );
			const before = await shape( page );
			assert.equal( await frame.locator( '.block-editor-warning' ).count(), 0, one.key );
			const blocks = frame.locator( TEXT_BLOCKS );
			const count = await blocks.count();
			for ( let i = 0; i < count; i++ ) {
				const block = blocks.nth( i );
				await block.scrollIntoViewIfNeeded();
				if ( await block.getAttribute( 'contenteditable' ) !== 'true' ) {
					await block.click( { timeout: 10000 } ).catch( () => block.focus() );
				}
				await block.click( { timeout: 5000 } ).catch( () => block.focus() );
				await page.keyboard.press( 'End' );
				await page.keyboard.type( MARK );
			}
			const fields = frame.locator( THEME_FIELDS );
			const extra = await fields.count();
			for ( let i = 0; i < extra; i++ ) {
				await fields.nth( i ).scrollIntoViewIfNeeded();
				await fields.nth( i ).click();
				await page.keyboard.press( 'End' );
				await page.keyboard.type( MARK );
			}
			await page.waitForTimeout( 500 );
			const changed = ( await serialized( page ) ).split( MARK ).length - 1;
			const sameShape = ( await shape( page ) ) === before;
			const status = await save( page, one.id );
			await visitor.goto( one.url );
			const shown = ( await visitor.content() ).split( MARK ).length - 1;
			console.log( `   ${ one.key }: ${ count } text blocks, ${ extra } fields, ${ changed } changed, saved ${ status }, ${ shown } shown` );
			if ( changed !== count + extra || ! sameShape || status !== 200 || shown !== count + extra ) {
				failures.push( one.key );
			}
		}
		assert.deepEqual( failures, [] );
	},

	async 'keyboard, paste and drag leave the structure as it is'( { page, pages } ) {
		const one = pages.find( ( p ) => p.key === 'foundations' && p.language === 'id' );
		const frame = await edit( page, one.id );
		const before = await shape( page );
		const paragraph = frame.locator( '[data-type="core/paragraph"]' ).nth( 1 );
		const heading = frame.locator( '[data-type="core/heading"]' ).nth( 2 );
		const actions = [
			[ paragraph, 'End', 'Enter' ],
			[ paragraph, 'Home', 'Backspace' ],
			[ paragraph, 'End', 'Delete' ],
			[ paragraph, 'Meta+a', 'Meta+a', 'Delete' ],
			[ paragraph, 'End', 'Shift+ArrowDown', 'Shift+ArrowDown', 'Delete' ],
			[ heading, 'Escape', 'Delete' ],
			[ heading, 'Escape', 'Meta+x' ],
			[ heading, 'Escape', 'Meta+c', 'Meta+v' ],
			[ paragraph, 'Meta+Shift+d' ],
			[ paragraph, 'Control+Alt+z' ],
			[ paragraph, 'Meta+Alt+t' ],
			[ paragraph, 'Meta+Alt+y' ],
			[ paragraph, 'Meta+Alt+Shift+y' ],
			[ paragraph, 'Meta+g' ],
			[ heading, 'Control+Alt+4' ],
			[ heading, 'Control+Alt+0' ],
			[ paragraph, 'Meta+Shift+Alt+m' ],
		];
		for ( const [ target, ...keys ] of actions ) {
			await target.click( { timeout: 10000 } ).catch( () => target.focus() );
			for ( const key of keys ) {
				await page.keyboard.press( key );
			}
			await page.waitForTimeout( 300 );
			assert.equal( await shape( page ), before, keys.join( ' ' ) );
			await page.keyboard.press( 'Escape' );
		}
		await paragraph.click( { timeout: 10000 } ).catch( () => paragraph.focus() );
		await page.keyboard.press( 'End' );
		await page.evaluate( () => navigator.clipboard.write( [ new window.ClipboardItem( {
			'text/html': new Blob( [ '<h2>a</h2><p>b</p><img src="x.png"><table><tr><td>c</td></tr></table>' ], { type: 'text/html' } ),
			'text/plain': new Blob( [ 'a b c' ], { type: 'text/plain' } ),
		} ) ] ) );
		await page.keyboard.press( 'Meta+v' );
		await page.waitForTimeout( 500 );
		assert.equal( await shape( page ), before, 'paste of several blocks' );
		assert.equal( await frame.locator( '[draggable="true"]' ).count(), 0, 'nothing in the canvas can be dragged' );
		assert.equal( await page.evaluate( () => window.wp.data.select( 'core/editor' ).getEditorMode() ), 'visual' );
		assert.equal( await page.evaluate( () => window.wp.data.select( 'core/block-editor' ).getSettings().codeEditingEnabled ), false );
		await page.getByRole( 'button', { name: /Inserter blok|Block Inserter/ } ).click();
		await page.waitForTimeout( 2000 );
		assert.equal( await page.locator( '.interface-interface-skeleton__secondary-sidebar [role="option"]' ).count(), 0, 'the inserter offers nothing' );
	},

	// The links that the prototype draws as "Baca profil lengkap" and its kind.
	async 'a link keeps its target and look when the editor retypes its text'( { page, visitor, pages } ) {
		const one = pages.find( ( p ) => p.key === 'home' && p.language === 'de' );
		const frame = await edit( page, one.id );
		const link = frame.locator( '[data-type="mude/page-link"]' ).nth( 1 );
		await link.scrollIntoViewIfNeeded();
		const field = link.locator( '[contenteditable="true"]' );
		await field.click();
		for ( const key of [ 'Meta+a', 'Backspace' ] ) {
			await page.keyboard.press( key );
			await page.waitForTimeout( 300 );
		}
		await page.keyboard.type( 'Neuer Text', { delay: 20 } );
		await page.keyboard.press( 'Enter' );
		await page.waitForTimeout( 500 );
		assert.equal( await page.locator( '.block-editor-block-toolbar' ).getByRole( 'button', { name: /^(Tautan|Link)$/ } ).count(), 0, 'the toolbar offers a link control' );
		assert.equal( await save( page, one.id ), 200 );
		await visitor.goto( one.url );
		const shown = visitor.locator( 'main a.go', { hasText: 'Neuer Text' } );
		assert.equal( await shown.count(), 1, 'the text is no longer a link' );
		assert.match( await shown.getAttribute( 'href' ), /\/de\/(ueber-uns|test-pattern-\w+-about-de)\/$/ );
	},

	async 'custom fields show no page key and the code editor stays off'( { page, pages } ) {
		const one = pages.find( ( p ) => p.key === 'about' && p.language === 'id' );
		const had = wp( "echo get_user_meta( get_user_by( 'login', 'editor' )->ID, 'enable_custom_fields', true );" );
		try {
			// What Preferences > Custom fields stores.
			wp( "update_user_meta( get_user_by( 'login', 'editor' )->ID, 'enable_custom_fields', '1' );" );
			await edit( page, one.id );
			await page.locator( '#postcustom' ).waitFor( { state: 'attached' } );
			assert.equal( await page.locator( '#the-list input[value="mude_page_key"]' ).count(), 0, 'the page key is listed' );
			assert.equal( await page.evaluate( () => window.wp.data.select( 'core/block-editor' ).getSettings().codeEditingEnabled ), false );
		} finally {
			wp( `update_user_meta( get_user_by( 'login', 'editor' )->ID, 'enable_custom_fields', '${ had === '1' ? '1' : '' }' );` );
		}
	},

	async 'a text offers no footnote or formula'( { page, pages } ) {
		const one = pages.find( ( p ) => p.key === 'foundations' && p.language === 'id' );
		const frame = await edit( page, one.id );
		await frame.locator( '[data-type="core/paragraph"]' ).nth( 1 ).click();
		await page.waitForTimeout( 1000 );
		const formats = await page.evaluate( () => window.wp.data.select( 'core/rich-text' ).getFormatTypes().map( ( f ) => f.name ) );
		for ( const name of [ 'core/footnote', 'core/math', 'core/image', 'core/text-color' ] ) {
			assert.ok( ! formats.includes( name ), name );
		}
		assert.ok( formats.includes( 'core/bold' ) );
	},

	// WordPress offers notes on Ctrl/Cmd+Alt+M.
	async 'a page still saves after the editor adds a note'( { page, pages } ) {
		const one = pages.find( ( p ) => p.key === 'history' && p.language === 'en' );
		const frame = await edit( page, one.id );
		const paragraph = frame.locator( '[data-type="core/paragraph"]' ).nth( 1 );
		await paragraph.click();
		await page.keyboard.press( 'Meta+Alt+m' );
		await page.waitForTimeout( 1500 );
		await page.keyboard.type( 'note' );
		await page.getByRole( 'button', { name: /Tambahkan catatan|Add note/ } ).click();
		await page.waitForTimeout( 4000 );
		assert.equal( await save( page, one.id ), 200 );
	},

	// The rule behind the next check: whatever an editor action is called, it needs an insert to
	// add a block. Asked for every registered block type at every place of the two list pages.
	async 'no block can be inserted anywhere on a locked page'( { page, pages } ) {
		for ( const key of [ 'home', 'foundations' ] ) {
			await edit( page, pages.find( ( p ) => p.key === key && p.language === 'id' ).id );
			const open = await page.evaluate( () => {
				const store = window.wp.data.select( 'core/block-editor' );
				const places = [ '', ...store.getClientIdsWithDescendants() ];
				return window.wp.blocks.getBlockTypes().flatMap( ( type ) => places
					.filter( ( place ) => store.canInsertBlockType( type.name, place ) )
					.map( ( place ) => `${ type.name } into ${ store.getBlockName( place ) || 'the page' }` ) );
			} );
			assert.deepEqual( [ ...new Set( open ) ], [], key );
		}
	},

	// Indent, Tab and a space at the start of a line nest a list item. The lock alone did not
	// remove the original item, so the text appeared twice and the server refused the save.
	async 'indent keys and buttons of a list item leave structure and text as they are'( { page, pages } ) {
		const failures = [];
		// Put the caret at the very start: the keys indent only there, not at the start of a wrapped line.
		const toStart = ( item ) => item.evaluate( ( element ) => {
			const range = element.ownerDocument.createRange();
			range.selectNodeContents( element );
			range.collapse( true );
			const selection = element.ownerDocument.getSelection();
			selection.removeAllRanges();
			selection.addRange( range );
		} );
		for ( const key of [ 'home', 'foundations' ] ) {
			const one = pages.find( ( p ) => p.key === key && p.language === 'id' );
			for ( const way of [ 'Indent', 'Tab', 'Space', 'Tab on two lines', 'Space on an emptied line' ] ) {
				const frame = await edit( page, one.id );
				const before = await shape( page );
				const content = await serialized( page );
				const item = frame.locator( '[data-type="core/list-item"]' ).nth( 1 );
				await item.scrollIntoViewIfNeeded();
				await item.click();
				if ( way === 'Indent' ) {
					await page.locator( '.block-editor-block-toolbar' ).getByRole( 'button', { name: 'Indent', exact: true } ).first().click();
				} else if ( way === 'Tab on two lines' ) {
					await frame.locator( '[data-type="core/list-item"]' ).nth( 2 ).click( { modifiers: [ 'Shift' ], position: { x: 30, y: 8 } } );
					await page.waitForTimeout( 500 );
					await page.keyboard.press( 'Tab' );
				} else if ( way === 'Space on an emptied line' ) {
					await page.keyboard.press( 'Meta+a' );
					await page.keyboard.press( 'Backspace' );
					await page.keyboard.type( ' 2008 baris', { delay: 20 } );
				} else {
					await toStart( item );
					await page.waitForTimeout( 300 );
					await page.keyboard.press( way );
				}
				await page.waitForTimeout( 500 );
				const lost = way === 'Space on an emptied line'
					? ! ( await item.innerText() ).endsWith( '2008 baris' )
					: await serialized( page ) !== content;
				if ( await shape( page ) !== before || lost || await item.getAttribute( 'inert' ) !== null ) {
					failures.push( `${ key }: ${ way }` );
				}
			}
		}
		assert.equal( failures.join( '; ' ), '' );
	},

	async 'a paste of several lines says why nothing happens'( { page, pages } ) {
		const one = pages.find( ( p ) => p.key === 'foundations' && p.language === 'id' );
		const frame = await edit( page, one.id );
		const paragraph = frame.locator( '[data-type="core/paragraph"]' ).nth( 1 );
		const notice = page.locator( '.components-snackbar', { hasText: 'Teks beberapa baris tidak dapat ditempel' } );
		const paste = async ( text ) => {
			await paragraph.click();
			await page.keyboard.press( 'End' );
			await page.evaluate( ( value ) => navigator.clipboard.writeText( value ), text );
			await page.keyboard.press( 'Meta+v' );
			await page.waitForTimeout( 800 );
		};
		await paste( ' satu baris\n' );
		assert.match( await paragraph.innerText(), /satu baris/ );
		assert.equal( await notice.count(), 0, 'a single line gives no message' );
		const content = await serialized( page );
		await paste( 'baris satu\n\nbaris dua' );
		assert.equal( await serialized( page ), content );
		assert.equal( await notice.count(), 1 );
	},

	async 'the link field keeps markup as text, may be empty and comes back'( { page, visitor, pages } ) {
		const one = pages.find( ( p ) => p.key === 'home' && p.language === 'en' );
		const hostile = '"><img src=x onerror=alert(1)></a><!-- wp:html --><marquee>x</marquee>';
		for ( const [ typed, links ] of [ [ hostile, 1 ], [ '', 0 ], [ 'Back again', 1 ] ] ) {
			const frame = await edit( page, one.id );
			assert.equal( await frame.locator( '.block-editor-warning' ).count(), 0 );
			const before = await shape( page );
			const field = frame.locator( '[data-type="mude/page-link"]' ).first().locator( '[contenteditable="true"]' );
			await field.fill( typed );
			assert.equal( await shape( page ), before );
			assert.equal( await save( page, one.id ), 200 );
			await visitor.goto( one.url );
			assert.equal( await visitor.locator( 'main marquee, main img[src="x"]' ).count(), 0, 'markup of the field became an element' );
			const link = visitor.locator( 'main a.more' );
			assert.equal( await link.count(), links, `links for ${ JSON.stringify( typed ) }` );
			if ( links ) {
				// WordPress turns "--" and quotes into dashes and curly quotes on output.
				assert.ok( ( await link.innerText() ).includes( typed === hostile ? '<marquee>x</marquee>' : typed ) );
				assert.match( await link.getAttribute( 'href' ), /\/en\/(about-us|test-pattern-\w+-about-en)\/$/ );
			}
		}
	},

	async 'a new page offers no block of the theme'( { page } ) {
		await page.goto( `${ URL_SITE }/wp-admin/post-new.php?post_type=page`, { waitUntil: 'domcontentloaded' } );
		await page.waitForFunction( () => window.wp?.blocks?.getBlockType( 'mude/page-link' ) && window.wp.data.select( 'core/block-editor' )?.getInserterItems().length > 0 );
		const offered = await page.evaluate( () => window.wp.data.select( 'core/block-editor' ).getInserterItems().map( ( i ) => i.id ).filter( ( id ) => id.startsWith( 'mude/' ) ) );
		assert.deepEqual( offered, [] );
	},

	// TASK-027: the page looks as on the site, and every text that can change is marked.
	async 'a page shows the site styles and a label on each text'( { page, pages } ) {
		const frame = await edit( page, pages.find( ( p ) => p.key === 'history' && p.language === 'id' ).id );
		assert.match( await frame.locator( 'h1[data-type]' ).evaluate( ( e ) => e.ownerDocument.defaultView.getComputedStyle( e ).fontFamily ), /El Messiri/ );
		assert.equal( await frame.locator( '.editor-visual-editor__post-title-wrapper' ).isVisible(), false, 'the title appears twice' );
		assert.equal( await frame.locator( TEXT_BLOCKS ).evaluateAll( ( all ) => all.filter( ( e ) => ! e.dataset.mudeLabel ).length ), 0 );
		assert.equal( await frame.locator( 'ol.time > li time' ).count(), 2, 'the editor draws the elements of the site' );
		// The year box that holds the code of the term shows its year too.
		const home = await edit( page, pages.find( ( p ) => p.key === 'home' && p.language === 'id' ).id );
		assert.match( await home.locator( '.road li[data-mude-code] [contenteditable]' ).evaluate( ( e ) => e.ownerDocument.defaultView.getComputedStyle( e, '::before' ).content ), /^"20\d\d"$/ );
	},

	async 'the menu Butir adds an item to every run of the nine pages and removes it'( { page, visitor, pages } ) {
		const failures = [];
		for ( const one of pages.filter( ( p ) => p.language === 'id' ) ) {
			await edit( page, one.id );
			const before = await runs( page );
			if ( ! before.length ) {
				continue;
			}
			try {
				for ( const [ i, run ] of before.entries() ) {
					assert.ok( await menu( page, run.first, /Tambah .* di bawah/ ), 'add is disabled' );
					await page.keyboard.type( `Butir${ i }x` );
				}
				assert.equal( await save( page, one.id ), 200 );
				await visitor.goto( one.url );
				const html = await visitor.content();
				assert.deepEqual( before.map( ( run, i ) => i ).filter( ( i ) => ! html.includes( `Butir${ i }x` ) ), [], 'new texts on the site' );
				await edit( page, one.id );
				for ( let i = 0; i < ( await runs( page ) ).length; i++ ) {
					for ( let guard = 60; guard > 0; guard-- ) {
						const run = ( await runs( page ) )[ i ];
						if ( ! run || run.size < 2 || ! await menu( page, run.last, new RegExp( '^Hapus ' + run.name ) ) ) {
							break;
						}
					}
				}
				assert.deepEqual( ( await runs( page ) ).filter( ( run ) => run.size !== 1 ), [], 'the last item stays' );
				assert.equal( await save( page, one.id ), 200 );
				console.log( `   ${ one.key }: ${ before.length } runs` );
			} catch ( error ) {
				failures.push( `${ one.key }: ${ error.message.split( '\n' )[ 0 ] }` );
			}
		}
		assert.deepEqual( failures, [] );
	},

	async 'the button below each list adds an item that saves, also on a phone'( { page, visitor, pages } ) {
		const failures = [];
		let total = 0;
		for ( const one of pages.filter( ( p ) => p.language === 'id' ) ) {
			const frame = await edit( page, one.id );
			const before = ( await runs( page ) ).filter( ( run ) => run.name !== 'paragraf' );
			try {
				const buttons = frame.locator( 'mude-add button' );
				assert.deepEqual( ( await buttons.allInnerTexts() ).sort(), before.map( ( run ) => `＋ Tambah ${ run.name }` ).sort(), 'one button for each list' );
				for ( let i = 0; i < before.length; i++ ) {
					await buttons.nth( i ).click();
					await page.waitForTimeout( 500 );
					await page.keyboard.type( `Tombol${ i }x` );
				}
				if ( ! before.length ) {
					continue;
				}
				await page.setViewportSize( { width: 390, height: 844 } );
				await page.waitForTimeout( 800 );
				const phone = await frame.evaluate( () => ( {
					overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
					small: [ ...document.querySelectorAll( 'mude-add button' ) ].filter( ( b ) => b.offsetHeight < 36 || ! b.offsetWidth ).length,
				} ) );
				await page.setViewportSize( VIEWPORT );
				assert.deepEqual( phone, { overflow: 0, small: 0 }, 'phone width' );
				assert.equal( await save( page, one.id ), 200 );
				await visitor.goto( one.url );
				const html = await visitor.content();
				assert.deepEqual( before.map( ( run, i ) => i ).filter( ( i ) => ! html.includes( `Tombol${ i }x` ) ), [], 'new texts on the site' );
				assert.ok( ! html.includes( 'mude-add' ), 'no button on the site' );
				total += before.length;
			} catch ( error ) {
				await page.setViewportSize( VIEWPORT );
				failures.push( `${ one.key }: ${ error.message.split( '\n' )[ 0 ] }` );
			}
		}
		assert.deepEqual( failures, [] );
		assert.ok( total > 0, 'buttons were found' );
		console.log( `   ${ total } buttons` );
	},

	// A disabled block is inert: a link inside it looks fine and does nothing.
	async 'the link of a data area opens its menu, by mouse, keyboard and touch'( { page, pages } ) {
		const context = page.context();
		const opened = async ( target, act ) => {
			const popup = target.waitForEvent( 'page', { timeout: 10000 } ).catch( () => null );
			await act();
			const tab = await popup;
			const url = tab ? tab.url() : '';
			if ( tab ) {
				await tab.close();
			}
			return url;
		};
		let total = 0;
		for ( const key of [ 'home', 'board', 'programme' ] ) {
			const frame = await edit( page, pages.find( ( p ) => p.key === key && p.language === 'id' ).id );
			const content = await serialized( page );
			const links = frame.locator( '.mude-note a' );
			const count = await links.count();
			assert.ok( count > 0, key );
			for ( let i = 0; i < count; i++ ) {
				const href = await links.nth( i ).getAttribute( 'href' );
				assert.equal( await opened( context, () => links.nth( i ).click() ), href, `${ key }: click` );
				await page.bringToFront();
			}
			total += count;
			// The keyboard: the arrow keys reach the link, and Enter opens it.
			await frame.locator( '[data-type="core/heading"]' ).first().click();
			const atLink = () => frame.evaluate( () => !! document.activeElement.closest( '.mude-note a' ) );
			for ( let i = 0; i < 30 && ! await atLink(); i++ ) {
				await page.keyboard.press( 'ArrowDown' );
				await page.waitForTimeout( 150 );
			}
			assert.ok( await atLink(), `${ key }: the arrow keys miss the link` );
			assert.match( await opened( context, () => page.keyboard.press( 'Enter' ) ), /\/wp-admin\/edit\.php\?post_type=mude_/, `${ key }: Enter` );
			await page.bringToFront();
			// The area itself stays: nothing removes or copies it.
			for ( const keys of [ [ 'Delete' ], [ 'Backspace' ], [ 'Meta+x' ], [ 'Meta+c', 'Meta+v' ] ] ) {
				await frame.locator( '.mude-note' ).first().click( { position: { x: 5, y: 5 } } );
				for ( const one of keys ) {
					await page.keyboard.press( one );
				}
				await page.waitForTimeout( 300 );
				assert.equal( await serialized( page ), content, `${ key }: ${ keys.join( ' ' ) }` );
			}
		}
		const phone = await context.browser().newContext( { storageState: await context.storageState(), viewport: { width: 390, height: 844 },
			isMobile: true, hasTouch: true, userAgent: 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Mobile Safari/537.36' } );
		try {
			const small = await phone.newPage();
			small.setDefaultTimeout( 90000 );
			const frame = await edit( small, pages.find( ( p ) => p.key === 'board' && p.language === 'id' ).id );
			const link = frame.locator( '.mude-note a' ).first();
			await link.scrollIntoViewIfNeeded();
			assert.match( await opened( phone, () => link.tap() ), /post_type=mude_board_member/, 'tap on a phone' );
		} finally {
			await phone.close();
		}
		console.log( `   ${ total } links` );
	},

	// A block template would replace the layout of the theme: the editor offers none.
	async 'the editor offers no page template'( { page, pages } ) {
		await edit( page, pages.find( ( p ) => p.key === 'history' && p.language === 'id' ).id );
		assert.equal( await page.evaluate( () => window.wp.data.select( 'core/editor' ).getEditorSettings().supportsTemplateMode ), false );
	},

	// Runs last: it changes every page.
	async 'every page of the three languages opens without a warning and saves'( { page, pages } ) {
		const failures = [];
		for ( const one of pages ) {
			const frame = await edit( page, one.id );
			const warnings = await frame.locator( '.block-editor-warning' ).count();
			const block = frame.locator( TEXT_BLOCKS ).first();
			await block.click().catch( () => block.focus() );
			await page.keyboard.press( 'End' );
			await page.keyboard.type( ' x' );
			await page.waitForTimeout( 300 );
			const status = await save( page, one.id );
			if ( warnings || status !== 200 ) {
				failures.push( `${ one.key } ${ one.language }: ${ warnings } warnings, saved ${ status }` );
			}
		}
		assert.deepEqual( failures, [] );
	},
};

( async () => {
	let failed = 0;
	const pages = createPages();
	const browser = await chromium.launch( { channel: 'chrome' } );
	try {
		assert.equal( pages.length, 27 );
		const context = await browser.newContext( { viewport: VIEWPORT, permissions: [ 'clipboard-read', 'clipboard-write' ] } );
		await context.request.get( URL_SITE + '/wp-login.php', { timeout: 180000 } );
		const login = await context.request.post( URL_SITE + '/wp-login.php', {
			form: { log: 'editor', pwd: password( 'MUDE_EDITOR_PASSWORD' ), testcookie: '1' },
			maxRedirects: 0,
			timeout: 180000,
		} );
		assert.equal( login.status(), 302, 'login' );
		const page = await context.newPage();
		page.setDefaultTimeout( 90000 );
		page.on( 'dialog', ( dialog ) => dialog.accept().catch( () => {} ) );
		const visitor = await ( await browser.newContext() ).newPage();
		visitor.setDefaultTimeout( 90000 );
		// Arguments pick checks by a part of their name.
		const only = process.argv.slice( 2 );
		for ( const [ name, check ] of Object.entries( checks ) ) {
			if ( only.length && ! only.some( ( part ) => name.includes( part ) ) ) {
				continue;
			}
			const start = Date.now();
			try {
				await check( { page, visitor, pages } );
				console.log( `ok   ${ name } (${ Math.round( ( Date.now() - start ) / 1000 ) } s)` );
			} catch ( error ) {
				failed++;
				console.log( `FAIL ${ name }\n     ${ error.message.split( '\n' ).slice( 0, 8 ).join( '\n     ' ) }` );
			}
		}
	} finally {
		await browser.close();
		deletePages();
	}
	process.exitCode = failed ? 1 : 0;
} )();
