/**
 * Tools → Schema Markup (SPEC §8 F7, F3): Check now, progress every 5 seconds, Cancel, "Check a page",
 * "Check again" and "Copy page address". Only our own routes are called; no build step.
 */
( function () {
	'use strict';

	const screen = document.getElementById( 'perfschema-screen' );
	if ( ! screen || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	const apiFetch = window.wp.apiFetch;
	const { __, sprintf } = window.wp.i18n;
	const ns = '/performant-schema/v1';
	const $ = ( selector ) => screen.querySelector( selector );
	const notice = $( '[data-perfschema-notice]' );
	const progress = $( '[data-perfschema-progress]' );
	const checkNow = $( '[data-perfschema-check]' );
	let timer = null;

	function showError( error ) {
		notice.querySelector( 'p' ).textContent =
			( error && error.message ) ||
			__( 'Something went wrong.', 'performant-schema-markup' );
		notice.hidden = false;
	}

	function show( status ) {
		const p = status.progress;
		$( '[data-perfschema-progress-text]' ).textContent = sprintf(
			/* translators: 1: pages checked, 2: pages in the run. */
			__( '%1$d of %2$d pages checked', 'performant-schema-markup' ),
			p.done,
			p.of
		);
		const line = $( '[data-perfschema-progress-line]' );
		line.textContent = status.progress_line || '';
		line.hidden = ! status.progress_line;
		$( '[data-perfschema-header-text]' ).textContent = status.header.text;
		progress.hidden = ! p.running;
		checkNow.disabled = p.running;
	}

	function poll() {
		apiFetch( { path: ns + '/status' } ).then( ( status ) => {
			show( status );
			if ( status.progress.running ) {
				timer = window.setTimeout( poll, 5000 );
			} else {
				window.location.reload();
			}
		}, showError );
	}

	checkNow.addEventListener( 'click', () => {
		notice.hidden = true;
		checkNow.disabled = true;
		apiFetch( { path: ns + '/check', method: 'POST' } ).then(
			() => {
				progress.hidden = false;
				timer = window.setTimeout( poll, 5000 );
			},
			( error ) => {
				checkNow.disabled = false;
				showError( error );
			}
		);
	} );

	$( '[data-perfschema-cancel]' ).addEventListener( 'click', () => {
		window.clearTimeout( timer );
		apiFetch( { path: ns + '/check/cancel', method: 'POST' } ).then(
			() => window.location.reload(),
			showError
		);
	} );

	function checkPage( url, button ) {
		notice.hidden = true;
		button.disabled = true;
		apiFetch( {
			path: ns + '/check/page',
			method: 'POST',
			data: { url },
		} ).then(
			() => window.location.reload(),
			( error ) => {
				button.disabled = false;
				showError( error );
			}
		);
	}

	const pageButton = $( '[data-perfschema-check-page]' );
	if ( pageButton ) {
		pageButton.addEventListener( 'click', () =>
			checkPage(
				$( '[data-perfschema-page-url]' ).value.trim(),
				pageButton
			)
		);
	}

	screen.addEventListener( 'click', ( event ) => {
		const again = event.target.closest( '[data-perfschema-check-again]' );
		if ( again ) {
			checkPage( again.dataset.perfschemaCheckAgain, again );
			return;
		}
		const copy = event.target.closest( '[data-perfschema-copy]' );
		if ( copy ) {
			const text = copy
				.closest( 'td' )
				.querySelector( '[data-perfschema-url]' );
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard
					.writeText( copy.dataset.perfschemaCopy )
					.catch( () => select( text ) );
			} else {
				select( text );
			}
		}
	} );

	function select( element ) {
		const range = document.createRange();
		range.selectNodeContents( element );
		const selection = element.ownerDocument.defaultView.getSelection();
		selection.removeAllRanges();
		selection.addRange( range );
	}

	function post( route, data, button ) {
		notice.hidden = true;
		if ( button ) {
			button.disabled = true;
		}
		return apiFetch( { path: ns + route, method: 'POST', data } ).then(
			() => window.location.reload(),
			( error ) => {
				if ( button ) {
					button.disabled = false;
				}
				showError( error );
			}
		);
	}

	screen.addEventListener( 'click', ( event ) => {
		const route = event.target.closest( '[data-perfschema-route]' );
		if ( route ) {
			post( route.dataset.perfschemaRoute, {}, route );
			return;
		}
		const action = event.target.closest( '[data-perfschema-settings]' );
		if ( action ) {
			post(
				'/settings',
				JSON.parse( action.dataset.perfschemaSettings ),
				action
			);
		}
	} );

	screen.addEventListener( 'change', ( event ) => {
		const target = event.target;
		if ( target.matches( '[data-perfschema-kind]' ) ) {
			post(
				'/settings',
				{
					kinds: {
						[ target.dataset.perfschemaKind ]: target.checked,
					},
				},
				target
			);
		} else if ( target.matches( '[data-perfschema-article-type]' ) ) {
			post(
				'/settings',
				{
					article_types: {
						[ target.dataset.perfschemaArticleType ]: target.value,
					},
				},
				target
			);
		} else if ( target.matches( '[data-perfschema-keep-data]' ) ) {
			apiFetch( {
				path: ns + '/settings',
				method: 'POST',
				data: { keep_data: target.checked },
			} ).catch( showError );
		}
	} );

	const form = $( '[data-perfschema-organization]' );
	if ( form ) {
		organizationForm( form );
	}

	function fieldNote( name, text ) {
		const row = form.querySelector(
			'[data-perfschema-field="' + name + '"]'
		);
		const note = row && row.querySelector( '[data-perfschema-field-note]' );
		if ( note ) {
			note.textContent = text;
			note.hidden = false;
		}
	}

	function organizationForm( element ) {
		const logo = element.querySelector( 'input[name="logo"]' );
		const preview = element.querySelector(
			'[data-perfschema-logo-preview]'
		);
		let frame = null;
		element
			.querySelector( '[data-perfschema-logo]' )
			.addEventListener( 'click', () => {
				if ( ! window.wp.media ) {
					return;
				}
				frame =
					frame ||
					window.wp.media( {
						library: { type: 'image' },
						multiple: false,
					} );
				frame.off( 'select' ).on( 'select', () => {
					const chosen = frame
						.state()
						.get( 'selection' )
						.first()
						.toJSON();
					logo.value = chosen.id;
					preview.src = chosen.url;
					preview.hidden = false;
				} );
				frame.open();
			} );
		element
			.querySelector( '[data-perfschema-logo-remove]' )
			.addEventListener( 'click', () => {
				logo.value = '0';
				preview.hidden = true;
			} );
		element.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			save( element );
		} );
	}

	function save( element ) {
		const button = element.querySelector( '[type="submit"]' );
		const message = element.querySelector(
			'[data-perfschema-org-message]'
		);
		const data = new window.FormData( element );
		const body = { same_as: data.getAll( 'same_as[]' ).filter( Boolean ) };
		data.forEach( ( value, key ) => {
			if ( 'same_as[]' !== key ) {
				body[ key ] = value;
			}
		} );
		element
			.querySelectorAll( '[data-perfschema-field-note]' )
			.forEach( ( note ) => ( note.hidden = true ) );
		message.textContent = '';
		button.disabled = true;
		apiFetch( { path: ns + '/organization', method: 'POST', data: body } )
			.then(
				( answer ) => {
					message.textContent = answer.message || '';
					Object.keys( answer.left_out || {} ).forEach( ( key ) => {
						const name = 'address' === key ? 'street_address' : key;
						if ( 'found' === answer.left_out[ key ] ) {
							fieldNote(
								name,
								__(
									"Not added: this isn't shown on your home page. Add it to the page, for example in the footer, then save again.",
									'performant-schema-markup'
								)
							);
						} else if ( 'held' === answer.left_out[ key ] ) {
							fieldNote(
								name,
								__(
									'Not added yet: it is added after a check finds it on your home page.',
									'performant-schema-markup'
								)
							);
						}
					} );
				},
				( error ) => {
					const field = error && error.data && error.data.field;
					if ( field ) {
						fieldNote(
							field,
							error.message ||
								__(
									'Something went wrong.',
									'performant-schema-markup'
								)
						);
					} else {
						showError( error );
					}
				}
			)
			.finally( () => ( button.disabled = false ) );
	}

	const copyDiagnostics = $( '[data-perfschema-copy-diagnostics]' );
	if ( copyDiagnostics ) {
		copyDiagnostics.hidden = false;
		copyDiagnostics.addEventListener( 'click', () => {
			const box = $( '[data-perfschema-diagnostics]' );
			const note = $( '[data-perfschema-copy-note]' );
			const fallback = () => {
				box.focus();
				box.select();
				note.textContent = __(
					'Selected. Press Ctrl+C (⌘C on a Mac) to copy.',
					'performant-schema-markup'
				);
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( box.value ).then( () => {
					note.textContent = __(
						'Copied.',
						'performant-schema-markup'
					);
				}, fallback );
			} else {
				fallback();
			}
		} );
	}

	if ( ! progress.hidden ) {
		timer = window.setTimeout( poll, 5000 );
	}
} )();
