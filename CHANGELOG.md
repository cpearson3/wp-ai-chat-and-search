# Changelog

## 1.0.1

- Added support for Gemini 3.7 Flash model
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
