<?php
if (!defined('ABSPATH')) {
    exit;
}

// Get 30-day activity data
$activity_data = DB_Logger::get_30_day_activity();
?>

<div class="wrap wp-ai-search-dashboard">
    <?php require_once PLUGIN_DIR . 'templates/admin-header.php'; ?>
    
    <div class="wp-ai-search-content wp-ai-search-content">
        <!-- 30-Day Activity Chart -->
        <div class="wp-ai-search-admin-card wp-ai-search-admin-card wp-ai-search-chart-card wp-ai-search-chart-card">
            <div class="wp-ai-search-admin-card-header wp-ai-search-admin-card-header">
                <h2><span class="dashicons dashicons-chart-line"></span> <?php _e('Request Activity (Past 30 Days)', 'wp-ai-search'); ?></h2>
            </div>
            <div class="wp-ai-search-admin-card-body wp-ai-search-admin-card-body">
                <div class="wp-ai-search-chart-legend wp-ai-search-chart-legend">
                    <span class="legend-item"><span class="legend-color" style="background-color: #4A90E2;"></span> <?php _e('Total Requests', 'wp-ai-search'); ?></span>
                    <span class="legend-item"><span class="legend-color" style="background-color: #275c4d;"></span> <?php _e('Success', 'wp-ai-search'); ?></span>
                    <span class="legend-item"><span class="legend-color" style="background-color: #E74C3C;"></span> <?php _e('Errors', 'wp-ai-search'); ?></span>
                    <span class="legend-item"><span class="legend-color" style="background-color: #F39C12;"></span> <?php _e('Blocked', 'wp-ai-search'); ?></span>
                </div>
                <div class="wp-ai-search-chart-container wp-ai-search-chart-container">
                    <canvas id="wp-ai-search-activity-chart"></canvas>
                </div>
            </div>
        </div>
        
        <div class="wp-ai-search-dashboard-wrapper wp-ai-search-dashboard-wrapper">
            <div class="wp-ai-search-admin-card wp-ai-search-admin-card">
                <div class="wp-ai-search-admin-card-header wp-ai-search-admin-card-header">
                    <h2><span class="dashicons dashicons-admin-settings"></span> <?php _e('Plugin Settings', 'wp-ai-search'); ?></h2>
                </div>
                <div class="wp-ai-search-admin-card-body wp-ai-search-admin-card-body">
                    <p><?php _e('Configure the core settings of the plugin including API keys, search options, and prompts.', 'wp-ai-search'); ?></p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-search-settings')); ?>" class="button button-primary">
                        <?php _e('Manage Settings', 'wp-ai-search'); ?>
                    </a>
                </div>
            </div>
            
            <div class="wp-ai-search-admin-card wp-ai-search-admin-card">
                <div class="wp-ai-search-admin-card-header wp-ai-search-admin-card-header">
                    <h2><span class="dashicons dashicons-format-chat"></span> <?php _e('Review Conversations', 'wp-ai-search'); ?></h2>
                </div>
                <div class="wp-ai-search-admin-card-body wp-ai-search-admin-card-body">
                    <p><?php _e('Review visitor conversations, inspect AI responses, and use the Logs tab to troubleshoot requests.', 'wp-ai-search'); ?></p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-search-logs')); ?>" class="button button-primary">
                        <?php _e('Review Conversations', 'wp-ai-search'); ?>
                    </a>
                </div>
            </div>
        </div>
        
        <div class="wp-ai-search-admin-card wp-ai-search-admin-card">
            <div class="wp-ai-search-admin-card-header wp-ai-search-admin-card-header">
                <h2><span class="dashicons dashicons-shield"></span> <?php _e('Privacy Notice', 'wp-ai-search'); ?></h2>
            </div>
            <div class="wp-ai-search-admin-card-body wp-ai-search-admin-card-body">
                <p>
                    <?php _e('This plugin sends search queries and site content to configured AI providers (e.g., Google Gemini, OpenAI, Anthropic) to generate search summaries and answers.', 'wp-ai-search'); ?>
                </p>
                <p>
                    <?php _e('Review your AI provider\'s privacy policy and data handling practices before enabling search features. You can configure AI providers and models in the Settings page.', 'wp-ai-search'); ?>
                </p>
                <p>
                    <?php esc_html_e('When logging is enabled, submitted AI search queries are also stored in the WordPress database for this site.', 'wp-ai-search'); ?>
                </p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-search-settings')); ?>" class="button button-secondary">
                    <?php _e('Review AI Provider Settings', 'wp-ai-search'); ?>
                </a>
            </div>
        </div>

        <div class="wp-ai-search-dashboard-stats wp-ai-search-dashboard-stats">
            <h2><?php _e('Plugin Information', 'wp-ai-search'); ?></h2>
            <table class="widefat">
                <tbody>
                    <tr>
                        <th><?php _e('Plugin Version', 'wp-ai-search'); ?></th>
                        <td><?php echo esc_html(PLUGIN_VERSION); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('Log Database', 'wp-ai-search'); ?></th>
                        <td>
                            <?php
                            global $wpdb;
                            $table_name = DB_Logger::get_table_name();
                            $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name;
                            
                            if ($table_exists) {
                                $log_count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
                                echo '<span class="dashicons dashicons-yes" style="color:green;"></span> ';
                                echo esc_html(sprintf(__('Table exists with %s log entries', 'wp-ai-search'), number_format_i18n($log_count)));
                            } else {
                                echo '<span class="dashicons dashicons-no" style="color:red;"></span> ';
                                echo esc_html__('Table not found. Please deactivate and reactivate the plugin.', 'wp-ai-search');
                            }
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php _e('Logging Status', 'wp-ai-search'); ?></th>
                        <td>
                            <?php if (get_option('wp_ai_search_plugin_enable_logging', false)): ?>
                                <span class="dashicons dashicons-yes" style="color:green;"></span> <?php _e('Enabled', 'wp-ai-search'); ?>
                            <?php else: ?>
                                <span class="dashicons dashicons-no" style="color:orange;"></span> <?php _e('Disabled', 'wp-ai-search'); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    </div> <!-- Close wp-ai-search-admin -->
</div>
