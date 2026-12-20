/* The Settings tab's Save (SPEC §8 F8, F10). wp.apiFetch sends the REST nonce. */
( function ( wp, document ) {
	const { __, _n, sprintf } = wp.i18n;
	const POLL_MS = 3000;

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
				store_bodies: form.store_bodies.checked,
				alert_email: form.alert_email.checked,
				alert_address: form.alert_address.value,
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

	/* Delete stored messages and Empty the log (SPEC §8 F8): confirm, start, show progress, Cancel. */
	function confirmText( what, rows ) {
		if ( 'all' === what ) {
			return sprintf(
				/* translators: %d: how many emails are logged. */
				_n(
					"Delete %d logged email? This can't be undone.",
					"Delete all %d logged emails? This can't be undone.",
					rows,
					'performant-email-log'
				),
				rows
			);
		}
		return sprintf(
			/* translators: %d: how many emails have stored content. */
			_n(
				"Delete the stored content of %d email? The email stays in the log. This can't be undone.",
				"Delete the stored content of %d emails? The emails stay in the log. This can't be undone.",
				rows,
				'performant-email-log'
			),
			rows
		);
	}

	function purgeBox() {
		return document.getElementById( 'perfmail-purge' );
	}

	function setButtons( disabled ) {
		document
			.querySelectorAll( '.perfmail-purge' )
			.forEach( function ( button ) {
				button.disabled =
					disabled || '0' === button.getAttribute( 'data-rows' );
			} );
	}

	function showProgress( job ) {
		const div = document.createElement( 'div' );
		const p = document.createElement( 'p' );
		const bar = document.createElement( 'progress' );
		const cancel = document.createElement( 'button' );
		div.className = 'notice notice-info inline';
		p.textContent =
			sprintf(
				/* translators: 1: rows done, 2: rows in all. */
				__( '%1$d of %2$d rows done', 'performant-email-log' ),
				job.done,
				job.total
			) + ' ';
		bar.max = Math.max( job.total, 1 );
		bar.value = job.done;
		cancel.type = 'button';
		cancel.className = 'button perfmail-purge-cancel';
		cancel.textContent = __( 'Cancel', 'performant-email-log' );
		p.appendChild( bar );
		p.appendChild( document.createTextNode( ' ' ) );
		p.appendChild( cancel );
		div.appendChild( p );
		purgeBox().replaceChildren( div );
	}

	function showEnd( last, cancelled ) {
		const div = document.createElement( 'div' );
		const p = document.createElement( 'p' );
		div.className = 'notice notice-success inline';
		p.textContent = cancelled
			? sprintf(
					/* translators: 1: rows changed, 2: rows in all. */
					__(
						'Stopped. %1$d of %2$d rows were changed.',
						'performant-email-log'
					),
					last.done,
					last.total
				)
			: __( 'Done.', 'performant-email-log' );
		div.appendChild( p );
		purgeBox().replaceChildren( div );
	}

	let last = null;
	let cancelled = false;

	function poll() {
		wp.apiFetch( { path: '/performant-email-log/v1/status' } )
			.then( function ( status ) {
				if ( status.job ) {
					last = status.job;
					showProgress( status.job );
					window.setTimeout( poll, POLL_MS );
					return;
				}
				showEnd( last || { done: 0, total: 0 }, cancelled );
				// The page's counts (the buttons, the header) reload.
				window.setTimeout( function () {
					window.location.reload();
				}, POLL_MS );
			} )
			.catch( function () {
				window.setTimeout( poll, POLL_MS );
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		const button = event.target;
		if ( button.classList.contains( 'perfmail-purge-cancel' ) ) {
			button.disabled = true;
			cancelled = true;
			wp.apiFetch( {
				path: '/performant-email-log/v1/jobs/cancel',
				method: 'POST',
			} );
			return;
		}
		if ( ! button.classList.contains( 'perfmail-purge' ) ) {
			return;
		}
		const what = button.getAttribute( 'data-what' );
		const rows = parseInt( button.getAttribute( 'data-rows' ), 10 );
		// eslint-disable-next-line no-alert -- design-guidance 15: a native confirmation.
		if ( ! window.confirm( confirmText( what, rows ) ) ) {
			return;
		}
		setButtons( true );
		cancelled = false;
		wp.apiFetch( {
			path: '/performant-email-log/v1/purge',
			method: 'POST',
			data: { what },
		} )
			.then( function ( started ) {
				last = { what, done: 0, total: started.total };
				showProgress( last );
				window.setTimeout( poll, POLL_MS );
			} )
			.catch( function ( error ) {
				setButtons( false );
				notice(
					'error',
					error && error.message
						? error.message
						: __(
								'The deletion could not start.',
								'performant-email-log'
							)
				);
			} );
	} );

	if ( purgeBox() && '' !== purgeBox().getAttribute( 'data-running' ) ) {
		setButtons( true );
		poll();
	}
} )( window.wp, document );
