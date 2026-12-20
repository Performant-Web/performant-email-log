/* The Settings tab's Save (SPEC §8 F8, F10). wp.apiFetch sends the REST nonce. */
( function ( wp, document ) {
	const { __ } = wp.i18n;

	function notice( type, text ) {
		const box = document.getElementById( 'perfmail-settings-notice' );
		const div = document.createElement( 'div' );
		const p = document.createElement( 'p' );
		div.className = 'notice inline notice-' + type;
		p.textContent = text;
		div.appendChild( p );
		box.replaceChildren( div );
	}

	document.addEventListener( 'submit', function ( event ) {
		const form = event.target;
		if ( 'perfmail-settings' !== form.id ) {
			return;
		}
		event.preventDefault();
		const button = form.querySelector( '[type="submit"]' );
		button.disabled = true;
		wp.apiFetch( {
			path: '/performant-email-log/v1/settings',
			method: 'POST',
			data: {
				retention_days: parseInt( form.retention_days.value, 10 ),
			},
		} )
			.then( function () {
				notice(
					'success',
					__( 'Settings saved.', 'performant-email-log' )
				);
			} )
			.catch( function ( error ) {
				notice(
					'error',
					error && error.message
						? error.message
						: __(
								'The settings could not be saved.',
								'performant-email-log'
							)
				);
			} )
			.finally( function () {
				button.disabled = false;
			} );
	} );
} )( window.wp, document );
