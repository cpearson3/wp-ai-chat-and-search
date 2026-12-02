import { getSourceExcerpt } from '../src/source-excerpt';

test( 'keeps an opening sentence that extends beyond the old cutoff', () => {
	const opening =
		'Your website may get visitors but few inquiries because the wrong people are arriving, the page does not answer their questions, the contact process is difficult, or requests are not reaching you.';

	expect( getSourceExcerpt( `${ opening } Check your contact form.` ) ).toBe(
		opening
	);
} );

test( 'keeps complete sentences and drops an incomplete trailing sentence', () => {
	expect(
		getSourceExcerpt(
			'  Your contact form works.\n She said, "Try the next step." Requests are n'
		)
	).toBe( 'Your contact form works. She said, "Try the next step."' );
} );

test( 'preserves sentence boundaries between adjacent HTML blocks', () => {
	expect(
		getSourceExcerpt(
			'<p>Check your <strong>contact form</strong>.</p><p>Test it on mobile &amp; desktop.</p>'
		)
	).toBe( 'Check your contact form. Test it on mobile & desktop.' );
} );

test( 'keeps the excerpt compact once a complete sentence fits', () => {
	const opening = 'Check your contact form.';
	const next = `Consider ${ 'another detail, '.repeat( 11 ) }and retry.`;

	expect( getSourceExcerpt( `${ opening } ${ next }` ) ).toBe( opening );
} );

test( 'handles empty, short unpunctuated, and overlong source text', () => {
	expect( getSourceExcerpt( ' \n ' ) ).toBe( '' );
	expect( getSourceExcerpt( 'Contact form troubleshooting tips' ) ).toBe(
		'Contact form troubleshooting tips'
	);
	expect(
		getSourceExcerpt( `${ 'Long opening '.repeat( 40 ) }sentence.` )
	).toBe( '' );
} );

test( 'keeps Unicode endings and avoids splitting decimal numbers', () => {
	expect(
		getSourceExcerpt(
			'\u3053\u308c\u306f\u8aac\u660e\u3067\u3059\u3002\u6b21'
		)
	).toBe( '\u3053\u308c\u306f\u8aac\u660e\u3067\u3059\u3002' );
	expect( getSourceExcerpt( 'Prices start at $1.99. Get in tou' ) ).toBe(
		'Prices start at $1.99.'
	);
} );

test( 'does not treat an abbreviated title as a complete sentence', () => {
	const opening = `Dr. Smith reviewed ${ 'the contact form, '.repeat(
		10
	) }and sent a report.`;

	expect(
		getSourceExcerpt( `${ opening } Next, the team made changes.` )
	).toBe( opening );
} );

test( 'uses sentence punctuation when Intl.Segmenter is unavailable', () => {
	const originalSegmenter = Intl.Segmenter;
	Intl.Segmenter = undefined;
	try {
		jest.isolateModules( () => {
			const {
				getSourceExcerpt: getFallbackExcerpt,
			} = require( '../src/source-excerpt' );
			expect(
				getFallbackExcerpt( 'She said, "Try $1.99." Then check th' )
			).toBe( 'She said, "Try $1.99."' );
		} );
	} finally {
		Intl.Segmenter = originalSegmenter;
	}
} );
