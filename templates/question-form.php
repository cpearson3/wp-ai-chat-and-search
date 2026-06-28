<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wp-ai-search-question-container">
    <form 
        id="wp-ai-search-question-form" 
        class="wp-ai-search-search-form"
        <?php if (!empty($post_ids)) : ?>
            data-post-ids="<?php echo esc_attr($post_ids); ?>" 
        <?php endif; ?>
        <?php if (!empty($taxonomy_id)) : ?>
            data-taxonomy-id="<?php echo esc_attr((string) $taxonomy_id); ?>"
        <?php endif; ?>
    >
        <div class="wp-ai-search-search-input-group">
            <div class="wp-ai-search-search-input-wrapper">
                <input type="text" id="wp-ai-search-question-input" class="wp-ai-search-search-input" placeholder="<?php echo esc_attr__('Ask a question...', 'wp-ai-search'); ?>" required>
                <button type="button" class="wp-ai-search-clear-button" aria-label="Clear question">&times;</button>
            </div>
            <button type="submit" class="wp-ai-search-search-button"><?php echo esc_html__('Ask', 'wp-ai-search'); ?></button>
        </div>
    </form>

    <div id="wp-ai-search-answer-container" class="wp-ai-search-answer-container" style="display: none;">
        <div class="wp-ai-search-answer-content"></div>
    </div>

    <div id="wp-ai-search-question-loading" class="wp-ai-search-loading" style="display: none;">
        <div class="wp-ai-search-loader"></div>
        <p><?php echo esc_html__('Finding your answer...', 'wp-ai-search'); ?></p>
    </div>
</div>
