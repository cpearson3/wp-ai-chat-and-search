<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

define('ABSPATH', __DIR__);
function __($text, $domain) { return $text; }
function add_action(...$args) {}
function register_activation_hook(...$args) {}
function register_deactivation_hook(...$args) {}
function register_uninstall_hook(...$args) {}
function plugin_dir_path($file) { return dirname($file) . '/'; }
function plugin_dir_url($file) { return 'https://example.test/'; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function get_post_types($args) { return ['post', 'page']; }
function absint($value) { return abs((int) $value); }
function wp_reset_postdata() {}
function get_post() { return $GLOBALS['fixture_post']; }
function is_post_publicly_viewable($post) { return $post->post_type === 'post'; }
function get_the_title() { return get_post()->title; }
function get_the_content() { return '<em>Fixture content.</em> A public match.'; }
function get_permalink() { return 'https://example.test/post-' . get_post()->ID; }
function apply_filters($hook, $value, ...$args) { return $value; }
function wp_strip_all_tags($value) { return strip_tags($value); }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_key($value) { return $value; }
function wp_unslash($value) { return stripslashes($value); }
function wp_json_encode($value) { return json_encode($value); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function esc_html__($value, $domain) { return esc_html($value); }
function esc_html_e($value, $domain) { echo esc_html($value); }
function esc_attr_e($value, $domain) { echo esc_attr($value); }
function _e($value, $domain) { echo esc_html($value); }
function admin_url($path) { return '/wp-admin/' . $path; }
function get_admin_page_title() { return 'Search Test'; }
function number_format_i18n($number) { return (string) $number; }
function wp_trim_words($value, $count, $more) { return implode(' ', array_slice(explode(' ', $value), 0, $count)); }
function current_user_can($capability) { return $capability === 'manage_options' && $GLOBALS['is_admin']; }
function wp_die($message, $title, $args) { throw new RuntimeException($message, $args['response']); }
function check_admin_referer($action) {
    if ($action !== 'wp_ai_search_run_test' || !$GLOBALS['valid_nonce']) {
        throw new RuntimeException('Invalid nonce.', 403);
    }
}
function wp_nonce_field($action) {}
function wp_ai_client_prompt($prompt) { return new Test_AI($prompt); }

class WP_Error {
    public function __construct(public $code, public $message, public $data) {}
    public function get_error_message() { return $this->message; }
}

class DB_Logger {
    public static function log(...$args) { throw new LogicException('A test must not write logs.'); }
    public static function log_search_query(...$args) { self::log(); }
}

class WP_Query {
    public static $calls = [];
    private $posts;

    public function __construct($args) {
        self::$calls[] = $args;
        if ($args['s'] === 'lookup failure') {
            throw new RuntimeException('Do not expose raw lookup errors.');
        }

        $this->posts = $args['s'] === 'no matches' ? [] : [
            $this->post(2, 'General fixture'),
            $this->post(1, 'fixture'),
            $this->post(3, 'Draft fixture', 'draft'),
            $this->post(4, 'Protected fixture', 'publish', 'secret'),
            $this->post(5, 'Non-viewable fixture', 'publish', '', 'page'),
            $this->post(6, 'Private fixture', 'private'),
        ];
    }

    private function post($ID, $title, $post_status = 'publish', $post_password = '', $post_type = 'post') {
        return (object) compact('ID', 'title', 'post_status', 'post_password', 'post_type');
    }

    public function have_posts() { return !empty($this->posts); }
    public function the_post() { $GLOBALS['fixture_post'] = array_shift($this->posts); }
}

class Test_AI {
    public static $calls = [];
    public static $fail = [];
    private $model;

    public function __construct(private $prompt) {}
    public static function defaultRegistry() { return new self(''); }
    public function getProviderModel($provider, $id) { return "$provider / $id"; }
    public function using_model($model) { $this->model = $model; return $this; }
    public function using_system_instruction($prompt) { return $this; }
    public function generate_text() {
        self::$calls[] = [$this->model, $this->prompt];
        if (in_array($this->model, self::$fail, true)) {
            throw new RuntimeException('Do not expose raw provider errors.');
        }
        return $this->model === 'fixture-ai / extraction' ? 'fixture, second term' : '<script>escaped answer</script>';
    }
}
class_alias(Test_AI::class, 'WordPress\AiClient\AiClient');

$root = dirname(__DIR__);
require $root . '/wp-ai-search.php';
require $root . '/includes/class-wp-ai-search-query.php';
require $root . '/includes/class-wp-ai-search-prompts.php';
$plugin = WP_AI_Search::get_instance();
(new ReflectionProperty($plugin, 'settings'))->setValue($plugin, new class {
    public function get_ai_provider() { return 'fixture-ai'; }
    public function get_llm_model($type) { return $type; }
});

$is_admin = $valid_nonce = true;
$options = ['wp_ai_search_plugin_searchable_post_types' => ['post', 'unavailable'], 'wp_ai_search_plugin_enable_logging' => true];
$_GET = ['page' => 'wp-ai-search-test'];

function render_test($input = []) {
    $_POST = $input;
    $_SERVER['REQUEST_METHOD'] = $input ? 'POST' : 'GET';
    ob_start();
    try {
        WP_AI_Search::get_instance()->render_search_test_page();
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function expect_text($html, $expected) {
    if (!str_contains($html, $expected)) {
        throw new LogicException('Missing text: ' . $expected);
    }
}

if (($argv[1] ?? '') === 'render') {
    Test_AI::$fail = ['fixture-ai / generative'];
    echo render_test(['test_query' => 'fixture', 'test_mode' => 'ai']);
    exit;
}

$request = ['test_query' => 'fixture', 'test_mode' => 'ai'];
foreach ([[false, true], [true, false]] as [$is_admin, $valid_nonce]) {
    try {
        render_test($request);
        throw new LogicException('Unauthorized test was not denied.');
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 403 || Test_AI::$calls || WP_Query::$calls) {
            throw $error;
        }
    }
}

$is_admin = $valid_nonce = true;
expect_text(render_test(), 'Run local search');
expect_text(render_test(['test_query' => ['fixture']]), 'Search query is required');
expect_text(render_test(['test_query' => 'fixture', 'test_mode' => 'unexpected']), 'Choose a valid test mode');
$local = render_test(['test_query' => 'fixture']);
expect_text($local, 'Skipped in local-only mode.');
expect_text($local, 'Ranking signals: 1 exact title');
if (Test_AI::$calls || array_column(WP_Query::$calls, 's') !== ['fixture'] ||
    WP_Query::$calls[0]['post_type'] !== ['post'] || WP_Query::$calls[0]['post_status'] !== 'publish' ||
    WP_Query::$calls[0]['has_password'] !== false ||
    !preg_match('~post-1.*post-2~s', $local) || preg_match('~post-[3-6]~', $local)) {
    throw new LogicException('Local mode did not use visitor scope, ranking, and eligibility without AI.');
}
expect_text(render_test(['test_query' => 'no matches']), 'No matching public content');
expect_text(render_test(['test_query' => 'lookup failure']), 'Search failed.');

Test_AI::$fail = ['fixture-ai / extraction', 'fixture-ai / generative'];
$failed = render_test($request);
expect_text($failed, 'Search fell back to the submitted query');
expect_text($failed, 'Answer generation failed');
expect_text($failed, 'https://example.test/post-1');
if (str_contains($failed, 'Do not expose') || count(Test_AI::$calls) !== 2) {
    throw new LogicException('Failure should preserve results, not raw errors.');
}

Test_AI::$fail = [];
$full = render_test($request);
foreach (['fixture, second term', 'fixture-ai / extraction', 'fixture-ai / generative', 'Answer context', '&lt;script&gt;escaped answer&lt;/script&gt;'] as $text) {
    expect_text($full, $text);
}
if (str_contains($full, '<script>') || preg_match('~post-[3-6]~', Test_AI::$calls[3][1])) {
    throw new LogicException('Unsafe rendered answer or AI context.');
}

echo "Search Test admin fixtures passed.\n";
