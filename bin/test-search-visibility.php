<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

define('ABSPATH', __DIR__);
require dirname(__DIR__) . '/includes/class-wp-ai-search-query.php';

function get_option($key, $default) { return $GLOBALS['options'][$key] ?? $default; }
function get_post_types($args) { return ['post', 'page', 'product']; }
function absint($value) { return abs((int) $value); }
function wp_reset_postdata() {}
function get_post() { return $GLOBALS['current_post']; }
function is_post_publicly_viewable($post) { return $post->viewable; }
function get_the_title() { return 'Fixture result'; }
function get_the_content() { return 'Fixture content.'; }
function wp_strip_all_tags($value) { return strip_tags($value); }
function get_permalink() { return 'https://example.test/fixture'; }
function apply_filters($hook, $value, ...$args) { return $value; }
function wc_get_product($id) {
    return new class {
        public function get_catalog_visibility() { return 'hidden'; }
    };
}

class WP_Query {
    public static $args;
    private $posts;

    public function __construct($args) {
        self::$args = $args;
        // Include ineligible rows to check that result processing also rejects them.
        $this->posts = [
            $this->post(1),
            $this->post(2, 'draft'),
            $this->post(3, 'publish', 'protected'),
            $this->post(4, 'publish', '', false),
            $this->post(5, 'publish', '', true, 'product'),
        ];
    }

    private function post($ID, $post_status = 'publish', $post_password = '', $viewable = true, $post_type = 'post') {
        return (object) compact('ID', 'post_status', 'post_password', 'viewable', 'post_type');
    }

    public function have_posts() { return !empty($this->posts); }
    public function the_post() { $GLOBALS['current_post'] = array_shift($this->posts); }
}

$options['wp_ai_search_plugin_searchable_post_types'] = ['post', 'private_type'];
foreach ([null, [1, 2, 3, 4, 5]] as $ids) {
    $results = WP_AI_Search_Query::search('fixture', $ids);
    if (array_column($results, 'post_id') !== [1] ||
        WP_Query::$args['post_type'] !== ['post'] ||
        WP_Query::$args['post_status'] !== 'publish' ||
        WP_Query::$args['has_password'] !== false) {
        throw new RuntimeException('Search must restrict queries and results to eligible public content.');
    }
}

$options['wp_ai_search_plugin_searchable_post_types'] = [];
if (WP_AI_Search_Query::search('fixture') !== []) {
    throw new RuntimeException('An empty selection must not fall back to a default post type.');
}

echo "Search visibility tests passed.\n";
