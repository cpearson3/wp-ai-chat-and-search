=== AI Chat and Search for WordPress ===
Contributors: clarencepearson
Tags: search, ai, rest-api, chat, blocks
Requires at least: 7.0
Tested up to: 7.0
Requires PHP: 8.3
Stable tag: 1.0.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add AI-powered chat, search summaries, and answer generation to WordPress using the WordPress AI Client and configured AI connectors.

== Description ==

AI Chat and Search for WordPress enhances site search with a conversational AI chat interface, AI-generated summaries, and direct answers. It searches selected public WordPress content and sends matching context through the WordPress AI Client so a configured AI connector can generate a response.

The plugin is designed for sites that want a conversational search experience while keeping provider credentials managed through WordPress AI connectors instead of storing provider API keys directly in this plugin.

= Features =

* Conversational AI chat grounded in WordPress content.
* Server-stored conversations with user and assistant message history.
* AI-powered summaries for WordPress search results.
* React-powered modal and embedded chat surfaces.
* Inline AI Overview shortcode for native WordPress search-result pages.
* Dynamic AI Chat and Search block as an alternative to the shortcode.
* Question-and-answer shortcode for content-aware answers.
* WordPress AI Client support through configured connectors.
* Provider/model settings for extraction and answer generation.
* REST API endpoints for trusted external integrations.
* Integration-token authentication for external REST API clients.
* Optional trusted-domain checks for REST requests.
* Admin dashboard and database-backed logs.
* Database-backed conversation history.
* Built-in prompt controls for summary tone and branding.

= How it works =

1. A visitor submits a search query or question in the chat interface.
2. The plugin asks the configured AI connector to extract optimized search terms.
3. Search runs against the public, searchable post types selected in settings. Password-protected posts are excluded. To include WooCommerce products, select Products; only products visible in search are eligible.
4. Matching titles, URLs, and content excerpts are sent through the WordPress AI Client.
5. The configured AI connector returns a summary or answer.
6. The user and assistant turns are stored as a conversation for follow-up context.

== Installation ==

1. Upload the `wp-ai-search` folder to the `/wp-content/plugins/` directory, or install the plugin zip through the WordPress admin.
2. Activate the plugin through the Plugins screen.
3. Configure your AI provider connector in WordPress.
4. Go to AI Chat and Search > Settings.
5. Select the AI provider, extraction model, and generative model.
6. Configure searchable post types, logging, REST API security, and summary preferences.
7. Add the AI Chat and Search block or shortcode to a page or template.

== Frequently Asked Questions ==

= Does this plugin store AI provider API keys? =

No. AI provider credentials should be managed by the WordPress AI connector used by your site. This plugin stores plugin settings and an optional REST API integration token, but it does not ask administrators to paste provider API keys into this plugin.

= Does this plugin send data to external AI services? =

Yes, when a search or answer request is processed. The plugin sends the user query, generated search terms, selected matching content, URLs, titles, and prompt instructions through the WordPress AI Client to the AI connector configured on the site. That connector may then send the data to its AI provider, such as Google Gemini, OpenAI, Anthropic, or another configured provider.

Administrators should review the privacy policy, data-processing terms, and retention behavior of their selected AI provider and connector before enabling the plugin on a production site.

= What content may be included in AI requests? =

AI requests may include:

* The visitor's search query or question.
* Recent user and assistant messages for follow-up questions.
* Extracted search terms.
* Matching post/page titles.
* Matching post/page URLs.
* Matching post/page content excerpts.
* Public product details, if the Products post type is selected and the product is visible in search.
* Prompt and tone instructions configured by the administrator.

= Does this plugin store conversations or logs? =

Yes. Conversations are stored in the site's WordPress database so administrators with `manage_options` can review visitor questions, AI responses, and cited sources in a conversation-friendly admin screen.

Operational logs are separate and are off by default. When logging is enabled, the plugin records submitted queries it processes for AI search as Info entries in the site's WordPress database. Administrators can view queries and filter operational events by severity under **AI Chat and Search > Logs**.

Disable logging when it is not needed, clear old logs regularly, and avoid using this feature for sensitive visitor data unless your site's privacy policy covers it.

= How can I troubleshoot search results? =

Open **AI Chat and Search > Search Test**. A local test shows the configured search scope and ranked results without contacting an AI provider. An explicit full AI test also shows keyword extraction and answer generation. The configured provider may receive the query and matching content and may charge for processing. Test runs do not create saved conversations or log entries.

= What REST API endpoints are available? =

The plugin registers these REST API endpoints:

* `POST /wp-json/wp-ai-search/v1/search`
* `POST /wp-json/wp-ai-search/v1/search-stream-token`
* `GET /wp-json/wp-ai-search/v1/search-stream`
* `POST /wp-json/wp-ai-search/v1/get_answer`
* `POST /wp-json/wp-ai-search/v1/conversations`
* `GET /wp-json/wp-ai-search/v1/conversations/{id}`
* `POST /wp-json/wp-ai-search/v1/conversations/{id}/messages`

Browser requests use WordPress REST nonces. External API requests require an integration token in the `wp-ai-search-token` header. The legacy `wp-ai-search-search-token` header is accepted for existing integrations, but new integrations should use `wp-ai-search-token`.

= How do I display the search form? =

Use this shortcode:

`[wp_ai_search]`

= How do I add an inline AI Overview to a search page? =

Place this shortcode above the standard WordPress search-results loop:

`[wp_ai_overview]`

It uses the current `?s=` search query and renders nothing when that query is empty. For custom search templates, provide the query directly:

`[wp_ai_overview query="pricing" taxonomy_id="12"]`

Supported attributes:

* `query` — Optional search query; defaults to the current WordPress search query.
* `title` — Heading text; defaults to `AI Overview`.
* `taxonomy_id` or `knowledge_tag_id` — Optional knowledge-tag term ID that limits the AI search context.

The overview is intentionally inline and does not open or depend on the chat modal. Theme developers can customize it through the `.wp-ai-search-overview` BEM classes and these CSS variables: `--wp-ai-overview-accent`, `--wp-ai-overview-accent-soft`, `--wp-ai-overview-border`, `--wp-ai-overview-text`, `--wp-ai-overview-muted`, `--wp-ai-overview-surface`, and `--wp-ai-overview-radius`.

When **Replace WordPress Search with AI Overview** is enabled in the plugin settings, the plugin inserts this same overview inside the first Query Loop on a standard block-theme search template. The site's regular results remain below the overview, and the chat modal is not loaded on those search pages. Developers using a custom search template can continue to place `[wp_ai_overview]` explicitly for exact placement.

= Is there a block? =

Yes. Insert the AI Chat and Search block in the block editor. It supports a modal launcher mode and an embedded chat mode.

= Can I trigger the chat from my own button or link? =

Yes. Add the `wp-ai-search-trigger-modal` class to any clickable element (button, link, or other element) to turn it into a chat launcher. When clicked, the plugin opens the chat modal and dispatches a `wp-ai-search:open` event on `window`.

Supported data attributes:

* `data-search` — Optional. Pre-fills the chat with a query and submits it automatically.
* `data-taxonomy-id` — Optional. Limits the search context to posts tagged with the given taxonomy term ID.

Example:

`<button type="button" class="wp-ai-search-trigger-modal" data-search="pricing" data-taxonomy-id="12">Ask about pricing</button>`

For more control, developers can dispatch the `wp-ai-search:open` custom event directly from JavaScript:

`window.dispatchEvent( new CustomEvent( 'wp-ai-search:open', { detail: { query: 'pricing', taxonomyId: 12 } } ) );`

The `detail` object accepts `query` (string) and `taxonomyId` (positive integer). Both are optional.

= How do I display the question form? =

Use this shortcode:

`[wp_ai_search_answer]`

You can optionally limit answers to specific posts:

`[wp_ai_search_answer post_ids="1,2,3"]`

= Does this plugin modify site content? =

No. The plugin stores settings, chats, and optional operational logs, but it does not modify posts or pages.

== Privacy ==

This plugin can process visitor-submitted search queries and site content through external AI services, depending on the AI connector configured by the site administrator.

The plugin may send search queries, matching content, post titles, post URLs, public product details, and prompt instructions through the WordPress AI Client to the configured AI connector. Follow-up chat requests may also include recent user and assistant messages. If the site administrator enables AI Overview on search pages, the overview automatically processes the search term when the page opens. The connector may pass that information to an external AI provider. The exact provider, endpoint, retention policy, training policy, and geographic processing location depend on the connector and provider chosen by the site administrator.

Administrators are responsible for:

* Choosing an AI connector and provider appropriate for their site's data.
* Reviewing the provider's terms, privacy policy, retention policy, and data-processing agreement.
* Updating their own site privacy policy to disclose AI processing where required.
* Avoiding the use of sensitive, private, regulated, or user-specific data in searchable content unless the provider relationship permits it.
* Informing users that search queries may be processed by an AI service if required by applicable law or policy.

The plugin stores conversations locally in the WordPress database so administrators can review chat history, AI responses, and cited sources. If **Enable Logging** is on, the plugin separately records the validated text of AI search queries it processes, including searches with no matches or that fail after processing starts. Operational logs can also contain diagnostic details such as result counts and provider/model metadata. Logs from earlier plugin versions may include extracted terms, generated responses, and referring URLs. Turning logging off stops new log entries; it does not delete existing entries. Enable logging only when needed and delete old logs when they are no longer useful.

To resume a chat, the browser stores the conversation ID and a visitor token in local storage. The plugin also sets a visitor cookie that expires after one year. Chat transcripts are loaded from the server after an ownership check. Starting a new chat does not delete the previous conversation from the database.

Administrators can open a thread under **AI Chat and Search > Conversations** and confirm its permanent deletion. That removes the thread, messages, and stored sources from the conversation tables. It does not cancel an AI request already in progress. Operational logs are separate and may still contain the same query or response; administrators can delete selected entries from the Logs screen.

Automatic deletion is off by default. Under **AI Chat and Search > Settings**, administrators can set separate retention periods of 30, 90, or 365 days. Conversation retention is measured from the last message activity; log retention is measured from the time an entry was created and applies to all operational log levels. Retention applies to existing and new records. WordPress Cron removes eligible records in batches, so expiry is not immediate and depends on WordPress Cron running.

Uninstalling removes the plugin's conversation and log tables, settings (including the integration token), and scheduled cleanup. It does not clear browser storage, database backups, or data held by the provider.

External REST API clients must use an integration token configured by the administrator. Treat this token like a password. Store it server-side, transmit it only over HTTPS, rotate it if exposed, and do not include it in public code, browser-side scripts, screenshots, public tickets, or documentation.

== External services ==

This plugin uses the WordPress AI Client and the site's configured AI connector to generate search terms, summaries, and answers. Depending on the connector selected by the administrator, data may be sent to third-party AI providers.

Possible providers include, but are not limited to:

* Google Gemini: https://ai.google.dev/gemini-api/terms and https://policies.google.com/privacy
* OpenAI: https://openai.com/policies/terms-of-use and https://openai.com/policies/privacy-policy
* Anthropic: https://www.anthropic.com/legal/commercial-terms and https://www.anthropic.com/legal/privacy

The plugin uses the provider and models selected by the site administrator. If the selected summary model cannot respond, it reports an error rather than sending the query to a different model or provider. If only keyword extraction fails, the plugin searches WordPress using the original query.

== Screenshots ==

1. AI Chat and Search settings page.
2. Search form and AI-generated answer.
3. Conversation review dashboard and error log context viewer.

== Development ==

Readable frontend source is included in `src/`. The [source repository](https://github.com/cpearson3/wp-ai-chat-and-search) also contains the npm dependency manifest and lockfile. From a checkout matching the release, run `npm ci` and `npm run build` to regenerate the frontend assets. The release script and offline regression tests in `bin/` are for contributors and are not required to run the plugin.

== Changelog ==

= 1.0.3 =
* Add the Search Test admin page to preview extracted search terms, matched public content, and generated answers without writing logs.
* Add AJAX conversation detail viewing in the Conversations admin screen with site-timezone timestamps.
* Improve operational logs filtering, pagination, and bulk-delete safeguards.
* Refresh admin navigation, dashboard, and styles.

= 1.0.2 =
* Use the selected AI provider and exact models without switching to another provider or model.
* Fix first-time guest chats, stream token handling, and the legacy integration header.
* Restrict search to selected public content and exclude password-protected posts and products hidden from search.
* Remove the inactive custom-field and ACF search setting.
* Load chat transcripts from the server rather than storing them in the browser.
* Add administrator-only conversation deletion and separate retention settings for chats and logs. Automatic deletion is off by default.
* Remove plugin settings, including the integration token, and scheduled cleanup on uninstall.
* Keep source excerpts on complete sentence boundaries.

= 1.0.1 =
* Update OpenAI and Google model choices and preserve compatibility with saved model selections.
* Use the configured extraction model for keyword extraction.
* Add the inline AI Overview shortcode and show the overview above standard results when enabled.
* Handle inaccessible stored conversations without retrying them.

= 1.0.0 =
* Initial WordPress.org release.
* Add AI-powered search summaries and answer generation.
* Add `[wp_ai_search]` and `[wp_ai_search_answer]` shortcodes.
* Add REST API endpoints protected by WordPress REST nonces or integration tokens.
* Add optional trusted-domain checks for REST requests.
* Add configurable AI provider/model settings.
* Add database-backed admin logs.
* Add privacy and external service disclosures for AI processing.

== Upgrade Notice ==

= 1.0.2 =
To include WooCommerce products in AI search, select Products under Searchable Post Types.

= 1.0.0 =
Initial WordPress.org release.
