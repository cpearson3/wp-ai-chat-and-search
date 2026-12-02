<?php
/**
 * Plugin Name: AI Chat and Search for WordPress
 * Plugin URI: https://github.com/cpearson3/wp-ai-chat-and-search
 * Description: AI chat and search for WordPress with conversational answers grounded in site content.
 * Version: 1.0.3
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Author: Clarence Pearson
 * Author URI: https://clarencepearson.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-ai-search
 */

use WordPress\AiClient\AiClient;

if (!defined('ABSPATH')) {
    exit;
}

// Define log level constants
define('WP_AI_SEARCH_LOG_INFO', 'info');
define('WP_AI_SEARCH_LOG_WARNING', 'warning');
define('WP_AI_SEARCH_LOG_ERROR', 'error');
define('WP_AI_SEARCH_LOG_DEBUG', 'debug');

// Load Composer dependencies
if (file_exists(dirname(__FILE__) . '/vendor/autoload.php')) {
    require_once dirname(__FILE__) . '/vendor/autoload.php';
}

// Register plugin lifecycle hooks.
register_activation_hook(__FILE__, 'wp_ai_search_activate');
register_deactivation_hook(__FILE__, 'wp_ai_search_deactivate');
register_uninstall_hook(__FILE__, 'wp_ai_search_uninstall');

/**
 * Plugin activation function
 * Creates the logs database table
 */
function wp_ai_search_activate() {
    // Include DB Logger class
    require_once plugin_dir_path(__FILE__) . 'includes/class-db-logger.php';
    require_once plugin_dir_path(__FILE__) . 'includes/class-wp-ai-search-conversations.php';
    
    // Create logs table
    DB_Logger::create_table();
    WP_AI_Search_Conversations::create_tables();
}

function wp_ai_search_deactivate($network_deactivating) {
    require_once plugin_dir_path(__FILE__) . 'includes/class-wp-ai-search-retention.php';
    wp_ai_search_each_site([WP_AI_Search_Retention::class, 'clear_schedule'], $network_deactivating);
}

function wp_ai_search_uninstall() {
    $dir = plugin_dir_path(__FILE__) . 'includes/';
    require_once $dir . 'class-db-logger.php';
    require_once $dir . 'class-wp-ai-search-conversations.php';
    require_once $dir . 'class-wp-ai-search-retention.php';

    wp_ai_search_each_site(static function() {
        WP_AI_Search_Retention::clear_schedule();
        DB_Logger::drop_table();
        WP_AI_Search_Conversations::drop_tables();

        foreach ([
            'modal_title', 'search_input_placeholder', 'common_questions', 'replace_wp_search',
            'enable_logging', 'searchable_post_types', 'max_search_results', 'ai_provider',
            'extraction_model', 'generative_model', 'integration_token', 'create_summary_prompt',
            'enable_trusted_domains', 'trusted_domains', 'search_custom_fields', 'search_acf_groups',
            'gemini_extraction_model', 'gemini_generative_model',
        ] as $option) {
            delete_option('wp_ai_search_plugin_' . $option);
        }
        delete_option(WP_AI_Search_Retention::CONVERSATION_OPTION);
        delete_option(WP_AI_Search_Retention::LOG_OPTION);
    }, true);
}

function wp_ai_search_each_site($callback, $network_wide) {
    if (!$network_wide || !is_multisite()) {
        $callback();
        return;
    }

    $offset = 0;
    do {
        $site_ids = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $offset, 'orderby' => 'id', 'order' => 'ASC']);
        foreach ($site_ids as $site_id) {
            switch_to_blog((int) $site_id);
            try {
                $callback();
            } finally {
                restore_current_blog();
            }
        }
        $offset += count($site_ids);
    } while (count($site_ids) === 100);
}

/**
 * Global logging function
 * 
 * @param string|array $message The message to log
 * @param string $level The log level (use WP_AI_SEARCH_LOG_INFO, WP_AI_SEARCH_LOG_WARNING, WP_AI_SEARCH_LOG_ERROR, WP_AI_SEARCH_LOG_DEBUG)
 * @param array $context Additional context data
 * @return bool Whether the log was successfully added
 */
function wp_ai_search_log($message, $level = WP_AI_SEARCH_LOG_INFO, $context = []) {
    // Include DB Logger class if not already included
    if (!class_exists('DB_Logger')) {
        require_once plugin_dir_path(__FILE__) . 'includes/class-db-logger.php';
    }
    
    return DB_Logger::log($message, $level, $context);
}

if (!class_exists('WP_AI_Search')) {
    class WP_AI_Search {
        private static $instance = null;
        private $settings;
        private $core;
        private const AI_SOURCE_LIMIT = 5;

        private function __construct() {
            $this->define_constants();
            $this->init_hooks();
        }

        public static function get_instance() {
            if (null === self::$instance) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function define_constants() {
            define('PLUGIN_VERSION', '1.0.3');
            define('PLUGIN_DIR', plugin_dir_path(__FILE__));
            define('PLUGIN_URL', plugin_dir_url(__FILE__));
        }

        private function init_hooks() {
            add_action('plugins_loaded', array($this, 'init_plugin'));
            add_action('rest_api_init', [$this, 'register_rest_api_routes']);
            add_action('wp_abilities_api_categories_init', array($this, 'register_wordpress_7_ability_categories'));
            add_action('wp_abilities_api_init', array($this, 'register_wordpress_7_abilities'));
        }

        public function init_plugin() {
            $this->load_dependencies();
            $this->init_classes();
        }

        private function load_dependencies() {
            // Load logger classes
            require_once PLUGIN_DIR . '/includes/class-logger.php'; // Keep for backward compatibility
            require_once PLUGIN_DIR . '/includes/class-db-logger.php';
            require_once PLUGIN_DIR . '/includes/class-wp-ai-search-conversations.php';
            require_once PLUGIN_DIR . '/includes/class-wp-ai-search-retention.php';
            require_once PLUGIN_DIR . '/includes/class-admin-logs.php';
            require_once PLUGIN_DIR . '/includes/class-wp-ai-search-prompts.php';
            require_once PLUGIN_DIR . '/includes/class-wp-ai-search-settings.php';
            require_once PLUGIN_DIR . '/includes/class-custom-field-search.php';
            require_once PLUGIN_DIR . '/includes/class-wp-ai-search-core.php';
            require_once PLUGIN_DIR . '/includes/class-wp-ai-search-query.php';
        }

        private function init_classes() {
            // Initialize Admin Logs first (creates main admin menu)
            Admin_Logs::init();
            
            // Initialize Settings
            $this->settings = WP_AI_Search_Settings::get_instance();
            
            // Initialize the core functionality
            if (class_exists('WP_AI_Search_Core')) {
                $this->core = new WP_AI_Search_Core();
            }

            // Initialize the logger
            
            if (class_exists('DB_Logger')) {
                DB_Logger::initialize(); // Initialize database logger
            }

            if (class_exists('WP_AI_Search_Conversations')) {
                WP_AI_Search_Conversations::initialize();
            }

            add_action('init', [WP_AI_Search_Retention::class, 'sync_schedule']);
            add_action(WP_AI_Search_Retention::CRON_HOOK, [WP_AI_Search_Retention::class, 'run']);
        }

        /**
         * Site Search Function
         */
        private function search_site($search_term, $post_ids = null, $taxonomy_id = 0) {
            if (class_exists('WP_AI_Search_Query')) {
                return WP_AI_Search_Query::search($search_term, $post_ids, $taxonomy_id);
            }

            // Get max search results setting
            $max_results = get_option('wp_ai_search_plugin_max_search_results', 3);
            
            // Split search term by comma to handle multiple extracted terms
            $search_terms = array_values(array_filter(array_map('trim', explode(',', $search_term))));
            if (empty($search_terms) && !empty($search_term)) {
                $search_terms = array(trim($search_term));
            }

            $ranked_results = array();
            $candidate_limit = max($max_results * 3, $max_results);

            if (!empty($post_ids) && is_array($post_ids)) {
                $post_ids = array_map('intval', $post_ids);
                $args = array(
                    'post_type' => get_option('wp_ai_search_plugin_searchable_post_types', array('post', 'page')),
                    'post_status' => 'publish',
                    'posts_per_page' => -1,
                    'post__in' => $post_ids,
                    'orderby' => 'post__in',
                );
                $args = $this->add_knowledge_tag_filter($args, $taxonomy_id);

                $search_query = new WP_Query($args);

                if ($search_query->have_posts()) {
                    while ($search_query->have_posts()) {
                        $search_query->the_post();
                        $post_id = get_the_ID();
                        $title = get_the_title();
                        $content = wp_strip_all_tags(get_the_content());
                        $content = apply_filters('wp_ai_search_pre_ai_content', $content, $post_id);

                        $ranked_results[$post_id] = array(
                            'title' => $title,
                            'content' => $content,
                            'permalink' => get_permalink(),
                            'post_id' => $post_id,
                            'match_count' => 0,
                            'title_match_count' => 0,
                            'exact_title_match_count' => 0,
                            'best_position' => PHP_INT_MAX,
                            'position_total' => 0,
                        );

                        foreach ($search_terms as $term_index => $term) {
                            $term_lower = function_exists('mb_strtolower') ? mb_strtolower($term) : strtolower($term);
                            $title_lower = function_exists('mb_strtolower') ? mb_strtolower($title) : strtolower($title);
                            $content_lower = function_exists('mb_strtolower') ? mb_strtolower($content) : strtolower($content);

                            $title_match = false !== strpos($title_lower, $term_lower);
                            $content_match = false !== strpos($content_lower, $term_lower);

                            if ($title_match || $content_match) {
                                $ranked_results[$post_id]['match_count']++;
                                $ranked_results[$post_id]['best_position'] = min($ranked_results[$post_id]['best_position'], $term_index + 1);
                                $ranked_results[$post_id]['position_total'] += $term_index + 1;

                                if ($title_match) {
                                    $ranked_results[$post_id]['title_match_count']++;
                                }

                                if ($title_lower === $term_lower) {
                                    $ranked_results[$post_id]['exact_title_match_count']++;
                                }
                            }
                        }
                    }
                }

                wp_reset_postdata();
            } else {
                foreach ($search_terms as $term) {
                    if (empty($term)) {
                        continue;
                    }

                    $args = array(
                        's' => $term,
                        'post_type' => get_option('wp_ai_search_plugin_searchable_post_types', array('post', 'page')),
                        'post_status' => 'publish',
                        'posts_per_page' => $candidate_limit,
                    );
                    $args = $this->add_knowledge_tag_filter($args, $taxonomy_id);

                    $search_query = new WP_Query($args);

                    if ($search_query->have_posts()) {
                        while ($search_query->have_posts()) {
                            $search_query->the_post();
                            $post_id = get_the_ID();
                            $title = get_the_title();
                            $content = wp_strip_all_tags(get_the_content());
                            $content = apply_filters('wp_ai_search_pre_ai_content', $content, $post_id);

                            if (!isset($ranked_results[$post_id])) {
                                $ranked_results[$post_id] = array(
                                    'title' => $title,
                                    'content' => $content,
                                    'permalink' => get_permalink(),
                                    'post_id' => $post_id,
                                    'match_count' => 0,
                                    'title_match_count' => 0,
                                    'exact_title_match_count' => 0,
                                    'best_position' => PHP_INT_MAX,
                                    'position_total' => 0,
                                );
                            }

                            $position = $search_query->current_post + 1;
                            $term_lower = function_exists('mb_strtolower') ? mb_strtolower($term) : strtolower($term);
                            $title_lower = function_exists('mb_strtolower') ? mb_strtolower($title) : strtolower($title);

                            $ranked_results[$post_id]['match_count']++;
                            $ranked_results[$post_id]['best_position'] = min($ranked_results[$post_id]['best_position'], $position);
                            $ranked_results[$post_id]['position_total'] += $position;

                            if (false !== strpos($title_lower, $term_lower)) {
                                $ranked_results[$post_id]['title_match_count']++;
                            }

                            if ($title_lower === $term_lower) {
                                $ranked_results[$post_id]['exact_title_match_count']++;
                            }
                        }
                    }

                    wp_reset_postdata();
                }
            }

            $all_results = array_values($ranked_results);

            usort($all_results, function($a, $b) {
                if ($a['exact_title_match_count'] !== $b['exact_title_match_count']) {
                    return $b['exact_title_match_count'] <=> $a['exact_title_match_count'];
                }

                if ($a['title_match_count'] !== $b['title_match_count']) {
                    return $b['title_match_count'] <=> $a['title_match_count'];
                }

                if ($a['match_count'] !== $b['match_count']) {
                    return $b['match_count'] <=> $a['match_count'];
                }

                if ($a['best_position'] !== $b['best_position']) {
                    return $a['best_position'] <=> $b['best_position'];
                }

                if ($a['position_total'] !== $b['position_total']) {
                    return $a['position_total'] <=> $b['position_total'];
                }

                return strcasecmp($a['title'], $b['title']);
            });

            $final_results = array_slice($all_results, 0, $max_results);
            foreach ($final_results as &$result) {
                unset($result['match_count']);
                unset($result['title_match_count']);
                unset($result['exact_title_match_count']);
                unset($result['best_position']);
                unset($result['position_total']);
                unset($result['post_id']);
            }
            
            return $final_results;
        }

        /**
         * Send Server-Sent Event
         */
        private function send_sse_event($data) {
            echo "data: " . json_encode($data) . "\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }

        /**
         * Record the validated query and extract keywords with the WordPress AI Client.
         */
        private function get_prompt_result($system_prompt, $query) {
            DB_Logger::log_search_query($query);
            $response = $this->extract_search_keywords($system_prompt, $query);
            return is_wp_error($response) ? $query : $response;
        }

        private function extract_search_keywords($system_prompt, $query, $log_failure = true) {
            return $this->generate_ai_text('extraction', $system_prompt, 'User query: ' . $query, $log_failure);
        }

        /**
         * Process search results using WordPress 7.0 AI Client
         */
        private function process_search_results($system_prompt, $results, $query, $conversation_context = [], $log_failure = true) {
            // Format results for the API
            $formatted_results = array_map(function($result) {
                return array(
                    'title' => $result['title'],
                    'content' => wp_strip_all_tags($result['content']),
                    'url' => $result['permalink']
                );
            }, array_slice($results, 0, self::AI_SOURCE_LIMIT));

            // Encode results
            $encoded_results = wp_json_encode([
                'query' => $query,
                'results' => $formatted_results
            ]);

            // Create prompt
            $prompt_text = "Search results:\n" . $encoded_results . "\n\nUser query: " . $query;
            $context_text = $this->format_conversation_context($conversation_context);
            if ($context_text !== '') {
                $prompt_text = $context_text . "\n\n" . $prompt_text;
            }

            return $this->generate_ai_text('generative', $system_prompt, $prompt_text, $log_failure);
        }

        private function generate_ai_text($type, $system_prompt, $prompt_text, $log_failure = true) {
            if (!function_exists('wp_ai_client_prompt') || !class_exists(AiClient::class) ||
                (function_exists('wp_supports_ai') && !wp_supports_ai())) {
                return new WP_Error('wp_ai_search_ai_disabled', __('AI search is unavailable on this site.', 'wp-ai-search'), ['status' => 503]);
            }

            $provider = $this->settings->get_ai_provider();
            $model_id = $this->settings->get_llm_model($type);

            try {
                // An explicit model prevents the AI Client from falling back to another provider or model.
                $model = AiClient::defaultRegistry()->getProviderModel($provider, $model_id);
                $response = wp_ai_client_prompt($prompt_text)
                    ->using_model($model)
                    ->using_system_instruction($system_prompt)
                    ->generate_text();
            } catch (Exception $e) {
                $response = null;
            }

            if (is_string($response) && trim($response) !== '') {
                return $response;
            }

            // Provider errors may contain request data, so log only the configuration.
            if ($log_failure) {
                wp_ai_search_log('The configured AI model could not generate a response.', WP_AI_SEARCH_LOG_ERROR, [
                    'ai_provider' => $provider,
                    'model' => $model_id,
                ]);
            }
            return new WP_Error(
                'wp_ai_search_ai_unavailable',
                __('The configured AI model is unavailable. Check the provider connection and model settings, then try again.', 'wp-ai-search'),
                ['status' => 503]
            );
        }

        private function get_summary_prompt() {
            $tone_branding_prompt = get_option('wp_ai_search_plugin_create_summary_prompt', '');
            $tone_branding_prompt = is_string($tone_branding_prompt) ? trim($tone_branding_prompt) : '';

            if ($tone_branding_prompt === '') {
                $tone_branding_prompt = WP_AI_Search_Default_Prompts::CREATE_SUMMARY_TONE_BRANDING;
            }

            return WP_AI_Search_Default_Prompts::CREATE_SUMMARY_SYSTEM . "\n\nTone and branding instructions:\n" . $tone_branding_prompt;
        }

        public function render_search_test_page() {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('You do not have permission to run search tests.', 'wp-ai-search'), '', ['response' => 403]);
            }

            $report = null;
            $error = null;
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
                check_admin_referer('wp_ai_search_run_test');
                $query = $this->normalize_search_query($_POST['test_query'] ?? null);
                $mode = $_POST['test_mode'] ?? 'local';
                if (is_wp_error($query)) {
                    $error = $query->get_error_message();
                } elseif ($mode !== 'local' && $mode !== 'ai') {
                    $error = __('Choose a valid test mode.', 'wp-ai-search');
                } else {
                    $report = $this->run_search_test($query, $mode === 'ai');
                }
            }

            include PLUGIN_DIR . 'templates/admin-search-test.php';
        }

        private function run_search_test($query, $use_ai) {
            $report = [
                'query' => $query,
                'use_ai' => $use_ai,
                'keywords' => $query,
                'scope' => WP_AI_Search_Query::get_search_scope(),
                'results' => [],
                'search_failed' => false,
                'extraction' => null,
                'generation' => null,
                'source_count' => 0,
            ];

            if ($use_ai) {
                $report['extraction'] = $this->test_ai_stage('extraction', function() use ($query) {
                    return $this->extract_search_keywords(WP_AI_Search_Default_Prompts::EXTRACT_SEARCH_TERM, $query, false);
                });
                if (!$report['extraction']['error']) {
                    $report['keywords'] = $report['extraction']['text'];
                }
            }

            $report['terms'] = array_values(array_filter(WP_AI_Search_Query::split_search_terms($report['keywords'])));
            try {
                $report['results'] = $this->search_site($report['keywords']);
            } catch (Throwable $error) {
                $report['search_failed'] = true;
                return $report;
            }

            if ($use_ai) {
                $report['generation'] = $this->test_ai_stage('generative', function() use ($query, $report) {
                    return $this->process_search_results($this->get_summary_prompt(), $report['results'], $query, [], false);
                });
                if (!$report['generation']['error']) {
                    $report['source_count'] = min(count($report['results']), self::AI_SOURCE_LIMIT);
                }
            }

            return $report;
        }

        private function test_ai_stage($type, $run) {
            $stage = [
                'provider' => $this->settings->get_ai_provider(),
                'model' => $this->settings->get_llm_model($type),
                'text' => '',
                'error' => '',
            ];
            try {
                $response = $run();
                if (is_wp_error($response)) {
                    $stage['error'] = $response->get_error_message();
                } else {
                    $stage['text'] = $response;
                }
            } catch (Throwable $error) {
                $stage['error'] = __('The AI stage could not run. Check the provider connection and model settings.', 'wp-ai-search');
            }
            return $stage;
        }

        public function register_rest_api_routes() {
            // Register search route
            register_rest_route('wp-ai-search/v1', '/search', [
                'methods' => ['POST'],
                'callback' => [ $this, 'get_search_results' ],
                'permission_callback' => [ $this, 'permission_callback_nonce_or_token' ],
            ]);

            register_rest_route('wp-ai-search/v1', '/search-stream-token', [
                'methods' => ['POST'],
                'callback' => [ $this, 'create_search_stream_token' ],
                'permission_callback' => [ $this, 'permission_callback_browser_request' ],
            ]);

            // Register SSE stream search route
            register_rest_route('wp-ai-search/v1', '/search-stream', [
                'methods' => ['GET'],
                'callback' => [ $this, 'get_search_results_stream' ],
                'permission_callback' => [ $this, 'permission_callback_stream_token' ],
            ]);

            // Register ask route
            register_rest_route('wp-ai-search/v1', '/get_answer', [
                'methods' => ['POST'],
                'callback' => [ $this, 'get_answer_callback' ],
                'permission_callback' => [ $this, 'permission_callback_nonce_or_token' ],
            ]);

            register_rest_route('wp-ai-search/v1', '/conversations', [
                'methods' => ['POST'],
                'callback' => [ $this, 'create_conversation_callback' ],
                'permission_callback' => [ $this, 'permission_callback_browser_request' ],
            ]);

            register_rest_route('wp-ai-search/v1', '/conversations/(?P<id>\d+)', [
                'methods' => ['GET'],
                'callback' => [ $this, 'get_conversation_callback' ],
                'permission_callback' => [ $this, 'permission_callback_browser_request' ],
                'args' => [
                    'id' => [
                        'required' => true,
                        'validate_callback' => function($value) {
                            return absint($value) > 0;
                        },
                    ],
                ],
            ]);

            register_rest_route('wp-ai-search/v1', '/conversations/(?P<id>\d+)/messages', [
                'methods' => ['POST'],
                'callback' => [ $this, 'create_conversation_message_callback' ],
                'permission_callback' => [ $this, 'permission_callback_browser_request' ],
                'args' => [
                    'id' => [
                        'required' => true,
                        'validate_callback' => function($value) {
                            return absint($value) > 0;
                        },
                    ],
                ],
            ]);
        }

        /**
         * Register WordPress 7.0+ AI Ability Categories
         */
        public function register_wordpress_7_ability_categories() {
            if ( ! function_exists( 'wp_register_ability_category' ) ) {
                return;
            }

            // Register AI Chat and Search for WordPress Category
            wp_register_ability_category( 'wordpress-ai-search', [
                'label'       => __( 'AI Chat and Search for WordPress', 'wp-ai-search' ),
                'description' => __( 'AI-powered site chat, search, and query summarization.', 'wp-ai-search' ),
            ] );
        }

        /**
         * Register WordPress 7.0+ AI Abilities
         */
        public function register_wordpress_7_abilities() {
            if ( ! function_exists( 'wp_register_ability' ) ) {
                return;
            }

            // Register the search and summarize ability
            wp_register_ability( 'wordpress-ai-search/ask-summary', [
                'label'             => __( 'Search and Ask Summaries', 'wp-ai-search' ),
                'description'       => __( 'Searches the WordPress site and provides an AI-synthesized answer.', 'wp-ai-search' ),
                'category'          => 'wordpress-ai-search',
                'meta'              => [
                    'show_in_rest' => true,
                    'readonly'     => true,
                ],
                'permission_callback' => function() {
                    return current_user_can( 'read' ); // Accessible to all users who can view posts
                },
                'input_schema'      => [
                    'type'       => 'object',
                    'properties' => [
                        'query' => [
                            'type'        => 'string',
                            'description' => 'The search query or question to synthesize.',
                            'minLength'   => 2,
                        ],
                        'post_ids' => [
                            'type'        => 'string',
                            'description' => 'Comma-separated list of post IDs to limit the search (optional).',
                        ],
                        'taxonomy_id' => [
                            'type'        => 'integer',
                            'description' => 'Knowledge tag term ID to limit the search (optional).',
                        ],
                    ],
                    'required'   => [ 'query' ],
                ],
                'output_schema'     => [
                    'type'       => 'object',
                    'properties' => [
                        'answer'  => [
                            'type'        => 'string',
                            'description' => 'The conversational AI summary response.',
                        ],
                        'results' => [
                            'type'        => 'array',
                            'description' => 'List of matching posts/pages referenced in the answer.',
                            'items'       => [
                                'type' => 'object',
                                'properties' => [
                                    'title' => [ 'type' => 'string' ],
                                    'url'   => [ 'type' => 'string' ],
                                ],
                            ],
                        ],
                    ],
                ],
                'execute_callback'  => function( $input ) {
                    $query = $this->normalize_search_query($input['query']);
                    if (is_wp_error($query)) {
                        return $query;
                    }

                    $post_ids_str = isset( $input['post_ids'] ) ? $input['post_ids'] : '';
                    $post_ids = $this->parse_post_ids($post_ids_str);
                    $taxonomy_id = $this->parse_taxonomy_id($input['taxonomy_id'] ?? 0);

                    // 1. Extract optimized keywords using EXTRACT_SEARCH_TERM prompt
                    $extract_prompt = WP_AI_Search_Default_Prompts::EXTRACT_SEARCH_TERM;
                    $extracted_search_term = $this->get_prompt_result($extract_prompt, $query);

                    // 2. Perform search
                    $search_results = $this->search_site($extracted_search_term, $post_ids, $taxonomy_id);

                    // 3. Process search results to get answer summary
                    $answer_prompt = WP_AI_Search_Default_Prompts::GET_ANSWER;
                    $answer = $this->process_search_results($answer_prompt, $search_results, $query);
                    if (is_wp_error($answer)) {
                        return $answer;
                    }

                    // 4. Format and return
                    $formatted_results = [];
                    foreach ( $search_results as $result ) {
                        $formatted_results[] = [
                            'title' => $result['title'],
                            'url'   => isset($result['url']) ? $result['url'] : $result['permalink'],
                        ];
                    }

                    return [
                        'answer'  => $answer,
                        'results' => $formatted_results,
                    ];
                },
            ] );
        }

        public function create_search_stream_token($request) {
            $params = $request->get_json_params();
            $params = is_array($params) ? $params : [];

            $search_query = $this->normalize_search_query($params['search_query'] ?? null);
            if (is_wp_error($search_query)) {
                return $search_query;
            }

            $post_ids = $this->parse_post_ids($params['post_ids'] ?? '');
            $taxonomy_id = $this->parse_taxonomy_id($params['taxonomy_id'] ?? 0);
            $conversation_id = absint($params['conversation_id'] ?? 0);
            if ($conversation_id && !WP_AI_Search_Conversations::user_can_access_conversation($conversation_id, $request)) {
                return new WP_Error('forbidden', __('You cannot access this conversation.', 'wp-ai-search'), ['status' => 403]);
            }

            if ($conversation_id) {
                $stored = WP_AI_Search_Conversations::add_message($conversation_id, 'user', $search_query, [
                    'query' => $search_query,
                    'status' => 'complete',
                ]);
                if (is_wp_error($stored)) {
                    return $stored;
                }
            }

            $stream_token = wp_generate_password(32, false, false);
            set_transient(
                'wp_ai_search_stream_' . $stream_token,
                [
                    'search_query' => $search_query,
                    'post_ids' => $post_ids,
                    'taxonomy_id' => $taxonomy_id,
                    'conversation_id' => $conversation_id,
                ],
                2 * MINUTE_IN_SECONDS
            );

            return new WP_REST_Response([
                'stream_token' => $stream_token,
                'expires_in' => 120,
                'conversation_id' => $conversation_id,
            ], 200);
        }

        // Function to handle SSE stream search requests
        public function get_search_results_stream($request) {
            // Set SSE headers
            header('Content-Type: text/event-stream');
            header('Cache-Control: no-cache');
            header('X-Accel-Buffering: no');
            
            // Disable output buffering for immediate streaming
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
            @ini_set('zlib.output_compression', 0);
            @ini_set('implicit_flush', 1);
            for ($i = 0; $i < ob_get_level(); $i++) {
                ob_end_flush();
            }
            ob_implicit_flush(1);

            // Get custom prompts or use defaults
            $summary_prompt = $this->get_summary_prompt();
            $extract_search_term_prompt = WP_AI_Search_Default_Prompts::EXTRACT_SEARCH_TERM;

            try {
                $stream_token = $this->get_stream_token_from_request($request);
                $stream_data = get_transient('wp_ai_search_stream_' . $stream_token);
                delete_transient('wp_ai_search_stream_' . $stream_token);

                if (!is_array($stream_data) || !is_string($stream_data['search_query'] ?? null) || $stream_data['search_query'] === '') {
                    $this->send_sse_event(['phase' => 'error', 'message' => __('Search stream expired. Please try again.', 'wp-ai-search')]);
                    exit;
                }

                $search_query = $stream_data['search_query'];
                $conversation_id = absint($stream_data['conversation_id'] ?? 0);

                // Phase 1: Extracting search terms
                $this->send_sse_event(['phase' => 'extracting', 'message' => 'Analyzing your question...']);
                
                $extracted_search_term = $this->get_prompt_result($extract_search_term_prompt, $search_query);

                // Phase 2: Searching the site
                $this->send_sse_event(['phase' => 'searching', 'message' => 'Searching the site...']);
                
                $post_ids = $stream_data['post_ids'] ?? null;
                $taxonomy_id = $this->parse_taxonomy_id($stream_data['taxonomy_id'] ?? 0);
                $search_results = $this->search_site($extracted_search_term, $post_ids, $taxonomy_id);

                // Phase 3: Crafting the answer
                $this->send_sse_event(['phase' => 'summarizing', 'message' => 'Crafting your answer...']);

                $conversation_context = $conversation_id ? WP_AI_Search_Conversations::get_recent_context($conversation_id) : [];
                $summary = $this->process_search_results($summary_prompt, $search_results, $search_query, $conversation_context);
                if (is_wp_error($summary)) {
                    $this->send_sse_event(['phase' => 'error', 'message' => $summary->get_error_message()]);
                    exit;
                }

                $assistant_message = null;
                if ($conversation_id) {
                    $assistant_message = WP_AI_Search_Conversations::add_message($conversation_id, 'assistant', $summary, [
                        'query' => $search_query,
                        'sources' => $search_results,
                        'status' => 'complete',
                    ]);
                    if (is_wp_error($assistant_message)) {
                        $assistant_message = null;
                    }
                }

                $this->log_search_completion(__('Search complete', 'wp-ai-search'), $search_results);

                // Phase 4: Complete
                $this->send_sse_event([
                    'phase' => 'complete',
                    'message' => 'Done!',
                    'data' => [
                        'query' => $search_query,
                        'results' => $search_results,
                        'summary' => $summary,
                        'conversation_id' => $conversation_id,
                        'message' => $assistant_message,
                    ]
                ]);

            } catch (Exception $e) {
                wp_ai_search_log(__('Search failed', 'wp-ai-search'), WP_AI_SEARCH_LOG_ERROR, [
                    'exception' => get_class($e),
                ]);
                
                $this->send_sse_event([
                    'phase' => 'error',
                    'message' => 'Error processing search request: ' . $e->getMessage()
                ]);
            }
            
            exit;
        }

         // Function to handle search requests
        public function get_search_results($request) {
            
            // Get custom prompt or use default
            $summary_prompt = $this->get_summary_prompt();

            try {
                // Get request parameters
                $params = $request->get_json_params();
                $params = is_array($params) ? $params : [];
                $search_query = $this->normalize_search_query($params['search_query'] ?? null);

                if (is_wp_error($search_query)) {
                    return $search_query;
                }

                $post_ids = $this->parse_post_ids($params['post_ids'] ?? '');
                $taxonomy_id = $this->parse_taxonomy_id($params['taxonomy_id'] ?? 0);
                $conversation_id = absint($params['conversation_id'] ?? 0);
                if ($conversation_id && !WP_AI_Search_Conversations::user_can_access_conversation($conversation_id, $request)) {
                    return new WP_Error('forbidden', __('You cannot access this conversation.', 'wp-ai-search'), ['status' => 403]);
                }

                $extracted_search_term = $this->get_prompt_result(WP_AI_Search_Default_Prompts::EXTRACT_SEARCH_TERM, $search_query);
                $search_results = $this->search_site($extracted_search_term, $post_ids, $taxonomy_id);
                $conversation_context = $conversation_id ? WP_AI_Search_Conversations::get_recent_context($conversation_id) : $this->normalize_conversation_context($params['conversation'] ?? []);

                if ($conversation_id && empty($params['skip_store_user_message'])) {
                    $stored = WP_AI_Search_Conversations::add_message($conversation_id, 'user', $search_query, [
                        'query' => $search_query,
                        'status' => 'complete',
                    ]);
                    if (is_wp_error($stored)) {
                        return $stored;
                    }
                }

                // Create summary of search results
                $summary = $this->process_search_results($summary_prompt, $search_results, $search_query, $conversation_context);
                if (is_wp_error($summary)) {
                    return $summary;
                }

                $assistant_message = null;
                if ($conversation_id) {
                    $assistant_message = WP_AI_Search_Conversations::add_message($conversation_id, 'assistant', $summary, [
                        'query' => $search_query,
                        'sources' => $search_results,
                        'status' => 'complete',
                    ]);
                    if (is_wp_error($assistant_message)) {
                        return $assistant_message;
                    }
                }

                $this->log_search_completion(__('Search complete', 'wp-ai-search'), $search_results);
                
                // Return search results and summary
                return new WP_REST_Response([
                    'query' => $search_query,
                    'results' => $search_results,
                    'summary' => $summary,
                    'conversation_id' => $conversation_id,
                    'message' => $assistant_message,
                ], 200);

            } catch (Exception $e) {
                wp_ai_search_log(__('Search failed', 'wp-ai-search'), WP_AI_SEARCH_LOG_ERROR, [
                    'exception' => get_class($e),
                ]);
                return new WP_Error('api_error', 'Error processing search request: ' . $e->getMessage(), ['status' => 500]);
            }
        }

        /** Get answer results */
        public function get_answer_callback($request) {
            try {
                // Get custom prompts or use defaults
                $extract_search_term_prompt = WP_AI_Search_Default_Prompts::EXTRACT_SEARCH_TERM;
                $answer_prompt = WP_AI_Search_Default_Prompts::GET_ANSWER;

                // Get request parameters
                $params = $request->get_json_params();
                $params = is_array($params) ? $params : [];

                // Get search query - check multiple sources
                $search_query = null;
                
                // First check direct search_query parameter in JSON body
                if (isset($params['search_query'])) {
                    $search_query = $params['search_query'];
                }
                // Then check args parameter that contains search_query
                elseif (isset($params['args'])) {
                    $args = is_string($params['args']) ? json_decode($params['args'], true) : $params['args'];
                    if (isset($args['search_query'])) {
                        $search_query = $args['search_query'];
                    }
                    if (!isset($params['taxonomy_id']) && isset($args['taxonomy_id'])) {
                        $params['taxonomy_id'] = $args['taxonomy_id'];
                    }
                    if (!isset($params['post_ids']) && isset($args['post_ids'])) {
                        $params['post_ids'] = $args['post_ids'];
                    }
                }

                $search_query = $this->normalize_search_query($search_query);
                if (is_wp_error($search_query)) {
                    return $search_query;
                }

                $extracted_search_term = $this->get_prompt_result($extract_search_term_prompt, $search_query);

                // Get post IDs from request
                $post_ids = $this->parse_post_ids($params['post_ids'] ?? '');
                $taxonomy_id = $this->parse_taxonomy_id($params['taxonomy_id'] ?? 0);

                // Perform WordPress search
                $search_results = $this->search_site($extracted_search_term, $post_ids, $taxonomy_id);

                // Get answer
                $answer = $this->process_search_results($answer_prompt, $search_results, $search_query);
                if (is_wp_error($answer)) {
                    return $answer;
                }
                
                $this->log_search_completion(__('Answer complete', 'wp-ai-search'), $search_results);

                // Return answer
                return new WP_REST_Response($answer, 200);

            } catch (Exception $e) {
                wp_ai_search_log(__('Answer failed', 'wp-ai-search'), WP_AI_SEARCH_LOG_ERROR, [
                    'exception' => get_class($e),
                ]);
                return new WP_Error('api_error', 'Error processing search request: ' . $e->getMessage(), ['status' => 500]);
            }
        
        }

        private function log_search_completion($message, $results) {
            wp_ai_search_log($message, WP_AI_SEARCH_LOG_INFO, [
                'result_count' => count($results),
                'ai_provider' => $this->settings->get_ai_provider(),
                'extraction_model' => $this->settings->get_llm_model('extraction'),
                'generative_model' => $this->settings->get_llm_model('generative'),
            ]);
        }

        public function create_conversation_callback($request) {
            $params = $request->get_json_params();
            $params = is_array($params) ? $params : [];
            $created = WP_AI_Search_Conversations::create_conversation($request, [
                'title' => $params['title'] ?? '',
            ]);

            if (is_wp_error($created)) {
                return $created;
            }

            return new WP_REST_Response($created, 201);
        }

        public function get_conversation_callback($request) {
            $conversation = WP_AI_Search_Conversations::get_conversation(absint($request['id']), $request);

            if (!$conversation) {
                return new WP_Error('not_found', __('Conversation not found.', 'wp-ai-search'), ['status' => 404]);
            }

            return new WP_REST_Response($conversation, 200);
        }

        public function create_conversation_message_callback($request) {
            $conversation_id = absint($request['id']);
            if (!WP_AI_Search_Conversations::user_can_access_conversation($conversation_id, $request)) {
                return new WP_Error('forbidden', __('You cannot access this conversation.', 'wp-ai-search'), ['status' => 403]);
            }

            $params = $request->get_json_params();
            $params = is_array($params) ? $params : [];
            $search_query = $this->normalize_search_query($params['message'] ?? ($params['search_query'] ?? null));
            if (is_wp_error($search_query)) {
                return $search_query;
            }

            $stored = WP_AI_Search_Conversations::add_message($conversation_id, 'user', $search_query, [
                'query' => $search_query,
                'status' => 'complete',
            ]);
            if (is_wp_error($stored)) {
                return $stored;
            }

            $extract_search_term_prompt = WP_AI_Search_Default_Prompts::EXTRACT_SEARCH_TERM;
            $extracted_search_term = $this->get_prompt_result($extract_search_term_prompt, $search_query);
            $post_ids = $this->parse_post_ids($params['post_ids'] ?? '');
            $taxonomy_id = $this->parse_taxonomy_id($params['taxonomy_id'] ?? 0);
            $search_results = $this->search_site($extracted_search_term, $post_ids, $taxonomy_id);
            $conversation_context = WP_AI_Search_Conversations::get_recent_context($conversation_id);
            $summary = $this->process_search_results($this->get_summary_prompt(), $search_results, $search_query, $conversation_context);
            if (is_wp_error($summary)) {
                return $summary;
            }

            $assistant_message = WP_AI_Search_Conversations::add_message($conversation_id, 'assistant', $summary, [
                'query' => $search_query,
                'sources' => $search_results,
                'status' => 'complete',
            ]);
            if (is_wp_error($assistant_message)) {
                return $assistant_message;
            }

            return new WP_REST_Response([
                'query' => $search_query,
                'results' => $search_results,
                'summary' => $summary,
                'conversation_id' => $conversation_id,
                'message' => $assistant_message,
            ], 200);
        }

        private function normalize_conversation_context($conversation) {
            if (!is_array($conversation)) {
                return [];
            }

            $normalized = [];
            foreach (array_slice($conversation, -8) as $turn) {
                if (!is_array($turn)) {
                    continue;
                }

                $role = sanitize_key($turn['role'] ?? '');
                if (!in_array($role, ['user', 'assistant'], true)) {
                    continue;
                }

                $content = wp_strip_all_tags((string) ($turn['content'] ?? ''));
                $content = trim(preg_replace('/\s+/', ' ', $content));
                if ($content === '') {
                    continue;
                }

                $normalized[] = [
                    'role' => $role,
                    'content' => function_exists('mb_substr') ? mb_substr($content, 0, 1200) : substr($content, 0, 1200),
                ];
            }

            return $normalized;
        }

        private function format_conversation_context($conversation_context) {
            $conversation_context = $this->normalize_conversation_context($conversation_context);
            if (empty($conversation_context)) {
                return '';
            }

            $lines = [
                'Recent conversation:',
                'Use this only to understand follow-up references. Current search results are the source of truth.',
            ];

            foreach ($conversation_context as $turn) {
                $label = $turn['role'] === 'assistant' ? 'Assistant' : 'User';
                $lines[] = $label . ': ' . $turn['content'];
            }

            return implode("\n", $lines);
        }

        /**
         * Verify nonce
         * Returns a boolean
         */
        public function verify_nonce($request, $log_failure = true) {
            // Verify nonce
            $nonce = $request->get_header('X-WP-Nonce');
            if (empty($nonce)) {
                $nonce = $request->get_param('_wpnonce');
            }

            $nonce = is_string($nonce) ? sanitize_text_field(wp_unslash($nonce)) : '';
            if ( !wp_verify_nonce($nonce, 'wp_rest') ) {
                if ($log_failure) {
                    wp_ai_search_log(__('Invalid REST nonce', 'wp-ai-search'), WP_AI_SEARCH_LOG_ERROR);
                }
                return false;
            }

            return true;
        }

        public function permission_callback_browser_request($request) {
            if (!$this->verify_nonce($request)) {
                return new WP_Error('forbidden', __('Invalid nonce', 'wp-ai-search'), ['status' => 403]);
            }

            if (!$this->verify_request_server($request)) {
                return new WP_Error('no_crossorigin', __('Cross Origin access forbidden', 'wp-ai-search'), ['status' => 403]);
            }

            return true;
        }

        public function permission_callback_stream_token($request) {
            $stream_token = $this->get_stream_token_from_request($request);

            if ($stream_token === '') {
                return new WP_Error('invalid_request', __('Search stream token is required.', 'wp-ai-search'), ['status' => 400]);
            }

            if (!get_transient('wp_ai_search_stream_' . $stream_token)) {
                return new WP_Error('forbidden', __('Invalid or expired search stream token.', 'wp-ai-search'), ['status' => 403]);
            }

            if (!$this->verify_request_server($request)) {
                return new WP_Error('no_crossorigin', __('Cross Origin access forbidden', 'wp-ai-search'), ['status' => 403]);
            }

            return true;
        }

        public function permission_callback_nonce_or_token($request) {
            if ($this->verify_nonce($request, false)) {
                return $this->verify_request_server($request)
                    ? true
                    : new WP_Error('no_crossorigin', __('Cross Origin access forbidden', 'wp-ai-search'), ['status' => 403]);
            }

            $integration_token = get_option('wp_ai_search_plugin_integration_token');
            $integration_token = is_string($integration_token) ? trim($integration_token) : '';
            if ($integration_token === '') {
                return new WP_Error('forbidden', __('Integration token is not configured.', 'wp-ai-search'), ['status' => 403]);
            }

            $request_token = trim($request->get_header('wp-ai-search-token') ?? '');
            if ($request_token === '') {
                $request_token = $request->get_header('wp-ai-search-search-token');
            }

            $request_token = is_string($request_token) ? trim($request_token) : '';
            if ($request_token === '') {
                return new WP_Error('invalid_request', __('Integration token is required.', 'wp-ai-search'), ['status' => 400]);
            }

            if (!hash_equals($integration_token, $request_token)) {
                return new WP_Error('forbidden', __('Invalid integration token.', 'wp-ai-search'), ['status' => 403]);
            }

            if (!$this->verify_request_server($request)) {
                return new WP_Error('no_crossorigin', __('Cross Origin access forbidden', 'wp-ai-search'), ['status' => 403]);
            }

            return true;
        }

        private function get_stream_token_from_request($request) {
            $stream_token = $request->get_param('stream_token');
            return is_string($stream_token) && preg_match('/\A[A-Za-z0-9]{32}\z/', $stream_token) ? $stream_token : '';
        }

        private function normalize_search_query($query) {
            if (!is_scalar($query)) {
                return new WP_Error('invalid_request', __('Search query is required', 'wp-ai-search'), ['status' => 400]);
            }

            $query = sanitize_text_field(wp_unslash((string) $query));
            if ($query === '') {
                return new WP_Error('invalid_request', __('Search query is required', 'wp-ai-search'), ['status' => 400]);
            }

            if (strlen($query) > 500) {
                return new WP_Error('invalid_request', __('Search query is too long', 'wp-ai-search'), ['status' => 400]);
            }

            return $query;
        }

        private function parse_post_ids($post_ids) {
            if (empty($post_ids)) {
                return null;
            }

            $post_ids = sanitize_text_field(wp_unslash((string) $post_ids));
            $post_ids = array_map('intval', explode(',', $post_ids));
            $post_ids = array_filter($post_ids, function($id) { return $id > 0; });
            $post_ids = array_values(array_unique($post_ids));

            return empty($post_ids) ? null : $post_ids;
        }

        private function parse_taxonomy_id($taxonomy_id) {
            return absint($taxonomy_id);
        }

        private function add_knowledge_tag_filter($args, $taxonomy_id) {
            $taxonomy_id = $this->parse_taxonomy_id($taxonomy_id);
            if ($taxonomy_id <= 0) {
                return $args;
            }

            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'wp_ai_search_knowledge_tag',
                    'field' => 'term_id',
                    'terms' => array($taxonomy_id),
                    'include_children' => false,
                ),
            );

            return $args;
        }

        /**
         * Verify request server
         * Returns a boolean
         */
        public function verify_request_server($request = null) {
            // Check if trusted domains feature is enabled
            $enable_trusted_domains = get_option('wp_ai_search_plugin_enable_trusted_domains', 0);
            
            if (!$enable_trusted_domains) {
                // If trusted domains is not enabled, allow all requests
                return true;
            }
            
            $origin = $request ? $request->get_header('origin') : '';
            $referer = $request ? $request->get_header('referer') : '';
            $source_url = $origin ? $origin : $referer;
            
            // Get site domain
            $site_url = get_bloginfo('url');
            $parsed_url = parse_url($site_url);
            $server_domain = isset($parsed_url['host']) ? strtolower($parsed_url['host']) : '';

            $source_host = '';
            if (!empty($source_url)) {
                $source_parts = parse_url($source_url);
                $source_host = isset($source_parts['host']) ? strtolower($source_parts['host']) : '';
            }

            if ($source_host === '') {
                $source_host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
                $source_host = strtolower(preg_replace('/:\d+$/', '', $source_host));
            }
            
            // Check if request is from same domain
            if ($source_host === $server_domain) {
                return true;
            }
            
            // Get trusted domains list
            $trusted_domains = get_option('wp_ai_search_plugin_trusted_domains', '');
            $trusted_domains_array = array_filter(array_map(function($domain) {
                return strtolower(preg_replace('/:\d+$/', '', trim($domain)));
            }, explode("\n", $trusted_domains)));
            
            // Check if request domain is in trusted list
            if (in_array($source_host, $trusted_domains_array, true)) {
                return true;
            }
            
            // Domain not trusted - log and reject
            wp_ai_search_log(__('Cross Origin access forbidden', 'wp-ai-search'), WP_AI_SEARCH_LOG_ERROR, [
                'request_domain' => $source_host, 
                'server_domain' => $server_domain,
                'trusted_domains_enabled' => true
            ]);
            
            return false;
        }
    }

}


// Initialize the plugin
function wp_ai_search_search() {
    return WP_AI_Search::get_instance();
}

// Start the plugin
wp_ai_search_search();
