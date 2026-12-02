# Changelog

## 1.0.3

- Add the Search Test admin page to preview extracted search terms, matched public content, and generated answers without writing logs.
- Add AJAX conversation detail viewing in the Conversations admin screen with site-timezone timestamps.
- Improve operational logs filtering (level, date range, and search query), pagination, and bulk-delete safeguards.
- Refresh admin navigation, dashboard, and theme styles, and add offline tests for admin conversations, operational logs, and the Search Test page.

## 1.0.2

- Use the selected AI provider and exact models without switching providers or models. Use the original query for local search if keyword extraction fails.
- Fix first-time guest conversation creation, preserve stream token case, and restore support for the legacy REST integration header.
- Restrict AI search to selected public, searchable post types. Exclude password-protected posts and products hidden from search; select Products in settings to include WooCommerce results.
- Remove the inactive custom-field and ACF search setting.
- End source excerpts at complete sentence boundaries.
- Load transcripts only after the server verifies ownership, and stop storing transcripts in the browser.
- Add administrator-only conversation deletion and separate, opt-in retention periods for conversations and operational logs. Remove plugin settings and scheduled cleanup on uninstall.
- Expand the privacy and build documentation, add offline regressions, ignore generated `build/` files in Git, and keep `bin/` and other development files out of release ZIPs.

## 1.0.1

- Updated the efficient model choices to GPT-6 Luna, GPT-6.1 Terra, Gemini 4 Hydrogen, and Gemini 3.5 Flash-Lite, with compatibility for saved legacy selections.
- Fixed keyword extraction to use its own configured model instead of the summary model.
- Added the `[wp_ai_overview]` shortcode for inline, source-backed AI summaries on search-result pages.
- Changed the Replace WordPress Search setting to place an inline AI Overview above standard search results instead of opening the chat modal.
- Prevented stale chat conversations from retrying after a 403 or 404 response.

## 1.0.0

Initial WordPress.org release.

### Added

- AI-powered search summaries for WordPress content.
- Question-and-answer shortcode for content-aware answers.
- `[wp_ai_search]` and `[wp_ai_search_answer]` shortcodes.
- WordPress AI Client integration through configured AI connectors.
- Configurable AI provider and model settings.
- Optional custom field and ACF content search.
- REST API endpoints under `wp-ai-search/v1`.
- REST nonce protection for browser requests.
- Integration-token authentication for external REST API clients.
- Optional trusted-domain checks for REST API requests.
- Database-backed admin logs with filtering and log context viewer.
- Local safe Markdown formatting and allowlist output sanitization.
- WordPress.org `readme.txt` with privacy and external service disclosures.
