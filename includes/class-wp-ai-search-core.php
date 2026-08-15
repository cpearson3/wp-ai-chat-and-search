<?php
if (!defined('ABSPATH')) {
    exit;
}

class WP_AI_Search_Core {
    const KNOWLEDGE_TAG_TAXONOMY = 'wp_ai_search_knowledge_tag';

    /** @var bool Prevents duplicate automatic overviews in themes with nested loops. */
    private $search_overview_rendered = false;

    public function __construct() {
        add_action('init', array($this, 'init'));
        add_shortcode('wp_ai_search', array($this, 'render_search_form'));
        add_shortcode('wp_ai_search_answer', array($this, 'render_question_form')); 
        add_shortcode('wp_ai_overview', array($this, 'render_ai_overview'));
        add_action('wp_footer', array($this, 'render_modal'));
        add_filter('render_block_core/query', array($this, 'inject_search_results_overview'), 10, 3);
    }

    public function init() {
        // Initialize core functionality
        $this->register_knowledge_tag_taxonomy();
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor_assets'));
        $this->register_chat_block();
    }

    public function render_search_form($atts = []) {
        $atts = shortcode_atts(
            array(
                'taxonomy_id' => 0,
                'knowledge_tag_id' => 0,
            ),
            $atts,
            'wp_ai_search'
        );
        $taxonomy_id = $this->normalize_taxonomy_shortcode_id($atts);

        ob_start();
        include PLUGIN_DIR . 'templates/search-form.php';
        return ob_get_clean();
    }

    public function render_chat_block($attributes = []) {
        $attributes = wp_parse_args(
            is_array($attributes) ? $attributes : [],
            [
                'mode' => 'modal',
                'title' => '',
                'placeholder' => '',
                'showCommonQuestions' => true,
                'taxonomyId' => 0,
            ]
        );

        $mode = $attributes['mode'] === 'embedded' ? 'embedded' : 'modal';
        $title = sanitize_text_field($attributes['title']);
        $placeholder = sanitize_text_field($attributes['placeholder']);
        $show_common_questions = (bool) $attributes['showCommonQuestions'];
        $taxonomy_id = absint($attributes['taxonomyId']);

        $wrapper_attributes = function_exists('get_block_wrapper_attributes')
            ? get_block_wrapper_attributes(['class' => 'wp-ai-search-chat-block'])
            : 'class="wp-ai-search-chat-block"';

        if ($mode === 'embedded') {
            return sprintf(
                '<div %1$s><div class="wp-ai-search-chat-root wp-ai-search-chat-root--embedded" data-wp-ai-search-chat data-mode="embedded" data-title="%2$s" data-placeholder="%3$s" data-show-common-questions="%4$s" data-taxonomy-id="%5$s"></div></div>',
                $wrapper_attributes,
                esc_attr($title),
                esc_attr($placeholder),
                esc_attr($show_common_questions ? '1' : '0'),
                esc_attr((string) $taxonomy_id)
            );
        }

        $label = $title !== '' ? $title : __('Ask this site', 'wp-ai-search');
        return sprintf(
            '<div %1$s><button type="button" class="wp-ai-search-trigger-modal wp-ai-search-block-launcher" data-title="%2$s" data-placeholder="%3$s" data-show-common-questions="%4$s" data-taxonomy-id="%5$s">%6$s</button></div>',
            $wrapper_attributes,
            esc_attr($title),
            esc_attr($placeholder),
            esc_attr($show_common_questions ? '1' : '0'),
            esc_attr((string) $taxonomy_id),
            esc_html($label)
        );
    }

    public function render_question_form($atts) { 
        // Extract attributes, specifically 'post_ids'
        $atts = shortcode_atts(
            array(
                'post_ids' => '', // Default to empty string
                'taxonomy_id' => 0,
                'knowledge_tag_id' => 0,
            ),
            $atts,
            'wp_ai_search_answer'
        );

        // Sanitize the post_ids attribute (basic sanitation)
        $post_ids = sanitize_text_field($atts['post_ids']);
        $taxonomy_id = $this->normalize_taxonomy_shortcode_id($atts);
        
        ob_start();
        // Pass the post_ids to the template
        include PLUGIN_DIR . 'templates/question-form.php';
        return ob_get_clean();
    }

    /**
     * Renders an inline AI summary for the current WordPress search query.
     *
     * Developers can provide a query directly when their search page does not
     * use WordPress's standard ?s= query variable.
     *
     * @param array $atts Shortcode attributes.
     * @return string
     */
    public function render_ai_overview($atts = []) {
        $atts = shortcode_atts(
            array(
                'query' => '',
                'title' => __('AI Overview', 'wp-ai-search'),
                'taxonomy_id' => 0,
                'knowledge_tag_id' => 0,
            ),
            $atts,
            'wp_ai_overview'
        );

        $query = sanitize_text_field($atts['query']);
        if ($query === '') {
            $query = sanitize_text_field(get_search_query(false));
        }

        if ($query === '') {
            return '';
        }

        $overview_title = sanitize_text_field($atts['title']);
        $taxonomy_id = $this->normalize_taxonomy_shortcode_id($atts);
        $overview_id = wp_unique_id('wp-ai-search-overview-');

        ob_start();
        include PLUGIN_DIR . 'templates/ai-overview.php';
        return ob_get_clean();
    }

    /**
     * Inserts the AI Overview inside the first Query Loop on a block-theme
     * search template when the replacement setting is enabled.
     *
     * @param string   $block_content Rendered Query Loop HTML.
     * @param array    $block         Parsed Query Loop block data.
     * @param WP_Block $instance      Block instance.
     * @return string
     */
    public function inject_search_results_overview($block_content, $block, $instance) {
        if (
            $this->search_overview_rendered ||
            is_admin() ||
            !is_search() ||
            !get_option('wp_ai_search_plugin_replace_wp_search', false)
        ) {
            return $block_content;
        }

        $overview = $this->render_ai_overview();
        if ($overview === '') {
            return $block_content;
        }

        $replacement_count = 0;
        $updated_content = preg_replace_callback(
            '/(<div\\b[^>]*\\bwp-block-query\\b[^>]*>)/',
            static function($matches) use ($overview) {
                return $matches[1] . $overview;
            },
            $block_content,
            1,
            $replacement_count
        );

        if ($replacement_count > 0) {
            $this->search_overview_rendered = true;
        }

        return is_string($updated_content) ? $updated_content : $block_content;
    }

    public function render_modal() {
        if (
            is_search() &&
            get_option('wp_ai_search_plugin_replace_wp_search', false)
        ) {
            return;
        }

        include PLUGIN_DIR . 'templates/modal.php';
    }

    public function enqueue_scripts() {
        // Enqueue plugin CSS
        wp_enqueue_style(
            'wp-ai-search-styles',
            PLUGIN_URL . 'assets/css/wp-ai-search.css',
            array(),
            PLUGIN_VERSION
        );

        $asset_file = PLUGIN_DIR . 'build/index.asset.php';
        $asset = file_exists($asset_file)
            ? include $asset_file
            : ['dependencies' => ['wp-element'], 'version' => PLUGIN_VERSION];

        wp_enqueue_script(
            'wp-ai-search-script',
            PLUGIN_URL . 'build/index.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_localize_script(
            'wp-ai-search-script',
            'wpAiSearchConfig',
            $this->get_frontend_config()
        );
    }

    public function enqueue_block_editor_assets() {
        $asset_file = PLUGIN_DIR . 'build/index.asset.php';
        if (!file_exists($asset_file) || !file_exists(PLUGIN_DIR . 'build/index.js')) {
            return;
        }

        $asset = include $asset_file;
        wp_enqueue_script(
            'wp-ai-search-block-editor',
            PLUGIN_URL . 'build/index.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_localize_script(
            'wp-ai-search-block-editor',
            'wpAiSearchConfig',
            $this->get_frontend_config()
        );
    }

    private function register_chat_block() {
        if (!function_exists('register_block_type')) {
            return;
        }

        register_block_type(
            PLUGIN_DIR . 'src/block',
            [
                'render_callback' => [$this, 'render_chat_block'],
            ]
        );
    }

    private function register_knowledge_tag_taxonomy() {
        register_taxonomy(
            self::KNOWLEDGE_TAG_TAXONOMY,
            array('post', 'page'),
            array(
                'labels' => array(
                    'name' => __('Knowledge Tags', 'wp-ai-search'),
                    'singular_name' => __('Knowledge Tag', 'wp-ai-search'),
                    'search_items' => __('Search Knowledge Tags', 'wp-ai-search'),
                    'all_items' => __('All Knowledge Tags', 'wp-ai-search'),
                    'edit_item' => __('Edit Knowledge Tag', 'wp-ai-search'),
                    'update_item' => __('Update Knowledge Tag', 'wp-ai-search'),
                    'add_new_item' => __('Add New Knowledge Tag', 'wp-ai-search'),
                    'new_item_name' => __('New Knowledge Tag Name', 'wp-ai-search'),
                    'menu_name' => __('Knowledge Tags', 'wp-ai-search'),
                ),
                'public' => false,
                'show_ui' => true,
                'show_admin_column' => true,
                'show_in_rest' => true,
                'hierarchical' => false,
                'rewrite' => false,
                'query_var' => false,
                'show_in_quick_edit' => true,
            )
        );
    }

    private function normalize_taxonomy_shortcode_id($atts) {
        $taxonomy_id = !empty($atts['taxonomy_id']) ? $atts['taxonomy_id'] : ($atts['knowledge_tag_id'] ?? 0);
        return absint($taxonomy_id);
    }

    private function get_frontend_config() {
        return [
            'nonce' => wp_create_nonce('wp_rest'),
            'rest_url' => esc_url_raw(rest_url('wp-ai-search/v1/search')),
            'stream_token_url' => esc_url_raw(rest_url('wp-ai-search/v1/search-stream-token')),
            'stream_url' => esc_url_raw(rest_url('wp-ai-search/v1/search-stream')),
            'get_answer_url' => esc_url_raw(rest_url('wp-ai-search/v1/get_answer')),
            'conversations_url' => esc_url_raw(rest_url('wp-ai-search/v1/conversations')),
            'defaultTitle' => get_option('wp_ai_search_plugin_modal_title', __('Ask this site', 'wp-ai-search')),
            'defaultPlaceholder' => get_option('wp_ai_search_plugin_search_input_placeholder', __('Ask anything about this site...', 'wp-ai-search')),
            'commonQuestions' => $this->get_common_questions(),
        ];
    }

    private function get_common_questions() {
        $common_questions = get_option('wp_ai_search_plugin_common_questions', '');
        if (!is_string($common_questions) || trim($common_questions) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $common_questions))));
    }
}
