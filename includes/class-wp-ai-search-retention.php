<?php
if (!defined('ABSPATH')) {
    exit;
}

class WP_AI_Search_Retention {
    const CRON_HOOK = 'wp_ai_search_apply_retention';
    const CONVERSATION_OPTION = 'wp_ai_search_plugin_conversation_retention_days';
    const LOG_OPTION = 'wp_ai_search_plugin_log_retention_days';

    public static function sanitize_days($value) {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }

        return in_array((string) $value, ['30', '90', '365'], true) ? (int) $value : 0;
    }

    public static function sync_schedule() {
        $enabled = self::get_days(self::CONVERSATION_OPTION) || self::get_days(self::LOG_OPTION);
        $scheduled = wp_next_scheduled(self::CRON_HOOK);
        if ($enabled && !$scheduled) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK);
        } elseif (!$enabled && $scheduled) {
            self::clear_schedule();
        }
    }

    public static function clear_schedule() {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    public static function run() {
        $conversation_days = self::get_days(self::CONVERSATION_OPTION);
        $log_days = self::get_days(self::LOG_OPTION);
        if (!$conversation_days && !$log_days) {
            return;
        }

        $now = current_datetime();
        if ($conversation_days) {
            WP_AI_Search_Conversations::delete_inactive_before($now->modify("-{$conversation_days} days")->format('Y-m-d H:i:s'));
        }
        if ($log_days) {
            DB_Logger::delete_created_before($now->modify("-{$log_days} days")->format('Y-m-d H:i:s'));
        }
    }

    private static function get_days($option) {
        return self::sanitize_days(get_option($option, 0));
    }
}
