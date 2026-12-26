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
		} else if ( target.matches( '[data-perfschema-check-archives]' ) ) {
			post( '/settings', { check_archives: target.checked }, target );
		} else if ( target.matches( '[data-perfschema-keep-data]' ) ) {
			keepData( target );
		}
	} );

	// The box shows what is saved: while the request runs it is disabled, and on failure it goes back.
	function keepData( box ) {
		notice.hidden = true;
		box.disabled = true;
		apiFetch( {
			path: ns + '/settings',
			method: 'POST',
			data: { keep_data: box.checked },
		} )
			.catch( ( error ) => {
				box.checked = ! box.checked;
				showError( error );
			} )
			.finally( () => ( box.disabled = false ) );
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
