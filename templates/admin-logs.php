<?php
if (!defined('ABSPATH')) {
    exit;
}

$base_url = admin_url('admin.php?page=wp-ai-search-logs');
$logs_url = admin_url('admin.php?page=wp-ai-search-error-logs');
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

            <div class="wp-ai-search-log-toolbar">
                <form method="get" class="wp-ai-search-log-toolbar__form">
                    <input type="hidden" name="page" value="wp-ai-search-logs">
                    <div class="wp-ai-search-log-toolbar__group">
                        <label class="screen-reader-text" for="conversation-search-input"><?php esc_html_e('Search Conversations', 'wp-ai-search'); ?></label>
                        <input type="search" id="conversation-search-input" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search conversations...', 'wp-ai-search'); ?>">
                        <?php submit_button(__('Search', 'wp-ai-search'), 'action', false, false, array('id' => 'search-submit')); ?>
                    </div>
                </form>
            </div>

            <div class="wp-ai-search-conversation-admin" data-conversation-viewer>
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
                                    's' => rawurlencode($search),
                                    'paged' => $conversations_data['current_page'],
                                ),
                                $base_url
                            );
                            $user_label = $conversation['user_id']
                                ? sprintf(__('User #%d', 'wp-ai-search'), $conversation['user_id'])
                                : __('Guest visitor', 'wp-ai-search');
                            ?>
                            <a class="wp-ai-search-conversation-card <?php echo $is_selected ? 'is-selected' : ''; ?>" href="<?php echo esc_url($detail_url); ?>"
                                data-conversation-id="<?php echo esc_attr((string) $conversation['id']); ?>" aria-controls="wp-ai-search-conversation-detail" <?php echo $is_selected ? 'aria-current="true"' : ''; ?>>
                                <span class="wp-ai-search-conversation-card__title"><?php echo esc_html(Admin_Logs::format_local_date($conversation['created_at'])); ?></span>
                                <span class="wp-ai-search-conversation-card__meta">
                                    <?php echo esc_html($user_label); ?> ·
                                    <?php printf(esc_html(_n('%s message', '%s messages', $conversation['message_count'], 'wp-ai-search')), esc_html(number_format_i18n($conversation['message_count']))); ?> ·
                                    <?php printf(esc_html__('Updated %s', 'wp-ai-search'), esc_html(Admin_Logs::format_local_date($conversation['updated_at']))); ?>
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

                <div class="wp-ai-search-conversation-detail" id="wp-ai-search-conversation-detail" role="region" aria-label="<?php esc_attr_e('Conversation detail', 'wp-ai-search'); ?>" tabindex="-1">
                    <template>
                        <div class="wp-ai-search-empty-admin-state"><?php esc_html_e('Select a conversation to review the full thread.', 'wp-ai-search'); ?></div>
                    </template>
                    <p class="screen-reader-text" role="status" data-conversation-status></p>
                    <div data-conversation-content>
                        <?php include PLUGIN_DIR . 'templates/admin-conversation-detail.php'; ?>
                    </div>
                </div>
            </div>
        <?php else : ?>
            <p class="description">
                <?php esc_html_e('Review search queries and other events recorded when logging is enabled.', 'wp-ai-search'); ?>
            </p>

            <div class="wp-ai-search-log-toolbar">
                <form method="get" class="wp-ai-search-log-toolbar__form">
                    <input type="hidden" name="page" value="wp-ai-search-error-logs">

                    <div class="wp-ai-search-log-toolbar__group">
                        <label for="log-level" class="screen-reader-text"><?php esc_html_e('Log level', 'wp-ai-search'); ?></label>
                        <select id="log-level" name="level">
                            <option value=""><?php esc_html_e('All levels', 'wp-ai-search'); ?></option>
                            <?php foreach ($log_levels as $key => $label) : ?>
                                <option value="<?php echo esc_attr($key); ?>" <?php selected($level, $key); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="date-from" class="screen-reader-text"><?php esc_html_e('From Date', 'wp-ai-search'); ?></label>
                        <input type="date" id="date-from" name="date_from" value="<?php echo esc_attr($date_from); ?>">

                        <label for="date-to" class="screen-reader-text"><?php esc_html_e('To Date', 'wp-ai-search'); ?></label>
                        <input type="date" id="date-to" name="date_to" value="<?php echo esc_attr($date_to); ?>">

                        <?php submit_button(__('Filter', 'wp-ai-search'), 'action', false, false); ?>

                        <?php if ($level !== '' || $date_from !== '' || $date_to !== '' || $search !== '') : ?>
                            <a href="<?php echo esc_url($logs_url); ?>" class="button">
                                <?php esc_html_e('Reset', 'wp-ai-search'); ?>
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="wp-ai-search-log-toolbar__group">
                        <label class="screen-reader-text" for="log-search-input"><?php esc_html_e('Search Logs', 'wp-ai-search'); ?></label>
                        <input type="search" id="log-search-input" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search logs...', 'wp-ai-search'); ?>">
                        <?php submit_button(__('Search', 'wp-ai-search'), 'action', false, false, array('id' => 'search-submit')); ?>
                    </div>
                </form>

                <?php if (!empty($logs_data['items'])) : ?>
                    <div class="wp-ai-search-log-toolbar__group">
                        <button type="button" id="delete-selected-logs" class="button"><?php esc_html_e('Delete Selected', 'wp-ai-search'); ?></button>
                        <?php if ($level === DB_Logger::LEVEL_ERROR && $date_from === '' && $date_to === '' && $search === '') : ?>
                            <button type="button" id="delete-all-logs" class="button"><?php esc_html_e('Delete All Errors', 'wp-ai-search'); ?></button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <form id="logs-filter" class="wp-ai-search-log-table-scroll" method="post" tabindex="0" aria-label="<?php esc_attr_e('Log entries', 'wp-ai-search'); ?>">
                <table class="wp-list-table widefat fixed striped logs-table">
                    <thead>
                        <tr>
                            <td id="cb" class="manage-column column-cb check-column"><input id="cb-select-all" type="checkbox" aria-label="<?php esc_attr_e('Select all visible log entries', 'wp-ai-search'); ?>"></td>
                            <th scope="col" class="manage-column column-level"><?php esc_html_e('Level', 'wp-ai-search'); ?></th>
                            <th scope="col" class="manage-column column-message"><?php esc_html_e('Message', 'wp-ai-search'); ?></th>
                            <th scope="col" class="manage-column column-date"><?php esc_html_e('Date', 'wp-ai-search'); ?></th>
                            <th scope="col" class="manage-column column-actions"><?php esc_html_e('Actions', 'wp-ai-search'); ?></th>
                        </tr>
                    </thead>

                    <tbody id="the-list">
                        <?php if (empty($logs_data['items'])) : ?>
                            <tr><td colspan="5"><?php esc_html_e('No log entries found.', 'wp-ai-search'); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ($logs_data['items'] as $log) : ?>
                                <?php $known_level = isset($log_levels[$log->log_level]); ?>
                                <tr id="log-<?php echo esc_attr($log->id); ?>">
                                    <th scope="row" class="check-column">
                                        <input type="checkbox" name="log_ids[]" value="<?php echo esc_attr($log->id); ?>" aria-label="<?php echo esc_attr(sprintf(__('Select log entry %d', 'wp-ai-search'), $log->id)); ?>">
                                    </th>
                                    <td class="column-level">
                                        <span class="log-level<?php echo $known_level ? ' log-level-' . esc_attr($log->log_level) : ''; ?>"><?php echo esc_html($log_levels[$log->log_level] ?? $log->log_level); ?></span>
                                    </td>
                                    <td class="column-message">
                                        <div class="log-message"><?php echo esc_html($log->message); ?></div>
                                    </td>
                                    <td class="column-date">
                                        <?php echo esc_html(Admin_Logs::format_local_date($log->created_at)); ?>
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
                            'base' => $logs_url . '%_%',
                            'format' => '&paged=%#%',
                            'prev_text' => '&laquo;',
                            'next_text' => '&raquo;',
                            'total' => $logs_data['total_pages'],
                            'current' => $logs_data['current_page'],
                            'add_args' => array(
                                'level' => rawurlencode($level),
                                'date_from' => rawurlencode($date_from),
                                'date_to' => rawurlencode($date_to),
                                's' => rawurlencode($search),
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
                        <h2><?php esc_html_e('Log Context', 'wp-ai-search'); ?></h2>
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
