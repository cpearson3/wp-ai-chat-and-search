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
            __('Error Logs', 'wp-ai-search'),
            __('Error Logs', 'wp-ai-search'),
            'manage_options',
            'wp-ai-search-error-logs',
            array(__CLASS__, 'render_error_logs_page')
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
        
        // Load logs-specific scripts only on the error logs page
        if (strpos($hook, 'wp-ai-search-error-logs') !== false) {
            wp_enqueue_script('wp-ai-search-admin-logs', PLUGIN_URL . 'assets/js/admin-logs.js', array('jquery'), PLUGIN_VERSION, true);
            
            wp_localize_script('wp-ai-search-admin-logs', 'wpAiSearchLogs', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('wp_ai_search_logs_nonce'),
                'confirmDelete' => __('Are you sure you want to delete the selected logs?', 'wp-ai-search'),
                'confirmDeleteAll' => __('Are you sure you want to delete all visible error logs? This cannot be undone.', 'wp-ai-search'),
                'noLogsSelected' => __('No logs selected', 'wp-ai-search'),
                'ajaxError' => __('Request failed. Please try again.', 'wp-ai-search'),
                'currentLevel' => WP_AI_SEARCH_LOG_ERROR,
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
        $conversation_id = isset($_GET['conversation_id']) ? absint(wp_unslash($_GET['conversation_id'])) : 0;
        
        $conversations_data = WP_AI_Search_Conversations::get_conversations_for_admin(array(
            'page' => $page,
            'per_page' => 12,
            'search' => $search,
        ));
        $selected_conversation = $conversation_id ? WP_AI_Search_Conversations::get_conversation_for_admin($conversation_id) : null;
        $conversation_stats = WP_AI_Search_Conversations::get_admin_stats();

        include PLUGIN_DIR . 'templates/admin-logs.php';
    }

    public static function delete_conversation() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to delete conversations.', 'wp-ai-search'), '', ['response' => 403]);
        }

        $submitted_id = $_POST['conversation_id'] ?? null;
        $conversation_id = is_string($submitted_id)
            ? filter_var(wp_unslash($submitted_id), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if (!$conversation_id || ($_POST['confirm_delete'] ?? '') !== '1') {
            wp_die(esc_html__('Select a conversation and confirm its deletion.', 'wp-ai-search'), '', ['response' => 400]);
        }
        check_admin_referer('wp_ai_search_delete_conversation_' . $conversation_id);

        $deleted = WP_AI_Search_Conversations::delete_conversation($conversation_id);
        $result = $deleted === false ? 'failed' : ($deleted > 0 ? 'deleted' : 'not_found');
        wp_safe_redirect(add_query_arg('conversation_delete', $result, admin_url('admin.php?page=wp-ai-search-logs')), 303);
        exit;
    }

    public static function render_error_logs_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $view = 'errors';
        $page = isset($_GET['paged']) ? max(1, intval(wp_unslash($_GET['paged']))) : 1;
        $per_page = 10;
        $level = WP_AI_SEARCH_LOG_ERROR;
        $date_from = isset($_GET['date_from']) ? sanitize_text_field(wp_unslash($_GET['date_from'])) : '';
        $date_to = isset($_GET['date_to']) ? sanitize_text_field(wp_unslash($_GET['date_to'])) : '';
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';

        $logs_data = DB_Logger::get_logs(array(
            'page' => $page,
            'per_page' => $per_page,
            'level' => $level,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'search' => $search
        ));
        
        include PLUGIN_DIR . 'templates/admin-logs.php';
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
        $log_ids = isset($_POST['log_ids']) ? array_map('intval', (array) wp_unslash($_POST['log_ids'])) : array();
        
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
     * AJAX handler for deleting all logs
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
        
        $level = isset($_POST['log_level']) ? sanitize_key(wp_unslash($_POST['log_level'])) : '';
        $deleted = $level ? DB_Logger::delete_logs_by_level($level) : DB_Logger::delete_all_logs();
        
        if ($deleted !== false) {
            wp_send_json_success(array(
                'message' => __('All logs deleted successfully', 'wp-ai-search')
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
