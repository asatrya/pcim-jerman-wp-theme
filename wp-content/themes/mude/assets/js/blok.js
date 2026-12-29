/* The theme blocks in the editor. Each one looks as on the site; inc/editor.php sends the data. */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;

	var nama = {
		'mude/hiasan': 'Hiasan (lambang atau siluet kota)',
		'mude/papan': 'Pita nama',
		'mude/kanal': 'Tombol Instagram, YouTube, dan Newsletter',
		'mude/tautan': 'Tautan ke halaman lain',
		'mude/sekilas': 'Ringkasan pengurus',
		'mude/pengurus': 'Kartu pengurus',
		'mude/penasehat': 'Daftar penasehat',
		'mude/majelis': 'Majelis',
		'mude/galeri': 'Galeri foto',
		'mude/data-hukum': 'Data hukum',
		'mude/privasi': 'Keterangan privasi'
	};

	// A text attribute, typed in place. The attribute holds plain text, the field holds HTML.
	function teksPolos( props, kunci, label ) {
		return el( wp.blockEditor.RichText, {
			tagName: 'span',
			identifier: kunci,
			value: wp.richText.toHTMLString( { value: wp.richText.create( { text: props.attributes[ kunci ] } ) } ),
			onChange: function ( html ) {
				var baru = {};
				baru[ kunci ] = wp.richText.create( { html: html } ).text;
				props.setAttributes( baru );
			},
			allowedFormats: [],
			disableLineBreaks: true,
			placeholder: label,
			'aria-label': label
		} );
	}

	function Tautan( props ) {
		var blockProps = useBlockProps( {
			className: props.attributes.kelas,
			href: '#',
			onClick: function ( peristiwa ) {
				peristiwa.preventDefault();
			}
		} );
		return el( 'a', blockProps, teksPolos( props, 'teks', 'Tulisan tautan' ) );
	}

	// The markup of mude_papan().
	function Papan( props ) {
		var warna = props.attributes.warna;
		var blockProps = useBlockProps( { className: 'sign', style: warna ? { '--strip': 'var(--' + warna + ')' } : undefined } );
		return el( 'div', blockProps,
			el( 'div', { className: 'bar' }, teksPolos( props, 'teks', 'Teks pita' ) ),
			el( 'div', { className: 'tab' },
				el( 'svg', { viewBox: '0 0 130 60', preserveAspectRatio: 'none', 'aria-hidden': true }, el( 'path', { d: 'M0 60C62 60 58 0 130 0V60Z', fill: '#fff' } ) ),
				el( 'span', null, 'muhammadiyah.de' )
			)
		);
	}

	// The markup of the cards of mude_blok_kanal().
	function KartuKanal( props ) {
		var kanal = props.data.kanal;
		return el( 'div', useBlockProps( { className: 'duo' } ), Object.keys( kanal ).map( function ( kelas ) {
			return el( 'a', { key: kelas, className: kelas },
				el( 'span', { style: { display: 'contents' }, dangerouslySetInnerHTML: { __html: kanal[ kelas ].ikon } } ),
				el( 'h3', null, kanal[ kelas ].nama ),
				el( 'span', { className: 'act' }, teksPolos( props, kelas, 'Tulisan tombol ' + kanal[ kelas ].nama ) )
			);
		} ) );
	}

	// The note above an area that another menu fills. It is the element of the block: a box that a
	// click and the arrow keys can select, so that its link works.
	function Catatan( props ) {
		var sumber = props.sumber;
		return el( 'div', useBlockProps( { className: 'mude-catatan' } ),
			el( 'span', null, '🔒 ' + sumber.teks + ' diisi dari menu ', el( 'strong', null, sumber.menu ), '. Tidak diubah di halaman ini.' ),
			sumber.url ? el( 'a', {
				href: sumber.url,
				// As the button "Tambah": on a phone, the selection of the block moves the page before
				// the click arrives, and the tap would miss the link.
				onMouseDown: function ( peristiwa ) {
					peristiwa.preventDefault();
				},
				onClick: function ( peristiwa ) {
					peristiwa.preventDefault();
					window.open( sumber.url, '_blank', 'noopener' );
				}
			}, 'Buka menu ' + sumber.menu + ' ↗' ) : el( 'span', null, 'Diubah oleh administrator.' )
		);
	}

	// The HTML of an area that another menu fills. It stands beside the note and takes no part.
	function IsiData( props ) {
		return el( wp.element.Fragment, null,
			props.html ? null : el( 'div', { className: 'mude-kosong' }, 'Belum ada isi.' ),
			el( 'div', { className: 'mude-isi mude-data', inert: 'true', dangerouslySetInnerHTML: { __html: props.html || '' } } )
		);
	}

	// A block that the server renders without data of another menu: its HTML.
	function Hiasan( props ) {
		return el( 'div', useBlockProps( { className: 'mude-pratinjau' } ),
			el( 'div', { className: 'mude-isi', dangerouslySetInnerHTML: { __html: props.html || '' } } )
		);
	}

	// A block that the server renders: its HTML, and where its content comes from.
	function Pratinjau( props ) {
		var a = props.attributes;
		var data = props.data;
		var html = data.pratinjau[ props.name + '|' + ( a.jenis || a.kelompok || a.bidang || a.tampilan || '' ) ];
		var sumber = data.sumber[ props.name ];
		if ( ! sumber ) {
			return el( Hiasan, { html: html } );
		}
		return el( wp.element.Fragment, null,
			el( Catatan, { sumber: sumber } ),
			el( IsiData, { html: html } )
		);
	}

	function Edit( props ) {
		var data = wp.data.useSelect( function ( select ) {
			return select( 'core/editor' ).getEditorSettings().mude;
		}, [] );
		var blockProps = useBlockProps();
		// Only the pages of the site hold these blocks. Elsewhere their name stands for them.
		if ( ! data ) {
			return el( 'div', blockProps, nama[ props.name ] );
		}
		if ( 'mude/tautan' === props.name ) {
			return el( Tautan, props );
		}
		if ( 'mude/papan' === props.name ) {
			return el( Papan, props );
		}
		var lain = Object.assign( {}, props, { data: data } );
		if ( 'mude/kanal' === props.name && 'kartu' === props.attributes.tampilan ) {
			return el( KartuKanal, lain );
		}
		return el( Pratinjau, lain );
	}

	Object.keys( nama ).forEach( function ( name ) {
		wp.blocks.registerBlockType( name, {
			edit: Edit,
			save: function () {
				return null;
			}
		} );
	} );
}( window.wp ) );
