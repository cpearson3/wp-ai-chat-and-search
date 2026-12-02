<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin Logs Class
 * 
 * Handles the admin interface for viewing and managing logs
 */
class Admin_Logs {
    /**
     * Initialize the admin logs functionality
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_scripts'));
        add_action('wp_ajax_wp_ai_search_view_conversation', array(__CLASS__, 'ajax_view_conversation'));
        add_action('wp_ajax_wp_ai_search_delete_logs', array(__CLASS__, 'ajax_delete_logs'));
        add_action('wp_ajax_wp_ai_search_delete_all_logs', array(__CLASS__, 'ajax_delete_all_logs'));
        add_action('admin_post_wp_ai_search_delete_conversation', array(__CLASS__, 'delete_conversation'));
    }
    
    /**
     * Add the logs page to the admin menu
     */
    public static function add_admin_menu() {
        add_menu_page(
            __('AI Chat and Search', 'wp-ai-search'),
            __('AI Chat and Search', 'wp-ai-search'),
            'manage_options',
            'wp-ai-search',
            array(__CLASS__, 'render_dashboard_page'),
            'dashicons-search',
            30
        );
        
        add_submenu_page(
            'wp-ai-search',
            __('Conversations', 'wp-ai-search'),
            __('Conversations', 'wp-ai-search'),
            'manage_options',
            'wp-ai-search-logs',
            array(__CLASS__, 'render_logs_page')
        );

        add_submenu_page(
            'wp-ai-search',
            __('Search Test', 'wp-ai-search'),
            __('Search Test', 'wp-ai-search'),
            'manage_options',
            'wp-ai-search-test',
            [WP_AI_Search::get_instance(), 'render_search_test_page']
        );

        add_submenu_page(
            'wp-ai-search',
            __('Logs', 'wp-ai-search'),
            __('Logs', 'wp-ai-search'),
            'manage_options',
            'wp-ai-search-error-logs',
            array(__CLASS__, 'render_operational_logs_page')
        );
    }
    
    /**
     * Enqueue scripts and styles for the logs page
     */
    public static function enqueue_scripts($hook) {
        // Load shared admin styles on all plugin pages
        if (strpos($hook, 'wp-ai-search') !== false || strpos($hook, 'ai-search') !== false || $hook === 'toplevel_page_wp-ai-search') {
            // Enqueue Admin Theme
            wp_enqueue_style(
                'wp-ai-search-admin-theme', 
                PLUGIN_URL . 'assets/css/admin-theme.css', 
                array(), 
                PLUGIN_VERSION
            );
            
            wp_enqueue_style('wp-ai-search-admin', PLUGIN_URL . 'assets/css/admin-logs.css', array(), PLUGIN_VERSION);
        }
        
        // Load dashboard-specific scripts on the dashboard page
        if ('toplevel_page_wp-ai-search' === $hook || strpos($hook, 'toplevel_page_wp-ai-search') !== false) {
            wp_enqueue_script('wp-ai-search-admin-dashboard', PLUGIN_URL . 'assets/js/admin-dashboard.js', array('jquery'), PLUGIN_VERSION, true);
            
            $activity_data = DB_Logger::get_30_day_activity();
            wp_localize_script('wp-ai-search-admin-dashboard', 'wpAiSearchActivityData', $activity_data);
        }
        
        if (str_ends_with($hook, '_page_wp-ai-search-logs')) {
            wp_enqueue_script('wp-ai-search-admin-conversations', PLUGIN_URL . 'assets/js/admin-conversations.js', [], PLUGIN_VERSION, true);
            wp_localize_script('wp-ai-search-admin-conversations', 'wpAiSearchConversations', [
                'url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('wp_ai_search_view_conversation'),
                'loading' => __('Loading conversation...', 'wp-ai-search'),
                'loaded' => __('Conversation loaded.', 'wp-ai-search'),
                'missing' => __('This conversation is no longer available. Select another conversation.', 'wp-ai-search'),
                'error' => __('Could not load the conversation. Select it again to retry.', 'wp-ai-search'),
            ]);
        }

        if (str_ends_with($hook, '_page_wp-ai-search-test')) {
            wp_enqueue_style('wp-ai-search-admin-test', PLUGIN_URL . 'assets/css/admin-search-test.css', ['wp-ai-search-admin-theme'], PLUGIN_VERSION);
        }

        // Keep the legacy slug so bookmarked admin URLs still work.
        if (strpos($hook, 'wp-ai-search-error-logs') !== false) {
            wp_enqueue_script('wp-ai-search-admin-logs', PLUGIN_URL . 'assets/js/admin-logs.js', array('jquery'), PLUGIN_VERSION, true);
            
            wp_localize_script('wp-ai-search-admin-logs', 'wpAiSearchLogs', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('wp_ai_search_logs_nonce'),
                'confirmDelete' => __('Are you sure you want to delete the selected logs?', 'wp-ai-search'),
                'confirmDeleteAll' => __('Permanently delete every error entry on this site, including entries on other pages? Info, Warning, and Debug entries will be kept.', 'wp-ai-search'),
                'noLogsSelected' => __('No logs selected', 'wp-ai-search'),
                'ajaxError' => __('Request failed. Please try again.', 'wp-ai-search'),
                'currentLevel' => DB_Logger::LEVEL_ERROR,
            ));
        }
        
        // Load API-specific scripts on the Settings page
        if (strpos($hook, 'wp-ai-search-settings') !== false) {
            wp_enqueue_style('wp-ai-search-admin-api', PLUGIN_URL . 'assets/css/admin-api.css', array(), PLUGIN_VERSION);
            wp_enqueue_script('wp-ai-search-admin-api', PLUGIN_URL . 'assets/js/admin-api.js', array('jquery'), PLUGIN_VERSION, true);
        }
    }
    
    /**
     * Render the logs admin page
     */
    public static function render_logs_page() {
        // Check user capabilities
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $view = 'conversations';
        $delete_status = isset($_GET['conversation_delete']) && is_string($_GET['conversation_delete'])
            ? sanitize_key(wp_unslash($_GET['conversation_delete']))
            : '';

        // Get current filters and pagination
        $page = isset($_GET['paged']) ? max(1, intval(wp_unslash($_GET['paged']))) : 1;
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $conversation_id = self::parse_conversation_id($_GET['conversation_id'] ?? null);
        
        $conversations_data = WP_AI_Search_Conversations::get_conversations_for_admin(array(
            'page' => $page,
            'per_page' => 12,
            'search' => $search,
        ));
        $selected_conversation = $conversation_id ? WP_AI_Search_Conversations::get_conversation_for_admin($conversation_id) : null;
        $conversation_stats = WP_AI_Search_Conversations::get_admin_stats();

        include PLUGIN_DIR . 'templates/admin-logs.php';
    }

    public static function ajax_view_conversation() {
        if (!current_user_can('manage_options') || !check_ajax_referer('wp_ai_search_view_conversation', 'nonce', false)) {
            wp_send_json_error(null, 403);
        }

        $conversation_id = self::parse_conversation_id($_POST['conversation_id'] ?? null);
        if (!$conversation_id) {
            wp_send_json_error(null, 400);
        }

        $selected_conversation = WP_AI_Search_Conversations::get_conversation_for_admin($conversation_id);
        if (!$selected_conversation) {
            wp_send_json_error(null, 404);
        }

        ob_start();
        include PLUGIN_DIR . 'templates/admin-conversation-detail.php';
        wp_send_json_success(ob_get_clean());
    }

    public static function format_local_date($value) {
        // Conversation and log timestamps are written in the site timezone.
        $timezone = wp_timezone();
        $date = date_create_immutable_from_format('!Y-m-d H:i:s', $value, $timezone);
        return $date && $date->format('Y-m-d H:i:s') === $value
            ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $date->getTimestamp(), $timezone)
            : __('Date unavailable', 'wp-ai-search');
    }

    private static function parse_conversation_id($value) {
        return is_string($value)
            ? filter_var(wp_unslash($value), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
    }

    public static function delete_conversation() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to delete conversations.', 'wp-ai-search'), '', ['response' => 403]);
        }

        $conversation_id = self::parse_conversation_id($_POST['conversation_id'] ?? null);
        if (!$conversation_id || ($_POST['confirm_delete'] ?? '') !== '1') {
            wp_die(esc_html__('Select a conversation and confirm its deletion.', 'wp-ai-search'), '', ['response' => 400]);
        }
        check_admin_referer('wp_ai_search_delete_conversation_' . $conversation_id);

        $deleted = WP_AI_Search_Conversations::delete_conversation($conversation_id);
        $result = $deleted === false ? 'failed' : ($deleted > 0 ? 'deleted' : 'not_found');
        wp_safe_redirect(add_query_arg('conversation_delete', $result, admin_url('admin.php?page=wp-ai-search-logs')), 303);
        exit;
    }

    public static function render_operational_logs_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $view = 'logs';
        $page = max(1, (int) self::log_filter('paged'));
        $log_levels = DB_Logger::get_log_levels();
        $level = self::log_filter('level');
        $level = isset($log_levels[$level]) ? $level : '';
        $date_from = self::log_filter('date_from');
        $date_to = self::log_filter('date_to');
        $search = self::log_filter('s');

        $logs_data = DB_Logger::get_logs(array(
            'page' => $page,
            'per_page' => 10,
            'level' => $level,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'search' => $search
        ));
        
        include PLUGIN_DIR . 'templates/admin-logs.php';
    }

    private static function log_filter($key) {
        $value = $_GET[$key] ?? '';
        return is_string($value) ? sanitize_text_field(wp_unslash($value)) : '';
    }
    
    /**
     * AJAX handler for deleting specific logs
     */
    public static function ajax_delete_logs() {
        // Check nonce
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'wp_ai_search_logs_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'wp-ai-search')));
            exit;
        }
        
        // Check user capabilities
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('You do not have permission to do this', 'wp-ai-search')));
            exit;
        }
        
        // Get and validate log IDs
        $submitted_ids = $_POST['log_ids'] ?? [];
        $log_ids = is_array($submitted_ids)
            ? array_values(array_filter(array_map([self::class, 'parse_conversation_id'], $submitted_ids)))
            : [];
        
        if (empty($log_ids)) {
            wp_send_json_error(array('message' => __('No logs selected', 'wp-ai-search')));
            exit;
        }
        
        // Delete logs
        $deleted = DB_Logger::delete_logs($log_ids);
        
        if ($deleted !== false) {
            wp_send_json_success(array(
                'message' => sprintf(__('%d logs deleted successfully', 'wp-ai-search'), $deleted)
            ));
        } else {
            wp_send_json_error(array('message' => __('Failed to delete logs', 'wp-ai-search')));
        }
        
        exit;
    }
    
    /**
     * AJAX handler for deleting all error entries.
     */
    public static function ajax_delete_all_logs() {
        // Check nonce
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'wp_ai_search_logs_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'wp-ai-search')));
            exit;
        }
        
        // Check user capabilities
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('You do not have permission to do this', 'wp-ai-search')));
            exit;
        }
        
        $level = $_POST['log_level'] ?? '';
        if (!is_string($level) || wp_unslash($level) !== DB_Logger::LEVEL_ERROR) {
            wp_send_json_error(array('message' => __('Bulk deletion is limited to error entries.', 'wp-ai-search')));
            exit;
        }

        $deleted = DB_Logger::delete_logs_by_level(DB_Logger::LEVEL_ERROR);
        
        if ($deleted !== false) {
            wp_send_json_success(array(
                'message' => __('All error entries deleted.', 'wp-ai-search')
            ));
        } else {
            wp_send_json_error(array('message' => __('Failed to delete logs', 'wp-ai-search')));
        }
        
        exit;
    }
    
    /**
     * Render the dashboard page
     * This serves as the main plugin admin page
     */
    public static function render_dashboard_page() {
        // Check user capabilities
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Include dashboard template
        include PLUGIN_DIR . 'templates/admin-dashboard.php';
    }
}
