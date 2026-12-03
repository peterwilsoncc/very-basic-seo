/**
 * Very Basic SEO: settings page tabs.
 *
 * Shows one tab's panel at a time. Without the script every panel is shown,
 * one after another, and the tabs are links to the panels.
 *
 * The tab is kept in the URL fragment, and in the form's referer field so the
 * same tab is shown after the settings are saved.
 */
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
