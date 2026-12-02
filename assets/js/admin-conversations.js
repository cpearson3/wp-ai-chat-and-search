/* global wpAiSearchConversations */

( function () {
	const viewer = document.querySelector( '[data-conversation-viewer]' );
	if ( ! viewer || typeof wpAiSearchConversations === 'undefined' ) {
		return;
	}

	const config = wpAiSearchConversations;
	const detail = viewer.querySelector( '#wp-ai-search-conversation-detail' );
	const content = detail.querySelector( '[data-conversation-content]' );
	const status = detail.querySelector( '[data-conversation-status]' );
	const empty = detail.querySelector( 'template' );
	let pending;

	function selectLink( id ) {
		viewer
			.querySelectorAll( '[data-conversation-id]' )
			.forEach( ( link ) => {
				const selected = link.dataset.conversationId === id;
				link.classList.toggle( 'is-selected', selected );
				if ( selected ) {
					link.setAttribute( 'aria-current', 'true' );
				} else {
					link.removeAttribute( 'aria-current' );
				}
			} );
	}

	function announce( message, showInPane ) {
		status.textContent = message;
		status.classList.toggle( 'screen-reader-text', ! showInPane );
		status.classList.toggle( 'wp-ai-search-empty-admin-state', showInPane );
	}

	async function load( url, reveal ) {
		pending?.abort();
		const id = url.searchParams.get( 'conversation_id' );
		selectLink( id );
		content.replaceChildren();
		if ( ! id ) {
			content.replaceChildren( empty.content.cloneNode( true ) );
			content.removeAttribute( 'aria-busy' );
			announce( '', false );
			return;
		}

		const request = new window.AbortController();
		pending = request;
		content.setAttribute( 'aria-busy', 'true' );
		announce( config.loading, true );
		if ( reveal && window.matchMedia( '(max-width: 960px)' ).matches ) {
			detail.focus( { preventScroll: true } );
			detail.scrollIntoView( { block: 'nearest' } );
		}

		let message = config.error;
		try {
			const response = await window.fetch( config.url, {
				method: 'POST',
				credentials: 'same-origin',
				body: new window.URLSearchParams( {
					action: 'wp_ai_search_view_conversation',
					conversation_id: id,
					nonce: config.nonce,
				} ),
				signal: request.signal,
			} );
			if ( response.status === 404 ) {
				message = config.missing;
			}
			const result = response.ok ? await response.json() : null;
			if ( ! request.signal.aborted ) {
				if ( result?.success && typeof result.data === 'string' ) {
					// The admin-only response uses the same escaped PHP template as a direct link.
					content.innerHTML = result.data;
					announce( config.loaded, false );
				} else {
					announce( message, true );
				}
			}
		} catch {
			if ( ! request.signal.aborted ) {
				announce( message, true );
			}
		} finally {
			if ( ! request.signal.aborted ) {
				content.removeAttribute( 'aria-busy' );
				pending = null;
			}
		}
	}

	viewer.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( '[data-conversation-id]' );
		if (
			! link ||
			event.defaultPrevented ||
			event.button !== 0 ||
			event.metaKey ||
			event.ctrlKey ||
			event.shiftKey ||
			event.altKey
		) {
			return;
		}

		event.preventDefault();
		const url = new URL( link.href );
		if ( window.location.href !== url.href ) {
			window.history.pushState( null, '', url );
		}
		load( url, true );
	} );

	window.addEventListener( 'popstate', () => {
		load( new URL( window.location.href ), false );
	} );
} )();
