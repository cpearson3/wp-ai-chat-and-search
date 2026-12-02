<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<?php if (!$selected_conversation) : ?>
    <div class="wp-ai-search-empty-admin-state">
        <?php echo esc_html($conversation_id
            ? __('This conversation is no longer available. Select another conversation.', 'wp-ai-search')
            : __('Select a conversation to review the full thread.', 'wp-ai-search')); ?>
    </div>
<?php else : ?>
    <header class="wp-ai-search-conversation-detail__header">
        <div>
            <h2><?php echo esc_html(Admin_Logs::format_local_date($selected_conversation['created_at'])); ?></h2>
            <p><?php printf(esc_html__('Conversation #%1$d · Updated %2$s', 'wp-ai-search'), absint($selected_conversation['id']), esc_html(Admin_Logs::format_local_date($selected_conversation['updated_at']))); ?></p>
        </div>
        <span class="wp-ai-search-status-pill"><?php echo esc_html($selected_conversation['status']); ?></span>
    </header>

    <div class="wp-ai-search-admin-thread">
        <?php if (!$selected_conversation['messages']) : ?>
            <p><?php esc_html_e('No messages in this conversation yet.', 'wp-ai-search'); ?></p>
        <?php endif; ?>
        <?php foreach ($selected_conversation['messages'] as $message) : ?>
            <article class="wp-ai-search-admin-message wp-ai-search-admin-message--<?php echo esc_attr($message['role']); ?>">
                <div class="wp-ai-search-admin-message__role">
                    <?php echo esc_html($message['role'] === 'assistant' ? __('AI', 'wp-ai-search') : ucfirst($message['role'])); ?>
                </div>
                <div class="wp-ai-search-admin-message__body">
                    <p><?php echo nl2br(esc_html($message['content'])); ?></p>
                    <?php if (!empty($message['sources'])) : ?>
                        <details class="wp-ai-search-admin-sources">
                            <summary><?php printf(esc_html(_n('%s source', '%s sources', count($message['sources']), 'wp-ai-search')), esc_html(number_format_i18n(count($message['sources'])))); ?></summary>
                            <ul>
                                <?php foreach ($message['sources'] as $source) : ?>
                                    <li>
                                        <?php if (!empty($source['url'])) : ?>
                                            <a href="<?php echo esc_url($source['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($source['title']); ?></a>
                                        <?php else : ?>
                                            <?php echo esc_html($source['title']); ?>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                    <time><?php echo esc_html(Admin_Logs::format_local_date($message['created_at'])); ?></time>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <form class="wp-ai-search-conversation-delete" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="wp_ai_search_delete_conversation">
        <input type="hidden" name="conversation_id" value="<?php echo esc_attr((string) $selected_conversation['id']); ?>">
        <?php wp_nonce_field('wp_ai_search_delete_conversation_' . $selected_conversation['id']); ?>
        <label>
            <input type="checkbox" name="confirm_delete" value="1" required>
            <?php esc_html_e('Permanently delete this conversation and all of its messages from this site.', 'wp-ai-search'); ?>
        </label>
        <button type="submit" class="button"><?php esc_html_e('Delete conversation', 'wp-ai-search'); ?></button>
    </form>
<?php endif; ?>
