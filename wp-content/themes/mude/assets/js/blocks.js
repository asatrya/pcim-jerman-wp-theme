/* The theme blocks in the editor. Each one looks as on the site; inc/editor.php sends the data. */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;

	var names = {
		'mude/decoration': 'Hiasan (lambang atau siluet kota)',
		'mude/sign': 'Pita nama',
		'mude/channels': 'Tombol Instagram, YouTube, dan Newsletter',
		'mude/page-link': 'Tautan ke halaman lain',
		'mude/board-summary': 'Ringkasan pengurus',
		'mude/board': 'Kartu pengurus',
		'mude/advisers': 'Daftar penasehat',
		'mude/departments': 'Majelis',
		'mude/gallery': 'Galeri foto',
		'mude/legal-data': 'Data hukum',
		'mude/privacy': 'Keterangan privasi'
	};

	// A text attribute, typed in place. The attribute holds plain text, the field holds HTML.
	function plainText( props, key, label ) {
		return el( wp.blockEditor.RichText, {
			tagName: 'span',
			identifier: key,
			value: wp.richText.toHTMLString( { value: wp.richText.create( { text: props.attributes[ key ] } ) } ),
			onChange: function ( html ) {
				var changes = {};
				changes[ key ] = wp.richText.create( { html: html } ).text;
				props.setAttributes( changes );
			},
			allowedFormats: [],
			disableLineBreaks: true,
			placeholder: label,
			'aria-label': label
		} );
	}

	function PageLink( props ) {
		var blockProps = useBlockProps( {
			className: props.attributes.linkClass,
			href: '#',
			onClick: function ( event ) {
				event.preventDefault();
			}
		} );
		return el( 'a', blockProps, plainText( props, 'text', 'Tulisan tautan' ) );
	}

	// The markup of mude_sign().
	function Sign( props ) {
		var color = props.attributes.color;
		var blockProps = useBlockProps( { className: 'sign', style: color ? { '--strip': 'var(--' + color + ')' } : undefined } );
		return el( 'div', blockProps,
			el( 'div', { className: 'bar' }, plainText( props, 'text', 'Teks pita' ) ),
			el( 'div', { className: 'tab' },
				el( 'svg', { viewBox: '0 0 130 60', preserveAspectRatio: 'none', 'aria-hidden': true }, el( 'path', { d: 'M0 60C62 60 58 0 130 0V60Z', fill: '#fff' } ) ),
				el( 'span', null, 'muhammadiyah.de' )
			)
		);
	}

	// The markup of the cards of mude_block_channels().
	function ChannelCards( props ) {
		var channels = props.data.channels;
		return el( 'div', useBlockProps( { className: 'duo' } ), Object.keys( channels ).map( function ( key ) {
			return el( 'a', { key: key, className: key },
				el( 'span', { style: { display: 'contents' }, dangerouslySetInnerHTML: { __html: channels[ key ].icon } } ),
				el( 'h3', null, channels[ key ].name ),
				el( 'span', { className: 'act' }, plainText( props, key, 'Tulisan tombol ' + channels[ key ].name ) )
			);
		} ) );
	}

	// The note above an area that another menu fills. It is the element of the block: a box that a
	// click and the arrow keys can select, so that its link works.
	function Note( props ) {
		var source = props.source;
		return el( 'div', useBlockProps( { className: 'mude-note' } ),
			el( 'span', null, '🔒 ' + source.text + ' diisi dari menu ', el( 'strong', null, source.menu ), '. Tidak diubah di halaman ini.' ),
			source.url ? el( 'a', {
				href: source.url,
				// As the button "Tambah": on a phone, the selection of the block moves the page before
				// the click arrives, and the tap would miss the link.
				onMouseDown: function ( event ) {
					event.preventDefault();
				},
				onClick: function ( event ) {
					event.preventDefault();
					window.open( source.url, '_blank', 'noopener' );
				}
			}, 'Buka menu ' + source.menu + ' ↗' ) : el( 'span', null, 'Diubah oleh administrator.' )
		);
	}

	// The HTML of an area that another menu fills. It stands beside the note and takes no part.
	function DataContent( props ) {
		return el( wp.element.Fragment, null,
			props.html ? null : el( 'div', { className: 'mude-empty' }, 'Belum ada isi.' ),
			el( 'div', { className: 'mude-content mude-data', inert: 'true', dangerouslySetInnerHTML: { __html: props.html || '' } } )
		);
	}

	// A block that the server renders without data of another menu: its HTML.
	function Decoration( props ) {
		return el( 'div', useBlockProps( { className: 'mude-preview' } ),
			el( 'div', { className: 'mude-content', dangerouslySetInnerHTML: { __html: props.html || '' } } )
		);
	}

	// A block that the server renders: its HTML, and where its content comes from.
	function Preview( props ) {
		var a = props.attributes;
		var data = props.data;
		var html = data.previews[ props.name + '|' + ( a.kind || a.group || a.field || a.display || '' ) ];
		var source = data.sources[ props.name ];
		if ( ! source ) {
			return el( Decoration, { html: html } );
		}
		return el( wp.element.Fragment, null,
			el( Note, { source: source } ),
			el( DataContent, { html: html } )
		);
	}

	function Edit( props ) {
		var data = wp.data.useSelect( function ( select ) {
			return select( 'core/editor' ).getEditorSettings().mude;
		}, [] );
		var blockProps = useBlockProps();
		// Only the pages of the site hold these blocks. Elsewhere their name stands for them.
		if ( ! data ) {
			return el( 'div', blockProps, names[ props.name ] );
		}
		if ( 'mude/page-link' === props.name ) {
			return el( PageLink, props );
		}
		if ( 'mude/sign' === props.name ) {
			return el( Sign, props );
		}
		var extended = Object.assign( {}, props, { data: data } );
		if ( 'mude/channels' === props.name && 'cards' === props.attributes.display ) {
			return el( ChannelCards, extended );
		}
		return el( Preview, extended );
	}

	Object.keys( names ).forEach( function ( name ) {
		wp.blocks.registerBlockType( name, {
			edit: Edit,
			save: function () {
				return null;
			}
		} );
	} );
}( window.wp ) );
