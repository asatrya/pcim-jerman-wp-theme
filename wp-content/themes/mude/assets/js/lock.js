/*
 * The editor of the pages of the site: the layout lock, the labels of the text fields and the
 * menu "Butir" that adds, moves and removes items, with a button below each list to add one. The rules come from inc/lock.php.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var useSelect = wp.data.useSelect;
	var useBlockEditingMode = wp.blockEditor.useBlockEditingMode;

	var TEXT_BLOCKS = [ 'core/paragraph', 'core/heading', 'core/list-item' ];
	// The elements that the server puts in place of a group or a paragraph (mude_replace_element()).
	var GROUP_ELEMENTS = { 'tag-ul': 'ul', 'tag-ol': 'ol', 'tag-li': 'li', 'tag-dl': 'dl' };
	var PARAGRAPH_ELEMENTS = { 'tag-time': 'time', 'tag-dt': 'dt', 'tag-dd': 'dd', 'tag-blockquote': 'blockquote' };
	var PARAGRAPH_LABELS = { 'tag-time': 'Tahun', 'tag-dt': 'Nama kontak', 'tag-dd': 'Isi kontak', 'tag-blockquote': 'Kutipan', lead: 'Paragraf pembuka', source: 'Sumber' };
	var BLOCK_LABELS = { 'mude/page-link': 'Tulisan tautan', 'mude/sign': 'Teks pita', 'mude/channels': 'Tulisan tombol' };

	function classNames( attributes ) {
		return String( ( attributes && attributes.className ) || '' ).split( /\s+/ ).filter( Boolean );
	}

	function byClass( attributes, table ) {
		var classes = classNames( attributes ).filter( function ( entry ) {
			return Object.prototype.hasOwnProperty.call( table, entry );
		} )[ 0 ];
		return classes ? table[ classes ] : undefined;
	}

	function hasText( name, attributes ) {
		return TEXT_BLOCKS.indexOf( name ) > -1 || 'mude/page-link' === name || 'mude/sign' === name ||
			( 'mude/channels' === name && 'cards' === attributes.display );
	}

	function blockLabel( name, attributes, parentAttributes ) {
		if ( 'core/heading' === name ) {
			return { 1: 'Judul halaman', 2: 'Judul bagian' }[ attributes.level || 2 ] || 'Judul';
		}
		if ( 'core/list-item' === name ) {
			return classNames( parentAttributes ).indexOf( 'road' ) > -1 ? 'Tahun, lalu keterangan' : 'Baris daftar';
		}
		return BLOCK_LABELS[ name ] || byClass( attributes, PARAGRAPH_LABELS ) || 'Paragraf';
	}

	// What mude_editor_settings() in inc/editor.php sends. It sends it for a locked page only.
	function pageData( select ) {
		var editor = select( 'core/editor' );
		return editor ? editor.getEditorSettings().mude : undefined;
	}

	// True on a page whose layout is fixed.
	function isLockedPage( select ) {
		return !! pageData( select );
	}

	// Chrome puts style attributes and spans into a text when a deletion crosses an element that
	// the site shows on its own line, such as the year in bold. The server refuses them, so they
	// go at once. Returns the text with the formats of MUDE_FORMAT only.
	function clean_text( html, format ) {
		var container = document.createElement( 'template' );
		var touched = false;
		container.innerHTML = html;
		Array.from( container.content.querySelectorAll( '*' ) ).forEach( function ( element ) {
			var allowed = format[ element.localName ];
			if ( ! allowed ) {
				element.replaceWith.apply( element, Array.from( element.childNodes ) );
				touched = true;
				return;
			}
			Array.from( element.attributes ).forEach( function ( attributes ) {
				if ( allowed.indexOf( attributes.name ) < 0 ) {
					element.removeAttribute( attributes.name );
					touched = true;
				}
			} );
		} );
		return touched ? container.innerHTML : html;
	}

	/* Items: the same rule as mude_item_type() in PHP. */

	function classMatches( wanted, block ) {
		var classes = classNames( block.attributes );
		return '*' === wanted || ( '' === wanted ? ! classes.length : classes.indexOf( wanted ) > -1 );
	}

	function itemType( rules, parent, children ) {
		for ( var i = 0; i < rules.length; i++ ) {
			if ( parent.name === rules[ i ][ 0 ] && children.name === rules[ i ][ 2 ] &&
				classMatches( rules[ i ][ 1 ], parent ) && classMatches( rules[ i ][ 3 ], children ) ) {
				return i;
			}
		}
		return -1;
	}

	// The items that hold a block, innermost first, each with the ends of its run of items.
	function itemLevels( rules, clientId ) {
		var editor = wp.data.select( 'core/block-editor' );
		var levels = [];
		var id = clientId;
		var parentId = editor.getBlockRootClientId( id );
		while ( parentId ) {
			var parent = editor.getBlock( parentId );
			var children = parent.innerBlocks;
			var i = children.map( function ( b ) {
				return b.clientId;
			} ).indexOf( id );
			var type = i < 0 ? -1 : itemType( rules, parent, children[ i ] );
			if ( type > -1 ) {
				var start = i;
				var end = i;
				while ( start > 0 && itemType( rules, parent, children[ start - 1 ] ) === type ) {
					start--;
				}
				while ( end < children.length - 1 && itemType( rules, parent, children[ end + 1 ] ) === type ) {
					end++;
				}
				levels.push( { parentId: parentId, i: i, start: start, end: end, name: rules[ type ][ 4 ] } );
			}
			id = parentId;
			parentId = editor.getBlockRootClientId( id );
		}
		return levels;
	}

	// A new item: the same blocks and settings, no text, and one item where the original has a run.
	function emptyCopy( rules, block ) {
		var attributes = Object.assign( {}, block.attributes );
		delete attributes.metadata;
		if ( TEXT_BLOCKS.indexOf( block.name ) > -1 ) {
			attributes.content = '';
		}
		var previousType = -1;
		var children = [];
		block.innerBlocks.forEach( function ( entry ) {
			var type = itemType( rules, block, entry );
			if ( type < 0 || type !== previousType ) {
				children.push( emptyCopy( rules, entry ) );
			}
			previousType = type;
		} );
		return wp.blocks.createBlock( block.name, attributes, children );
	}

	function firstText( block ) {
		if ( hasText( block.name, block.attributes ) ) {
			return block.clientId;
		}
		for ( var i = 0; i < block.innerBlocks.length; i++ ) {
			var id = firstText( block.innerBlocks[ i ] );
			if ( id ) {
				return id;
			}
		}
		return null;
	}

	// The template lock refuses to move or remove a block, so the list of the parent is replaced.
	function changeRun( levels, change ) {
		var list = wp.data.select( 'core/block-editor' ).getBlocks( levels.parentId ).slice();
		var chosen = change( list );
		var editor = wp.data.dispatch( 'core/block-editor' );
		var id = firstText( chosen );
		editor.replaceInnerBlocks( levels.parentId, list, false );
		editor.selectBlock( id );
		focusBlock( id );
	}

	// The closing menu takes the focus back, so put the cursor into the text afterwards.
	function focusBlock( id ) {
		window.setTimeout( function () {
			var canvas = document.querySelector( 'iframe[name="editor-canvas"]' );
			var block = ( canvas ? canvas.contentDocument : document ).getElementById( 'block-' + id );
			var input = block && ( block.matches( '[contenteditable="true"]' ) ? block : block.querySelector( '[contenteditable="true"]' ) );
			if ( input ) {
				input.focus();
			}
		}, 100 );
	}

	function swap( levels, direction ) {
		changeRun( levels, function ( list ) {
			var item = list.splice( levels.i, 1 )[ 0 ];
			list.splice( levels.i + direction, 0, item );
			return item;
		} );
	}

	// A copy of the item without its text, right after it.
	function add( rules, levels ) {
		changeRun( levels, function ( list ) {
			var fresh = emptyCopy( rules, list[ levels.i ] );
			list.splice( levels.i + 1, 0, fresh );
			return fresh;
		} );
	}

	// The button below a list. A plain element of its own, so that no rule of the site styles it.
	function AddButton( props ) {
		return el( 'mude-add', { contentEditable: false },
			el( 'button', {
				type: 'button',
				// For the mouse and touch only. As a stop for the arrow keys, a typed space would
				// add an item. The keyboard uses the menu "Butir".
				tabIndex: -1,
				// The button takes no focus on a click: the change of the selection moves the page,
				// and the click would then miss the button.
				onMouseDown: function ( event ) {
					event.preventDefault();
				},
				onClick: function () {
					add( props.rules, itemLevels( props.rules, props.clientId )[ 0 ] );
				}
			}, '＋ Tambah ' + props.name )
		);
	}

	// The name of the list that ends with this block, or nothing. Plain paragraphs are no list.
	function listName( editor, rules, clientId ) {
		var parent = editor.getBlock( editor.getBlockRootClientId( clientId ) );
		if ( ! parent ) {
			return '';
		}
		var i = editor.getBlockIndex( clientId );
		var type = itemType( rules, parent, parent.innerBlocks[ i ] );
		var next = parent.innerBlocks[ i + 1 ];
		if ( type < 0 || 'core/paragraph' === rules[ type ][ 2 ] || ( next && itemType( rules, parent, next ) === type ) ) {
			return '';
		}
		return rules[ type ][ 4 ];
	}

	function ItemMenu( props ) {
		// Renders again after an item was added, moved or removed.
		useSelect( function ( select ) {
			return select( 'core/block-editor' ).getClientIdsWithDescendants();
		}, [] );
		var levels = itemLevels( props.rules, props.clientId );
		if ( ! levels.length ) {
			return null;
		}

		function choices( menu, label, disabled, run, destructive ) {
			return el( wp.components.MenuItem, {
				disabled: disabled,
				isDestructive: destructive,
				onClick: function () {
					menu.onClose();
					run();
				}
			}, label );
		}

		return el( wp.blockEditor.BlockControls, { group: 'other' },
			el( wp.components.ToolbarGroup, null,
				el( wp.components.ToolbarDropdownMenu, { icon: null, text: 'Butir', label: 'Butir: tambah, pindahkan, hapus' }, function ( menu ) {
					return levels.map( function ( t ) {
						return el( wp.components.MenuGroup, { key: t.parentId, label: t.name.charAt( 0 ).toUpperCase() + t.name.slice( 1 ) + ' ini' },
							choices( menu, '＋ Tambah ' + t.name + ' di bawah', false, function () {
								add( props.rules, t );
							} ),
							choices( menu, '↑ Naikkan', t.i === t.start, function () {
								swap( t, -1 );
							} ),
							choices( menu, '↓ Turunkan', t.i === t.end, function () {
								swap( t, 1 );
							} ),
							// The last item stays: a new one is a copy of it.
							choices( menu, 'Hapus ' + t.name, t.start === t.end, function () {
								changeRun( t, function ( list ) {
									list.splice( t.i, 1 );
									return list[ t.i < t.end ? t.i : t.i - 1 ];
								} );
							}, true )
						);
					} );
				} )
			)
		);
	}

	// A paragraph that the site shows as another element, such as the year of an event.
	function ElementParagraph( props ) {
		var blockProps = wp.blockEditor.useBlockProps();
		return el( wp.blockEditor.RichText, Object.assign( {}, blockProps, {
			tagName: props.tag,
			identifier: 'content',
			value: props.attributes.content,
			onChange: function ( content ) {
				props.setAttributes( { content: content } );
			},
			disableLineBreaks: 'dd' !== props.tag,
			placeholder: props.label
		} ) );
	}

	// "Fit text" resizes text, which is a design change. The theme does not offer it.
	wp.hooks.addFilter( 'blocks.registerBlockType', 'mude/no-fit-text', function ( settings ) {
		if ( ! settings.supports || ! settings.supports.typography || ! settings.supports.typography.fitText ) {
			return settings;
		}
		return Object.assign( {}, settings, {
			supports: Object.assign( {}, settings.supports, {
				typography: Object.assign( {}, settings.supports.typography, { fitText: false } )
			} )
		} );
	} );

	// The one rule for the layout: no block can be inserted anywhere on a locked page. Indent,
	// split, paste, transforms, slash commands, markdown shortcuts, duplicate and group all need
	// an insert. The template lock alone does not reach into a list item: there Indent added a
	// copy of the line while the removal of the original was refused. The menu "Butir" and the
	// button below a list are the only ways to add an item.
	wp.hooks.addFilter( 'blockEditor.__unstableCanInsertBlockType', 'mude/layout-lock', function ( allowed ) {
		return allowed && ! isLockedPage( wp.data.select );
	} );

	// Some style rules of the site go by the page, so the canvas gets the class of the page.
	function PageClass( props ) {
		var place = wp.element.useRef();
		wp.element.useEffect( function () {
			place.current.ownerDocument.body.classList.add( 'page-key-' + props.key );
		}, [] );
		return el( 'div', { ref: place, hidden: true } );
	}

	// The label of each text field, the button below each list, and a message for a paste that
	// cannot work.
	wp.hooks.addFilter( 'editor.BlockListBlock', 'mude/wrapper', wp.compose.createHigherOrderComponent( function ( BlockListBlock ) {
		return function ( props ) {
			var state = useSelect( function ( select ) {
				var editor = select( 'core/block-editor' );
				var locked = isLockedPage( select );
				var parent = editor.getBlockRootClientId( props.clientId );
				var rules = locked ? pageData( select ).items : null;
				return {
					locked: locked,
					rules: rules,
					list: rules ? listName( editor, rules, props.clientId ) : '',
					data: locked && editor.getBlockOrder()[ 0 ] === props.clientId ? pageData( select ) : null,
					term: locked ? pageData( select ).term : '',
					parent: parent ? editor.getBlockAttributes( parent ) : null
				};
			}, [ props.clientId ] );

			var extra = {};
			if ( state.locked && hasText( props.name, props.attributes ) ) {
				var label = blockLabel( props.name, props.attributes, state.parent );
				extra[ 'data-mude-label' ] = label;
				extra[ 'aria-label' ] = label;
			}
			// A year box of the home page that holds the code of the term: show its year as well.
			if ( state.locked && 'core/list-item' === props.name && classNames( state.parent ).indexOf( 'road' ) > -1 &&
				/^<b>\[mude_term_of_office/.test( String( props.attributes.content ) ) ) {
				extra[ 'data-mude-code' ] = '';
				extra.style = { '--mude-code': JSON.stringify( state.term.slice( 0, 4 ) ) };
			}
			// A paste of several lines would need new blocks, so it changes nothing. Say so.
			if ( state.locked && TEXT_BLOCKS.indexOf( props.name ) > -1 ) {
				extra.onPasteCapture = function ( event ) {
					function content() {
						return String( wp.data.select( 'core/block-editor' ).getBlockAttributes( props.clientId ).content );
					}
					if ( event.clipboardData.getData( 'text/plain' ).trim().indexOf( '\n' ) < 0 ) {
						return;
					}
					var before = content();
					window.setTimeout( function () {
						if ( content() === before ) {
							wp.data.dispatch( 'core/notices' ).createNotice( 'warning', 'Teks beberapa baris tidak dapat ditempel. Tempel satu baris saja.', { id: 'mude-paste', type: 'snackbar' } );
						}
					}, 100 );
				};
			}
			var block = el( BlockListBlock, Object.assign( {}, props, { wrapperProps: Object.assign( {}, props.wrapperProps, extra,
				extra.style ? { style: Object.assign( {}, ( props.wrapperProps || {} ).style, extra.style ) } : {} ) } ) );
			// Always a fragment: a change of its shape would mount the block anew and drop the cursor.
			return el( wp.element.Fragment, null,
				block,
				state.data ? el( PageClass, { key: state.data.key } ) : null,
				state.list ? el( AddButton, { rules: state.rules, clientId: props.clientId, name: state.list } ) : null
			);
		};
	}, 'mudeWrapper' ) );

	// On a locked page only the blocks with text can be selected, and only their text can be
	// changed: the editor hides colours, sizes, classes and the other design controls. A data area
	// can be selected too: WordPress makes a disabled block inert, and its menu link would be dead.
	wp.hooks.addFilter( 'editor.BlockEdit', 'mude/design-lock', wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var state = useSelect( function ( select ) {
				var editor = select( 'core/block-editor' );
				var locked = isLockedPage( select );
				var parent = editor.getBlockRootClientId( props.clientId );
				var data = locked ? pageData( select ) : null;
				return {
					locked: locked,
					rules: data ? data.items : null,
					format: data ? data.format : null,
					parent: parent ? editor.getBlockAttributes( parent ) : null,
					sources: !! ( data && data.sources[ props.name ] )
				};
			}, [ props.clientId ] );
			var locked = state.locked;
			var text = hasText( props.name, props.attributes );

			useBlockEditingMode( locked ? ( text || state.sources ? 'contentOnly' : 'disabled' ) : undefined );

			// Variations change the heading level, which the editor still offers for a text block.
			wp.element.useEffect( function () {
				if ( locked && text ) {
					( wp.blocks.getBlockVariations( props.name ) || [] ).forEach( function ( variation ) {
						wp.blocks.unregisterBlockVariation( props.name, variation.name );
					} );
					// The text formats that put a picture, a colour, a line, a footnote or a formula into a text.
					[ 'core/image', 'core/text-color', 'core/underline', 'core/footnote', 'core/math' ].forEach( function ( format ) {
						if ( wp.data.select( 'core/rich-text' ).getFormatType( format ) ) {
							wp.richText.unregisterFormatType( format );
						}
					} );
				}
			}, [ locked, text ] );

			// A change of the text only: the stored text stays as it is.
			var start = wp.element.useRef( String( props.attributes.content ) );
			wp.element.useEffect( function () {
				var content = String( props.attributes.content );
				if ( ! state.format || TEXT_BLOCKS.indexOf( props.name ) < 0 || content === start.current ) {
					return;
				}
				var clean = clean_text( content, state.format );
				if ( clean !== content ) {
					wp.data.dispatch( 'core/block-editor' ).__unstableMarkNextChangeAsNotPersistent();
					props.setAttributes( { content: clean } );
				}
			}, [ props.attributes.content ] );

			// The year of the three boxes of the home page is large because it is bold. The server
			// bolds it for visitors; this does the same once the user leaves the line.
			var wasSelected = wp.element.useRef( false );
			wp.element.useEffect( function () {
				if ( props.isSelected ) {
					wasSelected.current = true;
					return;
				}
				var content = String( props.attributes.content );
				if ( wasSelected.current && 'core/list-item' === props.name && classNames( state.parent ).indexOf( 'road' ) > -1 && /^\s*\d{4}(?!\d)/.test( content ) ) {
					wp.data.dispatch( 'core/block-editor' ).__unstableMarkNextChangeAsNotPersistent();
					props.setAttributes( { content: content.replace( /^\s*(\d{4})/, '<b>$1</b>' ) } );
				}
			}, [ props.isSelected ] );

			if ( ! locked ) {
				return el( BlockEdit, props );
			}
			if ( ! text ) {
				var group = 'core/group' === props.name && byClass( props.attributes, GROUP_ELEMENTS );
				return el( BlockEdit, group ? Object.assign( {}, props, { attributes: Object.assign( {}, props.attributes, { tagName: group } ) } ) : props );
			}

			var label = blockLabel( props.name, props.attributes, state.parent );
			var tag = 'core/paragraph' === props.name && byClass( props.attributes, PARAGRAPH_ELEMENTS );
			var input = tag ? el( ElementParagraph, Object.assign( {}, props, { tag: tag, label: label } ) ) :
				el( BlockEdit, TEXT_BLOCKS.indexOf( props.name ) < 0 ? props :
					Object.assign( {}, props, { attributes: Object.assign( {}, props.attributes, { placeholder: label } ) } ) );

			return el( wp.element.Fragment, null,
				input,
				props.isSelected && state.rules ? el( ItemMenu, { rules: state.rules, clientId: props.clientId } ) : null
			);
		};
	}, 'mudeDesignLock' ) );
}( window.wp ) );
