<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

define('ABSPATH', __DIR__);
define('PLUGIN_DIR', dirname(__DIR__) . '/');
require PLUGIN_DIR . 'includes/class-admin-logs.php';

function __($text, $domain) { return $text; }
function current_user_can($capability) { return $capability === 'manage_options' && $GLOBALS['can_manage']; }
function check_ajax_referer($action, $key, $stop) { return $action === 'wp_ai_search_view_conversation' && $key === 'nonce' && $GLOBALS['valid_nonce']; }
function wp_unslash($value) { return stripslashes($value); }
function wp_timezone() { return new DateTimeZone('America/New_York'); }
function get_option($key) { return ['date_format' => 'Y-m-d', 'time_format' => 'H:i T'][$key]; }
function wp_date($format, $stamp, $timezone) { return (new DateTimeImmutable("@$stamp"))->setTimezone($timezone)->format($format); }
function absint($value) { return abs((int) $value); }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function esc_html__($value, $domain) { return esc_html($value); }
function esc_html_e($value, $domain) { echo esc_html($value); }
function admin_url($path) { return '/wp-admin/' . $path; }
function wp_nonce_field($action) { echo esc_html($action); }
function wp_send_json_error($data, $status) { throw new RuntimeException('', $status); }
function wp_send_json_success($html) { throw new RuntimeException($html, 200); }

class WP_AI_Search_Conversations {
    public static $calls = 0;

    public static function get_conversation_for_admin($id) {
        self::$calls++;
        return $id === 7 ? [
            'id' => 7,
            'title' => 'New chat',
            'status' => 'active',
            'created_at' => '2026-07-01 09:30:00',
            'updated_at' => '2026-07-01 10:15:00',
            'messages' => [['role' => 'user', 'content' => 'Is 2 < 3?', 'created_at' => '2026-07-01 09:31:00']],
        ] : null;
    }
}

foreach ([
    [false, true, '7', 403, 0],
    [true, false, '7', 403, 0],
    [true, true, ['7'], 400, 0],
    [true, true, '8', 404, 1],
    [true, true, '7', 200, 1],
] as [$can_manage, $valid_nonce, $id, $status, $calls]) {
    $_POST['conversation_id'] = $id;
    WP_AI_Search_Conversations::$calls = 0;
    try {
        Admin_Logs::ajax_view_conversation();
        throw new LogicException('Expected a JSON response.');
    } catch (RuntimeException $response) {
        if ($response->getCode() !== $status || WP_AI_Search_Conversations::$calls !== $calls) {
            throw new LogicException('Unexpected status or conversation lookup.');
        }
        if ($status === 200) {
            $html = $response->getMessage();
            foreach (['<h2>2026-07-01 09:30 EDT</h2>', 'Updated 2026-07-01 10:15 EDT', 'Is 2 &lt; 3?', 'wp_ai_search_delete_conversation_7'] as $expected) {
                if (!str_contains($html, $expected) || str_contains($html, 'New chat')) {
                    throw new LogicException('Unexpected conversation detail markup.');
                }
            }
        }
    }
}

echo "Admin conversation tests passed.\n";
