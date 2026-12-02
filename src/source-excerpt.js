const TARGET_LENGTH = 180;
const MAX_LENGTH = 400;
const sentenceEnd = /\p{Sentence_Terminal}[\p{Pe}\p{Pf}"']*$/u;
const titleAbbreviation = /(?:^|\s)(?:Dr|Mr|Mrs|Ms|Prof|Sr|Jr)\.$/i;
const fallbackSentences =
	/.+?(?:[.!?]+[\p{Pe}\p{Pf}"']*(?=\s|$)|[\u061F\u0964\u0965\u3002\uFF01\uFF1F]+[\p{Pe}\p{Pf}"']*)/gu;
const segmenter =
	typeof Intl.Segmenter === 'function'
		? new Intl.Segmenter( undefined, { granularity: 'sentence' } )
		: null;

export function getSourceExcerpt( content ) {
	if ( ! content ) {
		return '';
	}

	const doc = new window.DOMParser().parseFromString(
		String( content ),
		'text/html'
	);
	// textContent does not insert spaces between adjacent HTML blocks.
	doc.body
		.querySelectorAll(
			'blockquote, br, dd, div, dt, h1, h2, h3, h4, h5, h6, hr, li, p, pre, td, th'
		)
		.forEach( ( block ) => {
			block.before( ' ' );
			block.after( ' ' );
		} );
	const text = doc.body.textContent.replace( /\s+/g, ' ' ).trim();
	const sample = text.slice( 0, MAX_LENGTH + 1 );
	const sentences = segmenter
		? Array.from( segmenter.segment( sample ), ( { segment } ) => segment )
		: sample.match( fallbackSentences ) || [];

	let excerpt = '';
	let prefix = '';
	for ( const sentence of sentences ) {
		prefix += sentence;
		const candidate = prefix.trim();
		// Allow a longer first sentence, but keep subsequent sentences compact.
		if ( candidate.length > ( excerpt ? TARGET_LENGTH : MAX_LENGTH ) ) {
			break;
		}
		if (
			sentenceEnd.test( candidate ) &&
			! titleAbbreviation.test( candidate )
		) {
			excerpt = candidate;
		}
	}

	return excerpt || ( text.length <= TARGET_LENGTH ? text : '' );
}
