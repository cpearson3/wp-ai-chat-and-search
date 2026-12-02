<?php
if (!defined('ABSPATH')) exit;

/**
 * Plugin Settings Class
 */
class WP_AI_Search_Settings {
    private const MODEL_REPLACEMENTS = array(
        'google' => array(
            'gemini-3.7-flash' => 'gemini-4-hydrogen',
            'gemini-3.5-flash' => 'gemini-4-hydrogen',
            'gemini-3.1-flash-lite-preview' => 'gemini-3.5-flash-lite'
        ),
        'openai' => array(
            'gpt-5.6-luna' => 'gpt-6-luna',
            'gpt-5.6-terra' => 'gpt-6.1-terra'
        )
    );

    private static $instance = null;
    private static $ai_providers = array();

    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        self::$ai_providers = array(
            'google' => array(
                'label' => __('Google Gemini', 'wp-ai-search'),
                'models' => array(
                    'gemini-4-hydrogen' => __('Gemini 4 Hydrogen', 'wp-ai-search'),
                    'gemini-3.5-flash-lite' => __('Gemini 3.5 Flash-Lite', 'wp-ai-search')
                )
            ),
            'openai' => array(
                'label' => __('OpenAI', 'wp-ai-search'),
                'models' => array(
                    'gpt-6-luna' => __('GPT-6 Luna', 'wp-ai-search'),
                    'gpt-6.1-terra' => __('GPT-6.1 Terra', 'wp-ai-search'),
                    'gpt-5.4-mini' => __('GPT-5.4 Mini', 'wp-ai-search')
                )
            ),
            'anthropic' => array(
                'label' => __('Anthropic', 'wp-ai-search'),
                'models' => array(
                    'claude-sonnet-5' => __('Claude Sonnet 5', 'wp-ai-search'),
                    'claude-sonnet-4-6' => __('Claude Sonnet 4.6', 'wp-ai-search'),
                    'claude-haiku-4-5-20251001' => __('Claude Haiku 4.5', 'wp-ai-search')
                )
            )
        );
        
        add_action('admin_menu', [$this, 'add_options_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
    }

    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'wp-ai-search-settings') === false) {
            return;
        }

        // Enqueue Admin Theme
        wp_enqueue_style(
            'wp-ai-search-admin-theme', 
            PLUGIN_URL . 'assets/css/admin-theme.css', 
            array(), 
            PLUGIN_VERSION
        );

        wp_enqueue_script(
            'wp-ai-search-admin',
            PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            PLUGIN_VERSION,
            true
        );
        
        // Enqueue API-specific assets for copy button functionality
        wp_enqueue_style('wp-ai-search-search-admin-api', PLUGIN_URL . 'assets/css/admin-api.css', array(), PLUGIN_VERSION);
        wp_enqueue_script('wp-ai-search-search-admin-api', PLUGIN_URL . 'assets/js/admin-api.js', array('jquery'), PLUGIN_VERSION, true);
    }

    /**
     * Get Integration Token from settings
     */
    public function get_integration_token() {
        return get_option('wp_ai_search_plugin_integration_token');
    }

    /**
     * Get model name from settings
     */
    public function get_llm_model($type = 'extraction') {
        $provider = $this->get_ai_provider();
        $type = $type === 'extraction' ? 'extraction' : 'generative';
        $model = get_option('wp_ai_search_plugin_' . $type . '_model');
        if (empty($model) && $provider === 'google') {
            return $this->get_legacy_llm_model($type);
        }

        return $this->sanitize_ai_model($model, $provider);
    }

    public function get_ai_provider() {
        return $this->sanitize_ai_provider(get_option('wp_ai_search_plugin_ai_provider', 'google'));
    }

    public function get_models_for_provider($provider = null) {
        $provider = $provider ? $provider : $this->get_ai_provider();
        return self::$ai_providers[$provider]['models'] ?? array();
    }

    public function get_available_ai_providers() {
        $providers = array();

        foreach (self::$ai_providers as $provider => $settings) {
            if (!$this->is_ai_provider_available($provider)) {
                continue;
            }

            $providers[$provider] = $settings;
        }

        return $providers;
    }

    public function is_ai_provider_available($provider = null) {
        $provider = $provider ? $provider : $this->get_ai_provider();

        if (!function_exists('wp_ai_client_prompt')) {
            return false;
        }

        if (function_exists('wp_is_connector_registered')) {
            return wp_is_connector_registered($provider);
        }

        return true;
    }

    public function sanitize_ai_provider($provider) {
        return is_string($provider) && isset(self::$ai_providers[$provider]) ? $provider : 'google';
    }

    public function sanitize_ai_model($model, $provider = null) {
        if (!$provider && is_string($_POST['wp_ai_search_plugin_ai_provider'] ?? null)) {
            $provider = sanitize_key(wp_unslash($_POST['wp_ai_search_plugin_ai_provider']));
        }

        $provider = $this->sanitize_ai_provider($provider ?: $this->get_ai_provider());
        $models = $this->get_models_for_provider($provider);
        if (is_string($model)) {
            $model = self::MODEL_REPLACEMENTS[$provider][$model] ?? $model;
            if (isset($models[$model])) {
                return $model;
            }
        }

        return array_key_first($models);
    }

    public function get_legacy_llm_model($type = 'extraction') {
        $type = $type === 'extraction' ? 'extraction' : 'generative';
        $model = get_option('wp_ai_search_plugin_gemini_' . $type . '_model');
        return $this->sanitize_ai_model($model, 'google');
    }

    /**
     * Get settings fields
     */
    private function get_settings_fields() {
        $retention_options = [
            0 => __('Keep until manually deleted', 'wp-ai-search'),
            30 => __('30 days', 'wp-ai-search'),
            90 => __('90 days', 'wp-ai-search'),
            365 => __('365 days', 'wp-ai-search'),
        ];
        $fields = array(
            'modal_title' => array(
                'label' => __('Modal Title', 'wp-ai-search'),
                'type' => 'text',
                'description' => __('The title displayed at the top of the search modal. Leave empty to use default: "Search the site"', 'wp-ai-search'),
                'sanitize_callback' => 'sanitize_text_field',
                'default' => __('Search the site', 'wp-ai-search')
            ),
            'search_input_placeholder' => array(
                'label' => __('Search Input Placeholder', 'wp-ai-search'),
                'type' => 'text',
                'description' => __('The placeholder text for the search input field.', 'wp-ai-search'),
                'sanitize_callback' => 'sanitize_text_field',
                'default' => __('Ask anything about this site...', 'wp-ai-search')
            ),
            'common_questions' => array(
                'label' => __('Common Questions', 'wp-ai-search'),
                'type' => 'textarea',
                'rows' => 5,
                'description' => __('Enter common questions to display below the search input (one per line). These will be shown as clickable suggestions and will disappear after a search is submitted.', 'wp-ai-search'),
                'sanitize_callback' => 'sanitize_textarea_field',
                'default' => ''
            ),
            'replace_wp_search' => array(
                'label' => __('Replace WordPress Search with AI Overview', 'wp-ai-search'),
                'type' => 'checkbox',
                'description' => __('Show an inline AI Overview above the first result on standard WordPress search pages. The normal search results remain available below it.', 'wp-ai-search'),
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default' => false
            ),
            'enable_logging' => array(
                'label' => __('Enable Logging', 'wp-ai-search'),
                'type' => 'checkbox',
                'description' => __('Store submitted AI search queries and troubleshooting events in the WordPress database for this site. Administrators can review them under Logs.', 'wp-ai-search'),
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default' => false
            ),
            'conversation_retention_days' => [
                'label' => __('Conversation Retention', 'wp-ai-search'),
                'type' => 'select',
                'options' => $retention_options,
                'description' => __('If enabled, WordPress permanently deletes conversations and their messages after this period without activity. Applies to existing and new conversations.', 'wp-ai-search'),
                'sanitize_callback' => [WP_AI_Search_Retention::class, 'sanitize_days'],
                'default' => 0,
            ],
            'log_retention_days' => [
                'label' => __('Operational Log Retention', 'wp-ai-search'),
                'type' => 'select',
                'options' => $retention_options,
                'description' => __('If enabled, WordPress permanently deletes operational logs older than this period, including existing logs and logs other than errors.', 'wp-ai-search'),
                'sanitize_callback' => [WP_AI_Search_Retention::class, 'sanitize_days'],
                'default' => 0,
            ],
            'searchable_post_types' => array(
                'label' => __('Searchable Post Types', 'wp-ai-search'),
                'type' => 'checkboxes',
                'options' => $this->get_post_types(),
                'description' => __('Select the post types to include in the search query.', 'wp-ai-search'),
                'sanitize_callback' => array($this, 'sanitize_post_types'),
                'default' => array('post', 'page')
            ),
            'max_search_results' => array(
                'label' => __('Max Search Results', 'wp-ai-search'),
                'type' => 'number',
                'description' => __('Maximum number of search results to return and process. Higher values provide more context but may increase processing time.', 'wp-ai-search'),
                'sanitize_callback' => 'absint',
                'default' => 3
            ),
            'ai_provider' => array(
                'label' => __('AI Provider', 'wp-ai-search'),
                'type' => 'select',
                'options' => self::$ai_providers,
                'description' => __('Select the WordPress AI API connector provider to use for extraction and summary generation.', 'wp-ai-search'),
                'sanitize_callback' => array($this, 'sanitize_ai_provider'),
                'default' => 'google'
            ),
            'extraction_model' => array(
                'label' => __('Extraction Model', 'wp-ai-search'),
                'type' => 'select',
                'options' => $this->get_models_for_provider(),
                'description' => __('Select the model to use when extracting optimized search terms from the user query.', 'wp-ai-search'),
                'sanitize_callback' => array($this, 'sanitize_ai_model')
            ),
            'generative_model' => array(
                'label' => __('Generative Model', 'wp-ai-search'),
                'type' => 'select',
                'options' => $this->get_models_for_provider(),
                'description' => __('Select the model to use when generating search summaries and answers.', 'wp-ai-search'),
                'sanitize_callback' => array($this, 'sanitize_ai_model')
            ),
            'integration_token' => array(
                'label' => __('REST API Integration Token', 'wp-ai-search'),
                'type' => 'text',
                'description' => '<div class="password-field"><input type="password" class="wp-ai-search-api-key-field" name="wp_ai_search_plugin_integration_token" value="' . esc_attr(get_option('wp_ai_search_plugin_integration_token')) . '" /><button type="button" class="button wp-ai-search-reveal-api-key"><span class="dashicons dashicons-visibility"></span></button><button type="button" class="button button-secondary wp-ai-search-generate-token">Generate New Token</button></div>',
                'sanitize_callback' => 'sanitize_text_field',
                'default' => ''
            ),
            'create_summary_prompt' => array(
                'label' => __('Search Tone + Branding', 'wp-ai-search'),
                'type' => 'textarea',
                'rows' => 8,
                'description' => __('Optional tone and brand voice instructions for search summaries. Example: "Write in a professional voice: clear, strategic, friendly, and concise." Leave blank to use the built-in default tone and branding instructions.', 'wp-ai-search'),
                'sanitize_callback' => 'sanitize_textarea_field',
                'default' => WP_AI_Search_Default_Prompts::CREATE_SUMMARY_TONE_BRANDING
            ),
            'system_prompt_links_display' => array(
                'label' => __('Built-in System Prompts', 'wp-ai-search'),
                'type' => 'custom',
                'description' => __('View the built-in prompt constants used by the plugin.', 'wp-ai-search'),
                'sanitize_callback' => null,
                'default' => ''
            ),
            'enable_trusted_domains' => array(
                'label' => __('Enable Trusted Domains', 'wp-ai-search'),
                'type' => 'checkbox',
                'description' => __('Only allow requests from trusted domains. When enabled, requests from domains not in the trusted list will be blocked.', 'wp-ai-search'),
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default' => false
            ),
            'trusted_domains' => array(
                'label' => __('Trusted Domains', 'wp-ai-search'),
                'type' => 'textarea',
                'rows' => 8,
                'description' => __('Enter one domain per line (e.g., example.com, api.example.com). Do not include http:// or https://. Your WordPress domain is automatically trusted.', 'wp-ai-search'),
                'sanitize_callback' => 'sanitize_textarea_field',
                'default' => ''
            ),
            'api_endpoints_display' => array(
                'label' => __('API Endpoints', 'wp-ai-search'),
                'type' => 'custom',
                'description' => '',
                'sanitize_callback' => null,
                'default' => ''
            )
        );

        return $fields;
    }

    /**
     * Get all registered post types
     */
    private function get_post_types() {
        $post_types = get_post_types(array('public' => true, 'exclude_from_search' => false), 'objects');
        $options = array();
        foreach ($post_types as $post_type) {
            $options[$post_type->name] = $post_type->label;
        }
        return $options;
    }

    /**
     * Sanitize post types
     */
    public function sanitize_post_types( $values ) {
        $valid_post_types = array_keys( $this->get_post_types() );
        $sanitized_values = array();

        foreach ( $valid_post_types as $post_type ) {
            if ( isset( $values[ $post_type ] ) && $values[ $post_type ] === '1' ) {
                $sanitized_values[] = sanitize_text_field( $post_type );
            }
        }

        return $sanitized_values;
    }

    /**
     * Add plugin options page
     */
    public function add_options_page() {
        add_submenu_page(
            'wp-ai-search',
            __('Settings', 'wp-ai-search'),
            __('Settings', 'wp-ai-search'),
            'manage_options',
            'wp-ai-search-settings',
            array($this, 'render_options_page')
        );
    }

    /**
     * Register settings
     */
    public function register_settings() {
        // Register settings
        foreach ($this->get_settings_fields() as $key => $field) {
            register_setting(
                'wp_ai_search_plugin_settings',
                'wp_ai_search_plugin_' . $key,
                array(
                    'sanitize_callback' => $field['sanitize_callback']
                )
            );
        }

        // API Settings Section
        add_settings_section(
            'wp_ai_search_plugin_api_section',
            __('API Settings', 'wp-ai-search'),
            function() { echo '<p>' . esc_html__('Configure the WordPress AI API provider and models. Provider credentials are managed by WordPress AI connectors.', 'wp-ai-search') . '</p>'; },
            'wp-ai-search-settings'
        );

        // General Settings Section
        add_settings_section(
            'wp_ai_search_plugin_general_section',
            __('General Settings', 'wp-ai-search'),
            function() { echo '<p>' . esc_html__('General plugin settings.', 'wp-ai-search') . '</p>'; },
            'wp-ai-search-settings'
        );

        // Search Settings Section
        add_settings_section(
            'wp_ai_search_plugin_search_section',
            __('Search Settings', 'wp-ai-search'),
            function() { echo '<p>' . esc_html__('Configure search behavior.', 'wp-ai-search') . '</p>'; },
            'wp-ai-search-settings'
        );

        // System Prompts Section
        add_settings_section(
            'wp_ai_search_plugin_prompts_section',
            __('System Prompts', 'wp-ai-search'),
            function() { echo '<p>' . esc_html__('Search uses built-in system prompt constants. You can adjust summary tone and branding below, and view all built-in prompts from this section.', 'wp-ai-search') . '</p>'; },
            'wp-ai-search-settings'
        );
        
        // REST API Security Section
        add_settings_section(
            'wp_ai_search_plugin_rest_api_section',
            __('REST API Security', 'wp-ai-search'),
            array($this, 'rest_api_section_callback'),
            'wp-ai-search-settings'
        );

        // Add fields
        foreach ($this->get_settings_fields() as $key => $field) {
            // Determine section for the field
            if (in_array($key, ['modal_title', 'replace_wp_search', 'enable_logging', 'search_input_placeholder', 'common_questions', 'conversation_retention_days', 'log_retention_days'])) {
                $section = 'wp_ai_search_plugin_general_section';
            } elseif (in_array($key, ['searchable_post_types', 'max_search_results'])) {
                $section = 'wp_ai_search_plugin_search_section';
            } elseif (in_array($key, ['integration_token', 'ai_provider', 'extraction_model', 'generative_model'])) {
                $section = 'wp_ai_search_plugin_api_section';
            } elseif (in_array($key, ['create_summary_prompt', 'system_prompt_links_display'])) {
                $section = 'wp_ai_search_plugin_prompts_section';
            } elseif (in_array($key, ['enable_trusted_domains', 'trusted_domains', 'api_endpoints_display'])) {
                $section = 'wp_ai_search_plugin_rest_api_section';
            } else {
                $section = 'wp_ai_search_plugin_settings_section';
            }
            
            add_settings_field(
                'wp_ai_search_plugin_' . $key,
                $field['label'],
                array($this, 'render_field'),
                'wp-ai-search-settings',
                $section,
                array(
                    'key' => $key,
                    'field' => $field
                )
            );
        }
    }

    /**
     * Settings section callback
     */
    public function settings_section_callback() {
        echo '<p>' . esc_html__('Configure your API settings below.', 'wp-ai-search') . '</p>';
    }

    /**
     * Prompts section callback
     */
    public function prompts_section_callback() {
        echo '<p>' . esc_html__('Search uses built-in system prompt constants. For summaries, only enter tone and branding guidance; the plugin provides the system prompt automatically. Use the links below to review the built-in prompts.', 'wp-ai-search') . '</p>';
    }

    /**
     * Post types section callback
     */
    public function post_types_section_callback() {
        echo '<p>' . esc_html__('Select the post types to include in the search query.', 'wp-ai-search') . '</p>';
    }
    
    /**
     * REST API section callback
     */
    public function rest_api_section_callback() {
        $site_url = get_bloginfo('url');
        $parsed_url = parse_url($site_url);
        $current_domain = $parsed_url['host'];
        ?>
        <p><?php esc_html_e('Control which domains are allowed to send requests to your REST API endpoints.', 'wp-ai-search'); ?></p>
        <div class="notice notice-info inline" style="margin: 1rem 0;">
            <p>
                <strong><?php esc_html_e('Note:', 'wp-ai-search'); ?></strong> 
                <?php printf(
                    wp_kses_post(__('Your WordPress domain (<code>%s</code>) is always allowed to access these endpoints, regardless of the settings below.', 'wp-ai-search')),
                    esc_html($current_domain)
                ); ?>
            </p>
        </div>
        <?php
    }

    /**
     * Render field
     */
    public function render_field($args) {
        $key = $args['key'];
        $field = $args['field'];
        if ($key === 'extraction_model' || $key === 'generative_model') {
            $value = $this->get_llm_model($key === 'extraction_model' ? 'extraction' : 'generative');
        } else {
            $value = get_option('wp_ai_search_plugin_' . $key, $field['default'] ?? '');
        }
        
        // Check if field should be shown based on condition
        if (!empty($field['condition'])) {
            list($dependent_field, $dependent_value) = $field['condition'];
            $current_dependent_value = get_option('wp_ai_search_plugin_' . $dependent_field);
            $display_style = $current_dependent_value === $dependent_value ? '' : 'display: none;';
            printf('<div class="wp-ai-search-conditional-field" data-depends-on="%s" data-depends-value="%s" style="%s">', 
                esc_attr($dependent_field), 
                esc_attr($dependent_value),
                esc_attr($display_style)
            );
        }
        
        switch ($field['type']) {
            case 'select':
                $extra_attrs = '';
                if ($key === 'ai_provider') {
                    $provider_models_json = wp_json_encode($this->get_available_ai_providers());
                    $extra_attrs = ' data-provider-select="true" data-provider-models="' . esc_attr($provider_models_json) . '"';
                } elseif (in_array($key, ['extraction_model', 'generative_model'], true)) {
                    $extra_attrs = ' data-model-select="true"';
                }
                printf('<select id="wp_ai_search_plugin_%s" name="wp_ai_search_plugin_%s"%s>', esc_attr($key), esc_attr($key), $extra_attrs);
                foreach ($field['options'] as $option_value => $option_label) {
                    // For AI provider field, handle nested structure and filter by registered connectors
                    if ($key === 'ai_provider') {
                        if (is_array($option_label) && isset($option_label['label'])) {
                            $display_label = $option_label['label'];
                            if (!$this->is_ai_provider_available($option_value)) {
                                continue;
                            }
                        } else {
                            $display_label = $option_label;
                            if (!$this->is_ai_provider_available($option_value)) {
                                continue;
                            }
                        }
                    } else {
                        $display_label = $option_label;
                    }
                    printf(
                        '<option value="%s" %s>%s</option>',
                        esc_attr($option_value),
                        selected($option_value, $value, false),
                        esc_html($display_label)
                    );
                }
                echo '</select>';
                break;

            case 'checkbox':
                printf(
                    '<input type="checkbox" id="wp_ai_search_plugin_%s" name="wp_ai_search_plugin_%s" value="1" %s />',
                    esc_attr($key),
                    esc_attr($key),
                    checked(1, $value, false)
                );
                break;
            
            case 'number':
                printf(
                    '<input type="number" class="regular-text" id="wp_ai_search_plugin_%s" name="wp_ai_search_plugin_%s" value="%s" min="1" step="1" />',
                    esc_attr($key),
                    esc_attr($key),
                    esc_attr($value)
                );
                break;
                
            case 'textarea':
                $rows = isset($field['rows']) ? intval($field['rows']) : 5;
                printf(
                    '<textarea class="large-text" rows="%d" id="wp_ai_search_plugin_%s" name="wp_ai_search_plugin_%s">%s</textarea>',
                    esc_attr($rows),
                    esc_attr($key),
                    esc_attr($key),
                    esc_textarea($value)
                );
                break;

            case 'multiselect':
                printf('<select id="wp_ai_search_plugin_%s" name="wp_ai_search_plugin_%s[]" multiple>', esc_attr($key), esc_attr($key));
                foreach ($field['options'] as $option_value => $option_label) {
                    printf(
                        '<option value="%s" %s>%s</option>',
                        esc_attr($option_value),
                        in_array($option_value, $value) ? 'selected' : '',
                        esc_html($option_label)
                    );
                }
                echo '</select>';
                break;

            case 'checkboxes':
                echo '<div class="wp-ai-search-checkbox-group">';
                foreach ($field['options'] as $option_value => $option_label) {
                    $checked = in_array($option_value, (array)$value) ? 'checked' : '';
                    printf(
                        '<label><input type="checkbox" name="wp_ai_search_plugin_%s[%s]" value="1" %s> %s</label><br/>',
                        esc_attr($key),
                        esc_attr($option_value),
                        $checked,
                        esc_html($option_label)
                    );
                }
                echo '</div>';
                break;
            
            case 'custom':
                if ($key === 'api_endpoints_display') {
                    $this->render_api_endpoints();
                } elseif ($key === 'system_prompt_links_display') {
                    $this->render_system_prompt_links();
                }
                break;
            
            default:
                if (strpos($field['description'], '<div class="password-field">') !== false) {
                    echo wp_kses(
                        $field['description'],
                        array(
                            'div' => array(
                                'class' => true,
                            ),
                            'input' => array(
                                'type' => true,
                                'class' => true,
                                'name' => true,
                                'value' => true,
                            ),
                            'button' => array(
                                'type' => true,
                                'class' => true,
                            ),
                            'span' => array(
                                'class' => true,
                            ),
                        )
                    );
                } else {
                    printf(
                        '<input type="text" class="regular-text" id="wp_ai_search_plugin_%s" name="wp_ai_search_plugin_%s" value="%s" />',
                        esc_attr($key),
                        esc_attr($key),
                        esc_attr($value)
                    );
                }
                break;
        }
        
        if (!empty($field['description']) && strpos($field['description'], '<div class="password-field">') === false) {
            if ($key === 'create_summary_prompt') {
                printf('<p class="description">%s</p>', wp_kses_post($field['description']));
            } else {
                printf('<p class="description">%s</p>', esc_html($field['description']));
            }
        }

        if (!empty($field['condition'])) {
            echo '</div>';
        }
    }

    /**
     * Render API endpoints display
     */
    private function render_api_endpoints() {
        $rest_base = rest_url('wp-ai-search/v1');
        $search_endpoint = $rest_base . '/search';
        $stream_endpoint = $rest_base . '/search-stream';
        $ask_endpoint = $rest_base . '/get_answer';
        ?>
        <div class="wp-ai-search-api-endpoints-display">
            <div class="wp-ai-search-endpoint-section">
                <h4 style="margin-top: 0;"><?php esc_html_e('Search Endpoint', 'wp-ai-search'); ?></h4>
                <div class="wp-ai-search-endpoint-url">
                    <code><?php echo esc_html($search_endpoint); ?></code>
                    <button type="button" class="button button-small copy-endpoint" data-endpoint="<?php echo esc_attr($search_endpoint); ?>">
                        <?php esc_html_e('Copy', 'wp-ai-search'); ?>
                    </button>
                </div>
                <p class="description">
                    <?php esc_html_e('POST request to search your site and get AI-generated summaries.', 'wp-ai-search'); ?>
                </p>
            </div>
            
            <div class="wp-ai-search-endpoint-section">
                <h4><?php esc_html_e('Search Stream Endpoint (SSE)', 'wp-ai-search'); ?></h4>
                <div class="wp-ai-search-endpoint-url">
                    <code><?php echo esc_html($stream_endpoint); ?></code>
                    <button type="button" class="button button-small copy-endpoint" data-endpoint="<?php echo esc_attr($stream_endpoint); ?>">
                        <?php esc_html_e('Copy', 'wp-ai-search'); ?>
                    </button>
                </div>
                <p class="description">
                    <?php esc_html_e('GET request with Server-Sent Events for real-time progress updates during search.', 'wp-ai-search'); ?>
                </p>
            </div>
            
            <div class="wp-ai-search-endpoint-section">
                <h4><?php esc_html_e('Ask Endpoint', 'wp-ai-search'); ?></h4>
                <div class="wp-ai-search-endpoint-url">
                    <code><?php echo esc_html($ask_endpoint); ?></code>
                    <button type="button" class="button button-small copy-endpoint" data-endpoint="<?php echo esc_attr($ask_endpoint); ?>">
                        <?php esc_html_e('Copy', 'wp-ai-search'); ?>
                    </button>
                </div>
                <p class="description">
                    <?php esc_html_e('POST request to get direct answers to questions based on your site content.', 'wp-ai-search'); ?>
                </p>
            </div>
        </div>
        <?php
    }
    
    private function render_system_prompt_links() {
        ?>
        <div class="wp-ai-search-system-prompt-links">
            <button type="button" class="button button-secondary wp-ai-search-view-system-prompt" data-wp-ai-search-modal-target="wp-ai-search-extract-system-prompt-modal">
                <?php esc_html_e('View Extraction Prompt', 'wp-ai-search'); ?>
            </button>
            <button type="button" class="button button-secondary wp-ai-search-view-system-prompt" data-wp-ai-search-modal-target="wp-ai-search-summary-system-prompt-modal">
                <?php esc_html_e('View Search Summary System Prompt', 'wp-ai-search'); ?>
            </button>
            <button type="button" class="button button-secondary wp-ai-search-view-system-prompt" data-wp-ai-search-modal-target="wp-ai-search-answer-system-prompt-modal">
                <?php esc_html_e('View Answer Prompt', 'wp-ai-search'); ?>
            </button>
        </div>
        <?php
    }

    /**
     * Render options page
     */
    public function render_options_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (isset($_GET['settings-updated'])) {
            add_settings_error('wp_ai_search_plugin_messages', 'wp_ai_search_plugin_message', __('Settings Saved', 'wp-ai-search'), 'updated');
        }

        // Handle clear log action
        if (isset($_POST['clear_log']) && check_admin_referer('wp_ai_search_clear_log')) {
            if (Plugin_Logger::clear_log()) {
                add_settings_error('wp_ai_search_plugin_messages', 'wp_ai_search_plugin_message', __('Log file cleared successfully', 'wp-ai-search'), 'updated');
            } else {
                add_settings_error('wp_ai_search_plugin_messages', 'wp_ai_search_plugin_message', __('Failed to clear log file', 'wp-ai-search'), 'error');
            }
        }

        settings_errors('wp_ai_search_plugin_messages');
        include PLUGIN_DIR . 'templates/admin-options-page.php';
    }
}
