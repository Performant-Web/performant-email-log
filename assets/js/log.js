/* eslint-disable no-alert -- The issue asks for a plain window.confirm. */
/* The Log tab's Delete actions (SPEC §8 F4). wp.apiFetch sends the REST nonce. */
( function ( wp, document ) {
	const { __, sprintf } = wp.i18n;
	const base = '/performant-email-log/v1/emails';

	function done( promise ) {
		promise
			.then( function () {
				window.location.reload();
			} )
			.catch( function ( error ) {
				window.alert(
					error && error.message
						? error.message
						: __(
								'The email could not be deleted.',
								'performant-email-log'
							)
				);
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		const link = event.target.closest( 'a.perfmail-delete' );
		if ( ! link ) {
			return;
		}
		event.preventDefault();
		if (
			window.confirm(
				__(
					"Delete this email from the log? This can't be undone.",
					'performant-email-log'
				)
			)
		) {
			done(
				wp.apiFetch( {
					path: base + '/' + link.dataset.id,
					method: 'DELETE',
				} )
			);
		}
	} );

	// SPEC §8 F6: the confirmation names every address the email goes to again.
	function resendQuestion( link ) {
		const parts = [
			__( 'Send this email again?', 'performant-email-log' ),
		];
		if ( link.dataset.to ) {
			parts.push(
				sprintf(
					/* translators: %s: the addresses. */
					__( 'To: %s.', 'performant-email-log' ),
					link.dataset.to
				)
			);
		}
		if ( link.dataset.cc ) {
			parts.push(
				sprintf(
					/* translators: %s: the addresses. */
					__( 'Cc: %s.', 'performant-email-log' ),
					link.dataset.cc
				)
			);
		}
		if ( link.dataset.bcc ) {
			parts.push(
				sprintf(
					/* translators: %s: the addresses. */
					__( 'Bcc: %s.', 'performant-email-log' ),
					link.dataset.bcc
				)
			);
		}
		return parts.join( ' ' );
	}

	function resendAnswer( link, text, id ) {
		const region = document.querySelector( '.perfmail-resend-result' );
		if ( ! region ) {
			// On the list: say what happened, then show the new row at the top.
			window.alert( text );
			window.location.reload();
			return;
		}
		region.textContent = text;
		if ( id ) {
			const view = document.createElement( 'a' );
			view.href = link.dataset.view.replace( /email=0$/, 'email=' + id );
			view.textContent = __(
				'View the new email',
				'performant-email-log'
			);
			region.appendChild( document.createTextNode( ' ' ) );
			region.appendChild( view );
		}
	}

	document.addEventListener( 'click', function ( event ) {
		const link = event.target.closest( 'a.perfmail-resend' );
		if ( ! link ) {
			return;
		}
		event.preventDefault();
		if ( ! window.confirm( resendQuestion( link ) ) ) {
			return;
		}
		wp.apiFetch( {
			path: base + '/' + link.dataset.id + '/resend',
			method: 'POST',
		} )
			.then( function ( answer ) {
				resendAnswer(
					link,
					answer.message,
					answer.logged ? answer.id : 0
				);
			} )
			.catch( function ( error ) {
				resendAnswer(
					link,
					error && error.message
						? error.message
						: __(
								'The email could not be sent again.',
								'performant-email-log'
							)
				);
			} );
	} );

	const testForm = document.getElementById( 'perfmail-test' );
	if ( testForm ) {
		const result = document.getElementById( 'perfmail-test-result' );
		const show = function ( text, id ) {
			result.textContent = text;
			if ( id ) {
				const link = document.createElement( 'a' );
				link.href = testForm.dataset.view.replace(
					/email=0$/,
					'email=' + id
				);
				link.textContent = __(
					'View this email',
					'performant-email-log'
				);
				result.appendChild( document.createTextNode( ' ' ) );
				result.appendChild( link );
			}
		};
		testForm.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			const button = testForm.querySelector( 'button' );
			button.disabled = true;
			wp.apiFetch( {
				path: '/performant-email-log/v1/test',
				method: 'POST',
				data: { to: testForm.elements.to.value },
			} )
				.then( function ( answer ) {
					show( answer.message, answer.logged ? answer.id : 0 );
				} )
				.catch( function ( error ) {
					show(
						error && error.message
							? error.message
							: __(
									'The test email could not be sent.',
									'performant-email-log'
								)
					);
				} )
				.finally( function () {
					button.disabled = false;
				} );
		} );
	}

	/* The first-visit card (SPEC §8 F7): Save sends both switches, No thanks only offer_done. Either reloads the page without it. */
	function answerCard( form, data ) {
		form.querySelectorAll( 'button' ).forEach( function ( button ) {
			button.disabled = true;
		} );
		wp.apiFetch( {
			path: '/performant-email-log/v1/settings',
			method: 'POST',
			data: Object.assign( { offer_done: true }, data ),
		} )
			.then( function () {
				window.location.reload();
			} )
			.catch( function ( error ) {
				const div = document.createElement( 'div' );
				const p = document.createElement( 'p' );
				div.className = 'notice notice-error inline';
				p.textContent =
					error && error.message
						? error.message
						: __(
								'The settings could not be saved.',
								'performant-email-log'
							);
				div.appendChild( p );
				document
					.getElementById( 'perfmail-offer-result' )
					.replaceChildren( div );
				form.querySelectorAll( 'button' ).forEach( function ( button ) {
					button.disabled = false;
				} );
			} );
	}

	document.addEventListener( 'submit', function ( event ) {
		const form = event.target;
		if ( 'perfmail-offer' !== form.id ) {
			return;
		}
		event.preventDefault();
		answerCard( form, {
			store_bodies: form.store_bodies.checked,
			alert_email: form.alert_email.checked,
			alert_address: form.alert_address.value,
		} );
	} );

	document.addEventListener( 'click', function ( event ) {
		if ( ! event.target.classList.contains( 'perfmail-offer-no' ) ) {
			return;
		}
		answerCard( document.getElementById( 'perfmail-offer' ), {} );
	} );

	// The foot of both tabs (SPEC §8 F10): the Keep switch saves at once; Copy puts the diagnostics block on the clipboard.
	const keep = document.getElementById( 'perfmail-keep-data' );
	if ( keep ) {
		keep.addEventListener( 'change', function () {
			const result = document.getElementById(
				'perfmail-keep-data-result'
			);
			wp.apiFetch( {
				path: '/performant-email-log/v1/settings',
				method: 'POST',
				data: { keep_data: keep.checked },
			} )
				.then( function () {
					result.textContent = __( 'Saved.', 'performant-email-log' );
				} )
				.catch( function ( error ) {
					keep.checked = ! keep.checked;
					result.textContent =
						error && error.message
							? error.message
							: __( 'Not saved.', 'performant-email-log' );
				} );
		} );
	}

	const copy = document.getElementById( 'perfmail-copy-diagnostics' );
	if ( copy && window.navigator.clipboard ) {
		copy.hidden = false;
		copy.addEventListener( 'click', function () {
			const result = document.getElementById( 'perfmail-copy-result' );
			window.navigator.clipboard
				.writeText(
					document.getElementById( 'perfmail-diagnostics' ).value
				)
				.then( function () {
					result.textContent = __(
						'Copied.',
						'performant-email-log'
					);
				} )
				.catch( function () {
					result.textContent = __(
						'Select the text and copy it.',
						'performant-email-log'
					);
				} );
		} );
	}

	const form = document.getElementById( 'perfmail-list' );
	if ( ! form ) {
		return;
	}
	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		const data = new window.FormData( form );
		if (
			'delete' !== data.get( 'action' ) &&
			'delete' !== data.get( 'action2' )
		) {
			return;
		}
		const ids = data.getAll( 'ids[]' ).map( Number );
		if ( ! ids.length ) {
			return;
		}
		const message =
			1 === ids.length
				? __(
						"Delete this email from the log? This can't be undone.",
						'performant-email-log'
					)
				: sprintf(
						/* translators: %d: how many emails. */
						__(
							"Delete these %d emails from the log? This can't be undone.",
							'performant-email-log'
						),
						ids.length
					);
		if ( window.confirm( message ) ) {
			done(
				wp.apiFetch( {
					path: base + '/delete',
					method: 'POST',
					data: { ids },
				} )
			);
		}
	} );
} )( window.wp, document );
