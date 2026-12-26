/**
 * Tools → Schema Markup, the organisation form (SPEC §8 F6): the logo picker, the field notes and the save.
 * Kept apart from screen.js so each file stays under the size limit; it loads on our screen only.
 */
( function () {
	'use strict';

	const form = document.querySelector( '[data-perfschema-organization]' );
	if ( ! form || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	const apiFetch = window.wp.apiFetch;
	const { __ } = window.wp.i18n;
	const ns = '/performant-schema/v1';
	// The same box as the screen's, so a failed save reads the same as any other failure.
	const notice = document.querySelector(
		'#perfschema-screen [data-perfschema-notice]'
	);

	function showError( error ) {
		notice.querySelector( 'p' ).textContent =
			( error && error.message ) ||
			__( 'Something went wrong.', 'performant-schema-markup' );
		notice.hidden = false;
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

	function wireLogo() {
		const logo = form.querySelector( 'input[name="logo"]' );
		const preview = form.querySelector( '[data-perfschema-logo-preview]' );
		let frame = null;
		form.querySelector( '[data-perfschema-logo]' ).addEventListener(
			'click',
			() => {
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
			}
		);
		form.querySelector( '[data-perfschema-logo-remove]' ).addEventListener(
			'click',
			() => {
				logo.value = '0';
				preview.hidden = true;
			}
		);
	}

	function save() {
		const button = form.querySelector( '[type="submit"]' );
		const message = form.querySelector( '[data-perfschema-org-message]' );
		const data = new window.FormData( form );
		const body = {
			same_as: data.getAll( 'same_as[]' ).filter( Boolean ),
			opening_hours: Array.from(
				form.querySelectorAll( '[data-perfschema-hours-row]' )
			).map( ( row ) => ( {
				days: Array.from(
					row.querySelectorAll( 'input[type="checkbox"]:checked' )
				).map( ( box ) => box.value ),
				opens: row.querySelector( '[data-perfschema-opens]' ).value,
				closes: row.querySelector( '[data-perfschema-closes]' ).value,
			} ) ),
		};
		data.forEach( ( value, key ) => {
			if ( 'same_as[]' !== key && ! key.startsWith( 'hours' ) ) {
				body[ key ] = value;
			}
		} );
		form.querySelectorAll( '[data-perfschema-field-note]' ).forEach(
			( note ) => ( note.hidden = true )
		);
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

	wireLogo();
	form.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		save();
	} );
} )();
