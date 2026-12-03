/**
 * Btali Dealer Distribution – storefront script.
 * PIN popup, header selector, availability badges and add-to-cart gating.
 * The server is authoritative: this script only improves UX; every rule is re-checked server-side.
 */
( function () {
	'use strict';

	var cfg = window.btaliDD;
	if ( ! cfg ) {
		return;
	}
	var i18n = cfg.i18n || {};
	var state = null;
	var lastTrigger = null;
	var pendingPin = '';
	var DISMISS_KEY = 'btaliPinDismissed';

	function $( sel, ctx ) {
		return ( ctx || document ).querySelector( sel );
	}
	function $$( sel, ctx ) {
		return Array.prototype.slice.call( ( ctx || document ).querySelectorAll( sel ) );
	}
	function storage( action, value ) {
		try {
			if ( action === 'get' ) {
				return window.sessionStorage.getItem( DISMISS_KEY );
			}
			window.sessionStorage.setItem( DISMISS_KEY, value );
		} catch ( e ) {
			return null;
		}
		return null;
	}

	function request( method, path, body, retried ) {
		var headers = { Accept: 'application/json' };
		if ( cfg.wpNonce ) {
			headers[ 'X-WP-Nonce' ] = cfg.wpNonce;
		}
		if ( state && state.nonce ) {
			headers[ 'X-Btali-Nonce' ] = state.nonce;
		}
		if ( body ) {
			headers[ 'Content-Type' ] = 'application/json';
		}
		var url = cfg.restUrl + path + ( path.indexOf( '?' ) === -1 ? '?' : '&' ) + '_=' + Date.now();
		return fetch( url, {
			method: method,
			credentials: 'same-origin',
			headers: headers,
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( function ( res ) {
			return res.json().catch( function () {
				return {};
			} ).then( function ( data ) {
				if ( res.status === 403 && data && data.code === 'btali_bad_nonce' && ! retried ) {
					// Nonce went stale (e.g. cached page). Refresh it and retry once.
					return loadState().then( function () {
						return request( method, path, body, true );
					} );
				}
				return { status: res.status, data: data };
			} );
		} );
	}

	/* ---------- Header / bar ---------- */

	function renderPinDisplays() {
		var pin = state && state.verified ? state.pincode : '';
		$$( '[data-btali-pin-value]' ).forEach( function ( el ) {
			el.textContent = pin || i18n.selectPin;
		} );
		$$( '.btali-pin-trigger' ).forEach( function ( el ) {
			el.classList.toggle( 'has-pin', !! pin );
			el.classList.toggle( 'is-unserviceable', !! pin && ! state.serviceable );
		} );
		$$( '[data-btali-pin-status]' ).forEach( function ( el ) {
			el.textContent = state && state.verified ? state.message : '';
			el.classList.toggle( 'is-error', !! ( state && state.verified && ! state.serviceable ) );
		} );
	}

	function mountBar() {
		var bar = $( '[data-btali-pin-bar]' );
		if ( bar && document.body.firstElementChild !== bar ) {
			document.body.insertBefore( bar, document.body.firstChild );
		}
	}

	/* ---------- Modal ---------- */

	var modal = $( '#btali-pin-modal' );
	var input = modal ? $( '#btali-pin-input', modal ) : null;
	var msg = modal ? $( '#btali-pin-msg', modal ) : null;
	var confirmBox = modal ? $( '[data-btali-confirm]', modal ) : null;

	function setMessage( text, type ) {
		if ( ! msg ) {
			return;
		}
		msg.textContent = text || '';
		msg.className = 'btali-pin-form__msg' + ( type ? ' is-' + type : '' );
	}

	function openModal( message, type ) {
		if ( ! modal ) {
			return;
		}
		lastTrigger = document.activeElement;
		modal.hidden = false;
		document.documentElement.classList.add( 'btali-modal-open' );
		if ( confirmBox ) {
			confirmBox.hidden = true;
		}
		setMessage( message || '', type || '' );
		if ( input ) {
			input.value = state && state.pincode ? state.pincode : '';
			window.setTimeout( function () {
				input.focus();
				input.select();
			}, 30 );
		}
	}

	function closeModal() {
		if ( ! modal || modal.hidden ) {
			return;
		}
		modal.hidden = true;
		document.documentElement.classList.remove( 'btali-modal-open' );
		storage( 'set', '1' );
		if ( lastTrigger && lastTrigger.focus ) {
			lastTrigger.focus();
		}
	}

	function trapFocus( e ) {
		if ( ! modal || modal.hidden ) {
			return;
		}
		if ( e.key === 'Escape' ) {
			closeModal();
			return;
		}
		if ( e.key !== 'Tab' ) {
			return;
		}
		var f = $$( 'button:not([hidden]), input, [href]', modal ).filter( function ( el ) {
			return el.offsetParent !== null;
		} );
		if ( ! f.length ) {
			return;
		}
		var first = f[ 0 ];
		var last = f[ f.length - 1 ];
		if ( e.shiftKey && document.activeElement === first ) {
			last.focus();
			e.preventDefault();
		} else if ( ! e.shiftKey && document.activeElement === last ) {
			first.focus();
			e.preventDefault();
		}
	}

	function submitPin( pin, confirm ) {
		var btn = $( '.btali-pin-form__submit', modal );
		if ( ! /^[1-9][0-9]{5}$/.test( pin ) ) {
			setMessage( i18n.invalid, 'error' );
			return;
		}
		btn.disabled = true;
		btn.classList.add( 'is-loading' );
		setMessage( i18n.verifying, 'info' );
		request( 'POST', 'pincode', { pincode: pin, confirm: !! confirm } )
			.then( function ( r ) {
				var d = r.data || {};
				if ( r.status === 409 && d.code === 'cart_conflict' ) {
					pendingPin = pin;
					setMessage( d.message, 'warning' );
					confirmBox.hidden = false;
					$( '[data-btali-confirm-yes]', modal ).focus();
					return;
				}
				if ( r.status >= 400 ) {
					setMessage( d.message || i18n.networkError, 'error' );
					return;
				}
				state = d;
				renderPinDisplays();
				confirmBox.hidden = true;
				if ( ! d.serviceable ) {
					setMessage( i18n.unavailable, 'error' );
					refreshAvailability();
					return;
				}
				setMessage( d.message + ( d.cart_cleared ? ' ' + i18n.cartCleared : '' ), 'success' );
				storage( 'set', '1' );
				var needsReload = cfg.isCart || cfg.isCheckout || d.cart_cleared;
				window.setTimeout( function () {
					if ( needsReload ) {
						window.location.reload();
						return;
					}
					closeModal();
					refreshAvailability();
					if ( window.jQuery ) {
						window.jQuery( document.body ).trigger( 'wc_fragment_refresh' );
					}
				}, 900 );
			} )
			.catch( function () {
				setMessage( i18n.networkError, 'error' );
			} )
			.then( function () {
				btn.disabled = false;
				btn.classList.remove( 'is-loading' );
			} );
	}

	/* ---------- Availability ---------- */

	var variationStatus = {};

	function applyAvailability( el, item ) {
		var text = $( '.btali-availability__text', el );
		el.className = el.className.replace( /\bis-[a-z_]+\b/g, '' ).trim();
		el.classList.add( 'is-' + item.status );
		var label = item.label;
		if ( typeof item.quantity === 'number' && item.status !== 'out_of_stock' ) {
			label += ' (' + item.quantity + ')';
		}
		text.textContent = label;
		if ( item.status === 'pincode_required' || item.status === 'not_deliverable' ) {
			el.setAttribute( 'role', 'button' );
			el.setAttribute( 'tabindex', '0' );
			el.setAttribute( 'data-btali-open-pin', '' );
		} else {
			el.removeAttribute( 'role' );
			el.removeAttribute( 'tabindex' );
			el.removeAttribute( 'data-btali-open-pin' );
		}
	}

	function refreshAvailability() {
		var els = $$( '[data-btali-availability]' );
		if ( ! els.length ) {
			return;
		}
		var ids = [];
		els.forEach( function ( el ) {
			var id = el.getAttribute( 'data-btali-availability' );
			if ( ids.indexOf( id ) === -1 ) {
				ids.push( id );
			}
		} );
		var chunks = [];
		while ( ids.length ) {
			chunks.push( ids.splice( 0, 100 ) );
		}
		chunks.forEach( function ( chunk ) {
			request( 'GET', 'availability?ids=' + chunk.join( ',' ) ).then( function ( r ) {
				var items = ( r.data && r.data.items ) || {};
				els.forEach( function ( el ) {
					var item = items[ el.getAttribute( 'data-btali-availability' ) ];
					if ( item ) {
						applyAvailability( el, item );
						if ( item.variations ) {
							variationStatus = item.variations;
						}
					}
				} );
			} );
		} );
	}

	/* ---------- Add-to-cart gating ---------- */

	function isAddToCart( el ) {
		return el && el.closest && el.closest( '.add_to_cart_button, .single_add_to_cart_button, button[name="add-to-cart"], .ajax_add_to_cart' );
	}

	function gate( e ) {
		if ( state && state.verified && state.serviceable ) {
			return;
		}
		var target = e.type === 'submit' ? e.target : isAddToCart( e.target );
		if ( ! target ) {
			return;
		}
		if ( e.type === 'submit' && ! ( target.matches && target.matches( 'form.cart' ) ) ) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();
		openModal( state && state.verified ? i18n.unavailable : i18n.needPin, state && state.verified ? 'error' : 'info' );
	}

	/* ---------- Boot ---------- */

	function loadState() {
		return request( 'GET', 'pincode' ).then( function ( r ) {
			if ( r.status === 200 && r.data ) {
				state = r.data;
			}
			return state;
		} );
	}

	function bind() {
		document.addEventListener( 'click', function ( e ) {
			var opener = e.target.closest && e.target.closest( '[data-btali-open-pin]' );
			if ( opener ) {
				e.preventDefault();
				openModal();
				return;
			}
			if ( e.target.closest && e.target.closest( '[data-btali-close]' ) ) {
				e.preventDefault();
				closeModal();
				return;
			}
			gate( e );
		}, true );
		document.addEventListener( 'submit', gate, true );
		document.addEventListener( 'keydown', function ( e ) {
			trapFocus( e );
			if ( ( e.key === 'Enter' || e.key === ' ' ) && e.target.hasAttribute && e.target.hasAttribute( 'data-btali-open-pin' ) && e.target.tagName !== 'BUTTON' ) {
				e.preventDefault();
				openModal();
			}
		} );
		if ( modal ) {
			$( '[data-btali-pin-form]', modal ).addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				submitPin( input.value.trim(), false );
			} );
			input.addEventListener( 'input', function () {
				var v = input.value.replace( /\D+/g, '' ).slice( 0, 6 );
				if ( v !== input.value ) {
					input.value = v;
				}
				if ( confirmBox ) {
					confirmBox.hidden = true;
				}
			} );
			$( '[data-btali-confirm-yes]', modal ).addEventListener( 'click', function () {
				submitPin( pendingPin, true );
			} );
			$( '[data-btali-confirm-no]', modal ).addEventListener( 'click', function () {
				confirmBox.hidden = true;
				closeModal();
			} );
		}
		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'found_variation', 'form.variations_form', function ( ev, variation ) {
				var st = variationStatus[ variation.variation_id ];
				var el = $( '.btali-availability--single' );
				if ( st && el ) {
					applyAvailability( el, { status: st, label: ( cfg.labels || {} )[ st ] || st } );
				}
			} );
		}
	}

	function boot() {
		mountBar();
		bind();
		// Paint instantly from the display-only cookie, then confirm with the server.
		var m = document.cookie.match( /(?:^|; )btali_dd_pin_display=(\d{6})/ );
		if ( m ) {
			state = { pincode: m[ 1 ], verified: true, serviceable: true, message: '' };
			renderPinDisplays();
		}
		loadState().then( function () {
			renderPinDisplays();
			refreshAvailability();
			if ( cfg.popupEnabled && ( ! state || ! state.verified ) && ! storage( 'get' ) ) {
				openModal();
			}
		} ).catch( function () {} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
