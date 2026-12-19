/* SiteReins admin screens. */
( function () {
	'use strict';

	var data = window.sitereinsAdmin || {};
	var i18n = data.i18n || {};

	// Copy buttons.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.sitereins-copy' );
		if ( ! button ) {
			return;
		}
		var code = button.parentNode.querySelector( 'code' );
		if ( ! code || ! navigator.clipboard ) {
			return;
		}
		navigator.clipboard.writeText( code.textContent ).then( function () {
			var label = button.textContent;
			button.textContent = i18n.copied || 'Copied';
			setTimeout( function () {
				button.textContent = label;
			}, 1500 );
		} );
	} );

	// Client tabs.
	document.querySelectorAll( '[data-sitereins-tabs]' ).forEach( function ( box ) {
		var tabs = box.querySelectorAll( '.sitereins-client-tab' );
		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				tabs.forEach( function ( other ) {
					var active = other === tab;
					other.classList.toggle( 'is-active', active );
					other.setAttribute( 'aria-selected', active ? 'true' : 'false' );
					var panel = box.querySelector( '#' + other.getAttribute( 'aria-controls' ) );
					if ( panel ) {
						panel.hidden = ! active;
					}
				} );
			} );
		} );
	} );

	// Permission presets.
	document.querySelectorAll( '[data-sitereins-preset]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var preset = ( data.presets || {} )[ button.getAttribute( 'data-sitereins-preset' ) ];
			if ( ! preset ) {
				return;
			}
			document.querySelectorAll( 'input[data-sitereins-area]' ).forEach( function ( box ) {
				var levels = preset.access[ box.getAttribute( 'data-sitereins-area' ) ] || [];
				box.checked = levels.indexOf( box.value ) !== -1;
			} );
		} );
	} );

	// Confirm dangerous forms.
	document.querySelectorAll( 'form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );

	// Connection check: a probe key must come back as "invalid_token".
	// "missing_token" means the server stripped the Authorization header.
	var check = document.getElementById( 'sitereins-check' );
	var out = document.getElementById( 'sitereins-check-result' );
	if ( check && out ) {
		check.addEventListener( 'click', function () {
			out.className = 'sitereins-check-result';
			out.textContent = i18n.checking || '…';
			fetch( data.endpoint, {
				method: 'POST',
				credentials: 'omit',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json, text/event-stream',
					Authorization: 'Bearer sitereins-connection-check-000000',
				},
				body: JSON.stringify( { jsonrpc: '2.0', id: 1, method: 'ping' } ),
			} )
				.then( function ( response ) {
					return response.json().catch( function () {
						return {};
					} ).then( function ( body ) {
						return { status: response.status, body: body };
					} );
				} )
				.then( function ( result ) {
					if ( 401 === result.status && 'invalid_token' === result.body.error ) {
						out.classList.add( 'is-ok' );
						out.textContent = i18n.ok;
					} else if ( 401 === result.status && 'missing_token' === result.body.error ) {
						out.classList.add( 'is-warn' );
						out.textContent = i18n.stripped;
					} else if ( 503 === result.status ) {
						out.classList.add( 'is-warn' );
						out.textContent = i18n.off;
					} else {
						out.classList.add( 'is-error' );
						out.textContent = ( i18n.failed || '' ) + ' ' + result.status;
					}
				} )
				.catch( function ( error ) {
					out.classList.add( 'is-error' );
					out.textContent = ( i18n.failed || '' ) + ' ' + error.message;
				} );
		} );
	}
} )();
