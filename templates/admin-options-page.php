<?php
/**
 * Admin Options Page Template
 * This file renders the HTML for the plugin settings/admin options page.
 */
?>
<div class="wrap">
    <?php require_once PLUGIN_DIR . 'templates/admin-header.php'; ?>
    
    <div class="wp-ai-search-content wp-ai-search-content">
        <form action="options.php" method="post">
            <?php
                settings_fields('wp_ai_search_plugin_settings');
                do_settings_sections('wp-ai-search-settings');
                submit_button('Save Settings');
            ?>
        </form>
    </div>
    <div id="wp-ai-search-extract-system-prompt-modal" class="wp-ai-search-admin-modal" hidden>
        <div class="wp-ai-search-admin-modal__backdrop" data-wp-ai-search-modal-close="wp-ai-search-extract-system-prompt-modal"></div>
        <div class="wp-ai-search-admin-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wp-ai-search-extract-system-prompt-modal-title">
            <div class="wp-ai-search-admin-modal__header">
                <h2 id="wp-ai-search-extract-system-prompt-modal-title"><?php echo esc_html__('Built-in Extraction Prompt', 'wp-ai-search'); ?></h2>
                <button type="button" class="button-link wp-ai-search-admin-modal__close" data-wp-ai-search-modal-close="wp-ai-search-extract-system-prompt-modal" aria-label="<?php echo esc_attr__('Close modal', 'wp-ai-search'); ?>">&times;</button>
            </div>
            <div class="wp-ai-search-admin-modal__body">
                <pre><?php echo esc_html(WP_AI_Search_Default_Prompts::EXTRACT_SEARCH_TERM); ?></pre>
            </div>
        </div>
    </div>
    <div id="wp-ai-search-summary-system-prompt-modal" class="wp-ai-search-admin-modal" hidden>
        <div class="wp-ai-search-admin-modal__backdrop" data-wp-ai-search-modal-close="wp-ai-search-summary-system-prompt-modal"></div>
        <div class="wp-ai-search-admin-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wp-ai-search-summary-system-prompt-modal-title">
            <div class="wp-ai-search-admin-modal__header">
                <h2 id="wp-ai-search-summary-system-prompt-modal-title"><?php echo esc_html__('Built-in Search Summary System Prompt', 'wp-ai-search'); ?></h2>
                <button type="button" class="button-link wp-ai-search-admin-modal__close" data-wp-ai-search-modal-close="wp-ai-search-summary-system-prompt-modal" aria-label="<?php echo esc_attr__('Close modal', 'wp-ai-search'); ?>">&times;</button>
            </div>
            <div class="wp-ai-search-admin-modal__body">
                <pre><?php echo esc_html(WP_AI_Search_Default_Prompts::CREATE_SUMMARY_SYSTEM); ?></pre>
            </div>
        </div>
    </div>
    <div id="wp-ai-search-answer-system-prompt-modal" class="wp-ai-search-admin-modal" hidden>
        <div class="wp-ai-search-admin-modal__backdrop" data-wp-ai-search-modal-close="wp-ai-search-answer-system-prompt-modal"></div>
        <div class="wp-ai-search-admin-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wp-ai-search-answer-system-prompt-modal-title">
            <div class="wp-ai-search-admin-modal__header">
                <h2 id="wp-ai-search-answer-system-prompt-modal-title"><?php echo esc_html__('Built-in Answer Prompt', 'wp-ai-search'); ?></h2>
                <button type="button" class="button-link wp-ai-search-admin-modal__close" data-wp-ai-search-modal-close="wp-ai-search-answer-system-prompt-modal" aria-label="<?php echo esc_attr__('Close modal', 'wp-ai-search'); ?>">&times;</button>
            </div>
            <div class="wp-ai-search-admin-modal__body">
                <pre><?php echo esc_html(WP_AI_Search_Default_Prompts::GET_ANSWER); ?></pre>
            </div>
        </div>
    </div>
    </div> <!-- Close wp-ai-search-admin -->
</div>
