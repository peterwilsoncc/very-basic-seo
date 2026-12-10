/**
 * A template field, with its `%%placeholder%%` tokens shown as pills.
 *
 * The field is a contenteditable element rather than a textarea, as a
 * textarea can only hold text. React does not manage its contents: the
 * element is written to directly, and only when the template changes from
 * somewhere other than the field itself, so the cursor stays where the writer
 * left it.
 *
 * A variable is added without leaving the field: typing `%` opens a menu of
 * the variables at the cursor, which narrows as more is typed and is chosen
 * from with the arrow keys and Enter. The button at the end of the field
 * opens the same menu for a writer who has not found the key.
 *
 * A variable is moved by dragging it to where it should be, within its field
 * or to another one that offers it. It is one unit to the writer: a click
 * selects it, and so does the first press of Backspace or Delete beside it,
 * so what the second press removes is seen before it goes.
 *
 * The block editor and the settings page both use the field, and are built
 * by different tools: the file is a `.jsx` one because `@wordpress/build`,
 * which builds the settings page, only reads JSX from those, and the field
 * imports its own stylesheet so each build carries it. The variables it
 * offers are the block editor's unless it is given others.
 */

/**
 * WordPress dependencies
 */
import { BaseControl, Button, Popover } from '@wordpress/components';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { speak } from '@wordpress/a11y';
import { useInstanceId } from '@wordpress/compose';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import {
	BOUNDARY,
	SOURCE,
	TARGET,
	getPlaceholders,
	joinParts,
	moveToken,
	removeToken,
	splitTemplate,
} from './tokenizer';
import { getValues } from './placeholders';
import './token-field.css';

/**
 * What a writer types to be offered the variables: one or two `%`, as a
 * token starts, at the start of a word. The letters after it narrow the
 * menu. A `%` that ends a word, as in `50%`, is a per cent sign.
 *
 * @type {RegExp}
 */
const TRIGGER = new RegExp(
	`(^|[\\s${ BOUNDARY }])(%{1,2})([a-z0-9_]*)$`,
	'i'
);

/**
 * The type a variable is dragged as, so a field can tell one from text.
 *
 * @type {string}
 */
const DRAG_TYPE = 'application/x-very-basic-seo-variable';

/**
 * The icon of the button that opens the menu of variables: a pair of braces.
 *
 * @return {Element} The icon.
 */
function VariableIcon() {
	return (
		<svg
			xmlns="http://www.w3.org/2000/svg"
			viewBox="0 0 24 24"
			width="24"
			height="24"
			aria-hidden="true"
			focusable="false"
		>
			<path
				fill="none"
				stroke="currentColor"
				strokeWidth="1.5"
				d="M9.5 5.75H9A1.75 1.75 0 0 0 7.25 7.5v2.25c0 1.25-.75 2.25-2 2.25 1.25 0 2 1 2 2.25v2.25c0 .97.78 1.75 1.75 1.75h.5m5-12.5h.5c.97 0 1.75.78 1.75 1.75v2.25c0 1.25.75 2.25 2 2.25-1.25 0-2 1-2 2.25v2.25c0 .97-.78 1.75-1.75 1.75h-.5"
			/>
		</svg>
	);
}

/**
 * Build the pill a token is shown as.
 *
 * @param {Document} doc   The document the pill belongs to.
 * @param {string}   token The token, eg `%%title%%`.
 * @param {string}   label The token's label, eg `Title`.
 * @return {HTMLElement} The pill.
 */
function createPill( doc, token, label ) {
	const pill = doc.createElement( 'span' );

	pill.className = 'very-basic-seo-token';
	pill.setAttribute( 'contenteditable', 'false' );
	pill.setAttribute( 'draggable', 'true' );
	pill.setAttribute( 'data-very-basic-seo-variable', token );
	pill.title = token;
	pill.textContent = label;

	return pill;
}

/**
 * Show a template in the field, with its tokens as pills.
 *
 * @param {HTMLElement} editor   The field.
 * @param {string}      template The template.
 * @param {Object}      labels   The label of each token, keyed by token.
 */
function render( editor, template, labels ) {
	const doc = editor.ownerDocument;

	editor.textContent = '';

	splitTemplate( template, labels ).forEach( ( part ) => {
		if ( ! part.isToken ) {
			editor.appendChild( doc.createTextNode( part.value ) );

			return;
		}

		editor.appendChild( doc.createTextNode( BOUNDARY ) );
		editor.appendChild( createPill( doc, part.value, part.label ) );
		editor.appendChild( doc.createTextNode( BOUNDARY ) );
	} );
}

/**
 * Read the template out of the field, with its pills as tokens.
 *
 * @param {HTMLElement} editor The field.
 * @return {string} The template.
 */
function serialize( editor ) {
	const parts = [];

	editor.childNodes.forEach( ( node ) => {
		if ( node.nodeType === node.TEXT_NODE ) {
			parts.push( { isToken: false, value: node.textContent } );

			return;
		}

		if ( node.nodeType !== node.ELEMENT_NODE ) {
			return;
		}

		parts.push( {
			isToken: true,
			value:
				node.getAttribute( 'data-very-basic-seo-variable' ) ||
				node.textContent,
		} );
	} );

	return joinParts( parts );
}

/**
 * Get the range the next thing typed would go in.
 *
 * @param {HTMLElement} editor The field.
 * @return {Range} The range.
 */
function getRange( editor ) {
	const doc = editor.ownerDocument;
	const selection = doc.defaultView.getSelection();

	if (
		selection &&
		selection.rangeCount &&
		editor.contains( selection.anchorNode )
	) {
		return selection.getRangeAt( 0 );
	}

	const range = doc.createRange();

	range.selectNodeContents( editor );
	range.collapse( false );

	return range;
}

/**
 * Get the place in the field a point of the screen is over.
 *
 * A point over a variable is the side of it the point is nearer to: a
 * variable is one unit, and nothing goes inside it.
 *
 * @param {HTMLElement} editor The field.
 * @param {number}      x      Distance of the point from the left of the viewport.
 * @param {number}      y      Distance of the point from the top of the viewport.
 * @return {{range: Range, rect: DOMRect|null}|null} The place, and where on
 *                                                   the screen it is. Null
 *                                                   when the point is not
 *                                                   over the field's text.
 */
function getDropPoint( editor, x, y ) {
	const doc = editor.ownerDocument;
	let range = null;

	if ( doc.caretPositionFromPoint ) {
		const position = doc.caretPositionFromPoint( x, y );

		if ( position ) {
			range = doc.createRange();
			range.setStart( position.offsetNode, position.offset );
		}
	} else if ( doc.caretRangeFromPoint ) {
		range = doc.caretRangeFromPoint( x, y );
	}

	if ( ! range || ! editor.contains( range.startContainer ) ) {
		return null;
	}

	range.collapse( true );

	/*
	 * The variable under the point is asked for by name. The cursor is never
	 * inside one, so where it would go does not say which one the point is
	 * over.
	 */
	const pill = doc
		.elementFromPoint( x, y )
		?.closest( '.very-basic-seo-token' );

	if ( ! pill || ! editor.contains( pill ) ) {
		let rect = range.getClientRects()[ 0 ];

		// Between two nodes there is no text to measure: the next one is.
		if ( ! rect && range.startContainer === editor ) {
			const beside = doc.createRange();
			const next = editor.childNodes[ range.startOffset ];

			if ( next ) {
				beside.selectNode( next );
				rect = beside.getClientRects()[ 0 ];
			} else if ( editor.lastChild ) {
				beside.selectNode( editor.lastChild );

				const rects = beside.getClientRects();
				const last = rects[ rects.length - 1 ];

				rect =
					last &&
					new doc.defaultView.DOMRect(
						last.right,
						last.top,
						0,
						last.height
					);
			}
		}

		return { range, rect: rect?.height ? rect : null };
	}

	const { left, right, top, width, height } = pill.getBoundingClientRect();
	const isBefore = x < left + width / 2;

	if ( isBefore ) {
		range.setStartBefore( pill );
	} else {
		range.setStartAfter( pill );
	}

	range.collapse( true );

	// Beside the variable, clear of its edge.
	return {
		range,
		rect: new doc.defaultView.DOMRect(
			isBefore ? left - 2 : right + 1,
			top,
			0,
			height
		),
	};
}

/**
 * Get the text on one side of a range, with the boundaries removed.
 *
 * A pill counts as its label: all this is asked is whether there is anything
 * there, and whether it ends or starts with a space.
 *
 * @param {HTMLElement} editor The field.
 * @param {Range}       range  The range.
 * @param {boolean}     before Whether to read the text before the range.
 * @return {string} The text.
 */
function getTextBeside( editor, range, before ) {
	const side = editor.ownerDocument.createRange();

	side.selectNodeContents( editor );

	if ( before ) {
		side.setEnd( range.startContainer, range.startOffset );
	} else {
		side.setStart( range.endContainer, range.endOffset );
	}

	return side.toString().split( BOUNDARY ).join( '' );
}

/**
 * Put the cursor after a node.
 *
 * @param {Node} node The node.
 */
function setCursorAfter( node ) {
	const doc = node.ownerDocument;
	const selection = doc.defaultView.getSelection();
	const range = doc.createRange();

	range.setStartAfter( node );
	range.collapse( true );

	if ( selection ) {
		selection.removeAllRanges();
		selection.addRange( range );
	}
}

/**
 * Whether a text is nothing but the boundaries either side of a variable.
 *
 * @param {string} text The text.
 * @return {boolean} Whether it is.
 */
function isOnlyBoundary( text ) {
	return text.split( BOUNDARY ).join( '' ) === '';
}

/**
 * Get the variables of a field the selection reaches into.
 *
 * @param {HTMLElement} editor The field.
 * @return {HTMLElement[]} The variables.
 */
function getSelectedPills( editor ) {
	const selection = editor.ownerDocument.defaultView.getSelection();

	if (
		! selection ||
		! selection.rangeCount ||
		selection.isCollapsed ||
		! editor.contains( selection.anchorNode )
	) {
		return [];
	}

	const range = selection.getRangeAt( 0 );
	const around = editor.ownerDocument.createRange();

	return [ ...editor.querySelectorAll( '.very-basic-seo-token' ) ].filter(
		( pill ) => {
			around.selectNode( pill );

			// The selection starts before the variable ends, and ends after it starts.
			return (
				range.compareBoundaryPoints( range.END_TO_START, around ) < 0 &&
				range.compareBoundaryPoints( range.START_TO_END, around ) > 0
			);
		}
	);
}

/**
 * Get the variable that is selected, when one is and nothing else.
 *
 * @param {HTMLElement} editor The field.
 * @return {HTMLElement|null} The variable.
 */
function getOnlySelectedPill( editor ) {
	const pills = getSelectedPills( editor );

	if ( pills.length !== 1 ) {
		return null;
	}

	const selection = editor.ownerDocument.defaultView.getSelection();
	const rest = selection.getRangeAt( 0 ).cloneContents();

	rest.querySelector( '.very-basic-seo-token' )?.remove();

	// A selection made inside the variable holds its words and no element.
	return isOnlyBoundary( rest.textContent ) ||
		rest.textContent === pills[ 0 ].textContent
		? pills[ 0 ]
		: null;
}

/**
 * Get the variable the cursor is right beside.
 *
 * @param {HTMLElement} editor    The field.
 * @param {boolean}     backwards Whether to look before the cursor rather than after it.
 * @return {HTMLElement|null} The variable, null when the cursor is beside none.
 */
function getPillBeside( editor, backwards ) {
	const selection = editor.ownerDocument.defaultView.getSelection();

	if (
		! selection?.isCollapsed ||
		! editor.contains( selection.anchorNode )
	) {
		return null;
	}

	const step = backwards ? 'previousSibling' : 'nextSibling';
	const offset = selection.anchorOffset;
	let node = selection.anchorNode;

	if ( node.nodeType === node.TEXT_NODE ) {
		const text = node.textContent;

		if (
			! isOnlyBoundary(
				backwards ? text.slice( 0, offset ) : text.slice( offset )
			)
		) {
			return null;
		}

		node = node[ step ];
	} else {
		node = editor.childNodes[ backwards ? offset - 1 : offset ] ?? null;
	}

	while (
		node?.nodeType === node?.TEXT_NODE &&
		isOnlyBoundary( node.textContent )
	) {
		node = node[ step ];
	}

	return node?.classList?.contains( 'very-basic-seo-token' ) ? node : null;
}

/**
 * Select a variable, as one unit.
 *
 * @param {HTMLElement} pill The variable.
 */
function selectPill( pill ) {
	const selection = pill.ownerDocument.defaultView.getSelection();
	const range = pill.ownerDocument.createRange();

	range.selectNode( pill );
	selection.removeAllRanges();
	selection.addRange( range );
}

/**
 * Put the cursor at a place in the template the field shows.
 *
 * @param {HTMLElement} editor The field.
 * @param {number}      offset The place, as a number of characters of the template.
 */
function setCursorAt( editor, offset ) {
	const selection = editor.ownerDocument.defaultView.getSelection();
	let remaining = offset;

	for ( const node of editor.childNodes ) {
		if ( node.nodeType !== node.TEXT_NODE ) {
			remaining -= (
				node.getAttribute( 'data-very-basic-seo-variable' ) || ''
			).length;

			continue;
		}

		const text = node.textContent;
		const length = text.split( BOUNDARY ).join( '' ).length;

		if ( remaining > length ) {
			remaining -= length;

			continue;
		}

		// As far into the text as the characters that count, and no boundary, go.
		let index = 0;

		while ( index < text.length && remaining > 0 ) {
			remaining -= text[ index ] === BOUNDARY ? 0 : 1;
			index++;
		}

		selection.collapse( node, remaining > 0 ? text.length : index );

		return;
	}

	selection.selectAllChildren( editor );
	selection.collapseToEnd();
}

/**
 * A template field, with a menu of the placeholders it can use.
 *
 * @param {Object}                                props              Component props.
 * @param {string}                                props.label        Label of the field.
 * @param {string}                                props.help         Text shown under the field.
 * @param {string}                                props.placeholder  Template the field falls back to, shown while it is empty.
 * @param {string}                                props.value        The template.
 * @param {(value: string) => void}               props.onChange     Called with the template written.
 * @param {Element}                               props.indicator    Shown flush under the field, eg how much of the room its text uses.
 * @param {boolean}                               props.multiline    Whether the template can hold more than one line. Default true.
 * @param {boolean}                               props.focusOnOpen  Whether the field takes the focus when the popover it is shown
 *                                                                   in opens. Default false.
 * @param {Array<{token: string, label: string}>} props.placeholders The variables the field offers, and shows as
 *                                                                   variables rather than as text. Default the ones of a post, as PHP
 *                                                                   passes them to the block editor.
 * @param {Object}                                props.values       What each variable comes to for this post, keyed by token, shown
 *                                                                   beside it in the menu. Default the values PHP passed.
 * @return {Element} The field.
 */
export default function TokenField( {
	label,
	help,
	placeholder,
	value,
	onChange,
	indicator,
	multiline = true,
	focusOnOpen = false,
	placeholders: offeredPlaceholders,
	values,
} ) {
	const editorRef = useRef( null );

	/*
	 * The menu of variables, while it is open: what was typed to open it,
	 * what it is anchored to, and the variable the arrow keys are on.
	 */
	const [ menu, setMenu ] = useState( null );
	const [ active, setActive ] = useState( 0 );
	const placeholderRef = useRef( null );

	/*
	 * The template the field last wrote. React re-renders on every keystroke,
	 * and rewriting the field with what it already holds would move the
	 * cursor to the end of it.
	 */
	const writtenRef = useRef( null );

	// The variable being dragged, while one of this field's is.
	const draggedRef = useRef( null );

	// The mark of where a variable being dragged would be put down.
	const dropMarkRef = useRef( null );
	const isEmpty = value.trim() === '';
	const id = useInstanceId( TokenField, 'very-basic-seo-token-field' );

	// The block editor's are PHP's, fixed for as long as the editor is open.
	const placeholders = useMemo(
		() => offeredPlaceholders || getPlaceholders(),
		[ offeredPlaceholders ]
	);
	const labels = useMemo(
		() =>
			placeholders.reduce(
				( all, { token, label: name } ) => ( {
					...all,
					[ token.toLowerCase() ]: name,
				} ),
				{}
			),
		[ placeholders ]
	);
	const shownValues = useMemo( () => getValues( values ), [ values ] );

	/*
	 * The variables the menu offers: the ones matching what was typed, with
	 * the ones that start with it first.
	 */
	const offered = useMemo( () => {
		const query = menu?.query || '';
		const getName = ( item ) =>
			item.label.toLowerCase().replace( /\s+/g, '' );
		const startsWith = ( item ) =>
			getName( item ).startsWith( query ) ? 0 : 1;

		return placeholders
			.filter(
				( item ) =>
					getName( item ).includes( query ) ||
					item.token.toLowerCase().includes( query )
			)
			.sort( ( a, b ) => startsWith( a ) - startsWith( b ) );
	}, [ menu?.query, placeholders ] );

	useEffect( () => {
		const editor = editorRef.current;

		if ( ! editor || writtenRef.current === value ) {
			return;
		}

		render( editor, value, labels );
		writtenRef.current = value;
	}, [ value, labels ] );

	/*
	 * A variable the selection reaches is shown as selected. The browser's
	 * own highlight is of the words in it, which reads as text that could be
	 * edited: the whole variable is marked instead, as the unit it is.
	 */
	useEffect( () => {
		const editor = editorRef.current;
		const doc = editor.ownerDocument;

		const mark = () => {
			const selected = getSelectedPills( editor );

			editor
				.querySelectorAll( '.very-basic-seo-token' )
				.forEach( ( pill ) =>
					pill.classList.toggle(
						'is-selected',
						selected.includes( pill )
					)
				);
		};

		doc.addEventListener( 'selectionchange', mark );

		return () => doc.removeEventListener( 'selectionchange', mark );
	}, [] );

	/*
	 * A row of the post settings sidebar opens its fields in a popover, and
	 * moves the focus to the first `input`, `select` or `textarea` in it. The
	 * popover closes as the focus leaves it, so it has to have taken it.
	 *
	 * This field is none of the three. Left to that, the focus goes to
	 * whichever control comes after it, or stays on the row when there is
	 * none it can reach, and the popover then stays open while another row
	 * opens. The field takes the focus itself instead, as the first control
	 * of its popover: a tick later, as the popover moves the focus a tick
	 * after it opens.
	 */
	useEffect( () => {
		const editor = editorRef.current;

		if ( ! focusOnOpen || ! editor?.closest( '.components-popover' ) ) {
			return;
		}

		const timer = setTimeout( () => {
			editor.focus();

			// At the end of what is written, as a text field is entered.
			const range = editor.ownerDocument.createRange();
			const selection = editor.ownerDocument.defaultView.getSelection();

			range.selectNodeContents( editor );
			range.collapse( false );
			selection?.removeAllRanges();
			selection?.addRange( range );
		}, 0 );

		return () => clearTimeout( timer );
		// Only as the field is first shown.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	/*
	 * The template the field falls back to reads as the template it is, so
	 * its placeholders are pills too. It sits over the field rather than in
	 * it: the field is empty, and what is shown there is not the field's to
	 * edit or to save.
	 */
	useEffect( () => {
		if ( placeholderRef.current ) {
			render( placeholderRef.current, placeholder, labels );
		}
	}, [ placeholder, labels, isEmpty ] );

	/**
	 * Pass the template the field holds to the caller.
	 */
	function sync() {
		const template = serialize( editorRef.current );

		writtenRef.current = template;
		onChange( template );
	}

	/**
	 * Add a placeholder where the cursor is.
	 *
	 * A placeholder is its own word, so it is kept apart from the words
	 * beside it. The pills show the gap either way, but the template would
	 * run them together.
	 *
	 * @param {string} token The token.
	 */
	function insert( token ) {
		const editor = editorRef.current;
		const doc = editor.ownerDocument;
		const range = getRange( editor );
		const fragment = doc.createDocumentFragment();
		const textBefore = getTextBeside( editor, range, true );
		const textAfter = getTextBeside( editor, range, false );

		if ( textBefore !== '' && ! /\s$/.test( textBefore ) ) {
			fragment.appendChild( doc.createTextNode( ' ' ) );
		}

		fragment.appendChild( doc.createTextNode( BOUNDARY ) );
		fragment.appendChild(
			createPill( doc, token, labels[ token.toLowerCase() ] || token )
		);

		/*
		 * The cursor is left in a space after the placeholder, so what is
		 * written next is a word of its own. The space is there to be
		 * deleted when it is not wanted: a pill shows a gap whether the
		 * template has one or not, so one that was added as the template was
		 * read back could never be seen or removed.
		 */
		const after = doc.createTextNode(
			/^\s/.test( textAfter ) ? BOUNDARY : ' '
		);

		fragment.appendChild( after );

		range.deleteContents();
		range.insertNode( fragment );
		setCursorAfter( after );
		editor.focus();
		sync();
	}

	/**
	 * Remove a variable, with the gap it would leave.
	 *
	 * @param {HTMLElement} pill The variable.
	 */
	function removePill( pill ) {
		const editor = editorRef.current;

		pill.replaceWith( editor.ownerDocument.createTextNode( SOURCE ) );

		const removed = removeToken( serialize( editor ) );

		render( editor, removed.template, labels );
		writtenRef.current = removed.template;
		setCursorAt( editor, removed.offset );
		onChange( removed.template );
	}

	/**
	 * Remove a variable as the unit it is, in two presses of a key.
	 *
	 * With the cursor beside a variable, the first press of Backspace or
	 * Delete selects it and the second removes it: what goes is shown before
	 * it does. A variable that is already selected, eg by a click, is removed
	 * by the first.
	 *
	 * @param {KeyboardEvent} event The event.
	 * @return {boolean} Whether the key was used.
	 */
	function removeWithKey( event ) {
		if (
			( event.key !== 'Backspace' && event.key !== 'Delete' ) ||
			event.metaKey ||
			event.ctrlKey ||
			event.altKey
		) {
			return false;
		}

		const editor = editorRef.current;
		const selected = getOnlySelectedPill( editor );

		if ( selected ) {
			event.preventDefault();
			removePill( selected );

			return true;
		}

		const beside = getPillBeside( editor, event.key === 'Backspace' );

		if ( ! beside ) {
			return false;
		}

		event.preventDefault();
		selectPill( beside );
		speak(
			sprintf(
				/* translators: %s: Name of a variable, eg Site title. */
				__(
					'%s selected. Press Backspace or Delete to remove it.',
					'very-basic-seo'
				),
				beside.textContent
			),
			'assertive'
		);

		return true;
	}

	/**
	 * Keep the template to the characters it can hold.
	 *
	 * A new line is added as text: left to itself the browser would wrap the
	 * lines in elements of its own. A field of a single line, eg a title,
	 * takes none: the sanitizer would collapse it to a space on the way to
	 * the database, leaving the field showing a line the template lost.
	 *
	 * @param {KeyboardEvent} event The event.
	 */
	function onKeyDown( event ) {
		if ( menu && offered.length ) {
			const step = { ArrowDown: 1, ArrowUp: -1 }[ event.key ];

			if ( step ) {
				event.preventDefault();
				setActive(
					( active + step + offered.length ) % offered.length
				);

				return;
			}

			if ( event.key === 'Enter' || event.key === 'Tab' ) {
				event.preventDefault();
				choose( offered[ active ].token );

				return;
			}
		}

		// Escape closes the menu, and not whatever the field is shown in.
		if ( menu && event.key === 'Escape' ) {
			event.preventDefault();
			event.stopPropagation();
			setMenu( null );

			return;
		}

		if ( removeWithKey( event ) ) {
			return;
		}

		if ( event.key !== 'Enter' ) {
			return;
		}

		event.preventDefault();

		if ( ! multiline ) {
			return;
		}

		const editor = editorRef.current;
		const doc = editor.ownerDocument;
		const range = getRange( editor );
		const fragment = doc.createDocumentFragment();

		/*
		 * The cursor can not be put after a new line that ends the text,
		 * because it has nothing to sit on: the empty space after it gives
		 * it one.
		 */
		const space = doc.createTextNode( BOUNDARY );

		fragment.appendChild( doc.createTextNode( '\n' ) );
		fragment.appendChild( space );

		range.deleteContents();
		range.insertNode( fragment );
		setCursorAfter( space );
		sync();
	}

	/**
	 * Paste the text, never the markup it was copied with.
	 *
	 * @param {ClipboardEvent} event The event.
	 */
	function onPaste( event ) {
		event.preventDefault();

		const editor = editorRef.current;
		const text = event.clipboardData.getData( 'text' );
		const range = getRange( editor );
		const pasted = text.replace( /\r\n?/g, '\n' );
		const node = editor.ownerDocument.createTextNode(
			multiline ? pasted : pasted.replace( /\n+/g, ' ' )
		);

		range.deleteContents();
		range.insertNode( node );
		setCursorAfter( node );
		sync();
	}

	/**
	 * Start moving a variable.
	 *
	 * @param {DragEvent} event The event.
	 */
	function onDragStart( event ) {
		const pill = event.target.closest?.( '.very-basic-seo-token' );

		if ( ! pill ) {
			return;
		}

		const token = pill.getAttribute( 'data-very-basic-seo-variable' );

		draggedRef.current = pill;
		pill.classList.add( 'is-dragging' );
		event.dataTransfer.effectAllowed = 'copyMove';
		event.dataTransfer.setData( DRAG_TYPE, token );
		event.dataTransfer.setData( 'text/plain', token );
		setMenu( null );
	}

	/**
	 * Show where a variable being dragged would be put down.
	 *
	 * A browser only takes a drop where text can be written, which the
	 * variables of the field are not, so the field says it takes one
	 * anywhere. It marks the place itself too: the browser's own mark goes
	 * with the drop it would have made.
	 *
	 * @param {DragEvent} event The event.
	 */
	function onDragOver( event ) {
		if ( ! event.dataTransfer.types.includes( DRAG_TYPE ) ) {
			return;
		}

		event.preventDefault();
		event.dataTransfer.dropEffect = draggedRef.current ? 'move' : 'copy';

		const mark = dropMarkRef.current;
		const point = getDropPoint(
			editorRef.current,
			event.clientX,
			event.clientY
		);

		if ( ! point?.rect ) {
			mark.hidden = true;

			return;
		}

		const origin = mark.parentElement.getBoundingClientRect();

		mark.style.left = `${ point.rect.left - origin.left }px`;
		mark.style.top = `${ point.rect.top - origin.top }px`;
		mark.style.height = `${ point.rect.height }px`;
		mark.hidden = false;
	}

	/**
	 * Stop showing where a variable would be put down.
	 */
	function hideDropMark() {
		if ( dropMarkRef.current ) {
			dropMarkRef.current.hidden = true;
		}
	}

	/**
	 * Stop moving a variable, wherever it was put down.
	 */
	function onDragEnd() {
		draggedRef.current?.classList.remove( 'is-dragging' );
		draggedRef.current = null;
		hideDropMark();
	}

	/**
	 * Put a variable down where it was dragged to.
	 *
	 * One of this field's is moved. One of another field's is added, as a
	 * variable chosen from the menu is, when this field offers it too. Text
	 * that is dragged is left to the browser, as it was.
	 *
	 * @param {DragEvent} event The event.
	 */
	function onDrop( event ) {
		const editor = editorRef.current;
		const pill = draggedRef.current;
		const token = event.dataTransfer.getData( DRAG_TYPE );

		if ( ! token ) {
			return;
		}

		// A variable is never put down as the markup it was dragged as.
		event.preventDefault();
		hideDropMark();

		const range = getDropPoint(
			editor,
			event.clientX,
			event.clientY
		)?.range;

		if ( ! range ) {
			return;
		}

		if ( ! pill || ! editor.contains( pill ) ) {
			if ( labels[ token.toLowerCase() ] ) {
				const selection =
					editor.ownerDocument.defaultView.getSelection();

				selection.removeAllRanges();
				selection.addRange( range );
				insert( token );
			}

			return;
		}

		const doc = editor.ownerDocument;

		range.insertNode( doc.createTextNode( TARGET ) );
		pill.replaceWith( doc.createTextNode( SOURCE ) );

		const moved = moveToken( serialize( editor ), token );
		const template = moved
			? moved.template
			: ( writtenRef.current ?? value );

		render( editor, template, labels );
		writtenRef.current = template;

		if ( ! moved ) {
			return;
		}

		// The cursor follows the variable to where it was put down.
		const index =
			splitTemplate( template.slice( 0, moved.end ), labels ).filter(
				( part ) => part.isToken
			).length - 1;
		const placed = editor.querySelectorAll( '.very-basic-seo-token' )[
			index
		];

		editor.focus();

		if ( placed?.nextSibling ) {
			const next = placed.nextSibling.nextSibling;

			// Past the space after it, where the next word would be written.
			if ( /^[^\S\n]/.test( next?.textContent ?? '' ) ) {
				const selection = doc.defaultView.getSelection();

				selection.collapse( next, 1 );
			} else {
				setCursorAfter( placed.nextSibling );
			}
		}

		onChange( template );
	}

	/**
	 * Open, narrow or close the menu, from what is written before the cursor.
	 */
	function detect() {
		const editor = editorRef.current;
		const selection = editor.ownerDocument.defaultView.getSelection();
		const node = selection?.anchorNode;

		if (
			! selection?.isCollapsed ||
			! editor.contains( node ) ||
			node.nodeType !== node.TEXT_NODE
		) {
			setMenu( ( current ) => ( current?.typed ? null : current ) );

			return;
		}

		const offset = selection.anchorOffset;
		const match = node.textContent.slice( 0, offset ).match( TRIGGER );

		if ( ! match ) {
			setMenu( null );

			return;
		}

		const typed = match[ 2 ].length + match[ 3 ].length;
		const query = match[ 3 ].toLowerCase();

		setMenu( ( current ) => {
			if ( current?.typed && current.query === query ) {
				return { ...current, typed };
			}

			// Anchored to the `%`, so the menu stays put as it narrows.
			const range = editor.ownerDocument.createRange();

			range.setStart( node, offset - typed );
			range.setEnd( node, offset - typed + 1 );
			setActive( 0 );

			return {
				typed,
				query,
				anchor: current?.typed
					? current.anchor
					: {
							getBoundingClientRect: () =>
								range.getBoundingClientRect(),
							ownerDocument: editor.ownerDocument,
						},
			};
		} );
	}

	/**
	 * Add the variable chosen from the menu, in place of what was typed to
	 * find it.
	 *
	 * @param {string} token The token.
	 */
	function choose( token ) {
		const editor = editorRef.current;
		const selection = editor.ownerDocument.defaultView.getSelection();

		if ( menu?.typed && editor.contains( selection?.anchorNode ) ) {
			const range = editor.ownerDocument.createRange();

			range.setStart(
				selection.anchorNode,
				Math.max( 0, selection.anchorOffset - menu.typed )
			);
			range.setEnd( selection.anchorNode, selection.anchorOffset );
			range.deleteContents();
			selection.removeAllRanges();
			selection.addRange( range );
		}

		setMenu( null );
		insert( token );
	}

	const listId = `${ id }__variables`;
	const isMenuOpen = Boolean( menu ) && offered.length > 0;

	return (
		<BaseControl
			id={ id }
			className="very-basic-seo-token-field"
			help={ help }
			__nextHasNoMarginBottom
		>
			{ /*
			 * A visual label rather than a labelled one: a `for` attribute
			 * only points at a form control, which this is not.
			 */ }
			<BaseControl.VisualLabel>{ label }</BaseControl.VisualLabel>
			<div className="very-basic-seo-tokenizer__wrap">
				<div
					ref={ editorRef }
					className={ `very-basic-seo-tokenizer${
						multiline ? ' is-multiline' : ''
					}` }
					contentEditable
					suppressContentEditableWarning
					role="textbox"
					tabIndex={ 0 }
					aria-label={ label }
					aria-multiline={ multiline ? 'true' : 'false' }
					aria-describedby={ `${ id }__help` }
					aria-autocomplete="list"
					aria-controls={ isMenuOpen ? listId : undefined }
					aria-activedescendant={
						isMenuOpen ? `${ listId }-${ active }` : undefined
					}
					spellCheck="false"
					onInput={ () => {
						sync();
						detect();
					} }
					onKeyDown={ onKeyDown }
					onKeyUp={ ( event ) => {
						if ( event.key.startsWith( 'Arrow' ) && ! isMenuOpen ) {
							detect();
						}
					} }
					onClick={ ( event ) => {
						const pill = event.target.closest?.(
							'.very-basic-seo-token'
						);

						// A variable is selected whole, wherever in it the click was.
						if ( pill ) {
							selectPill( pill );
						}

						detect();
					} }
					onBlur={ () => setMenu( null ) }
					onPaste={ onPaste }
					onDragStart={ onDragStart }
					onDragOver={ onDragOver }
					onDragLeave={ ( event ) => {
						/*
						 * Moving over a variable leaves the text, not the
						 * field: the pointer says which it was.
						 */
						const { left, right, top, bottom } =
							event.currentTarget.getBoundingClientRect();

						if (
							event.clientX <= left ||
							event.clientX >= right ||
							event.clientY <= top ||
							event.clientY >= bottom
						) {
							hideDropMark();
						}
					} }
					onDragEnd={ onDragEnd }
					onDrop={ onDrop }
				/>
				<span
					ref={ dropMarkRef }
					className="very-basic-seo-tokenizer__drop"
					hidden
				/>
				{ isEmpty && (
					<div
						ref={ placeholderRef }
						className="very-basic-seo-tokenizer__placeholder"
						aria-hidden="true"
					/>
				) }
				<Button
					className="very-basic-seo-token-field__insert"
					size="small"
					icon={ <VariableIcon /> }
					label={ __( 'Insert variable', 'very-basic-seo' ) }
					shortcut="%"
					showTooltip
					aria-haspopup="listbox"
					aria-expanded={ isMenuOpen && ! menu.typed }
					// The field keeps its focus, and the cursor its place.
					onMouseDown={ ( event ) => event.preventDefault() }
					onClick={ ( event ) => {
						if ( menu ) {
							setMenu( null );

							return;
						}

						editorRef.current.focus();
						setActive( 0 );
						setMenu( {
							typed: 0,
							query: '',
							anchor: event.currentTarget,
						} );
					} }
				/>
			</div>
			{ isMenuOpen && (
				<Popover
					className="very-basic-seo-variables"
					anchor={ menu.anchor }
					placement={ menu.typed ? 'bottom-start' : 'bottom-end' }
					offset={ 4 }
					focusOnMount={ false }
					onClose={ () => setMenu( null ) }
				>
					<ul
						id={ listId }
						className="very-basic-seo-variables__list"
						role="listbox"
						aria-label={ __( 'Variables', 'very-basic-seo' ) }
					>
						{ offered.map( ( item, index ) => (
							// The field has the focus, and the keys: see onKeyDown().
							// eslint-disable-next-line jsx-a11y/click-events-have-key-events
							<li
								key={ item.token }
								id={ `${ listId }-${ index }` }
								className={ `very-basic-seo-variables__item${
									index === active ? ' is-active' : ''
								}` }
								role="option"
								aria-selected={ index === active }
								onMouseDown={ ( event ) =>
									event.preventDefault()
								}
								onMouseEnter={ () => setActive( index ) }
								onClick={ () => choose( item.token ) }
							>
								<span className="very-basic-seo-variables__name">
									{ item.label }
								</span>
								<span className="very-basic-seo-variables__value">
									{ shownValues[ item.token ] }
								</span>
							</li>
						) ) }
					</ul>
				</Popover>
			) }
			{ indicator }
		</BaseControl>
	);
}
