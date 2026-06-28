<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
<form id="wp-ai-search-search-form" class="wp-ai-search-search-form" <?php if (!empty($taxonomy_id)) : ?>data-taxonomy-id="<?php echo esc_attr((string) $taxonomy_id); ?>"<?php endif; ?>>
    <div class="wp-ai-search-search-input-group">
        <div class="wp-ai-search-search-input-wrapper">
            <input type="text" id="wp-ai-search-search-input" class="wp-ai-search-search-input" placeholder="<?php echo esc_attr__('Ask anything about this site...', 'wp-ai-search'); ?>" required>
            <button type="button" class="wp-ai-search-clear-button" aria-label="Clear search">&times;</button>
        </div>
        <button type="submit" class="wp-ai-search-search-button"><?php echo esc_html__('Ask', 'wp-ai-search'); ?></button>
    </div>
</form>
