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
function delete_transient($key) { unset($GLOBALS['transients'][$key]); }
function wp_json_encode($value) { return json_encode($value); }
function wp_strip_all_tags($value) { return strip_tags($value); }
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
    public function get_error_message() { return $this->message; }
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
    public $logs = [];

    public function insert($table, $row, $format) {
        if ($table === 'test_wp_ai_search_logs') {
            $this->logs[] = $row;
            return 1;
        }
        $this->insert_id = 123;
        $this->conversation = $row;
        return 1;
    }
};

require dirname(__DIR__) . '/includes/class-wp-ai-search-prompts.php';
require dirname(__DIR__) . '/includes/class-db-logger.php';

class WP_AI_Search_Query {
    public static $fail = false;
    public static function search($term, $ids, $taxonomy_id) {
        if (self::$fail) {
            throw new RuntimeException('Fixture failure.');
        }
        return [];
    }
}

class Offline_AI {
    public static function defaultRegistry() { return new self(); }
    public function getProviderModel($provider, $model) { return $model; }
    public function using_model($model) { return $this; }
    public function using_system_instruction($prompt) { return $this; }
    public function generate_text() { return 'Offline model result'; }
}

class_alias(Offline_AI::class, 'WordPress\AiClient\AiClient');
function wp_supports_ai() { return $GLOBALS['enable_offline_ai'] ?? false; }
function wp_ai_client_prompt($prompt) { return new Offline_AI(); }

function search_query_messages() {
    global $wpdb;
    $entries = array_filter($wpdb->logs, static function($entry) {
        return $entry['context'] === '{"event":"search_query"}' && $entry['log_level'] === 'info';
    });
    return array_values(array_column($entries, 'message'));
}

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
$options['wp_ai_search_plugin_enable_logging'] = true;
$stream = $plugin->create_search_stream_token(new Test_Request(['search_query' => 'Test search']));
expect_same(200, $stream->status, 'An ordinary search receives a stream token');
expect_same(true, $plugin->permission_callback_stream_token(new Test_Request($stream->data)), 'The issued stream token works without losing its case');
expect_same([], $wpdb->logs, 'Issuing a stream token must not log a query.');

if (($argv[1] ?? '') === 'stream') {
    $stream = $plugin->create_search_stream_token(new Test_Request(['search_query' => '0']));
    register_shutdown_function(static function() {
        expect_same(['Search query: 0'], search_query_messages(), 'The stream logs its original query, including "0", before generation fails.');
    });
    $plugin->get_search_results_stream(new Test_Request($stream->data));
}

expect_same('invalid_request', $plugin->get_search_results(new Test_Request(['search_query' => '']))->code, 'Empty search is rejected.');
expect_same([], $wpdb->logs, 'Invalid requests must not add a query entry.');

expect_same('wp_ai_search_ai_disabled', $plugin->get_search_results(new Test_Request(['search_query' => '<b>No matches</b>']))->code, 'No-match search runs without an AI connector.');
expect_same(['Search query: No matches'], search_query_messages(), 'A no-match search logs its validated query before answer generation.');

WP_AI_Search_Query::$fail = true;
expect_same('api_error', $plugin->get_search_results(new Test_Request(['search_query' => 'Failure case']))->code, 'Simulated local search failure.');
expect_same(['Search query: No matches', 'Search query: Failure case'], search_query_messages(), 'A failed search still gets exactly one query entry.');

$options['wp_ai_search_plugin_enable_logging'] = false;
$before = $wpdb->logs;
$plugin->get_search_results(new Test_Request(['search_query' => 'Do not log']));
expect_same($before, $wpdb->logs, 'Disabled logging writes nothing even when the search fails.');

$enable_offline_ai = true;
WP_AI_Search_Query::$fail = false;
(new ReflectionProperty($plugin, 'settings'))->setValue($plugin, new class {
    public function get_ai_provider() { return 'fixture'; }
    public function get_llm_model($type) { return $type; }
});
$options['wp_ai_search_plugin_enable_logging'] = true;
$wpdb->logs = [];
$successful = $plugin->get_search_results(new Test_Request(['search_query' => 'Original wording']));
expect_same(200, $successful->status, 'A search can complete using the offline provider.');
expect_same(['Search query: Original wording', 'Search complete'], array_column($wpdb->logs, 'message'), 'Completion keeps diagnostics without duplicating the original query.');
expect_same(false, str_contains(json_encode($wpdb->logs), 'Offline model result'), 'The logger does not save extracted terms or generated text.');

$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' stream';
exec($command, $stream_output, $stream_exit);
expect_same(0, $stream_exit, 'The streaming logging fixture exits successfully.');
expect_same(true, str_contains(implode("\n", $stream_output), '"phase":"summarizing"'), 'The stream reached the no-results answer phase.');

$options['wp_ai_search_plugin_integration_token'] = 'test-token';
expect_same(true, $plugin->permission_callback_nonce_or_token(new Test_Request([], ['wp-ai-search-token' => 'test-token'])), 'The primary integration header works');
expect_same(true, $plugin->permission_callback_nonce_or_token(new Test_Request([], ['wp-ai-search-search-token' => 'test-token'])), 'The documented legacy header still works');

echo "REST flow tests passed.\n";
