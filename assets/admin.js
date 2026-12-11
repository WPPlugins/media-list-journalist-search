/* Media List Journalist Search: unlock one email from the results table (uses 1 export unless already unlocked). */
( function () {
	'use strict';
	if ( ! window.mljsUnlock ) {
		return;
	}
	var cfg = window.mljsUnlock;

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.mljs-unlock' ) : null;
		if ( ! btn || btn.disabled ) {
			return;
		}
		var card = btn.closest( '.mljs-card' );
		var left = card ? parseInt( card.getAttribute( 'data-exports-left' ), 10 ) || 0 : 0;
		var cell = btn.parentNode;
		if ( left <= 0 ) {
			showError( cell, cfg.none, 'https://medialist.com/dashboard/billing' );
			return;
		}
		if ( ! window.confirm( cfg.confirm.replace( '%d', String( left ) ) ) ) {
			return;
		}
		var label = btn.textContent;
		btn.disabled = true;
		btn.textContent = cfg.busy;

		var body = new FormData();
		body.append( 'action', 'mljs_unlock' );
		body.append( '_ajax_nonce', cfg.nonce );
		body.append( 'id', btn.getAttribute( 'data-id' ) );

		fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( res && res.success && res.data && res.data.email ) {
					var a = document.createElement( 'a' );
					a.className = 'mljs-mail';
					a.href = 'mailto:' + res.data.email;
					a.textContent = res.data.email;
					cell.textContent = '';
					cell.appendChild( a );
					if ( card && null !== res.data.exportsLeft ) {
						card.setAttribute( 'data-exports-left', String( res.data.exportsLeft ) );
					}
					return;
				}
				var e2 = new Error( res && res.data && res.data.message ? res.data.message : cfg.failed );
				e2.billing = res && res.data ? res.data.billing : '';
				throw e2;
			} )
			.catch( function ( err ) {
				btn.disabled = false;
				btn.textContent = label;
				showError( cell, err && err.message ? err.message : cfg.failed, err && err.billing ? err.billing : '' );
			} );
	} );

	function showError( cell, text, billing ) {
		var msg = cell.querySelector( '.mljs-unlock-err' ) || document.createElement( 'span' );
		msg.className = 'mljs-unlock-err';
		msg.setAttribute( 'role', 'alert' );
		msg.textContent = text + ' ';
		if ( billing ) {
			var a = document.createElement( 'a' );
			a.href = billing;
			a.target = '_blank';
			a.rel = 'noopener';
			a.textContent = cfg.billing;
			msg.appendChild( a );
		}
		cell.appendChild( msg );
	}
}() );
