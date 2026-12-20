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
