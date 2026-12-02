<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS', 3600);

function add_action(...$args) {}
function register_activation_hook(...$args) {}
function register_deactivation_hook(...$args) {}
function register_uninstall_hook(...$args) {}
function plugin_dir_path($file) { return dirname($file) . '/'; }
function plugin_dir_url($file) { return 'https://example.test/'; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function delete_option($key) { $GLOBALS['removed_options'][] = [$GLOBALS['site_id'], $key]; }
function is_multisite() { return $GLOBALS['multisite']; }
function get_sites($args) { return array_slice([1, 2], $args['offset'], $args['number']); }
function switch_to_blog($id) {
    $GLOBALS['site_id'] = $id;
    $GLOBALS['wpdb']->prefix = "site_{$id}_";
}
function restore_current_blog() { switch_to_blog(1); }
function current_datetime() { return new DateTimeImmutable('2026-07-01 12:00:00', new DateTimeZone('America/New_York')); }
function current_time($type) { return '2026-07-01 12:00:00'; }
function __($message, $domain) { return $message; }
function absint($value) { return abs((int) $value); }
function sanitize_key($value) { return strtolower($value); }
function wp_strip_all_tags($value) { return strip_tags($value); }
function wp_next_scheduled($hook) { return $GLOBALS['scheduled'][$GLOBALS['site_id']][$hook] ?? false; }
function wp_schedule_event($time, $recurrence, $hook) { $GLOBALS['scheduled'][$GLOBALS['site_id']][$hook] = $time; }
function wp_clear_scheduled_hook($hook) { unset($GLOBALS['scheduled'][$GLOBALS['site_id']][$hook]); }
function current_user_can($capability) { return $capability === 'manage_options' && $GLOBALS['is_admin']; }
function esc_html__($message, $domain) { return $message; }
function wp_unslash($value) { return stripslashes($value); }
function wp_die($message, $title, $args) { throw new RuntimeException($message, $args['response']); }
function check_admin_referer($action) {
    if ($action !== $GLOBALS['nonce_action']) {
        throw new RuntimeException('Invalid nonce.', 403);
    }
}
function admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg($key, $value, $url) { return "{$url}&{$key}={$value}"; }
function wp_safe_redirect($url, $status) { throw new RuntimeException($url, $status); }

class WP_Error {
    public function __construct(public $code, public $message, public $data) {}
}

$root = dirname(__DIR__);
require $root . '/wp-ai-search.php';
require $root . '/includes/class-wp-ai-search-retention.php';
require $root . '/includes/class-wp-ai-search-conversations.php';
require $root . '/includes/class-db-logger.php';
require $root . '/includes/class-admin-logs.php';

function expect_same($expected, $actual, $description) {
    if ($expected !== $actual) {
        throw new RuntimeException($description);
    }
}

function expect_admin_response($status, $message = '') {
    try {
        Admin_Logs::delete_conversation();
    } catch (RuntimeException $error) {
        expect_same($status, $error->getCode(), 'Unexpected admin action status.');
        if ($message !== '') {
            expect_same(true, str_contains($error->getMessage(), $message), 'Unexpected admin action message.');
        }
        return;
    }
    throw new RuntimeException('Expected the admin action to stop.');
}

// Record statements without opening a database connection.
$wpdb = new class {
    public $prefix = 'site_1_';
    public $queries = [];
    public $candidates = ['7', '11'];
    public $affected = 1;

    public function prepare($sql, ...$args) {
        return [$sql, is_array($args[0]) ? $args[0] : $args];
    }

    public function get_col($query) {
        $this->queries[] = $query;
        return $this->candidates;
    }

    public function query($query) {
        $this->queries[] = $query;
        return $this->affected;
    }
};

$site_id = 1;
$multisite = false;
$options = $scheduled = $removed_options = [];
$hook = WP_AI_Search_Retention::CRON_HOOK;
$chat_option = WP_AI_Search_Retention::CONVERSATION_OPTION;
$log_option = WP_AI_Search_Retention::LOG_OPTION;

$options[$chat_option] = ['30'];
WP_AI_Search_Retention::sync_schedule();
WP_AI_Search_Retention::run();
expect_same(false, wp_next_scheduled($hook), 'Missing or invalid settings must leave cron disabled.');
expect_same([], $wpdb->queries, 'Missing or invalid settings must never delete data.');

$options[$chat_option] = '30';
WP_AI_Search_Retention::sync_schedule();
$first_schedule = wp_next_scheduled($hook);
expect_same(true, is_int($first_schedule), 'Enabling retention schedules cron.');
WP_AI_Search_Retention::sync_schedule();
expect_same($first_schedule, wp_next_scheduled($hook), 'Sync preserves the existing schedule.');
WP_AI_Search_Retention::run();
expect_same(2, count($wpdb->queries), 'Conversation retention alone does not delete logs.');
expect_same(['site_1_wp_ai_search_conversations', '2026-06-01 12:00:00'], $wpdb->queries[0][1], 'Select by last activity in the site timezone.');
expect_same(
    ['site_1_wp_ai_search_conversations', 'site_1_wp_ai_search_messages', 7, 11, '2026-06-01 12:00:00'],
    $wpdb->queries[1][1],
    'Delete both tables by selected IDs and recheck the cutoff.'
);
expect_same(true, str_contains($wpdb->queries[1][0], 'c.updated_at < %s'), 'The delete must recheck last activity.');

$wpdb->queries = [];
$options[$chat_option] = 0;
$options[$log_option] = 90;
WP_AI_Search_Retention::run();
expect_same(1, count($wpdb->queries), 'Log retention alone does not delete conversations.');
expect_same(['site_1_wp_ai_search_logs', '2026-04-02 12:00:00'], $wpdb->queries[0][1], 'Delete old logs from the current site.');
$options[$log_option] = 0;
WP_AI_Search_Retention::sync_schedule();
expect_same(false, wp_next_scheduled($hook), 'Turning both settings off unschedules cleanup.');

$wpdb->queries = [];
$_POST = ['conversation_id' => '12', 'confirm_delete' => '1'];
$is_admin = false;
expect_admin_response(403);
$is_admin = true;
unset($_POST['confirm_delete']);
expect_admin_response(400);
$_POST['confirm_delete'] = '1';
$nonce_action = 'wp_ai_search_delete_conversation_13';
expect_admin_response(403);
expect_same([], $wpdb->queries, 'Unauthorized or unconfirmed deletion must not reach the database.');

$nonce_action = 'wp_ai_search_delete_conversation_12';
expect_admin_response(303, 'conversation_delete=deleted');
expect_same(['site_1_wp_ai_search_conversations', 'site_1_wp_ai_search_messages', 12], $wpdb->queries[0][1], 'Confirmed deletion is scoped to the selected conversation.');

$wpdb->affected = 0;
expect_admin_response(303, 'conversation_delete=not_found');
$message_error = WP_AI_Search_Conversations::add_message(12, 'assistant', 'An answer in flight.');
expect_same('not_found', $message_error->code, 'A late reply cannot be written after conversation deletion.');
expect_same(
    ['site_1_wp_ai_search_conversations', 12],
    array_slice($wpdb->queries[2][1], -2),
    'Writing a reply requires the parent conversation in the current site.'
);

$wpdb->queries = [];
$wpdb->affected = 1;
$multisite = true;
$scheduled = [1 => [$hook => 1], 2 => [$hook => 1]];
wp_ai_search_deactivate(false);
expect_same([1 => [], 2 => [$hook => 1]], $scheduled, 'Site deactivation must not clear another site schedule.');
expect_same([], $wpdb->queries, 'Deactivating does not delete stored data.');
$scheduled[1][$hook] = 1;
wp_ai_search_uninstall();
expect_same([1 => [], 2 => []], $scheduled, 'Uninstall clears scheduled cleanup across sites.');
expect_same(6, count($wpdb->queries), 'Uninstall targets the three plugin tables on each site.');
foreach ([1, 2] as $id) {
    expect_same(true, in_array([$id, 'wp_ai_search_plugin_integration_token'], $removed_options, true), 'Uninstall removes the plugin token on each site.');
    expect_same(true, in_array([$id, $chat_option], $removed_options, true), 'Uninstall removes the conversation retention setting.');
    expect_same(true, in_array([$id, $log_option], $removed_options, true), 'Uninstall removes the log retention setting.');
}
expect_same(1, $site_id, 'Uninstall restores the original site context.');

echo "Retention and deletion tests passed.\n";
