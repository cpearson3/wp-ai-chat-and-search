<?php
/**
 * Modal Template
 * Renders the chat modal for the AI Chat and Search for WordPress plugin.
 */

$modal_title = get_option('wp_ai_search_plugin_modal_title', __('Ask this site', 'wp-ai-search'));
$search_input_placeholder = get_option('wp_ai_search_plugin_search_input_placeholder', __('Ask anything about this site...', 'wp-ai-search'));
?>
<!-- Modal Structure -->
<div id="wp-ai-search-modal" class="wp-ai-search-modal">
    <div
        id="wp-ai-search-chat-root"
        class="wp-ai-search-chat-root"
        data-wp-ai-search-chat
        data-mode="modal"
        data-title="<?php echo esc_attr($modal_title); ?>"
        data-placeholder="<?php echo esc_attr($search_input_placeholder); ?>"
        data-show-common-questions="1"
    ></div>
</div>
