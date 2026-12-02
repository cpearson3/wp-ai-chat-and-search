<?php
if (!defined('ABSPATH')) {
    exit;
}

$base_url = admin_url('admin.php?page=wp-ai-search-logs');
$errors_url = admin_url('admin.php?page=wp-ai-search-error-logs');
?>

<div class="wrap wp-ai-search-logs">
    <?php require_once PLUGIN_DIR . 'templates/admin-header.php'; ?>

    <div class="wp-ai-search-content wp-ai-search-content">
        <?php if ($view === 'conversations') : ?>
            <?php if ($delete_status === 'deleted') : ?>
                <div class="notice notice-success"><p><?php esc_html_e('Conversation and messages deleted.', 'wp-ai-search'); ?></p></div>
            <?php elseif ($delete_status === 'not_found') : ?>
                <div class="notice notice-info"><p><?php esc_html_e('That conversation no longer exists.', 'wp-ai-search'); ?></p></div>
            <?php elseif ($delete_status === 'failed') : ?>
                <div class="notice notice-error"><p><?php esc_html_e('Could not delete the conversation. Please try again.', 'wp-ai-search'); ?></p></div>
            <?php endif; ?>
            <div class="wp-ai-search-admin-summary">
                <div>
                    <span><?php esc_html_e('Conversations', 'wp-ai-search'); ?></span>
                    <strong><?php echo esc_html(number_format_i18n($conversation_stats['conversations'])); ?></strong>
                </div>
                <div>
                    <span><?php esc_html_e('Messages', 'wp-ai-search'); ?></span>
                    <strong><?php echo esc_html(number_format_i18n($conversation_stats['messages'])); ?></strong>
                </div>
                <div>
                    <span><?php esc_html_e('Active', 'wp-ai-search'); ?></span>
                    <strong><?php echo esc_html(number_format_i18n($conversation_stats['active'])); ?></strong>
                </div>
            </div>

            <div class="tablenav top">
                <form method="get">
                    <input type="hidden" name="page" value="wp-ai-search-logs">
                    <p class="search-box">
                        <label class="screen-reader-text" for="conversation-search-input"><?php esc_html_e('Search Conversations', 'wp-ai-search'); ?></label>
                        <input type="search" id="conversation-search-input" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search conversations...', 'wp-ai-search'); ?>">
                        <?php submit_button(__('Search', 'wp-ai-search'), 'action', false, false, array('id' => 'search-submit')); ?>
                    </p>
                </form>
                <br class="clear">
            </div>

            <div class="wp-ai-search-conversation-admin">
                <div class="wp-ai-search-conversation-list">
                    <?php if (empty($conversations_data['items'])) : ?>
                        <div class="wp-ai-search-empty-admin-state">
                            <?php esc_html_e('No conversations found yet.', 'wp-ai-search'); ?>
                        </div>
                    <?php else : ?>
                        <?php foreach ($conversations_data['items'] as $conversation) : ?>
                            <?php
                            $is_selected = $selected_conversation && (int) $selected_conversation['id'] === (int) $conversation['id'];
                            $detail_url = add_query_arg(
                                array(
                                    'conversation_id' => $conversation['id'],
                                    's' => $search,
                                ),
                                $base_url
                            );
                            $user_label = $conversation['user_id']
                                ? sprintf(__('User #%d', 'wp-ai-search'), $conversation['user_id'])
                                : __('Guest visitor', 'wp-ai-search');
                            ?>
                            <a class="wp-ai-search-conversation-card <?php echo $is_selected ? 'is-selected' : ''; ?>" href="<?php echo esc_url($detail_url); ?>">
                                <span class="wp-ai-search-conversation-card__title"><?php echo esc_html($conversation['title']); ?></span>
                                <span class="wp-ai-search-conversation-card__meta">
                                    <?php echo esc_html($user_label); ?> ·
                                    <?php printf(esc_html(_n('%s message', '%s messages', $conversation['message_count'], 'wp-ai-search')), esc_html(number_format_i18n($conversation['message_count']))); ?> ·
                                    <?php echo esc_html(get_date_from_gmt($conversation['updated_at'], get_option('date_format') . ' ' . get_option('time_format'))); ?>
                                </span>
                                <?php if ($conversation['last_user_message']) : ?>
                                    <span class="wp-ai-search-conversation-card__excerpt"><?php echo esc_html($conversation['last_user_message']); ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ($conversations_data['total_pages'] > 1) : ?>
                        <div class="tablenav bottom">
                            <div class="tablenav-pages">
                                <?php
                                echo wp_kses_post(paginate_links(array(
                                    'base' => add_query_arg('paged', '%#%'),
                                    'format' => '',
                                    'prev_text' => '&laquo;',
                                    'next_text' => '&raquo;',
                                    'total' => $conversations_data['total_pages'],
                                    'current' => $conversations_data['current_page'],
                                    'add_args' => array(
                                        's' => $search,
                                    ),
                                )));
                                ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="wp-ai-search-conversation-detail">
                    <?php if (!$selected_conversation) : ?>
                        <div class="wp-ai-search-empty-admin-state">
                            <?php esc_html_e('Select a conversation to review the full thread.', 'wp-ai-search'); ?>
                        </div>
                    <?php else : ?>
                        <header class="wp-ai-search-conversation-detail__header">
                            <div>
                                <h2><?php echo esc_html($selected_conversation['title']); ?></h2>
                                <p>
                                    <?php printf(esc_html__('Conversation #%d · Updated %s', 'wp-ai-search'), absint($selected_conversation['id']), esc_html(get_date_from_gmt($selected_conversation['updated_at'], get_option('date_format') . ' ' . get_option('time_format')))); ?>
                                </p>
                            </div>
                            <span class="wp-ai-search-status-pill"><?php echo esc_html($selected_conversation['status']); ?></span>
                        </header>

                        <div class="wp-ai-search-admin-thread">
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
                                        <time><?php echo esc_html(get_date_from_gmt($message['created_at'], get_option('date_format') . ' ' . get_option('time_format'))); ?></time>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="wp_ai_search_delete_conversation">
                            <input type="hidden" name="conversation_id" value="<?php echo esc_attr((string) $selected_conversation['id']); ?>">
                            <?php wp_nonce_field('wp_ai_search_delete_conversation_' . $selected_conversation['id']); ?>
                            <p>
                                <label>
                                    <input type="checkbox" name="confirm_delete" value="1" required>
                                    <?php esc_html_e('Permanently delete this conversation and all of its messages from this site.', 'wp-ai-search'); ?>
                                </label>
                            </p>
                            <button type="submit" class="button"><?php esc_html_e('Delete conversation', 'wp-ai-search'); ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php else : ?>
            <p class="description">
                <?php esc_html_e('Error logs are kept for troubleshooting failed requests, blocked requests, and system problems.', 'wp-ai-search'); ?>
            </p>

            <div class="tablenav top">
                <form method="get">
                    <input type="hidden" name="page" value="wp-ai-search-error-logs">

                    <div class="alignleft actions">
                        <label for="date-from" class="screen-reader-text"><?php esc_html_e('From Date', 'wp-ai-search'); ?></label>
                        <input type="date" id="date-from" name="date_from" value="<?php echo esc_attr($date_from); ?>">

                        <label for="date-to" class="screen-reader-text"><?php esc_html_e('To Date', 'wp-ai-search'); ?></label>
                        <input type="date" id="date-to" name="date_to" value="<?php echo esc_attr($date_to); ?>">

                        <?php submit_button(__('Filter', 'wp-ai-search'), 'action', false, false); ?>

                        <?php if ($date_from || $date_to || $search) : ?>
                            <a href="<?php echo esc_url($errors_url); ?>" class="button">
                                <?php esc_html_e('Reset', 'wp-ai-search'); ?>
                            </a>
                        <?php endif; ?>
                    </div>

                    <p class="search-box">
                        <label class="screen-reader-text" for="log-search-input"><?php esc_html_e('Search Error Logs', 'wp-ai-search'); ?></label>
                        <input type="search" id="log-search-input" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search error logs...', 'wp-ai-search'); ?>">
                        <?php submit_button(__('Search', 'wp-ai-search'), 'action', false, false, array('id' => 'search-submit')); ?>
                    </p>
                </form>

                <div class="alignright actions">
                    <?php if (!empty($logs_data['items'])) : ?>
                        <button id="delete-selected-logs" class="button"><?php esc_html_e('Delete Selected', 'wp-ai-search'); ?></button>
                        <button id="delete-all-logs" class="button"><?php esc_html_e('Delete All Error Logs', 'wp-ai-search'); ?></button>
                    <?php endif; ?>
                </div>

                <br class="clear">
            </div>

            <form id="logs-filter" method="post">
                <table class="wp-list-table widefat fixed striped logs-table">
                    <thead>
                        <tr>
                            <td id="cb" class="manage-column column-cb check-column"><input id="cb-select-all" type="checkbox"></td>
                            <th scope="col" class="manage-column column-date"><?php esc_html_e('Date', 'wp-ai-search'); ?></th>
                            <th scope="col" class="manage-column column-message"><?php esc_html_e('Error', 'wp-ai-search'); ?></th>
                            <th scope="col" class="manage-column column-actions"><?php esc_html_e('Actions', 'wp-ai-search'); ?></th>
                        </tr>
                    </thead>

                    <tbody id="the-list">
                        <?php if (empty($logs_data['items'])) : ?>
                            <tr><td colspan="4"><?php esc_html_e('No error logs found.', 'wp-ai-search'); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ($logs_data['items'] as $log) : ?>
                                <tr id="log-<?php echo esc_attr($log->id); ?>">
                                    <th scope="row" class="check-column">
                                        <input type="checkbox" name="log_ids[]" value="<?php echo esc_attr($log->id); ?>">
                                    </th>
                                    <td class="column-date">
                                        <?php echo esc_html(get_date_from_gmt($log->created_at, get_option('date_format') . ' ' . get_option('time_format'))); ?>
                                    </td>
                                    <td class="column-message">
                                        <span class="log-level log-level-error"><?php esc_html_e('Error', 'wp-ai-search'); ?></span>
                                        <div class="log-message"><?php echo esc_html($log->message); ?></div>
                                    </td>
                                    <td class="column-actions">
                                        <?php if (!empty($log->context)) : ?>
                                            <button type="button" class="view-context button button-secondary button-small" data-context="<?php echo esc_attr(wp_json_encode($log->context)); ?>">
                                                <?php esc_html_e('View Context', 'wp-ai-search'); ?>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </form>

            <?php if ($logs_data['total_pages'] > 1) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <?php
                        echo wp_kses_post(paginate_links(array(
                            'base' => add_query_arg('paged', '%#%'),
                            'format' => '',
                            'prev_text' => '&laquo;',
                            'next_text' => '&raquo;',
                            'total' => $logs_data['total_pages'],
                            'current' => $logs_data['current_page'],
                            'add_args' => array(
                                'date_from' => $date_from,
                                'date_to' => $date_to,
                                's' => $search,
                            ),
                        )));
                        ?>
                    </div>
                </div>
            <?php endif; ?>

            <div id="context-modal" class="wp-ai-search-modal wp-ai-search-modal" style="display: none;">
                <div class="wp-ai-search-modal-overlay wp-ai-search-modal-overlay"></div>
                <div class="wp-ai-search-modal-content wp-ai-search-modal-content">
                    <div class="wp-ai-search-modal-header wp-ai-search-modal-header">
                        <h2><?php esc_html_e('Error Context', 'wp-ai-search'); ?></h2>
                        <button type="button" class="wp-ai-search-modal-close wp-ai-search-modal-close">&times;</button>
                    </div>
                    <div class="wp-ai-search-modal-body wp-ai-search-modal-body">
                        <pre id="context-data"></pre>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
