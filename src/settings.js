/**
 * Very Basic SEO: settings page tabs.
 *
 * Shows one tab's panel at a time. Without the script every panel is shown,
 * one after another, and the tabs are links to the panels.
 *
 * The tab is kept in the URL fragment, and in the form's referer field so the
 * same tab is shown after the settings are saved.
 *
 * The form's styles are imported here, so `@wordpress/scripts` builds them
 * alongside the script, to build/settings.css.
 */

/**
 * Internal dependencies
 */
import './settings.css';

( function () {
	const wrapper = document.querySelector( '.very-basic-seo-nav-tab-wrapper' );

	if ( ! wrapper ) {
		return;
	}

	const tabs = Array.from( wrapper.querySelectorAll( '.nav-tab' ) );

	if ( ! tabs.length ) {
		return;
	}

	const form = wrapper.closest( 'form' );
	const referer = form
		? form.querySelector( 'input[name="_wp_http_referer"]' )
		: null;
	const refererUrl = referer ? referer.value.split( '#' )[ 0 ] : '';

	/**
	 * Get a tab's panel.
	 *
	 * @param {HTMLElement} tab The tab.
	 * @return {HTMLElement|null} The tab's panel, null if it has none.
	 */
	function getPanel( tab ) {
		return document.getElementById(
			tab.getAttribute( 'aria-controls' ) || ''
		);
	}

	/**
	 * Show a tab's panel and hide the others.
	 *
	 * @param {HTMLElement} tab        The tab to show.
	 * @param {boolean}     moveFocus  Whether to focus the tab.
	 * @param {boolean}     updateHash Whether to record the tab in the URL.
	 */
	function showTab( tab, moveFocus, updateHash ) {
		tabs.forEach( function ( item ) {
			const panel = getPanel( item );
			const selected = item === tab;

			item.classList.toggle( 'nav-tab-active', selected );
			item.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
			item.tabIndex = selected ? 0 : -1;

			if ( panel ) {
				panel.hidden = ! selected;
			}
		} );

		if ( moveFocus ) {
			tab.focus();
		}

		if ( updateHash && window.history && window.history.replaceState ) {
			window.history.replaceState( null, '', tab.getAttribute( 'href' ) );
		}

		if ( referer ) {
			referer.value = refererUrl + tab.getAttribute( 'href' );
		}
	}

	/**
	 * Get the tab the page was opened on.
	 *
	 * @return {HTMLElement} The tab named by the URL fragment, the first tab
	 *                       when the fragment does not name one.
	 */
	function getInitialTab() {
		const hash = window.location.hash;

		const match = tabs.find( function ( tab ) {
			return tab.getAttribute( 'href' ) === hash;
		} );

		return match || tabs[ 0 ];
	}

	tabs.forEach( function ( tab, index ) {
		tab.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			showTab( tab, true, true );
		} );

		tab.addEventListener( 'keydown', function ( event ) {
			let next;

			if ( 'ArrowRight' === event.key || 'ArrowDown' === event.key ) {
				next = tabs[ ( index + 1 ) % tabs.length ];
			} else if ( 'ArrowLeft' === event.key || 'ArrowUp' === event.key ) {
				next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
			} else if ( 'Home' === event.key ) {
				next = tabs[ 0 ];
			} else if ( 'End' === event.key ) {
				next = tabs[ tabs.length - 1 ];
			}

			if ( next ) {
				event.preventDefault();
				showTab( next, true, true );
			}
		} );
	} );

	showTab( getInitialTab(), false, false );
} )();

/**
 * Very Basic SEO: settings page image fields.
 *
 * Chooses an image from the media library. Without the script the field keeps
 * the image that is stored.
 */
( function () {
	/**
	 * Set up an image field.
	 *
	 * @param {HTMLElement} field The field.
	 */
	function setUpMediaField( field ) {
		const input = field.querySelector( 'input[type="hidden"]' );
		const preview = field.querySelector( '.very-basic-seo-media-preview' );
		const choose = field.querySelector( '.very-basic-seo-media-choose' );
		const remove = field.querySelector( '.very-basic-seo-media-remove' );

		if ( ! input || ! preview || ! choose || ! remove ) {
			return;
		}

		let frame;

		choose.addEventListener( 'click', function () {
			if ( ! window.wp || ! window.wp.media ) {
				return;
			}

			if ( ! frame ) {
				frame = window.wp.media( {
					library: { type: 'image' },
					multiple: false,
				} );

				frame.on( 'select', function () {
					const image = frame
						.state()
						.get( 'selection' )
						.first()
						.toJSON();
					const sizes = image.sizes || {};

					input.value = image.id;
					preview.src = sizes.medium ? sizes.medium.url : image.url;
					preview.hidden = false;
					remove.hidden = false;
				} );
			}

			frame.open();
		} );

		remove.addEventListener( 'click', function () {
			input.value = '0';
			preview.hidden = true;
			preview.removeAttribute( 'src' );
			remove.hidden = true;
		} );
	}

	document
		.querySelectorAll( '.very-basic-seo-media' )
		.forEach( setUpMediaField );
} )();

/**
 * Very Basic SEO: settings page title tokenizer.
 *
 * Shows the variables in a title or a description as pills, so a template
 * reads as the parts it is built from rather than as
 * `%%title%% %%sep%% %%sitename%%`. The field the form submits keeps the
 * text and is hidden, so without the script the text is edited directly.
 */
( function () {
	/**
	 * A zero width space, put either side of a pill so the cursor can be
	 * placed next to it.
	 *
	 * @type {string}
	 */
	const BOUNDARY = '​';

	/**
	 * Matches a variable, and keeps it when a title is split on it.
	 *
	 * @type {RegExp}
	 */
	const VARIABLE = /(%%[a-z0-9_]+%%)/i;

	/**
	 * Get the label of each variable a field offers, keyed by the variable.
	 *
	 * @param {HTMLElement} picker The field's variable picker.
	 * @return {Object} The labels.
	 */
	function getLabels( picker ) {
		const labels = {};

		picker
			.querySelectorAll( '.very-basic-seo-variable' )
			.forEach( function ( item ) {
				const variable = item.getAttribute(
					'data-very-basic-seo-variable'
				);

				const label = item.querySelector(
					'.very-basic-seo-variable-label'
				);

				if ( variable && label ) {
					labels[ variable.toLowerCase() ] = label.textContent.trim();
				}
			} );

		return labels;
	}

	/**
	 * Build the pill a variable is shown as.
	 *
	 * @param {string} variable The variable, eg `%%title%%`.
	 * @param {string} label    The variable's label, eg `Title`.
	 * @return {HTMLElement} The pill.
	 */
	function createPill( variable, label ) {
		const pill = document.createElement( 'span' );

		pill.className = 'very-basic-seo-token';
		pill.setAttribute( 'contenteditable', 'false' );
		pill.setAttribute( 'data-very-basic-seo-variable', variable );
		pill.title = variable;
		pill.textContent = label;

		return pill;
	}

	/**
	 * Show a title in the editor, with its variables as pills.
	 *
	 * @param {HTMLElement} editor The editor.
	 * @param {string}      value  The title.
	 * @param {Object}      labels The label of each variable.
	 */
	function render( editor, value, labels ) {
		editor.textContent = '';

		String( value )
			.split( VARIABLE )
			.forEach( function ( part ) {
				if ( ! part ) {
					return;
				}

				const label = labels[ part.toLowerCase() ];

				if ( ! label ) {
					editor.appendChild( document.createTextNode( part ) );

					return;
				}

				editor.appendChild( document.createTextNode( BOUNDARY ) );
				editor.appendChild( createPill( part, label ) );
				editor.appendChild( document.createTextNode( BOUNDARY ) );
			} );
	}

	/**
	 * Read the title out of the editor, with its pills as variables.
	 *
	 * @param {HTMLElement} editor The editor.
	 * @return {string} The title.
	 */
	function serialize( editor ) {
		let value = '';

		editor.childNodes.forEach( function ( node ) {
			let part;

			if ( node.nodeType === node.TEXT_NODE ) {
				part = node.textContent;
			} else if ( node.nodeType === node.ELEMENT_NODE ) {
				part =
					node.getAttribute( 'data-very-basic-seo-variable' ) ||
					node.textContent;
			} else {
				return;
			}

			/*
			 * Nothing is added: a title read back out of the editor is the
			 * one that was shown in it. Keeping a variable apart from the
			 * text beside it is insert()'s job, as only it knows a variable
			 * was added rather than written. A title ending `%%sitename%%.`
			 * would otherwise gain a space before the full stop.
			 */
			value += part.split( BOUNDARY ).join( '' );
		} );

		return value;
	}

	/**
	 * Get the text on one side of a range, with the boundaries removed.
	 *
	 * A pill counts as its label: all this is asked is whether there is
	 * anything there, and whether it ends or starts with a space.
	 *
	 * @param {HTMLElement} editor The editor.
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
	 * Get the range the next thing typed would go in.
	 *
	 * @param {HTMLElement} editor The editor.
	 * @return {Range} The range.
	 */
	function getRange( editor ) {
		const selection = editor.ownerDocument.defaultView.getSelection();

		if (
			selection &&
			selection.rangeCount &&
			editor.contains( selection.anchorNode )
		) {
			return selection.getRangeAt( 0 );
		}

		const range = document.createRange();

		range.selectNodeContents( editor );
		range.collapse( false );

		return range;
	}

	/**
	 * Put the cursor after a node.
	 *
	 * @param {Node} node The node.
	 */
	function setCursorAfter( node ) {
		const selection = node.ownerDocument.defaultView.getSelection();
		const range = node.ownerDocument.createRange();

		range.setStartAfter( node );
		range.collapse( true );

		if ( selection ) {
			selection.removeAllRanges();
			selection.addRange( range );
		}
	}

	/**
	 * Show a field's variables as pills.
	 *
	 * A field carrying a placeholder keeps it: a contenteditable element has
	 * none of its own, so the template it falls back to is laid over the
	 * field, from the same box, with its variables shown as pills too. It is
	 * shown while the field is empty. The block editor's own fields do the
	 * same, see src/editor/token-field.js.
	 *
	 * @param {HTMLInputElement|HTMLTextAreaElement} field  The field.
	 * @param {HTMLElement}                          picker The field's picker.
	 */
	function setUpTokenizer( field, picker ) {
		const labels = getLabels( picker );
		const editor = document.createElement( 'div' );
		const isMultiline = field.tagName === 'TEXTAREA';
		const label = document.querySelector( 'label[for="' + field.id + '"]' );

		editor.className =
			'very-basic-seo-tokenizer' + ( isMultiline ? ' is-multiline' : '' );
		editor.setAttribute( 'contenteditable', 'true' );
		editor.setAttribute( 'role', 'textbox' );
		editor.setAttribute( 'spellcheck', 'false' );

		if ( label ) {
			editor.setAttribute( 'aria-label', label.textContent.trim() );
			label.addEventListener( 'click', function () {
				editor.focus();
			} );
		}

		/*
		 * Take the field's own look, rather than a copy of it: core's greys
		 * and radii are not custom properties, so a copy goes stale when
		 * core changes them. Read before the field is hidden.
		 */
		const styles = window.getComputedStyle( field );

		editor.style.borderColor = styles.borderColor;
		editor.style.borderRadius = styles.borderRadius;
		editor.style.backgroundColor = styles.backgroundColor;
		editor.style.color = styles.color;
		editor.style.fontFamily = styles.fontFamily;
		editor.style.fontSize = styles.fontSize;

		render( editor, field.value, labels );
		field.hidden = true;

		const fallback = field.getAttribute( 'placeholder' ) || '';
		let placeholder = null;

		if ( fallback === '' ) {
			// Nothing to fall back to: the editor stands where the field did.
			field.parentNode.insertBefore( editor, field );
		} else {
			const wrap = document.createElement( 'div' );

			wrap.className =
				'very-basic-seo-tokenizer__wrap' +
				( isMultiline ? ' is-multiline' : '' );

			placeholder = document.createElement( 'div' );
			placeholder.className = 'very-basic-seo-tokenizer__placeholder';
			placeholder.setAttribute( 'aria-hidden', 'true' );
			render( placeholder, fallback, labels );

			field.parentNode.insertBefore( wrap, field );
			wrap.appendChild( editor );
			wrap.appendChild( placeholder );
		}

		/**
		 * Show the template the field falls back to while the field is empty.
		 */
		function updatePlaceholder() {
			if ( placeholder ) {
				placeholder.hidden = field.value.trim() !== '';
			}
		}

		updatePlaceholder();

		/**
		 * Copy the title out of the editor and into the field.
		 */
		function sync() {
			field.value = serialize( editor );
			updatePlaceholder();
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}

		editor.addEventListener( 'input', sync );

		/*
		 * A title is one line, so a new line is not one of its characters.
		 * A description may have them, and they are added as text: left to
		 * itself the browser would wrap the lines in elements of its own.
		 */
		editor.addEventListener( 'keydown', function ( event ) {
			if ( event.key !== 'Enter' ) {
				return;
			}

			event.preventDefault();

			if ( ! isMultiline ) {
				return;
			}

			const range = getRange( editor );
			const fragment = document.createDocumentFragment();

			/*
			 * The cursor can not be put after a new line that ends the
			 * text, because it has nothing to sit on: the empty space
			 * after it gives it one.
			 */
			const space = document.createTextNode( BOUNDARY );

			fragment.appendChild( document.createTextNode( '\n' ) );
			fragment.appendChild( space );

			range.deleteContents();
			range.insertNode( fragment );
			setCursorAfter( space );
			sync();
		} );

		// Paste the text, never the markup it was copied with.
		editor.addEventListener( 'paste', function ( event ) {
			event.preventDefault();

			const text = (
				event.clipboardData || window.clipboardData
			).getData( 'text' );
			const range = getRange( editor );
			const node = document.createTextNode(
				isMultiline
					? text.replace( /\r\n?/g, '\n' )
					: text.replace( /\s+/g, ' ' )
			);

			range.deleteContents();
			range.insertNode( node );
			setCursorAfter( node );
			sync();
		} );

		field.veryBasicSeoTokenizer = {
			/**
			 * Add a variable where the cursor is.
			 *
			 * A variable is its own word, so it is kept apart from the words
			 * beside it. The pills show the gap either way, but the title
			 * would run them together.
			 *
			 * @param {string} variable The variable.
			 */
			insert( variable ) {
				const range = getRange( editor );
				const fragment = document.createDocumentFragment();
				const textBefore = getTextBeside( editor, range, true );
				const textAfter = getTextBeside( editor, range, false );

				if ( textBefore && ! /\s$/.test( textBefore ) ) {
					fragment.appendChild( document.createTextNode( ' ' ) );
				}

				fragment.appendChild( document.createTextNode( BOUNDARY ) );
				fragment.appendChild(
					createPill(
						variable,
						labels[ variable.toLowerCase() ] || variable
					)
				);

				/*
				 * The cursor is left in a space after the variable, so what
				 * is written next is a word of its own. The space is there to
				 * be deleted when it is not wanted: a pill shows a gap
				 * whether the title has one or not, so one that was added as
				 * the title was read back could never be seen or removed.
				 */
				const after = document.createTextNode(
					/^\s/.test( textAfter ) ? BOUNDARY : ' '
				);

				fragment.appendChild( after );

				range.deleteContents();
				range.insertNode( fragment );
				setCursorAfter( after );
				editor.focus();
				sync();
			},
		};
	}

	document
		.querySelectorAll( '.very-basic-seo-variables' )
		.forEach( function ( picker ) {
			const toggle = picker.querySelector(
				'.very-basic-seo-variables-toggle'
			);

			if ( ! toggle ) {
				return;
			}

			const field = document.getElementById(
				toggle.getAttribute( 'data-very-basic-seo-field' ) || ''
			);

			if (
				field &&
				( field.tagName === 'INPUT' || field.tagName === 'TEXTAREA' )
			) {
				setUpTokenizer( field, picker );
			}
		} );
} )();

/**
 * Very Basic SEO: settings page variable pickers.
 *
 * Collapses each field's list of variables behind its Insert variable button
 * and inserts the chosen variable at the cursor. Without the script the list
 * is shown and the variables are typed.
 */
( function () {
	/**
	 * Insert text into a field at the cursor.
	 *
	 * @param {HTMLInputElement|HTMLTextAreaElement} field The field.
	 * @param {string}                               text  The text to insert.
	 */
	function insertAtCursor( field, text ) {
		// A title's variables are shown as pills, and added as pills.
		if ( field.veryBasicSeoTokenizer ) {
			field.veryBasicSeoTokenizer.insert( text );

			return;
		}

		const start = field.selectionStart;
		const end = field.selectionEnd;
		const value = field.value;

		// Keep variables apart when one is inserted after another.
		if ( start > 0 && ! /\s$/.test( value.slice( 0, start ) ) ) {
			text = ' ' + text;
		}

		if ( typeof start === 'number' && typeof end === 'number' ) {
			field.value = value.slice( 0, start ) + text + value.slice( end );
			field.selectionStart = start + text.length;
			field.selectionEnd = field.selectionStart;
		} else {
			field.value = value + text;
		}

		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		field.focus();
	}

	/**
	 * Set up a field's variable picker.
	 *
	 * @param {HTMLElement} picker The picker.
	 */
	function setUpPicker( picker ) {
		const toggle = picker.querySelector(
			'.very-basic-seo-variables-toggle'
		);
		const list = picker.querySelector( '.very-basic-seo-variables-list' );

		if ( ! toggle || ! list ) {
			return;
		}

		const field = document.getElementById(
			toggle.getAttribute( 'data-very-basic-seo-field' ) || ''
		);

		if ( ! field ) {
			return;
		}

		toggle.hidden = false;
		list.hidden = true;
		toggle.setAttribute( 'aria-expanded', 'false' );

		toggle.addEventListener( 'click', function () {
			const expanded = toggle.getAttribute( 'aria-expanded' ) === 'true';

			list.hidden = expanded;
			toggle.setAttribute( 'aria-expanded', expanded ? 'false' : 'true' );
		} );

		list.querySelectorAll( '.very-basic-seo-variable' ).forEach(
			function ( item ) {
				item.addEventListener( 'click', function () {
					insertAtCursor(
						field,
						item.getAttribute( 'data-very-basic-seo-variable' ) ||
							''
					);
					list.hidden = true;
					toggle.setAttribute( 'aria-expanded', 'false' );
				} );
			}
		);

		document.addEventListener( 'click', function ( event ) {
			if ( ! picker.contains( event.target ) && ! list.hidden ) {
				list.hidden = true;
				toggle.setAttribute( 'aria-expanded', 'false' );
			}
		} );
	}

	document
		.querySelectorAll( '.very-basic-seo-variables' )
		.forEach( setUpPicker );
} )();

/**
 * Very Basic SEO: site representation fields.
 *
 * Shows the fields of the representation the site is set to, and hides the
 * rest: the person when the site represents a person, the organisation's name
 * and logo when it represents an organisation.
 *
 * Without the script every field is shown. A hidden field is still submitted,
 * so a setting of the representation that is not chosen is kept rather than
 * emptied, and comes back when the representation is changed again.
 */
( function () {
	const radios = Array.from(
		document.querySelectorAll(
			'input[name="very_basic_seo[site_represents]"]'
		)
	);

	if ( ! radios.length ) {
		return;
	}

	const rows = radios.map( ( radio ) => ( {
		value: radio.value,
		fields: Array.from(
			document.querySelectorAll(
				`.very-basic-seo-represents-${ radio.value }`
			)
		),
	} ) );

	/**
	 * Show the chosen representation's fields and hide the rest.
	 */
	function update() {
		const chosen = radios.find( ( radio ) => radio.checked );

		rows.forEach( ( row ) => {
			const hidden = ! chosen || row.value !== chosen.value;

			row.fields.forEach( ( field ) => {
				field.hidden = hidden;
			} );
		} );
	}

	radios.forEach( ( radio ) => {
		radio.addEventListener( 'change', update );
	} );

	update();
} )();

/**
 * Very Basic SEO: the Social tab's note about the represented person.
 *
 * Chooses between the note naming the user the site represents and the one
 * saying no user is chosen, and names the user the General tab chose, so the
 * Social tab describes the settings as they stand rather than as they were
 * saved. Neither note is shown while the site represents an organisation.
 *
 * Without the script the note the saved settings call for is the one shown.
 */
( function () {
	const radios = Array.from(
		document.querySelectorAll(
			'input[name="very_basic_seo[site_represents]"]'
		)
	);
	const picker = document.getElementById( 'very_basic_seo_person_user_id' );
	const named = document.querySelector( '.very-basic-seo-person-notice' );
	const unnamed = document.querySelector(
		'.very-basic-seo-no-person-notice'
	);

	if ( ! radios.length || ! picker || ! named || ! unnamed ) {
		return;
	}

	const link = named.querySelector( '.very-basic-seo-person-link' );
	const template = named.dataset.userLink || '';

	/**
	 * Show the note the settings call for, and name the chosen user in it.
	 */
	function update() {
		const chosen = radios.find( ( radio ) => radio.checked );
		const isPerson = !! chosen && chosen.value === 'person';
		const userId = parseInt( picker.value, 10 ) || 0;

		if ( isPerson && userId && link ) {
			const option = picker.options[ picker.selectedIndex ];

			link.textContent = option ? option.textContent.trim() : '';
			link.href = `${ template }?user_id=${ userId }`;
		}

		named.hidden = ! isPerson || ! userId;
		unnamed.hidden = ! isPerson || !! userId;
	}

	radios.forEach( ( radio ) => {
		radio.addEventListener( 'change', update );
	} );

	picker.addEventListener( 'change', update );

	update();
} )();
