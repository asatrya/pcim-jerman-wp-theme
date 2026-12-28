/* Theme blocks in the editor, and the design lock. The server renders the blocks. */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useBlockEditingMode = wp.blockEditor.useBlockEditingMode;

	var label = {
		'mude/hiasan': 'Hiasan (lambang atau siluet kota)',
		'mude/papan': 'Pita nama',
		'mude/kanal': 'Tombol Instagram, YouTube, dan Newsletter',
		'mude/tautan': 'Tautan ke halaman lain (tujuannya tetap)',
		'mude/sekilas': 'Ringkasan pengurus, diisi dari menu Pengurus',
		'mude/pengurus': 'Kartu pengurus, diisi dari menu Pengurus',
		'mude/penasehat': 'Daftar penasehat, diisi dari menu Pengurus',
		'mude/majelis': 'Majelis, diisi dari menu Majelis',
		'mude/galeri': 'Galeri foto, diisi dari menu Galeri',
		'mude/data-hukum': 'Data hukum, diisi oleh administrator',
		'mude/privasi': 'Keterangan privasi, diisi oleh administrator'
	};

	function isian( name, props ) {
		if ( 'mude/tautan' === name ) {
			return [ [ 'teks', 'Tulisan tautan' ] ];
		}
		if ( 'mude/papan' === name ) {
			return [ [ 'teks', 'Teks di pita (boleh kosong)' ] ];
		}
		if ( 'mude/kanal' === name && 'kartu' === props.attributes.tampilan ) {
			return [ [ 'ig', 'Tulisan tombol Instagram' ], [ 'yt', 'Tulisan tombol YouTube' ], [ 'nl', 'Tulisan tombol Newsletter' ] ];
		}
		return [];
	}

	Object.keys( label ).forEach( function ( name ) {
		wp.blocks.registerBlockType( name, {
			edit: function ( props ) {
				var blockProps = wp.blockEditor.useBlockProps( {
					style: { border: '1px dashed #949494', padding: '12px', color: '#1e1e1e', background: '#fff', font: '14px/1.4 sans-serif' }
				} );
				return el( 'div', blockProps,
					el( 'div', null, label[ name ] ),
					isian( name, props ).map( function ( satu ) {
						return el( wp.components.TextControl, {
							key: satu[ 0 ],
							label: satu[ 1 ],
							value: props.attributes[ satu[ 0 ] ],
							onChange: function ( nilai ) {
								var baru = {};
								baru[ satu[ 0 ] ] = nilai;
								props.setAttributes( baru );
							},
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true
						} );
					} )
				);
			},
			save: function () {
				return null;
			}
		} );
	} );

	// "Fit text" resizes text, which is a design change. The theme does not offer it.
	wp.hooks.addFilter( 'blocks.registerBlockType', 'mude/tanpa-fit-text', function ( setelan ) {
		if ( ! setelan.supports || ! setelan.supports.typography || ! setelan.supports.typography.fitText ) {
			return setelan;
		}
		return Object.assign( {}, setelan, {
			supports: Object.assign( {}, setelan.supports, {
				typography: Object.assign( {}, setelan.supports.typography, { fitText: false } )
			} )
		} );
	} );

	// True on a page whose structure is fixed for this user (mude_kunci_editor() in inc/blok.php).
	function halamanTerkunci( select ) {
		var pengaturan = select( 'core/block-editor' ).getSettings();
		return 'all' === pengaturan.templateLock && ! pengaturan.canLockBlocks;
	}

	// The one rule for the structure: no block can be inserted anywhere on a locked page. Indent,
	// split, paste, transforms, slash commands, markdown shortcuts, duplicate and group all need
	// an insert. The template lock alone does not reach into a list item: there Indent added a
	// copy of the line while the removal of the original was refused.
	wp.hooks.addFilter( 'blockEditor.__unstableCanInsertBlockType', 'mude/kunci-susunan', function ( boleh ) {
		return boleh && ! halamanTerkunci( wp.data.select );
	} );

	// A paste of several lines would need new blocks, so it changes nothing. Say so.
	wp.hooks.addFilter( 'editor.BlockListBlock', 'mude/pesan-tempel', wp.compose.createHigherOrderComponent( function ( BlockListBlock ) {
		return function ( props ) {
			if ( [ 'core/paragraph', 'core/heading', 'core/list-item' ].indexOf( props.name ) < 0 || ! halamanTerkunci( wp.data.select ) ) {
				return el( BlockListBlock, props );
			}
			function isi() {
				return String( wp.data.select( 'core/block-editor' ).getBlockAttributes( props.clientId ).content );
			}
			var tambahan = {
				onPasteCapture: function ( peristiwa ) {
					if ( peristiwa.clipboardData.getData( 'text/plain' ).trim().indexOf( '\n' ) < 0 ) {
						return;
					}
					var sebelum = isi();
					window.setTimeout( function () {
						if ( isi() === sebelum ) {
							wp.data.dispatch( 'core/notices' ).createNotice( 'warning', 'Teks beberapa baris tidak dapat ditempel. Tempel satu baris saja.', { id: 'mude-tempel', type: 'snackbar' } );
						}
					}, 100 );
				}
			};
			return el( BlockListBlock, Object.assign( {}, props, { wrapperProps: Object.assign( {}, props.wrapperProps, tambahan ) } ) );
		};
	}, 'mudePesanTempel' ) );

	// On a locked page only the blocks with text can be selected, and only their text can be
	// changed: the editor hides colours, sizes, classes and the other design controls.
	wp.hooks.addFilter( 'editor.BlockEdit', 'mude/kunci-desain', wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var terkunci = wp.data.useSelect( halamanTerkunci, [] );
			var berteks = [ 'core/paragraph', 'core/heading', 'core/list-item' ].indexOf( props.name ) > -1 ||
				isian( props.name, props ).length > 0;

			useBlockEditingMode( terkunci ? ( berteks ? 'contentOnly' : 'disabled' ) : undefined );

			// Variations change the heading level, which the editor still offers for a text block.
			wp.element.useEffect( function () {
				if ( terkunci && berteks ) {
					( wp.blocks.getBlockVariations( props.name ) || [] ).forEach( function ( variasi ) {
						wp.blocks.unregisterBlockVariation( props.name, variasi.name );
					} );
					// The text formats that put a picture, a colour, a footnote or a formula into a text.
					[ 'core/image', 'core/text-color', 'core/footnote', 'core/math' ].forEach( function ( format ) {
						if ( wp.data.select( 'core/rich-text' ).getFormatType( format ) ) {
							wp.richText.unregisterFormatType( format );
						}
					} );
				}
			}, [ terkunci, berteks ] );
			return el( BlockEdit, props );
		};
	}, 'mudeKunciDesain' ) );
}( window.wp ) );
