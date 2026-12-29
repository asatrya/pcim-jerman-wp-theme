/*
 * The editor of the pages of the site: the layout lock, the labels of the text fields and the
 * menu "Butir" that adds, moves and removes items, with a button below each list to add one. The rules come from inc/kunci.php.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useSelect = wp.data.useSelect;
	var useBlockEditingMode = wp.blockEditor.useBlockEditingMode;

	var BLOK_TEKS = [ 'core/paragraph', 'core/heading', 'core/list-item' ];
	// The elements that the server puts in place of a group or a paragraph (mude_ganti_elemen()).
	var ELEMEN_GRUP = { 'tag-ul': 'ul', 'tag-ol': 'ol', 'tag-li': 'li', 'tag-dl': 'dl' };
	var ELEMEN_PARAGRAF = { 'tag-time': 'time', 'tag-dt': 'dt', 'tag-dd': 'dd', 'tag-blockquote': 'blockquote' };
	var LABEL_PARAGRAF = { 'tag-time': 'Tahun', 'tag-dt': 'Nama kontak', 'tag-dd': 'Isi kontak', 'tag-blockquote': 'Kutipan', lead: 'Paragraf pembuka', sumber: 'Sumber' };
	var LABEL_BLOK = { 'mude/tautan': 'Tulisan tautan', 'mude/papan': 'Teks pita', 'mude/kanal': 'Tulisan tombol' };

	function daftarKelas( atribut ) {
		return String( ( atribut && atribut.className ) || '' ).split( /\s+/ ).filter( Boolean );
	}

	function menurutKelas( atribut, tabel ) {
		var kelas = daftarKelas( atribut ).filter( function ( satu ) {
			return Object.prototype.hasOwnProperty.call( tabel, satu );
		} )[ 0 ];
		return kelas ? tabel[ kelas ] : undefined;
	}

	function berteks( name, atribut ) {
		return BLOK_TEKS.indexOf( name ) > -1 || 'mude/tautan' === name || 'mude/papan' === name ||
			( 'mude/kanal' === name && 'kartu' === atribut.tampilan );
	}

	function labelBlok( name, atribut, atributInduk ) {
		if ( 'core/heading' === name ) {
			return { 1: 'Judul halaman', 2: 'Judul bagian' }[ atribut.level || 2 ] || 'Judul';
		}
		if ( 'core/list-item' === name ) {
			return daftarKelas( atributInduk ).indexOf( 'road' ) > -1 ? 'Tahun, lalu keterangan' : 'Baris daftar';
		}
		return LABEL_BLOK[ name ] || menurutKelas( atribut, LABEL_PARAGRAF ) || 'Paragraf';
	}

	// What mude_atur_editor() in inc/editor.php sends. It sends it for a locked page only.
	function dataHalaman( select ) {
		var editor = select( 'core/editor' );
		return editor ? editor.getEditorSettings().mude : undefined;
	}

	// True on a page whose layout is fixed.
	function halamanTerkunci( select ) {
		return !! dataHalaman( select );
	}

	// Chrome puts style attributes and spans into a text when a deletion crosses an element that
	// the site shows on its own line, such as the year in bold. The server refuses them, so they
	// go at once. Returns the text with the formats of MUDE_FORMAT only.
	function bersihkan( html, format ) {
		var wadah = document.createElement( 'template' );
		var diubah = false;
		wadah.innerHTML = html;
		Array.from( wadah.content.querySelectorAll( '*' ) ).forEach( function ( unsur ) {
			var boleh = format[ unsur.localName ];
			if ( ! boleh ) {
				unsur.replaceWith.apply( unsur, Array.from( unsur.childNodes ) );
				diubah = true;
				return;
			}
			Array.from( unsur.attributes ).forEach( function ( atribut ) {
				if ( boleh.indexOf( atribut.name ) < 0 ) {
					unsur.removeAttribute( atribut.name );
					diubah = true;
				}
			} );
		} );
		return diubah ? wadah.innerHTML : html;
	}

	/* Items: the same rule as mude_jenis_butir() in PHP. */

	function kelasCocok( syarat, blok ) {
		var kelas = daftarKelas( blok.attributes );
		return '*' === syarat || ( '' === syarat ? ! kelas.length : kelas.indexOf( syarat ) > -1 );
	}

	function jenisButir( aturan, induk, anak ) {
		for ( var i = 0; i < aturan.length; i++ ) {
			if ( induk.name === aturan[ i ][ 0 ] && anak.name === aturan[ i ][ 2 ] &&
				kelasCocok( aturan[ i ][ 1 ], induk ) && kelasCocok( aturan[ i ][ 3 ], anak ) ) {
				return i;
			}
		}
		return -1;
	}

	// The items that hold a block, innermost first, each with the ends of its run of items.
	function tingkatButir( aturan, clientId ) {
		var editor = wp.data.select( 'core/block-editor' );
		var tingkat = [];
		var id = clientId;
		var idInduk = editor.getBlockRootClientId( id );
		while ( idInduk ) {
			var induk = editor.getBlock( idInduk );
			var anak = induk.innerBlocks;
			var i = anak.map( function ( b ) {
				return b.clientId;
			} ).indexOf( id );
			var jenis = i < 0 ? -1 : jenisButir( aturan, induk, anak[ i ] );
			if ( jenis > -1 ) {
				var awal = i;
				var akhir = i;
				while ( awal > 0 && jenisButir( aturan, induk, anak[ awal - 1 ] ) === jenis ) {
					awal--;
				}
				while ( akhir < anak.length - 1 && jenisButir( aturan, induk, anak[ akhir + 1 ] ) === jenis ) {
					akhir++;
				}
				tingkat.push( { idInduk: idInduk, i: i, awal: awal, akhir: akhir, nama: aturan[ jenis ][ 4 ] } );
			}
			id = idInduk;
			idInduk = editor.getBlockRootClientId( id );
		}
		return tingkat;
	}

	// A new item: the same blocks and settings, no text, and one item where the original has a run.
	function salinanKosong( aturan, blok ) {
		var atribut = Object.assign( {}, blok.attributes );
		delete atribut.metadata;
		if ( BLOK_TEKS.indexOf( blok.name ) > -1 ) {
			atribut.content = '';
		}
		var sebelumnya = -1;
		var anak = [];
		blok.innerBlocks.forEach( function ( satu ) {
			var jenis = jenisButir( aturan, blok, satu );
			if ( jenis < 0 || jenis !== sebelumnya ) {
				anak.push( salinanKosong( aturan, satu ) );
			}
			sebelumnya = jenis;
		} );
		return wp.blocks.createBlock( blok.name, atribut, anak );
	}

	function teksPertama( blok ) {
		if ( berteks( blok.name, blok.attributes ) ) {
			return blok.clientId;
		}
		for ( var i = 0; i < blok.innerBlocks.length; i++ ) {
			var id = teksPertama( blok.innerBlocks[ i ] );
			if ( id ) {
				return id;
			}
		}
		return null;
	}

	// The template lock refuses to move or remove a block, so the list of the parent is replaced.
	function ubahDeret( tingkat, ubah ) {
		var daftar = wp.data.select( 'core/block-editor' ).getBlocks( tingkat.idInduk ).slice();
		var pilih = ubah( daftar );
		var editor = wp.data.dispatch( 'core/block-editor' );
		var id = teksPertama( pilih );
		editor.replaceInnerBlocks( tingkat.idInduk, daftar, false );
		editor.selectBlock( id );
		fokus( id );
	}

	// The closing menu takes the focus back, so put the cursor into the text afterwards.
	function fokus( id ) {
		window.setTimeout( function () {
			var kanvas = document.querySelector( 'iframe[name="editor-canvas"]' );
			var blok = ( kanvas ? kanvas.contentDocument : document ).getElementById( 'block-' + id );
			var isian = blok && ( blok.matches( '[contenteditable="true"]' ) ? blok : blok.querySelector( '[contenteditable="true"]' ) );
			if ( isian ) {
				isian.focus();
			}
		}, 100 );
	}

	function tukar( tingkat, arah ) {
		ubahDeret( tingkat, function ( daftar ) {
			var butir = daftar.splice( tingkat.i, 1 )[ 0 ];
			daftar.splice( tingkat.i + arah, 0, butir );
			return butir;
		} );
	}

	// A copy of the item without its text, right after it.
	function tambah( aturan, tingkat ) {
		ubahDeret( tingkat, function ( daftar ) {
			var baru = salinanKosong( aturan, daftar[ tingkat.i ] );
			daftar.splice( tingkat.i + 1, 0, baru );
			return baru;
		} );
	}

	// The button below a list. A plain element of its own, so that no rule of the site styles it.
	function TombolTambah( props ) {
		return el( 'mude-tambah', { contentEditable: false },
			el( 'button', {
				type: 'button',
				// For the mouse and touch only. As a stop for the arrow keys, a typed space would
				// add an item. The keyboard uses the menu "Butir".
				tabIndex: -1,
				// The button takes no focus on a click: the change of the selection moves the page,
				// and the click would then miss the button.
				onMouseDown: function ( peristiwa ) {
					peristiwa.preventDefault();
				},
				onClick: function () {
					tambah( props.aturan, tingkatButir( props.aturan, props.clientId )[ 0 ] );
				}
			}, '＋ Tambah ' + props.nama )
		);
	}

	// The name of the list that ends with this block, or nothing. Plain paragraphs are no list.
	function akhirDaftar( editor, aturan, clientId ) {
		var induk = editor.getBlock( editor.getBlockRootClientId( clientId ) );
		if ( ! induk ) {
			return '';
		}
		var i = editor.getBlockIndex( clientId );
		var jenis = jenisButir( aturan, induk, induk.innerBlocks[ i ] );
		var berikut = induk.innerBlocks[ i + 1 ];
		if ( jenis < 0 || 'core/paragraph' === aturan[ jenis ][ 2 ] || ( berikut && jenisButir( aturan, induk, berikut ) === jenis ) ) {
			return '';
		}
		return aturan[ jenis ][ 4 ];
	}

	function MenuButir( props ) {
		// Renders again after an item was added, moved or removed.
		useSelect( function ( select ) {
			return select( 'core/block-editor' ).getClientIdsWithDescendants();
		}, [] );
		var tingkat = tingkatButir( props.aturan, props.clientId );
		if ( ! tingkat.length ) {
			return null;
		}

		function pilihan( menu, label, mati, jalankan, merah ) {
			return el( wp.components.MenuItem, {
				disabled: mati,
				isDestructive: merah,
				onClick: function () {
					menu.onClose();
					jalankan();
				}
			}, label );
		}

		return el( wp.blockEditor.BlockControls, { group: 'other' },
			el( wp.components.ToolbarGroup, null,
				el( wp.components.ToolbarDropdownMenu, { icon: null, text: 'Butir', label: 'Butir: tambah, pindahkan, hapus' }, function ( menu ) {
					return tingkat.map( function ( t ) {
						return el( wp.components.MenuGroup, { key: t.idInduk, label: t.nama.charAt( 0 ).toUpperCase() + t.nama.slice( 1 ) + ' ini' },
							pilihan( menu, '＋ Tambah ' + t.nama + ' di bawah', false, function () {
								tambah( props.aturan, t );
							} ),
							pilihan( menu, '↑ Naikkan', t.i === t.awal, function () {
								tukar( t, -1 );
							} ),
							pilihan( menu, '↓ Turunkan', t.i === t.akhir, function () {
								tukar( t, 1 );
							} ),
							// The last item stays: a new one is a copy of it.
							pilihan( menu, 'Hapus ' + t.nama, t.awal === t.akhir, function () {
								ubahDeret( t, function ( daftar ) {
									daftar.splice( t.i, 1 );
									return daftar[ t.i < t.akhir ? t.i : t.i - 1 ];
								} );
							}, true )
						);
					} );
				} )
			)
		);
	}

	// A paragraph that the site shows as another element, such as the year of an event.
	function ParagrafElemen( props ) {
		var blockProps = wp.blockEditor.useBlockProps();
		return el( wp.blockEditor.RichText, Object.assign( {}, blockProps, {
			tagName: props.tag,
			identifier: 'content',
			value: props.attributes.content,
			onChange: function ( isi ) {
				props.setAttributes( { content: isi } );
			},
			disableLineBreaks: 'dd' !== props.tag,
			placeholder: props.label
		} ) );
	}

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

	// The one rule for the layout: no block can be inserted anywhere on a locked page. Indent,
	// split, paste, transforms, slash commands, markdown shortcuts, duplicate and group all need
	// an insert. The template lock alone does not reach into a list item: there Indent added a
	// copy of the line while the removal of the original was refused. The menu "Butir" and the
	// button below a list are the only ways to add an item.
	wp.hooks.addFilter( 'blockEditor.__unstableCanInsertBlockType', 'mude/kunci-susunan', function ( boleh ) {
		return boleh && ! halamanTerkunci( wp.data.select );
	} );

	// Some style rules of the site go by the page, so the canvas gets the class of the page.
	function KelasHalaman( props ) {
		var tempat = wp.element.useRef();
		wp.element.useEffect( function () {
			tempat.current.ownerDocument.body.classList.add( 'hal-' + props.kunci );
		}, [] );
		return el( 'div', { ref: tempat, hidden: true } );
	}

	// The label of each text field, the button below each list, and a message for a paste that
	// cannot work.
	wp.hooks.addFilter( 'editor.BlockListBlock', 'mude/pembungkus', wp.compose.createHigherOrderComponent( function ( BlockListBlock ) {
		return function ( props ) {
			var keadaan = useSelect( function ( select ) {
				var editor = select( 'core/block-editor' );
				var terkunci = halamanTerkunci( select );
				var induk = editor.getBlockRootClientId( props.clientId );
				var aturan = terkunci ? dataHalaman( select ).butir : null;
				return {
					terkunci: terkunci,
					aturan: aturan,
					daftar: aturan ? akhirDaftar( editor, aturan, props.clientId ) : '',
					data: terkunci && editor.getBlockOrder()[ 0 ] === props.clientId ? dataHalaman( select ) : null,
					masa: terkunci ? dataHalaman( select ).masa : '',
					induk: induk ? editor.getBlockAttributes( induk ) : null
				};
			}, [ props.clientId ] );

			var tambahan = {};
			if ( keadaan.terkunci && berteks( props.name, props.attributes ) ) {
				var label = labelBlok( props.name, props.attributes, keadaan.induk );
				tambahan[ 'data-mude-label' ] = label;
				tambahan[ 'aria-label' ] = label;
			}
			// A year box of the home page that holds the code of the term: show its year as well.
			if ( keadaan.terkunci && 'core/list-item' === props.name && daftarKelas( keadaan.induk ).indexOf( 'road' ) > -1 &&
				/^<b>\[mude_masa_khidmat/.test( String( props.attributes.content ) ) ) {
				tambahan[ 'data-mude-kode' ] = '';
				tambahan.style = { '--mude-kode': JSON.stringify( keadaan.masa.slice( 0, 4 ) ) };
			}
			// A paste of several lines would need new blocks, so it changes nothing. Say so.
			if ( keadaan.terkunci && BLOK_TEKS.indexOf( props.name ) > -1 ) {
				tambahan.onPasteCapture = function ( peristiwa ) {
					function isi() {
						return String( wp.data.select( 'core/block-editor' ).getBlockAttributes( props.clientId ).content );
					}
					if ( peristiwa.clipboardData.getData( 'text/plain' ).trim().indexOf( '\n' ) < 0 ) {
						return;
					}
					var sebelum = isi();
					window.setTimeout( function () {
						if ( isi() === sebelum ) {
							wp.data.dispatch( 'core/notices' ).createNotice( 'warning', 'Teks beberapa baris tidak dapat ditempel. Tempel satu baris saja.', { id: 'mude-tempel', type: 'snackbar' } );
						}
					}, 100 );
				};
			}
			var blok = el( BlockListBlock, Object.assign( {}, props, { wrapperProps: Object.assign( {}, props.wrapperProps, tambahan,
				tambahan.style ? { style: Object.assign( {}, ( props.wrapperProps || {} ).style, tambahan.style ) } : {} ) } ) );
			// Always a fragment: a change of its shape would mount the block anew and drop the cursor.
			return el( wp.element.Fragment, null,
				blok,
				keadaan.data ? el( KelasHalaman, { kunci: keadaan.data.kunci } ) : null,
				keadaan.daftar ? el( TombolTambah, { aturan: keadaan.aturan, clientId: props.clientId, nama: keadaan.daftar } ) : null
			);
		};
	}, 'mudePembungkus' ) );

	// On a locked page only the blocks with text can be selected, and only their text can be
	// changed: the editor hides colours, sizes, classes and the other design controls. A data area
	// can be selected too: WordPress makes a disabled block inert, and its menu link would be dead.
	wp.hooks.addFilter( 'editor.BlockEdit', 'mude/kunci-desain', wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var keadaan = useSelect( function ( select ) {
				var editor = select( 'core/block-editor' );
				var terkunci = halamanTerkunci( select );
				var induk = editor.getBlockRootClientId( props.clientId );
				var data = terkunci ? dataHalaman( select ) : null;
				return {
					terkunci: terkunci,
					aturan: data ? data.butir : null,
					format: data ? data.format : null,
					induk: induk ? editor.getBlockAttributes( induk ) : null,
					sumber: !! ( data && data.sumber[ props.name ] )
				};
			}, [ props.clientId ] );
			var terkunci = keadaan.terkunci;
			var teks = berteks( props.name, props.attributes );

			useBlockEditingMode( terkunci ? ( teks || keadaan.sumber ? 'contentOnly' : 'disabled' ) : undefined );

			// Variations change the heading level, which the editor still offers for a text block.
			wp.element.useEffect( function () {
				if ( terkunci && teks ) {
					( wp.blocks.getBlockVariations( props.name ) || [] ).forEach( function ( variasi ) {
						wp.blocks.unregisterBlockVariation( props.name, variasi.name );
					} );
					// The text formats that put a picture, a colour, a line, a footnote or a formula into a text.
					[ 'core/image', 'core/text-color', 'core/underline', 'core/footnote', 'core/math' ].forEach( function ( format ) {
						if ( wp.data.select( 'core/rich-text' ).getFormatType( format ) ) {
							wp.richText.unregisterFormatType( format );
						}
					} );
				}
			}, [ terkunci, teks ] );

			// A change of the text only: the stored text stays as it is.
			var awal = wp.element.useRef( String( props.attributes.content ) );
			wp.element.useEffect( function () {
				var isi = String( props.attributes.content );
				if ( ! keadaan.format || BLOK_TEKS.indexOf( props.name ) < 0 || isi === awal.current ) {
					return;
				}
				var bersih = bersihkan( isi, keadaan.format );
				if ( bersih !== isi ) {
					wp.data.dispatch( 'core/block-editor' ).__unstableMarkNextChangeAsNotPersistent();
					props.setAttributes( { content: bersih } );
				}
			}, [ props.attributes.content ] );

			// The year of the three boxes of the home page is large because it is bold. The server
			// bolds it for visitors; this does the same once the user leaves the line.
			var dipilih = wp.element.useRef( false );
			wp.element.useEffect( function () {
				if ( props.isSelected ) {
					dipilih.current = true;
					return;
				}
				var isi = String( props.attributes.content );
				if ( dipilih.current && 'core/list-item' === props.name && daftarKelas( keadaan.induk ).indexOf( 'road' ) > -1 && /^\s*\d{4}(?!\d)/.test( isi ) ) {
					wp.data.dispatch( 'core/block-editor' ).__unstableMarkNextChangeAsNotPersistent();
					props.setAttributes( { content: isi.replace( /^\s*(\d{4})/, '<b>$1</b>' ) } );
				}
			}, [ props.isSelected ] );

			if ( ! terkunci ) {
				return el( BlockEdit, props );
			}
			if ( ! teks ) {
				var grup = 'core/group' === props.name && menurutKelas( props.attributes, ELEMEN_GRUP );
				return el( BlockEdit, grup ? Object.assign( {}, props, { attributes: Object.assign( {}, props.attributes, { tagName: grup } ) } ) : props );
			}

			var label = labelBlok( props.name, props.attributes, keadaan.induk );
			var tag = 'core/paragraph' === props.name && menurutKelas( props.attributes, ELEMEN_PARAGRAF );
			var isian = tag ? el( ParagrafElemen, Object.assign( {}, props, { tag: tag, label: label } ) ) :
				el( BlockEdit, BLOK_TEKS.indexOf( props.name ) < 0 ? props :
					Object.assign( {}, props, { attributes: Object.assign( {}, props.attributes, { placeholder: label } ) } ) );

			return el( wp.element.Fragment, null,
				isian,
				props.isSelected && keadaan.aturan ? el( MenuButir, { aturan: keadaan.aturan, clientId: props.clientId } ) : null
			);
		};
	}, 'mudeKunciDesain' ) );
}( window.wp ) );
