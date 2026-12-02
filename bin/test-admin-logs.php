<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

define('ABSPATH', __DIR__);
define('PLUGIN_DIR', dirname(__DIR__) . '/');
define('ARRAY_A', 'ARRAY_A');
require PLUGIN_DIR . 'includes/class-db-logger.php';
require PLUGIN_DIR . 'includes/class-admin-logs.php';

function __($text, $domain) { return $text; }
function _e($text, $domain) { echo esc_html($text); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_html_e($text, $domain) { echo esc_html($text); }
function esc_attr($text) { return esc_html($text); }
function esc_attr_e($text, $domain) { echo esc_attr($text); }
function esc_url($url) { return esc_attr($url); }
function wp_unslash($value) { return stripslashes($value); }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_key($value) { return $value; }
function selected($left, $right) { if ($left === $right) { echo 'selected="selected"'; } }
function wp_parse_args($args, $defaults) { return array_replace($defaults, $args); }
function get_admin_page_title() { return 'Logs'; }
function get_option($key) { return ['date_format' => 'Y-m-d', 'time_format' => 'H:i'][$key]; }
function wp_timezone() { return new DateTimeZone('UTC'); }
function wp_date($format, $timestamp, $timezone) { return gmdate($format, $timestamp); }
function wp_json_encode($data) { return json_encode($data); }
function admin_url($path) { return '/wp-admin/' . $path; }
function wp_kses_post($html) { return $html; }
function submit_button($label, ...$args) { printf('<input type="submit" class="button" value="%s">', esc_attr($label)); }
function paginate_links($args) {
    $GLOBALS['pagination'] = $args;
    $next = str_replace('%_%', str_replace('%#%', $args['current'] + 1, $args['format']), $args['base']);
    return '<a class="next page-numbers" href="' . esc_url($next . '&' . urldecode(http_build_query($args['add_args']))) . '">Next</a>';
}
function current_user_can($capability) { return $capability === 'manage_options' && $GLOBALS['is_admin']; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'fixture-nonce' && $action === 'wp_ai_search_logs_nonce'; }
function wp_send_json_error($data) { throw new Log_Test_Response(false); }
function wp_send_json_success($data) { throw new Log_Test_Response(true); }

class Log_Test_Response extends RuntimeException {
    public function __construct(public bool $success) { parent::__construct(); }
}

function expect_same($expected, $actual, $description) {
    if ($expected !== $actual) {
        throw new LogicException($description);
    }
}

$wpdb = new class {
    public $prefix = 'fixture_';
    public $calls = [];
    public $deletions = [];

    public function esc_like($value) { return addcslashes($value, '_%\\'); }
    public function prepare($sql, ...$args) { return [$sql, is_array($args[0]) ? $args[0] : $args]; }
    public function get_var($query) {
        $this->calls[] = $query;
        return 30;
    }
    public function get_results($query, $mode = null) {
        $this->calls[] = $query;
        if ($mode === ARRAY_A) {
            return [];
        }

        $levels = str_contains($query[0], 'log_level = %s') ? [$query[1][0]] : ['info', 'warning', 'error', 'debug'];
        return array_map(static fn($level, $id) => (object) [
            'id' => $id + 1,
            'log_level' => $level,
            'created_at' => '2026-07-02 14:30:00',
            'message' => 'Fixture for ' . $level . ' <example>',
            'context' => '{"result_count":1}',
        ], $levels, array_keys($levels));
    }
    public function delete($table, $where, $formats) {
        $this->deletions[] = [$table, $where];
        return 1;
    }
    public function query($query) {
        $this->deletions[] = $query;
        return 1;
    }
};

function render_logs($filters = []) {
    $_GET = ['page' => 'wp-ai-search-error-logs'] + $filters;
    ob_start();
    Admin_Logs::render_operational_logs_page();
    return ob_get_clean();
}

$is_admin = true;
$filters = ['level' => 'warning', 'date_from' => '2026-07-01', 'date_to' => '2026-07-02', 's' => 'tea & toast', 'paged' => '2'];
if (($argv[1] ?? '') === 'render') {
    echo render_logs(($argv[2] ?? '') === 'filtered' ? $filters : []);
    exit;
}

$is_admin = false;
expect_same('', render_logs(), 'Non-admins cannot render the logs.');
expect_same([], $wpdb->calls, 'Non-admins cannot query logs.');
$is_admin = true;

$html = render_logs();
foreach (['All levels', 'Info', 'Warning', 'Error', 'Debug', '&lt;example&gt;'] as $label) {
    expect_same(true, str_contains($html, $label), 'Missing level or escaped message: ' . $label);
}
expect_same([10, 0], $wpdb->calls[1][1], 'The default lists all levels from page one.');
expect_same(false, str_contains($html, 'id="delete-all-logs"'), 'All levels must not offer bulk deletion.');

$html = render_logs($filters);
expect_same(
    ['warning', '2026-07-01 00:00:00', '2026-07-02 23:59:59', '%tea & toast%', '%tea & toast%', 10, 10],
    $wpdb->calls[3][1],
    'Level, both dates, and query apply to page two.'
);
expect_same(['level' => 'warning', 'date_from' => '2026-07-01', 'date_to' => '2026-07-02', 's' => 'tea%20%26%20toast'], $pagination['add_args'], 'Pagination preserves all filter values.');
expect_same(true, str_contains($html, 'value="warning" selected="selected"'), 'The filter selection stays visible.');
expect_same(false, str_contains($html, 'id="delete-all-logs"'), 'Warnings cannot be bulk-deleted.');
expect_same(true, str_contains(render_logs(['level' => 'error']), 'id="delete-all-logs"'), 'The unfiltered error view retains error-only deletion.');
expect_same(false, str_contains(render_logs(['level' => 'error', 's' => 'bad']), 'id="delete-all-logs"'), 'A narrower search does not suggest it can bulk-delete only matching errors.');
render_logs(['level' => ['error'], 's' => '0']);
expect_same(['%0%', '%0%', 10, 0], end($wpdb->calls)[1], 'Invalid levels are ignored and the search term "0" is not lost.');

DB_Logger::get_30_day_activity();
$activity = end($wpdb->calls);
expect_same(true, str_contains($activity[0], 'AND (context IS NULL OR context <> %s)'), 'Query-only events are not counted as completed requests.');
expect_same(['{"event":"search_query"}'], $activity[1], 'The activity exclusion matches the query event marker.');

foreach ([
    [false, 'fixture-nonce', 'error', false],
    [true, 'invalid', 'error', false],
    [true, 'fixture-nonce', '', false],
    [true, 'fixture-nonce', 'info', false],
    [true, 'fixture-nonce', ['error'], false],
    [true, 'fixture-nonce', 'error', true],
] as [$is_admin, $nonce, $level, $allowed]) {
    $_POST = ['nonce' => $nonce, 'log_level' => $level];
    try {
        Admin_Logs::ajax_delete_all_logs();
        throw new LogicException('Expected a response.');
    } catch (Log_Test_Response $response) {
        expect_same($allowed, $response->success, 'Unexpected error-only bulk delete decision.');
    }
}
expect_same([['fixture_wp_ai_search_logs', ['log_level' => 'error']]], $wpdb->deletions, 'Only the explicit authorized error request deletes rows.');

$_POST = ['nonce' => 'fixture-nonce', 'log_ids' => ['7', ['1'], '-3', '9']];
try {
    Admin_Logs::ajax_delete_logs();
    throw new LogicException('Expected a response.');
} catch (Log_Test_Response $response) {
    expect_same(true, $response->success, 'Valid selected entries may be deleted.');
}
$selected_delete = end($wpdb->deletions);
expect_same([7, 9], $selected_delete[1], 'Selected deletion uses only the explicitly checked, valid IDs.');

echo "Admin logs tests passed.\n";
