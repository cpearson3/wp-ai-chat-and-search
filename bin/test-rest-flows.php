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
function wp_unslash($value) { return stripslashes($value); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }

require dirname(__DIR__) . '/wp-ai-search.php';
require dirname(__DIR__) . '/includes/class-wp-ai-search-conversations.php';

function get_current_user_id() { return 0; }
function current_time($type) { return '2026-01-01 12:00:00'; }
function wp_generate_uuid4() { return '49c6cd6c-f95b-458a-a90d-e25adbf7040e'; }
function wp_salt($scheme) { return 'offline-fixture'; }
function is_ssl() { return false; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function wp_verify_nonce($nonce, $action) { return false; }
function absint($value) { return abs((int) $value); }
function set_transient($key, $value, $expiration) { $GLOBALS['transients'][$key] = $value; }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function wp_generate_password($length, ...$args) {
    return str_repeat($length === 48 ? 'Ab' : 'Cd', $length / 2);
}

define('MINUTE_IN_SECONDS', 60);
define('YEAR_IN_SECONDS', 365 * 24 * 60 * 60);
define('COOKIEPATH', '/');
define('COOKIE_DOMAIN', '');

function expect_same($expected, $actual, $description) {
    if ($expected !== $actual) {
        throw new RuntimeException($description);
    }
}

class WP_Error {
    public function __construct(public $code, public $message, public $data) {}
}

class WP_REST_Response {
    public function __construct(public $data, public $status) {}
}

class Test_Request {
    public function __construct(private $params = [], private $headers = []) {}
    public function get_header($name) { return $this->headers[$name] ?? null; }
    public function get_param($name) { return $this->params[$name] ?? null; }
    public function get_json_params() { return $this->params; }
}

$wpdb = new class {
    public $prefix = 'test_';
    public $insert_id = 0;
    public $conversation;

    public function insert($table, $row, $format) {
        $this->insert_id = 123;
        $this->conversation = $row;
        return 1;
    }
};

$created = WP_AI_Search_Conversations::create_conversation(new Test_Request());
expect_same(123, $created['conversation']['id'], 'A new visitor gets the conversation ID immediately');
expect_same([], $created['conversation']['messages'], 'A new conversation starts without messages');
expect_same(WP_AI_Search_Conversations::hash_visitor_token($created['visitor_token']), $wpdb->conversation['visitor_hash'], 'The returned token matches the stored owner');
expect_same(false, array_key_exists('visitor_hash', $created['conversation']), 'The response does not contain the stored owner hash');

$_COOKIE[WP_AI_Search_Conversations::VISITOR_COOKIE] = str_repeat('Ef', 24);
$returning = WP_AI_Search_Conversations::create_conversation(new Test_Request());
expect_same($_COOKIE[WP_AI_Search_Conversations::VISITOR_COOKIE], $returning['visitor_token'], 'An existing cookie is honored when no header is sent');
unset($_COOKIE[WP_AI_Search_Conversations::VISITOR_COOKIE]);

$plugin = WP_AI_Search::get_instance();
$stream = $plugin->create_search_stream_token(new Test_Request(['search_query' => 'Test search']));
expect_same(200, $stream->status, 'An ordinary search receives a stream token');
expect_same(true, $plugin->permission_callback_stream_token(new Test_Request($stream->data)), 'The issued stream token works without losing its case');

$options['wp_ai_search_plugin_integration_token'] = 'test-token';
expect_same(true, $plugin->permission_callback_nonce_or_token(new Test_Request([], ['wp-ai-search-token' => 'test-token'])), 'The primary integration header works');
expect_same(true, $plugin->permission_callback_nonce_or_token(new Test_Request([], ['wp-ai-search-search-token' => 'test-token'])), 'The documented legacy header still works');

echo "REST flow tests passed.\n";
