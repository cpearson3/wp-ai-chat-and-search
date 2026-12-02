# AI Chat and Search for WordPress — Landing Page Brief

## Product at a glance

**AI Chat and Search for WordPress** is a WordPress plugin that adds conversational search, AI-generated search overviews, and question-and-answer interfaces grounded in a site's published content. Site owners choose which post types to search, configure a compatible WordPress AI connector, and add the experience using a block or shortcode.

The product helps visitors ask a question in their own words and get a synthesized response based on matching site content, with the site's normal search results still available when an overview is added to search pages.

## Who the page should speak to

- **Primary buyer / administrator:** WordPress site owners and administrators who want visitors to find information across their site's content in a more conversational way.
- **Likely implementer:** A WordPress site builder or developer choosing how to add the block, shortcode, or REST API integration.
- **End user:** A site visitor looking for a specific answer, resource, or piece of information.

The repository does not define an industry-specific audience. Keep examples applicable to content-rich WordPress sites unless a narrower audience is confirmed.

## Core problem and value

Visitors may know what they want to ask without knowing the exact words or page where the answer lives. The plugin adds a question-led layer to site search: it finds relevant WordPress content and asks the configured AI connector to turn selected matches into a summary or answer. Site owners can choose where and how the experience appears instead of replacing their entire site's search infrastructure.

**One-sentence promise:** Help visitors explore your WordPress content with conversational questions and AI-generated responses grounded in matching site material.

## Product capabilities and visitor benefits

| Capability | Landing-page benefit |
|---|---|
| Conversational search interface with modal and embedded block modes | Add a question-and-answer experience in the layout that fits the site. |
| Inline AI Overview for WordPress search pages | Show a generated overview above standard results; the regular results remain available below. |
| Question-and-answer shortcode | Place a focused question form in a page or template, optionally scoped to selected posts. |
| Search across selected public post types; optional custom-field and ACF search | Choose what content can inform results. Custom-field scope should be used thoughtfully. |
| Search-term extraction, content matching, and generated responses through a configured WordPress AI connector | Use an AI connector to interpret the query and generate a response from selected matching content. |
| Conversation history in the WordPress database | Administrators can review stored visitor/assistant conversations and cited sources. |
| Provider/model and summary tone settings | Configure available AI options and adjust the response style. |
| REST API with browser nonce handling and optional integration-token / trusted-domain controls | Support approved external integrations with administrator-configured access controls. |
| Admin dashboard and optional database-backed operational logs | Review conversation history and use logs for troubleshooting when enabled. |

## How it works

1. A visitor asks a question in the chat or search interface.
2. The plugin sends the query through the configured WordPress AI connector to identify useful search terms.
3. WordPress searches the configured public post types and any enabled custom fields.
4. Selected matching titles, URLs, and content excerpts are sent through the WordPress AI Client.
5. The configured connector returns a generated answer or overview; conversation turns are stored for follow-up context.

## Setup requirements to explain clearly

- This is a **WordPress plugin**, not a hosted search service.
- The administrator must configure a compatible WordPress AI connector and provider credentials outside this plugin.
- The current plugin readme lists WordPress 7.0+ and PHP 8.3+ as requirements. Confirm the intended supported versions before publishing compatibility claims.
- The experience can be added with the AI Chat and Search block or shortcodes such as `[wp_ai_search]`, `[wp_ai_search_answer]`, and `[wp_ai_overview]`.
- REST API access is an integration feature for implementers, not the main message for most site owners.

## Trust, data, and limitations

Include a plain-language privacy section or FAQ. When a request is processed, the visitor's query and selected matching content—including titles, URLs, excerpts, and enabled custom-field values—may be sent through the configured connector to its AI provider. Provider, retention, training, and processing terms depend on the connector and provider the administrator selects.

Conversations are stored in the site's WordPress database. Optional operational logs can contain query and response details and should be enabled only when useful. Administrators should review provider terms and their own privacy obligations, disclose AI processing as appropriate, and avoid exposing sensitive or user-specific content to search unless the data handling has been reviewed and approved.

Do not describe the plugin as private, secure, compliant, always accurate, or guaranteed to save time without evidence. Avoid implying that AI replaces ordinary search, human support, or editorial judgment.

## Recommended landing-page structure

1. **Hero:** State that visitors can ask questions about a site's WordPress content. Pair with a real plugin UI screenshot or a short product demo.
2. **The visitor problem:** Explain the gap between having useful content and helping visitors locate it.
3. **How it works:** Show the query → relevant site content → generated response flow in plain language.
4. **Ways to add it:** Compare the modal/embedded block, inline search overview, and question shortcode.
5. **Control and configuration:** Show content scope, connector setup, response tone, and optional custom-field search.
6. **Privacy and data handling:** Explain what may be sent to the configured provider and what is stored locally.
7. **Requirements and setup:** State WordPress/PHP compatibility, connector prerequisites, and a short setup sequence.
8. **FAQ and call to action:** Answer common setup/privacy questions and link to the verified installation or download destination.

## Suggested starter copy (draft, verify before publishing)

**Headline:** Let visitors ask your WordPress site a question.

**Supporting copy:** AI Chat and Search for WordPress helps visitors find information through conversational questions, generated answers, and inline search overviews based on matching site content. Add it with a block or shortcode and configure it to use a compatible WordPress AI connector.

**Primary CTA:** Get the plugin *(link and wording to confirm)*

**Secondary CTA:** See how it works *(use only if a demo or walkthrough is available)*

**Feature-section lead:** Give visitors another way to find what your site already knows. Keep standard WordPress results available while adding an AI-generated overview or conversational answer.

## Questions to settle before building/publishing the page

- Which brand/property owns the landing page? The plugin metadata names Clarence Pearson as author and points to a project repository; the directory's location under Treyworks does not by itself establish that this should use Treyworks' nonprofit service brand. Confirm ownership and voice before applying broader brand positioning.
- What is the official download, pricing, support, and documentation destination?
- Which WordPress AI connectors and providers are tested and supported in the release being promoted?
- Are the WordPress 7.0+ and PHP 8.3+ requirements current and intentional? The plugin header reports version 1.0.1, while the readme stable tag and several internal metadata fields still show 1.0.0; reconcile release metadata before publishing version claims.
- Which screenshots, demo site, or walkthrough can be used? Do not imply an integration, feature, or performance result that has not been verified.
- What privacy disclosure and data-processing language should link to the site's policy and the chosen provider's terms?

## Source notes

This brief is based on the repository's `readme.txt`, plugin header, changelog, settings, block metadata, and frontend templates. Treat compatibility, connector availability, download links, pricing, support, and any quantitative claims as items requiring owner confirmation rather than inferred facts.
