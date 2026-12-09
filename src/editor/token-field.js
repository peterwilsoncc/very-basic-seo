/**
 * A template field, with its `%%placeholder%%` tokens shown as pills.
 *
 * The field is a contenteditable element rather than a textarea, as a
 * textarea can only hold text. React does not manage its contents: the
 * element is written to directly, and only when the template changes from
 * somewhere other than the field itself, so the cursor stays where the writer
 * left it.
 *
 * The same markup and classes as the settings page, so the pills look the
 * same in both. See assets/settings.js and assets/settings.css.
 */

/**
 * WordPress dependencies
 */
import {
	BaseControl,
	Button,
	Dropdown,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { useEffect, useMemo, useRef } from '@wordpress/element';
import { useInstanceId } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import {
	BOUNDARY,
	getPlaceholders,
	getTokenLabels,
	joinParts,
	splitTemplate,
} from './tokenizer';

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
 * A template field, with a menu of the placeholders it can use.
 *
 * @param {Object}                  props             Component props.
 * @param {string}                  props.label       Label of the field.
 * @param {string}                  props.help        Text shown under the field.
 * @param {string}                  props.placeholder Template the field falls back to, shown while it is empty.
 * @param {string}                  props.value       The template.
 * @param {(value: string) => void} props.onChange    Called with the template written.
 * @param {Element}                 props.indicator   Shown flush under the field, eg how much of the room its text uses.
 * @param {boolean}                 props.multiline   Whether the template can hold more than one line. Default true.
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
} ) {
	const editorRef = useRef( null );
	const placeholderRef = useRef( null );

	/*
	 * The template the field last wrote. React re-renders on every keystroke,
	 * and rewriting the field with what it already holds would move the
	 * cursor to the end of it.
	 */
	const writtenRef = useRef( null );
	const isEmpty = value.trim() === '';
	const id = useInstanceId( TokenField, 'very-basic-seo-token-field' );

	// The placeholders are PHP's, fixed for as long as the editor is open.
	const labels = useMemo( getTokenLabels, [] );
	const placeholders = useMemo( getPlaceholders, [] );

	useEffect( () => {
		const editor = editorRef.current;

		if ( ! editor || writtenRef.current === value ) {
			return;
		}

		render( editor, value, labels );
		writtenRef.current = value;
	}, [ value, labels ] );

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
					spellCheck="false"
					onInput={ sync }
					onKeyDown={ onKeyDown }
					onPaste={ onPaste }
				/>
				{ isEmpty && (
					<div
						ref={ placeholderRef }
						className="very-basic-seo-tokenizer__placeholder"
						aria-hidden="true"
					/>
				) }
			</div>
			{ indicator }
			<Dropdown
				className="very-basic-seo-token-field__insert"
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						variant="secondary"
						size="compact"
						onClick={ onToggle }
						aria-expanded={ isOpen }
					>
						{ __( 'Insert variable', 'very-basic-seo' ) }
					</Button>
				) }
				renderContent={ ( { onClose } ) => (
					<MenuGroup>
						{ placeholders.map( ( placeholderItem ) => (
							<MenuItem
								key={ placeholderItem.token }
								onClick={ () => {
									insert( placeholderItem.token );
									onClose();
								} }
							>
								<span className="very-basic-seo-token-field__name">
									{ placeholderItem.label }
								</span>
								<code className="very-basic-seo-token-field__token">
									{ placeholderItem.token }
								</code>
							</MenuItem>
						) ) }
					</MenuGroup>
				) }
			/>
		</BaseControl>
	);
}
