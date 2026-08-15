=== AI Chat and Search for WordPress ===
Contributors: clarencepearson
Tags: search, ai, artificial-intelligence, rest-api, chat, blocks
Requires at least: 7.0
Tested up to: 7.0
Requires PHP: 8.3
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add AI-powered chat, search summaries, and answer generation to WordPress using the WordPress AI Client and configured AI connectors.

== Description ==

AI Chat and Search for WordPress enhances site search with a conversational AI chat interface, AI-generated summaries, and direct answers. It searches WordPress content, optionally includes custom field content, and sends selected search context through the WordPress AI Client so a configured AI connector can generate a helpful response.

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
* Optional custom field and ACF content search.
* REST API endpoints for trusted external integrations.
* Integration-token authentication for external REST API clients.
* Optional trusted-domain checks for REST requests.
* Admin dashboard and database-backed logs.
* Database-backed conversation history.
* Built-in prompt controls for summary tone and branding.

= How it works =

1. A visitor submits a search query or question in the chat interface.
2. The plugin asks the configured AI connector to extract optimized search terms.
3. WordPress search runs against selected public post types and, if enabled, custom fields.
4. Matching titles, URLs, and content excerpts are sent through the WordPress AI Client.
5. The configured AI connector returns a summary or answer.
6. The user and assistant turns are stored as a conversation for follow-up context.

== Installation ==

1. Upload the `wp-ai-search` folder to the `/wp-content/plugins/` directory, or install the plugin zip through the WordPress admin.
2. Activate the plugin through the Plugins screen.
3. Configure your AI provider connector in WordPress.
4. Go to AI Chat and Search > Settings.
5. Select the AI provider, extraction model, and generative model.
6. Configure searchable post types, custom field search, logging, REST API security, and summary preferences.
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
* Extracted search terms.
* Matching post/page titles.
* Matching post/page URLs.
* Matching post/page content excerpts.
* Custom field values if custom field search is enabled.
* ACF field values if ACF search is enabled and matching fields are configured.
* Prompt and tone instructions configured by the administrator.

Avoid enabling custom field search for private, sensitive, regulated, or user-specific data unless your site policies and provider agreements allow that data to be processed by the configured AI provider.

= Does this plugin store conversations or logs? =

Yes. Conversations are stored in the site's WordPress database so administrators with `manage_options` can review visitor questions, AI responses, and cited sources in a conversation-friendly admin screen.

Operational logs are separate and are still available for troubleshooting errors, blocked requests, and system events. If logging is enabled, logs may include search queries, extracted terms, generated answers or summaries, referring URLs, model/provider metadata, and request context.

Disable logging when it is not needed, clear old logs regularly, and avoid using this feature for sensitive visitor data unless your site's privacy policy covers it.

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

`[wp_ai_overview query="pricing" taxonomy_id="12" show_followups="true"]`

Supported attributes:

* `query` — Optional search query; defaults to the current WordPress search query.
* `title` — Heading text; defaults to `AI Overview`.
* `taxonomy_id` or `knowledge_tag_id` — Optional knowledge-tag term ID that limits the AI search context.
* `show_followups` — Show or hide the inline follow-up search field; defaults to `true`.

The overview is intentionally inline and does not open or depend on the chat modal. Theme developers can customize it through the `.wp-ai-search-overview` BEM classes and these CSS variables: `--wp-ai-overview-accent`, `--wp-ai-overview-accent-soft`, `--wp-ai-overview-border`, `--wp-ai-overview-text`, `--wp-ai-overview-muted`, `--wp-ai-overview-surface`, and `--wp-ai-overview-radius`.

When **Replace WordPress Search with AI Overview** is enabled in the plugin settings, the plugin inserts this same overview automatically before the first result in the main standard WordPress search loop. The site's regular results remain below the overview. Developers using a custom search template can continue to place `[wp_ai_overview]` explicitly for exact placement.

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

No. Search and answer generation are read-only. The plugin creates a database table for logs and stores plugin settings, but it does not modify posts or pages.

== Privacy ==

This plugin can process visitor-submitted search queries and site content through external AI services, depending on the AI connector configured by the site administrator.

When a visitor submits a search or question, the plugin may send the visitor's query, matching content excerpts, post titles, post URLs, selected custom field values, and prompt instructions through the WordPress AI Client to the configured AI connector. The connector may pass that information to an external AI provider. The exact provider, endpoint, retention policy, training policy, and geographic processing location depend on the connector and provider chosen by the site administrator.

Administrators are responsible for:

* Choosing an AI connector and provider appropriate for their site's data.
* Reviewing the provider's terms, privacy policy, retention policy, and data-processing agreement.
* Updating their own site privacy policy to disclose AI processing where required.
* Avoiding the use of sensitive, private, regulated, or user-specific data in searchable content unless the provider relationship permits it.
* Informing users that search queries may be processed by an AI service if required by applicable law or policy.

The plugin stores conversations locally in the WordPress database so administrators can review chat history, AI responses, and cited sources. The optional operational logging feature stores error and diagnostic logs separately. Logs may include search queries, generated summaries or answers, extracted search terms, referring URLs, provider/model metadata, and request context. Logging should be enabled only when useful for troubleshooting or monitoring, and old logs should be deleted when no longer needed.

External REST API clients must use an integration token configured by the administrator. Treat this token like a password. Store it server-side, transmit it only over HTTPS, rotate it if exposed, and do not include it in public code, browser-side scripts, screenshots, public tickets, or documentation.

== External services ==

This plugin uses the WordPress AI Client and the site's configured AI connector to generate search terms, summaries, and answers. Depending on the connector selected by the administrator, data may be sent to third-party AI providers.

Possible providers include, but are not limited to:

* Google Gemini: https://ai.google.dev/gemini-api/terms and https://policies.google.com/privacy
* OpenAI: https://openai.com/policies/terms-of-use and https://openai.com/policies/privacy-policy
* Anthropic: https://www.anthropic.com/legal/commercial-terms and https://www.anthropic.com/legal/privacy

This plugin does not force a specific provider. The active connector and provider are controlled by the site administrator.

== Screenshots ==

1. AI Chat and Search settings page.
2. Search form and AI-generated answer.
3. Conversation review dashboard and error log context viewer.

== Changelog ==

= 1.0.0 =
* Initial WordPress.org release.
* Add AI-powered search summaries and answer generation.
* Add `[wp_ai_search]` and `[wp_ai_search_answer]` shortcodes.
* Add REST API endpoints protected by WordPress REST nonces or integration tokens.
* Add optional trusted-domain checks for REST requests.
* Add configurable AI provider/model settings.
* Add optional custom field and ACF content search.
* Add database-backed admin logs.
* Add privacy and external service disclosures for AI processing.

== Upgrade Notice ==

= 1.0.0 =
Initial WordPress.org release.
