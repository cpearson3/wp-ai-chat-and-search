import {
	createRoot,
	render,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';

const STORAGE_KEY = 'wpAiSearchConversation.v2';
const VISITOR_TOKEN_KEY = 'wpAiSearchVisitorToken.v1';

const config = window.wpAiSearchConfig || {};

function apiFetch( pathOrUrl, options = {} ) {
	const headers = {
		'Content-Type': 'application/json',
		'X-WP-Nonce': config.nonce || '',
		...visitorHeader(),
		...( options.headers || {} ),
	};

	return window
		.fetch( pathOrUrl, {
			credentials: 'same-origin',
			...options,
			headers,
		} )
		.then( async ( response ) => {
			const text = await response.text();
			const data = text ? JSON.parse( text ) : null;

			if ( ! response.ok ) {
				throw new Error( data?.message || 'Request failed.' );
			}

			return data;
		} );
}

function visitorHeader() {
	const token = window.localStorage.getItem( VISITOR_TOKEN_KEY );
	return token ? { 'X-WP-AI-Search-Visitor': token } : {};
}

function rememberVisitorToken( token ) {
	if ( token ) {
		window.localStorage.setItem( VISITOR_TOKEN_KEY, token );
	}
}

function saveCache( conversationId, messages ) {
	window.localStorage.setItem(
		STORAGE_KEY,
		JSON.stringify( {
			conversationId,
			messages,
			savedAt: Date.now(),
		} )
	);
}

function loadCache() {
	try {
		return JSON.parse( window.localStorage.getItem( STORAGE_KEY ) || '{}' );
	} catch ( error ) {
		return {};
	}
}

function clearCache() {
	window.localStorage.removeItem( STORAGE_KEY );
}

function makeMessage( role, content, extras = {} ) {
	return {
		id:
			extras.id ||
			`local-${ Date.now() }-${ Math.random()
				.toString( 16 )
				.slice( 2 ) }`,
		role,
		content,
		query: extras.query || '',
		sources: extras.sources || [],
		products: extras.products || [],
		status: extras.status || 'complete',
		phase: extras.phase || '',
		createdAt: extras.createdAt || new Date().toISOString(),
	};
}

function normalizeServerMessage( message ) {
	return makeMessage( message.role, message.content, {
		id: message.id,
		query: message.query,
		sources: message.sources,
		products: message.products,
		status: message.status,
		createdAt: message.created_at,
	} );
}

function restoreCachedMarkdown( message, cachedById ) {
	const cached = cachedById.get( String( message.id ) );
	if (
		! cached?.content ||
		cached.role !== message.role ||
		collapseMarkdownText( cached.content ) !== message.content
	) {
		return message;
	}

	return {
		...message,
		content: cached.content,
		sources: message.sources?.length ? message.sources : cached.sources,
		products: message.products?.length ? message.products : cached.products,
	};
}

function collapseMarkdownText( text ) {
	return String( text || '' )
		.replace( /<[^>]*>/g, '' )
		.replace( /\s+/g, ' ' )
		.trim();
}

function ChatApp( { root } ) {
	const mode = root.dataset.mode || 'modal';
	const title = root.dataset.title || config.defaultTitle || 'Ask this site';
	const placeholder =
		root.dataset.placeholder ||
		config.defaultPlaceholder ||
		'Ask anything about this site...';
	const rootTaxonomyId = parsePositiveInt( root.dataset.taxonomyId );
	const showCommonQuestions = root.dataset.showCommonQuestions !== '0';
	const commonQuestions = showCommonQuestions
		? config.commonQuestions || []
		: [];
	const [ isOpen, setIsOpen ] = useState( mode === 'embedded' );
	const [ activeTaxonomyId, setActiveTaxonomyId ] =
		useState( rootTaxonomyId );
	const [ conversationId, setConversationId ] = useState( null );
	const [ messages, setMessages ] = useState( [] );
	const [ input, setInput ] = useState( '' );
	const [ isSending, setIsSending ] = useState( false );
	const [ error, setError ] = useState( '' );
	const listRef = useRef( null );
	const submitQueryRef = useRef( null );

	useEffect( () => {
		const cached = loadCache();
		if ( cached.conversationId ) {
			const cachedMessages = Array.isArray( cached.messages )
				? cached.messages
				: [];
			setConversationId( cached.conversationId );
			setMessages( cachedMessages );
			hydrateConversation( cached.conversationId, cachedMessages );
		}

		const openHandler = ( event ) => {
			setIsOpen( true );
			const nextTaxonomyId =
				parsePositiveInt( event.detail?.taxonomyId ) || rootTaxonomyId;
			setActiveTaxonomyId( nextTaxonomyId );
			const query = event.detail?.query || '';
			if ( query ) {
				window.setTimeout(
					() => submitQueryRef.current?.( query, nextTaxonomyId ),
					50
				);
			}
		};

		window.addEventListener( 'wp-ai-search:open', openHandler );
		return () =>
			window.removeEventListener( 'wp-ai-search:open', openHandler );
	}, [ rootTaxonomyId ] );

	useEffect( () => {
		if ( conversationId ) {
			saveCache( conversationId, messages );
		}
	}, [ conversationId, messages ] );

	useEffect( () => {
		if ( listRef.current ) {
			listRef.current.scrollTop = listRef.current.scrollHeight;
		}
	}, [ messages, isOpen ] );

	useEffect( () => {
		if ( mode !== 'modal' ) {
			return undefined;
		}

		const modal = root.closest( '.wp-ai-search-modal' );
		modal?.classList.toggle( 'active', isOpen );

		return () => modal?.classList.remove( 'active' );
	}, [ isOpen, mode, root ] );

	useEffect( () => {
		submitQueryRef.current = submitQuery;
	} );

	async function ensureConversation() {
		if ( conversationId ) {
			return conversationId;
		}

		const created = await apiFetch( config.conversations_url, {
			method: 'POST',
			body: JSON.stringify( { title: input } ),
		} );

		rememberVisitorToken( created.visitor_token );
		const id = created.conversation?.id;
		setConversationId( id );
		return id;
	}

	async function hydrateConversation( id, cachedMessages = [] ) {
		try {
			const cachedById = new Map(
				cachedMessages
					.filter( ( message ) => message?.id )
					.map( ( message ) => [ String( message.id ), message ] )
			);
			const conversation = await apiFetch(
				`${ config.conversations_url }/${ id }`
			);
			const serverMessages = ( conversation.messages || [] ).map(
				normalizeServerMessage
			);
			setMessages(
				serverMessages.map( ( message ) =>
					restoreCachedMarkdown( message, cachedById )
				)
			);
		} catch ( requestError ) {
			// Keep local cache if the visitor token changed or the server history is unavailable.
		}
	}

	async function submitQuery( rawQuery, taxonomyIdOverride = null ) {
		const query = String( rawQuery || input ).trim();
		if ( ! query || isSending ) {
			return;
		}
		const requestTaxonomyId =
			taxonomyIdOverride === null
				? activeTaxonomyId
				: parsePositiveInt( taxonomyIdOverride );

		setInput( '' );
		setError( '' );
		setIsSending( true );

		const userMessage = makeMessage( 'user', query, { query } );
		const pendingMessage = makeMessage( 'assistant', '', {
			status: 'pending',
			phase: 'Analyzing your question...',
		} );

		setMessages( ( current ) => [
			...current,
			userMessage,
			pendingMessage,
		] );

		try {
			const id = await ensureConversation();
			await performSearch(
				query,
				id,
				pendingMessage.id,
				requestTaxonomyId
			);
		} catch ( requestError ) {
			replaceMessage(
				pendingMessage.id,
				makeMessage( 'assistant', requestError.message, {
					status: 'error',
				} )
			);
			setError( requestError.message );
		} finally {
			setIsSending( false );
		}
	}

	function replaceMessage( messageId, nextMessage ) {
		setMessages( ( current ) =>
			current.map( ( message ) =>
				message.id === messageId ? nextMessage : message
			)
		);
	}

	function updatePhase( messageId, phase ) {
		setMessages( ( current ) =>
			current.map( ( message ) =>
				message.id === messageId
					? { ...message, phase, status: 'pending' }
					: message
			)
		);
	}

	async function performSearch( query, id, pendingId, taxonomyId ) {
		if ( typeof window.EventSource === 'undefined' ) {
			return performFallbackSearch(
				query,
				id,
				pendingId,
				false,
				taxonomyId
			);
		}

		const tokenResponse = await apiFetch( config.stream_token_url, {
			method: 'POST',
			body: JSON.stringify( {
				search_query: query,
				conversation_id: id,
				taxonomy_id: taxonomyId,
			} ),
		} );

		if ( ! tokenResponse?.stream_token ) {
			return performFallbackSearch(
				query,
				id,
				pendingId,
				true,
				taxonomyId
			);
		}

		return new Promise( ( resolve ) => {
			const streamUrl = `${
				config.stream_url
			}?stream_token=${ encodeURIComponent(
				tokenResponse.stream_token
			) }`;
			const eventSource = new window.EventSource( streamUrl );
			let completed = false;

			eventSource.onmessage = ( event ) => {
				try {
					const payload = JSON.parse( event.data );

					if ( payload.phase === 'complete' ) {
						completed = true;
						eventSource.close();
						completeAssistantMessage( pendingId, payload.data );
						resolve();
						return;
					}

					if ( payload.phase === 'error' ) {
						eventSource.close();
						replaceMessage(
							pendingId,
							makeMessage(
								'assistant',
								payload.message || 'Something went wrong.',
								{
									status: 'error',
								}
							)
						);
						resolve();
						return;
					}

					updatePhase( pendingId, payload.message || 'Working...' );
				} catch ( parseError ) {
					eventSource.close();
					performFallbackSearch(
						query,
						id,
						pendingId,
						true,
						taxonomyId
					).then( resolve );
				}
			};

			eventSource.onerror = () => {
				eventSource.close();
				if ( completed ) {
					resolve();
					return;
				}
				performFallbackSearch(
					query,
					id,
					pendingId,
					true,
					taxonomyId
				).then( resolve );
			};
		} );
	}

	async function performFallbackSearch(
		query,
		id,
		pendingId,
		skipStoreUserMessage = false,
		taxonomyId = 0
	) {
		const response = await apiFetch( config.rest_url, {
			method: 'POST',
			body: JSON.stringify( {
				search_query: query,
				conversation_id: id,
				skip_store_user_message: skipStoreUserMessage,
				taxonomy_id: taxonomyId,
			} ),
		} );
		completeAssistantMessage( pendingId, response );
	}

	function completeAssistantMessage( pendingId, response ) {
		const content = response?.summary || response?.answer || '';
		const responseResults = Array.isArray( response?.results )
			? response.results
			: [];
		const responseProducts = getProductsFromResults( responseResults );
		const serverMessage = response?.message
			? normalizeServerMessage( response.message )
			: makeMessage( 'assistant', content, {
					query: response?.query,
					sources: responseResults,
					products: responseProducts,
			  } );
		const messageSources = Array.isArray( serverMessage.sources )
			? serverMessage.sources
			: [];
		const displaySources = responseResults.length
			? responseResults
			: messageSources;

		replaceMessage( pendingId, {
			...serverMessage,
			content: content || serverMessage.content,
			sources: displaySources,
			products: serverMessage.products?.length
				? serverMessage.products
				: getProductsFromResults( displaySources ),
			status: 'complete',
		} );
	}

	async function startNewChat() {
		clearCache();
		setConversationId( null );
		setMessages( [] );
		setError( '' );

		if ( mode === 'embedded' ) {
			const created = await apiFetch( config.conversations_url, {
				method: 'POST',
				body: JSON.stringify( {} ),
			} );
			rememberVisitorToken( created.visitor_token );
			setConversationId( created.conversation?.id || null );
		}
	}

	const shellClass =
		mode === 'embedded'
			? 'wp-ai-search-chat-shell wp-ai-search-chat-shell--embedded'
			: 'wp-ai-search-chat-shell';

	if ( mode === 'modal' && ! isOpen ) {
		return null;
	}

	return (
		<div
			className={ shellClass }
			role={ mode === 'modal' ? 'dialog' : 'region' }
			aria-modal={ mode === 'modal' ? 'true' : undefined }
		>
			<header className="wp-ai-search-chat-header">
				<div>
					<h2 className="wp-ai-search-chat-title">{ title }</h2>
					<p className="wp-ai-search-chat-subtitle">
						AI chat grounded in this WordPress site.
					</p>
				</div>
				<div className="wp-ai-search-chat-actions">
					<button
						type="button"
						className="wp-ai-search-chat-secondary"
						onClick={ startNewChat }
					>
						New chat
					</button>
					{ mode === 'modal' && (
						<button
							type="button"
							className="wp-ai-search-close-modal"
							aria-label="Close chat"
							onClick={ () => setIsOpen( false ) }
						>
							×
						</button>
					) }
				</div>
			</header>

			<main className="wp-ai-search-message-list" ref={ listRef }>
				{ messages.length === 0 ? (
					<EmptyState
						commonQuestions={ commonQuestions }
						onQuestion={ submitQuery }
					/>
				) : (
					messages.map( ( message ) => (
						<Message key={ message.id } message={ message } />
					) )
				) }
			</main>

			{ error && <div className="wp-ai-search-error">{ error }</div> }

			<Composer
				value={ input }
				placeholder={ placeholder }
				disabled={ isSending }
				onChange={ setInput }
				onSubmit={ submitQuery }
			/>
		</div>
	);
}

function EmptyState( { commonQuestions, onQuestion } ) {
	return (
		<div className="wp-ai-search-empty-state">
			<p className="wp-ai-search-empty-kicker">Start with a question</p>
			<h3>Ask, refine, and keep the thread going.</h3>
			{ commonQuestions.length > 0 && (
				<div className="wp-ai-search-common-questions-list">
					{ commonQuestions.map( ( question ) => (
						<button
							type="button"
							className="wp-ai-search-common-question"
							key={ question }
							onClick={ () => onQuestion( question ) }
						>
							{ question }
						</button>
					) ) }
				</div>
			) }
		</div>
	);
}

function Message( { message } ) {
	const isAssistant = message.role === 'assistant';
	const sources = getCitationSources( message.sources );
	const products = message.products?.length
		? message.products
		: getProductsFromResults( message.sources );
	return (
		<article
			className={ `wp-ai-search-message wp-ai-search-message--${ message.role } wp-ai-search-message--${ message.status }` }
		>
			<div className="wp-ai-search-message-label">
				{ isAssistant ? 'AI' : 'You' }
			</div>
			<div className="wp-ai-search-message-body">
				{ message.status === 'pending' ? (
					<div className="wp-ai-search-thinking">
						<span className="wp-ai-search-thinking-dot"></span>
						{ message.phase || 'Working...' }
					</div>
				) : (
					<Markdown content={ message.content } />
				) }
				{ isAssistant && products.length > 0 && (
					<ProductCards products={ products } />
				) }
				{ isAssistant && sources.length > 0 && (
					<Sources sources={ sources } />
				) }
			</div>
		</article>
	);
}

function getCitationSources( sources = [] ) {
	return sources.filter( ( source ) => source?.permalink || source?.url );
}

function getProductsFromResults( results = [] ) {
	return results
		.filter( ( result ) => result?.type === 'product' )
		.map( ( result ) => ( {
			title: result.title || 'Untitled product',
			url: result.permalink || result.url || '#',
			content: result.content || '',
			...( result.product || {} ),
		} ) );
}

function ProductCards( { products } ) {
	return (
		<div className="wp-ai-search-products-row" aria-label="Products">
			{ products.map( ( product, index ) => (
				<a
					className="wp-ai-search-product-card"
					href={ product.url || '#' }
					key={ `${ product.url || product.title }-${ index }` }
				>
					<span className="wp-ai-search-product-media">
						{ product.image_url ? (
							<img src={ product.image_url } alt="" />
						) : (
							<span className="wp-ai-search-product-placeholder">
								{ product.title.slice( 0, 1 ) }
							</span>
						) }
					</span>
					<span className="wp-ai-search-product-details">
						<strong>{ product.title }</strong>
						{ product.price_text && (
							<span className="wp-ai-search-product-price">
								{ product.price_text }
							</span>
						) }
						{ product.sku && (
							<span className="wp-ai-search-product-meta">
								SKU { product.sku }
							</span>
						) }
						{ product.average_rating > 0 && (
							<span className="wp-ai-search-product-meta">
								{ product.average_rating } stars
								{ product.review_count > 0
									? ` (${ product.review_count })`
									: '' }
							</span>
						) }
						<span
							className={
								product.is_in_stock
									? 'wp-ai-search-product-stock'
									: 'wp-ai-search-product-stock wp-ai-search-product-stock--out'
							}
						>
							{ product.stock_status || 'View product' }
						</span>
					</span>
				</a>
			) ) }
		</div>
	);
}

function Sources( { sources } ) {
	return (
		<details className="wp-ai-search-sources-wrapper">
			<summary>
				{ sources.length } source{ sources.length === 1 ? '' : 's' }
			</summary>
			<div className="wp-ai-search-sources-list">
				{ sources.map( ( source, index ) => (
					<a
						className="wp-ai-search-source-item"
						href={ source.permalink || source.url || '#' }
						target="_blank"
						rel="noreferrer"
						key={ `${ source.url || source.permalink }-${ index }` }
					>
						<span className="wp-ai-search-source-number">
							{ index + 1 }
						</span>
						<span className="wp-ai-search-source-content">
							<strong>{ source.title || 'Untitled' }</strong>
							{ source.content && (
								<span>
									{ stripHtml( source.content ).slice(
										0,
										180
									) }
								</span>
							) }
						</span>
					</a>
				) ) }
			</div>
		</details>
	);
}

function Composer( { value, placeholder, disabled, onChange, onSubmit } ) {
	return (
		<form
			className="wp-ai-search-composer"
			onSubmit={ ( event ) => {
				event.preventDefault();
				onSubmit( value );
			} }
		>
			<textarea
				value={ value }
				placeholder={ placeholder }
				rows="1"
				disabled={ disabled }
				onChange={ ( event ) => onChange( event.target.value ) }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' && ! event.shiftKey ) {
						event.preventDefault();
						onSubmit( value );
					}
				} }
			/>
			<button
				type="submit"
				disabled={ disabled || ! value.trim() }
				aria-label="Send question"
			>
				↵
			</button>
		</form>
	);
}

function Markdown( { content } ) {
	const html = useMemo(
		() => sanitizeHtml( parseSafeMarkdown( content || '' ) ),
		[ content ]
	);
	return (
		<div
			className="wp-ai-search-markdown"
			dangerouslySetInnerHTML={ { __html: html } }
		/>
	);
}

function stripHtml( html ) {
	const doc = new window.DOMParser().parseFromString(
		String( html || '' ),
		'text/html'
	);
	return doc.body.textContent || '';
}

function parsePositiveInt( value ) {
	const parsed = Number.parseInt( value, 10 );
	return Number.isFinite( parsed ) && parsed > 0 ? parsed : 0;
}

function escapeHtml( text ) {
	const div = document.createElement( 'div' );
	div.textContent = String( text || '' );
	return div.innerHTML;
}

function parseSafeMarkdown( markdown ) {
	return String( markdown || '' )
		.replace( /\r\n?/g, '\n' )
		.split( /\n{2,}/ )
		.map( ( block ) => {
			const trimmed = block.trim();
			if ( ! trimmed ) {
				return '';
			}

			if ( /^```/.test( trimmed ) ) {
				return `<pre><code>${ escapeHtml(
					trimmed
						.replace( /^```[a-z0-9_-]*\n?/i, '' )
						.replace( /\n?```$/, '' )
				) }</code></pre>`;
			}

			const heading = trimmed.match( /^(#{1,4})\s+(.+)$/ );
			if ( heading ) {
				const level = Math.min( heading[ 1 ].length + 1, 4 );
				return `<h${ level }>${ formatInlineMarkdown(
					heading[ 2 ]
				) }</h${ level }>`;
			}

			const lines = trimmed.split( '\n' );
			if ( lines.every( ( line ) => /^\s*[-*]\s+/.test( line ) ) ) {
				return `<ul>${ lines
					.map(
						( line ) =>
							`<li>${ formatInlineMarkdown(
								line.replace( /^\s*[-*]\s+/, '' )
							) }</li>`
					)
					.join( '' ) }</ul>`;
			}

			if ( lines.every( ( line ) => /^\s*\d+\.\s+/.test( line ) ) ) {
				return `<ol>${ lines
					.map(
						( line ) =>
							`<li>${ formatInlineMarkdown(
								line.replace( /^\s*\d+\.\s+/, '' )
							) }</li>`
					)
					.join( '' ) }</ol>`;
			}

			return `<p>${ lines
				.map( formatInlineMarkdown )
				.join( '<br>' ) }</p>`;
		} )
		.join( '' );
}

function formatInlineMarkdown( text ) {
	return escapeHtml( text )
		.replace( /`([^`]+)`/g, '<code>$1</code>' )
		.replace( /\*\*([^*]+)\*\*/g, '<strong>$1</strong>' )
		.replace( /\*([^*]+)\*/g, '<em>$1</em>' );
}

function sanitizeHtml( html ) {
	const allowedTags = new Set( [
		'A',
		'P',
		'BR',
		'STRONG',
		'B',
		'EM',
		'I',
		'UL',
		'OL',
		'LI',
		'CODE',
		'PRE',
		'BLOCKQUOTE',
		'H1',
		'H2',
		'H3',
		'H4',
	] );
	const template = document.createElement( 'template' );
	template.innerHTML = html;

	template.content.querySelectorAll( '*' ).forEach( ( node ) => {
		if ( ! allowedTags.has( node.tagName ) ) {
			node.replaceWith(
				document.createTextNode( node.textContent || '' )
			);
			return;
		}

		Array.from( node.attributes ).forEach( ( attribute ) => {
			if (
				node.tagName === 'A' &&
				attribute.name.toLowerCase() === 'href' &&
				/^(https?:|mailto:|\/|#)/i.test( attribute.value )
			) {
				node.setAttribute( 'rel', 'noopener noreferrer' );
				node.setAttribute( 'target', '_blank' );
				return;
			}
			node.removeAttribute( attribute.name );
		} );
	} );

	return template.innerHTML;
}

function AIOverview( { root } ) {
	const initialQuery = String( root.dataset.query || '' ).trim();
	const title = root.dataset.title || 'AI Overview';
	const taxonomyId = parsePositiveInt( root.dataset.taxonomyId );
	const showFollowups = root.dataset.showFollowups !== '0';
	const [ query, setQuery ] = useState( initialQuery );
	const [ summary, setSummary ] = useState( '' );
	const [ sources, setSources ] = useState( [] );
	const [ phase, setPhase ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ isLoading, setIsLoading ] = useState( Boolean( initialQuery ) );
	const [ isExpanded, setIsExpanded ] = useState( false );
	const [ followup, setFollowup ] = useState( '' );
	const loadOverviewRef = useRef( null );

	useEffect( () => {
		if ( initialQuery ) {
			loadOverviewRef.current?.( initialQuery );
		}
	}, [ initialQuery ] );

	async function loadOverview( nextQuery ) {
		const normalizedQuery = String( nextQuery || '' ).trim();
		if ( ! normalizedQuery ) {
			return;
		}

		setQuery( normalizedQuery );
		setSummary( '' );
		setSources( [] );
		setError( '' );
		setPhase( 'Searching this site…' );
		setIsLoading( true );
		setIsExpanded( false );

		try {
			const response = await requestOverview(
				normalizedQuery,
				taxonomyId,
				setPhase
			);
			setSummary( response?.summary || response?.answer || '' );
			setSources(
				Array.isArray( response?.results ) ? response.results : []
			);
		} catch ( requestError ) {
			setError(
				requestError.message ||
					'We could not generate an overview right now.'
			);
		} finally {
			setPhase( '' );
			setIsLoading( false );
		}
	}

	loadOverviewRef.current = loadOverview;

	function submitFollowup( event ) {
		event.preventDefault();
		const nextQuery = followup.trim();
		if ( ! nextQuery || isLoading ) {
			return;
		}
		setFollowup( '' );
		loadOverview( nextQuery );
	}

	const displaySources = getCitationSources( sources ).slice( 0, 3 );
	const canExpand = summary.length > 700;

	return (
		<div className="wp-ai-search-overview__inner">
			<header className="wp-ai-search-overview__header">
				<span
					className="wp-ai-search-overview__sparkle"
					aria-hidden="true"
				>
					✦
				</span>
				<h2 className="wp-ai-search-overview__title">{ title }</h2>
			</header>

			{ isLoading && (
				<div
					className="wp-ai-search-overview__status"
					role="status"
					aria-live="polite"
				>
					<span
						className="wp-ai-search-overview__status-dot"
						aria-hidden="true"
					></span>
					{ phase || 'Creating an overview…' }
				</div>
			) }

			{ ! isLoading && ! error && summary && (
				<>
					<div
						className={ `wp-ai-search-overview__answer${
							canExpand && ! isExpanded
								? ' wp-ai-search-overview__answer--collapsed'
								: ''
						}` }
					>
						<Markdown content={ summary } />
					</div>
					{ canExpand && (
						<button
							type="button"
							className="wp-ai-search-overview__more"
							onClick={ () =>
								setIsExpanded( ( value ) => ! value )
							}
							aria-expanded={ isExpanded }
						>
							{ isExpanded ? 'Show less' : 'Show more' }
						</button>
					) }
				</>
			) }

			{ ! isLoading && ! error && ! summary && (
				<p className="wp-ai-search-overview__empty">
					No overview could be generated for “{ query }”.
				</p>
			) }

			{ error && (
				<p className="wp-ai-search-overview__error" role="alert">
					{ error }
				</p>
			) }

			{ displaySources.length > 0 && (
				<div
					className="wp-ai-search-overview__sources"
					aria-label="Sources"
				>
					<span className="wp-ai-search-overview__sources-label">
						Sources
					</span>
					<div className="wp-ai-search-overview__source-list">
						{ displaySources.map( ( source, index ) => (
							<a
								className="wp-ai-search-overview__source"
								href={ source.permalink || source.url }
								target="_blank"
								rel="noreferrer"
								key={ `${
									source.permalink || source.url
								}-${ index }` }
							>
								<span className="wp-ai-search-overview__source-number">
									{ index + 1 }
								</span>
								<span>{ source.title || 'View source' }</span>
							</a>
						) ) }
					</div>
				</div>
			) }

			{ showFollowups && ! isLoading && (
				<form
					className="wp-ai-search-overview__followup"
					onSubmit={ submitFollowup }
				>
					<label
						className="screen-reader-text"
						htmlFor={ `${ root.id }-followup` }
					>
						Ask a follow-up question
					</label>
					<input
						id={ `${ root.id }-followup` }
						type="search"
						value={ followup }
						onChange={ ( event ) =>
							setFollowup( event.target.value )
						}
						placeholder="Ask a follow-up question"
					/>
					<button type="submit" disabled={ ! followup.trim() }>
						Ask
					</button>
				</form>
			) }
		</div>
	);
}

async function requestOverview( query, taxonomyId, setPhase ) {
	if ( typeof window.EventSource === 'undefined' ) {
		return apiFetch( config.rest_url, {
			method: 'POST',
			body: JSON.stringify( {
				search_query: query,
				taxonomy_id: taxonomyId,
			} ),
		} );
	}

	const tokenResponse = await apiFetch( config.stream_token_url, {
		method: 'POST',
		body: JSON.stringify( {
			search_query: query,
			taxonomy_id: taxonomyId,
		} ),
	} );

	if ( ! tokenResponse?.stream_token ) {
		return apiFetch( config.rest_url, {
			method: 'POST',
			body: JSON.stringify( {
				search_query: query,
				taxonomy_id: taxonomyId,
			} ),
		} );
	}

	return new Promise( ( resolve, reject ) => {
		const streamUrl = `${
			config.stream_url
		}?stream_token=${ encodeURIComponent( tokenResponse.stream_token ) }`;
		const eventSource = new window.EventSource( streamUrl );
		let completed = false;

		eventSource.onmessage = ( event ) => {
			try {
				const payload = JSON.parse( event.data );
				if ( payload.phase === 'complete' ) {
					completed = true;
					eventSource.close();
					resolve( payload.data || {} );
					return;
				}
				if ( payload.phase === 'error' ) {
					eventSource.close();
					reject( new Error( payload.message || 'Request failed.' ) );
					return;
				}
				setPhase( payload.message || 'Creating an overview…' );
			} catch ( parseError ) {
				eventSource.close();
				reject( parseError );
			}
		};

		eventSource.onerror = () => {
			eventSource.close();
			if ( ! completed ) {
				apiFetch( config.rest_url, {
					method: 'POST',
					body: JSON.stringify( {
						search_query: query,
						taxonomy_id: taxonomyId,
					} ),
				} )
					.then( resolve )
					.catch( reject );
			}
		};
	} );
}

function mountOverviewRoots() {
	document
		.querySelectorAll( '[data-wp-ai-search-overview]' )
		.forEach( ( root ) => {
			if ( root.dataset.wpAiSearchMounted ) {
				return;
			}
			root.dataset.wpAiSearchMounted = '1';
			const reactRoot = createRoot ? createRoot( root ) : null;
			if ( reactRoot ) {
				reactRoot.render( <AIOverview root={ root } /> );
			} else {
				render( <AIOverview root={ root } />, root );
			}
		} );
}

function mountChatRoots() {
	document
		.querySelectorAll( '[data-wp-ai-search-chat]' )
		.forEach( ( root ) => {
			if ( root.dataset.wpAiSearchMounted ) {
				return;
			}
			root.dataset.wpAiSearchMounted = '1';
			const reactRoot = createRoot ? createRoot( root ) : null;
			if ( reactRoot ) {
				reactRoot.render( <ChatApp root={ root } /> );
			} else {
				render( <ChatApp root={ root } />, root );
			}
		} );
}

function bindLaunchers() {
	document.addEventListener( 'submit', ( event ) => {
		if ( event.target?.id !== 'wp-ai-search-search-form' ) {
			return;
		}
		event.preventDefault();
		const input = event.target.querySelector(
			'#wp-ai-search-search-input'
		);
		const query = input?.value?.trim() || '';
		if ( query ) {
			window.dispatchEvent(
				new CustomEvent( 'wp-ai-search:open', {
					detail: {
						query,
						taxonomyId: event.target.dataset.taxonomyId || 0,
					},
				} )
			);
		}
	} );

	document.addEventListener( 'click', ( event ) => {
		const launcher = event.target.closest( '.wp-ai-search-trigger-modal' );
		if ( ! launcher ) {
			return;
		}
		event.preventDefault();
		window.dispatchEvent(
			new CustomEvent( 'wp-ai-search:open', {
				detail: {
					query: launcher.dataset.search || '',
					taxonomyId: launcher.dataset.taxonomyId || 0,
				},
			} )
		);
	} );

	document.addEventListener( 'submit', ( event ) => {
		if ( event.target?.id !== 'wp-ai-search-question-form' ) {
			return;
		}

		event.preventDefault();
		const form = event.target;
		const input = form.querySelector( '#wp-ai-search-question-input' );
		const question = input?.value?.trim() || '';

		if ( ! question ) {
			return;
		}

		const answerContainer = document.getElementById(
			'wp-ai-search-answer-container'
		);
		const answerContent = answerContainer?.querySelector(
			'.wp-ai-search-answer-content'
		);
		const loading = document.getElementById(
			'wp-ai-search-question-loading'
		);

		const payload = {
			search_query: question,
			taxonomy_id: parsePositiveInt( form.dataset.taxonomyId ),
		};

		if ( form.dataset.postIds ) {
			payload.post_ids = form.dataset.postIds;
		}

		loading?.removeAttribute( 'style' );
		form.style.display = 'none';
		if ( answerContainer ) {
			answerContainer.style.display = 'none';
		}

		apiFetch( config.get_answer_url, {
			method: 'POST',
			body: JSON.stringify( payload ),
		} )
			.then( ( response ) => {
				if ( answerContent ) {
					answerContent.innerHTML = sanitizeHtml(
						parseSafeMarkdown( String( response || '' ) )
					);
				}
			} )
			.catch( ( error ) => {
				if ( answerContent ) {
					answerContent.textContent =
						error.message ||
						'An error occurred while processing your question.';
				}
			} )
			.finally( () => {
				if ( loading ) {
					loading.style.display = 'none';
				}
				if ( answerContainer ) {
					answerContainer.style.display = 'block';
				}
				form.style.display = '';
			} );
	} );

	if ( config.replaceWpSearch ) {
		const searchParam = new URLSearchParams( window.location.search ).get(
			's'
		);
		if ( searchParam ) {
			window.setTimeout( () => {
				window.dispatchEvent(
					new CustomEvent( 'wp-ai-search:open', {
						detail: { query: searchParam },
					} )
				);
			}, 100 );
		}
	}
}

function registerEditorBlock() {
	if (
		! window.wp?.blocks ||
		! window.wp?.blockEditor ||
		! window.wp?.components
	) {
		return;
	}

	const { registerBlockType } = window.wp.blocks;
	const { InspectorControls, useBlockProps } = window.wp.blockEditor;
	const { PanelBody, SelectControl, TextControl, ToggleControl } =
		window.wp.components;

	function EditChatBlock( { attributes, setAttributes } ) {
		const blockProps = useBlockProps( {
			className: 'wp-ai-search-block-preview',
		} );
		return (
			<div { ...blockProps }>
				<InspectorControls>
					<PanelBody title="Chat settings">
						<SelectControl
							label="Mode"
							value={ attributes.mode }
							options={ [
								{ label: 'Modal launcher', value: 'modal' },
								{
									label: 'Embedded chat',
									value: 'embedded',
								},
							] }
							onChange={ ( mode ) => setAttributes( { mode } ) }
						/>
						<TextControl
							label="Title"
							value={ attributes.title }
							onChange={ ( title ) => setAttributes( { title } ) }
						/>
						<TextControl
							label="Placeholder"
							value={ attributes.placeholder }
							onChange={ ( placeholder ) =>
								setAttributes( { placeholder } )
							}
						/>
						<ToggleControl
							label="Show common questions"
							checked={ attributes.showCommonQuestions }
							onChange={ ( showCommonQuestions ) =>
								setAttributes( { showCommonQuestions } )
							}
						/>
						<TextControl
							label="Knowledge tag ID"
							type="number"
							min="0"
							value={ attributes.taxonomyId || 0 }
							onChange={ ( taxonomyId ) =>
								setAttributes( {
									taxonomyId: parsePositiveInt( taxonomyId ),
								} )
							}
						/>
					</PanelBody>
				</InspectorControls>
				<strong>{ attributes.title || 'AI Chat and Search' }</strong>
				<span>
					{ attributes.mode === 'embedded'
						? 'Embedded chat surface'
						: 'Modal chat launcher' }
				</span>
			</div>
		);
	}

	registerBlockType( 'wp-ai-search/chat', {
		apiVersion: 3,
		title: 'AI Chat and Search',
		icon: 'search',
		category: 'widgets',
		attributes: {
			mode: { type: 'string', default: 'modal' },
			title: { type: 'string', default: '' },
			placeholder: { type: 'string', default: '' },
			showCommonQuestions: { type: 'boolean', default: true },
			taxonomyId: { type: 'number', default: 0 },
		},
		edit: EditChatBlock,
		save() {
			return null;
		},
	} );
}

document.addEventListener( 'DOMContentLoaded', () => {
	mountChatRoots();
	mountOverviewRoots();
	bindLaunchers();
} );

registerEditorBlock();
