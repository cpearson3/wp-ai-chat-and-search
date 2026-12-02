<?php
if (!defined('ABSPATH')) {
    exit;
}

class WP_AI_Search_Conversations {
    const DB_VERSION = '1.0';
    const VISITOR_HEADER = 'x-wp-ai-search-visitor';
    const VISITOR_COOKIE = 'wp_ai_search_visitor';

    public static function initialize() {
        if (get_option('wp_ai_search_conversations_db_version') !== self::DB_VERSION) {
            self::create_tables();
        }
    }

    public static function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $conversations_table = self::conversations_table();
        $messages_table = self::messages_table();

        $sql = "CREATE TABLE $conversations_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            conversation_uuid varchar(64) NOT NULL,
            user_id bigint(20) unsigned NULL,
            visitor_hash varchar(64) NULL,
            title varchar(255) NULL,
            status varchar(20) NOT NULL DEFAULT 'active',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY conversation_uuid (conversation_uuid),
            KEY user_id (user_id),
            KEY visitor_hash (visitor_hash),
            KEY status (status),
            KEY updated_at (updated_at)
        ) $charset_collate;";

        $sql .= "CREATE TABLE $messages_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            conversation_id bigint(20) unsigned NOT NULL,
            role varchar(20) NOT NULL,
            content longtext NOT NULL,
            query text NULL,
            sources longtext NULL,
            status varchar(20) NOT NULL DEFAULT 'complete',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY conversation_id (conversation_id),
            KEY role (role),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        update_option('wp_ai_search_conversations_db_version', self::DB_VERSION);
    }

    public static function drop_tables() {
        global $wpdb;

        $wpdb->query('DROP TABLE IF EXISTS ' . self::messages_table());
        $wpdb->query('DROP TABLE IF EXISTS ' . self::conversations_table());
        delete_option('wp_ai_search_conversations_db_version');
    }

    public static function conversations_table() {
        global $wpdb;
        return $wpdb->prefix . 'wp_ai_search_conversations';
    }

    public static function messages_table() {
        global $wpdb;
        return $wpdb->prefix . 'wp_ai_search_messages';
    }

    public static function delete_conversation($conversation_id) {
        return self::delete_conversations([$conversation_id]);
    }

    public static function delete_inactive_before($cutoff) {
        global $wpdb;

        $ids = $wpdb->get_col($wpdb->prepare(
            'SELECT id FROM %i WHERE updated_at < %s ORDER BY updated_at, id LIMIT 250',
            self::conversations_table(),
            $cutoff
        ));

        return self::delete_conversations($ids, $cutoff);
    }

    private static function delete_conversations($ids, $cutoff = null) {
        global $wpdb;

        $ids = array_values(array_filter(array_map('intval', $ids), static function($id) { return $id > 0; }));
        if (!$ids) {
            return 0;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $args = array_merge([self::conversations_table(), self::messages_table()], $ids);
        $sql = "DELETE c, m FROM %i AS c LEFT JOIN %i AS m ON m.conversation_id = c.id WHERE c.id IN ($placeholders)";
        if ($cutoff !== null) {
            // Activity may have resumed since the batch was selected.
            $sql .= ' AND c.updated_at < %s';
            $args[] = $cutoff;
        }

        return $wpdb->query($wpdb->prepare($sql, $args));
    }

    public static function get_or_create_visitor_token($request = null) {
        $token = '';

        if ($request && method_exists($request, 'get_header')) {
            $token = $request->get_header(self::VISITOR_HEADER) ?? '';
        }

        if ($token === '' && isset($_COOKIE[self::VISITOR_COOKIE])) {
            $token = sanitize_text_field(wp_unslash($_COOKIE[self::VISITOR_COOKIE]));
        }

        if (!is_string($token) || !preg_match('/^[a-zA-Z0-9]{32,80}$/', $token)) {
            $token = wp_generate_password(48, false, false);
        }

        if (!headers_sent()) {
            setcookie(
                self::VISITOR_COOKIE,
                $token,
                [
                    'expires' => time() + YEAR_IN_SECONDS,
                    'path' => COOKIEPATH ?: '/',
                    'domain' => COOKIE_DOMAIN,
                    'secure' => is_ssl(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]
            );
        }

        return $token;
    }

    public static function hash_visitor_token($token) {
        $token = is_string($token) ? $token : '';
        return hash_hmac('sha256', $token, wp_salt('auth'));
    }

    public static function create_conversation($request = null, $args = []) {
        global $wpdb;

        $visitor_token = self::get_or_create_visitor_token($request);
        $now = current_time('mysql');
        $title = isset($args['title']) ? self::sanitize_title($args['title']) : '';

        $user_id = get_current_user_id();
        $conversation = [
            'conversation_uuid' => wp_generate_uuid4(),
            'user_id' => $user_id ?: null,
            'visitor_hash' => $user_id ? null : self::hash_visitor_token($visitor_token),
            'title' => $title !== '' ? $title : null,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $inserted = $wpdb->insert(
            self::conversations_table(),
            $conversation,
            ['%s', '%d', '%s', '%s', '%s', '%s', '%s']
        );

        if (!$inserted) {
            return new WP_Error('conversation_create_failed', __('Unable to create conversation.', 'wp-ai-search'), ['status' => 500]);
        }

        $conversation['id'] = (int) $wpdb->insert_id;
        return [
            'conversation' => self::format_conversation($conversation, []),
            'visitor_token' => $visitor_token,
        ];
    }

    public static function get_conversation($conversation_id, $request = null) {
        global $wpdb;

        $conversation_id = absint($conversation_id);
        if (!$conversation_id) {
            return null;
        }

        $conversation = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM ' . self::conversations_table() . ' WHERE id = %d', $conversation_id),
            ARRAY_A
        );

        if (!$conversation || !self::current_request_can_access($conversation, $request)) {
            return null;
        }

        $messages = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM ' . self::messages_table() . ' WHERE conversation_id = %d ORDER BY created_at ASC, id ASC', $conversation_id),
            ARRAY_A
        );

        return self::format_conversation($conversation, $messages);
    }

    public static function get_conversation_for_admin($conversation_id) {
        global $wpdb;

        $conversation_id = absint($conversation_id);
        if (!$conversation_id) {
            return null;
        }

        $conversation = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM ' . self::conversations_table() . ' WHERE id = %d', $conversation_id),
            ARRAY_A
        );

        if (!$conversation) {
            return null;
        }

        $messages = $wpdb->get_results(
            $wpdb->prepare('SELECT * FROM ' . self::messages_table() . ' WHERE conversation_id = %d ORDER BY created_at ASC, id ASC', $conversation_id),
            ARRAY_A
        );

        return self::format_conversation($conversation, $messages);
    }

    public static function get_conversations_for_admin($args = []) {
        global $wpdb;

        $defaults = [
            'page' => 1,
            'per_page' => 12,
            'search' => '',
            'status' => '',
        ];
        $args = wp_parse_args($args, $defaults);
        $page = max(1, absint($args['page']));
        $per_page = min(50, max(1, absint($args['per_page'])));
        $offset = ($page - 1) * $per_page;

        $conversations_table = self::conversations_table();
        $messages_table = self::messages_table();
        $where = ['1=1'];
        $values = [];

        $status = sanitize_key($args['status']);
        if ($status !== '') {
            $where[] = 'c.status = %s';
            $values[] = $status;
        }

        $search = sanitize_text_field(wp_unslash((string) $args['search']));
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(c.title LIKE %s OR EXISTS (SELECT 1 FROM ' . $messages_table . ' sm WHERE sm.conversation_id = c.id AND sm.content LIKE %s))';
            $values[] = $like;
            $values[] = $like;
        }

        $where_clause = 'WHERE ' . implode(' AND ', $where);
        $count_sql = "SELECT COUNT(*) FROM $conversations_table c $where_clause";
        if ($values) {
            $count_sql = $wpdb->prepare($count_sql, $values);
        }
        $total_items = (int) $wpdb->get_var($count_sql);

        $query_values = array_merge($values, [$per_page, $offset]);
        $sql = "SELECT c.*,
                (
                    SELECT COUNT(*)
                    FROM $messages_table cm
                    WHERE cm.conversation_id = c.id
                ) AS message_count,
                (
                    SELECT um.content
                    FROM $messages_table um
                    WHERE um.conversation_id = c.id AND um.role = 'user'
                    ORDER BY um.created_at DESC, um.id DESC
                    LIMIT 1
                ) AS last_user_message,
                (
                    SELECT am.content
                    FROM $messages_table am
                    WHERE am.conversation_id = c.id AND am.role = 'assistant'
                    ORDER BY am.created_at DESC, am.id DESC
                    LIMIT 1
                ) AS last_assistant_message
            FROM $conversations_table c
            $where_clause
            ORDER BY c.updated_at DESC, c.id DESC
            LIMIT %d OFFSET %d";

        $items = $wpdb->get_results($wpdb->prepare($sql, $query_values), ARRAY_A);

        return [
            'items' => array_map([__CLASS__, 'format_admin_conversation_row'], $items ?: []),
            'total_items' => $total_items,
            'total_pages' => (int) ceil($total_items / $per_page),
            'current_page' => $page,
            'per_page' => $per_page,
        ];
    }

    public static function get_admin_stats() {
        global $wpdb;

        $conversations_table = self::conversations_table();
        $messages_table = self::messages_table();

        return [
            'conversations' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $conversations_table"),
            'messages' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $messages_table"),
            'active' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $conversations_table WHERE status = %s", 'active')),
        ];
    }

    public static function add_message($conversation_id, $role, $content, $args = []) {
        global $wpdb;

        $conversation_id = absint($conversation_id);
        $role = self::sanitize_role($role);
        $content = self::sanitize_message_content($content, 12000, true);

        if (!$conversation_id || $role === '' || $content === '') {
            return new WP_Error('invalid_message', __('A valid conversation, role, and message are required.', 'wp-ai-search'), ['status' => 400]);
        }

        $sources = isset($args['sources']) ? self::sanitize_sources($args['sources']) : null;
        $query = isset($args['query']) ? self::sanitize_message_content($args['query'], 1000) : null;
        $status = isset($args['status']) ? sanitize_key($args['status']) : 'complete';
        $status = in_array($status, ['complete', 'error', 'interrupted'], true) ? $status : 'complete';

        // Do not store an answer if its conversation was deleted while AI generation was in progress.
        $inserted = $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (conversation_id, role, content, `query`, sources, status, created_at)
            SELECT id, %s, %s, NULLIF(%s, \'\'), NULLIF(%s, \'\'), %s, %s FROM %i WHERE id = %d FOR UPDATE',
            self::messages_table(),
            $role,
            $content,
            $query ?? '',
            $sources ? wp_json_encode($sources) : '',
            $status,
            current_time('mysql'),
            self::conversations_table(),
            $conversation_id
        ));

        if ($inserted === false) {
            return new WP_Error('message_create_failed', __('Unable to store conversation message.', 'wp-ai-search'), ['status' => 500]);
        }

        if ($inserted === 0) {
            return new WP_Error('not_found', __('Conversation not found.', 'wp-ai-search'), ['status' => 404]);
        }

        $message_id = (int) $wpdb->insert_id;
        self::touch_conversation($conversation_id, $role === 'user' ? $content : '');
        return self::get_message($message_id);
    }

    public static function get_recent_context($conversation_id, $limit = 8) {
        global $wpdb;

        $conversation_id = absint($conversation_id);
        if (!$conversation_id) {
            return [];
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT role, content FROM ' . self::messages_table() . ' WHERE conversation_id = %d AND role IN ("user", "assistant") ORDER BY created_at DESC, id DESC LIMIT %d',
                $conversation_id,
                absint($limit)
            ),
            ARRAY_A
        );

        $rows = array_reverse($rows);
        return array_map(function($row) {
            return [
                'role' => self::sanitize_role($row['role'] ?? ''),
                'content' => self::sanitize_message_content($row['content'] ?? '', 1200),
            ];
        }, $rows);
    }

    public static function current_request_can_access($conversation, $request = null) {
        $user_id = get_current_user_id();
        if (!empty($conversation['user_id'])) {
            return $user_id && (int) $conversation['user_id'] === $user_id;
        }

        $visitor_token = self::get_or_create_visitor_token($request);
        return hash_equals((string) $conversation['visitor_hash'], self::hash_visitor_token($visitor_token));
    }

    public static function user_can_access_conversation($conversation_id, $request = null) {
        global $wpdb;

        $conversation = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM ' . self::conversations_table() . ' WHERE id = %d', absint($conversation_id)),
            ARRAY_A
        );

        return $conversation && self::current_request_can_access($conversation, $request);
    }

    public static function sanitize_sources($sources) {
        if (!is_array($sources)) {
            return [];
        }

        return array_slice(array_map(function($source) {
            $source = is_array($source) ? $source : [];
            $type = sanitize_key($source['type'] ?? '');
            $type = in_array($type, ['post', 'page', 'product'], true) ? $type : '';
            $product = isset($source['product']) && is_array($source['product']) ? $source['product'] : [];

            return [
                'title' => sanitize_text_field($source['title'] ?? __('Untitled', 'wp-ai-search')),
                'permalink' => esc_url_raw($source['permalink'] ?? ($source['url'] ?? '')),
                'url' => esc_url_raw($source['permalink'] ?? ($source['url'] ?? '')),
                'content' => self::sanitize_message_content($source['content'] ?? ($source['excerpt'] ?? ''), 500),
                'post_id' => isset($source['post_id']) ? absint($source['post_id']) : 0,
                'type' => $type,
                'product' => $type === 'product' ? [
                    'price_html' => wp_kses_post($product['price_html'] ?? ''),
                    'price_text' => sanitize_text_field($product['price_text'] ?? ''),
                    'image_url' => esc_url_raw($product['image_url'] ?? ''),
                    'sku' => sanitize_text_field($product['sku'] ?? ''),
                    'short_description' => self::sanitize_message_content($product['short_description'] ?? '', 300),
                    'stock_status' => sanitize_text_field($product['stock_status'] ?? ''),
                    'is_in_stock' => !empty($product['is_in_stock']),
                    'average_rating' => isset($product['average_rating']) ? (float) $product['average_rating'] : 0,
                    'review_count' => isset($product['review_count']) ? absint($product['review_count']) : 0,
                    'button_text' => sanitize_text_field($product['button_text'] ?? ''),
                ] : [],
            ];
        }, $sources), 0, 8);
    }

    private static function get_message($message_id) {
        global $wpdb;

        $message = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM ' . self::messages_table() . ' WHERE id = %d', absint($message_id)),
            ARRAY_A
        );

        return $message ? self::format_message($message) : null;
    }

    private static function format_conversation($conversation, $messages) {
        return [
            'id' => (int) $conversation['id'],
            'uuid' => $conversation['conversation_uuid'],
            'title' => $conversation['title'] ?: '',
            'status' => $conversation['status'],
            'created_at' => $conversation['created_at'],
            'updated_at' => $conversation['updated_at'],
            'messages' => array_map([__CLASS__, 'format_message'], $messages ?: []),
        ];
    }

    private static function format_message($message) {
        $sources = [];
        if (!empty($message['sources'])) {
            $decoded = json_decode($message['sources'], true);
            $sources = is_array($decoded) ? $decoded : [];
        }

        return [
            'id' => (int) $message['id'],
            'conversation_id' => (int) $message['conversation_id'],
            'role' => $message['role'],
            'content' => $message['content'],
            'query' => $message['query'] ?: '',
            'sources' => $sources,
            'status' => $message['status'],
            'created_at' => $message['created_at'],
        ];
    }

    private static function format_admin_conversation_row($conversation) {
        $last_user_message = self::sanitize_message_content($conversation['last_user_message'] ?? '', 180);
        $last_assistant_message = self::sanitize_message_content($conversation['last_assistant_message'] ?? '', 220);

        return [
            'id' => (int) $conversation['id'],
            'uuid' => $conversation['conversation_uuid'],
            'title' => $conversation['title'] ?: __('New chat', 'wp-ai-search'),
            'status' => $conversation['status'],
            'user_id' => !empty($conversation['user_id']) ? (int) $conversation['user_id'] : 0,
            'visitor_hash' => $conversation['visitor_hash'] ?: '',
            'message_count' => (int) $conversation['message_count'],
            'last_user_message' => $last_user_message,
            'last_assistant_message' => $last_assistant_message,
            'created_at' => $conversation['created_at'],
            'updated_at' => $conversation['updated_at'],
        ];
    }

    private static function touch_conversation($conversation_id, $title_seed = '') {
        global $wpdb;

        $data = ['updated_at' => current_time('mysql')];
        $format = ['%s'];

        if ($title_seed !== '') {
            $existing_title = $wpdb->get_var(
                $wpdb->prepare('SELECT title FROM ' . self::conversations_table() . ' WHERE id = %d', $conversation_id)
            );

            if (!$existing_title) {
                $data['title'] = self::sanitize_title($title_seed);
                $format[] = '%s';
            }
        }

        $wpdb->update(self::conversations_table(), $data, ['id' => $conversation_id], $format, ['%d']);
    }

    private static function sanitize_role($role) {
        $role = sanitize_key($role);
        return in_array($role, ['user', 'assistant', 'system'], true) ? $role : '';
    }

    private static function sanitize_message_content($content, $max_length, $preserve_markdown = false) {
        $content = wp_strip_all_tags((string) $content);
        if ($preserve_markdown) {
            $content = str_replace(["\r\n", "\r"], "\n", $content);
            $content = preg_replace('/[ \t]+/', ' ', $content);
            $content = preg_replace('/ *\n */', "\n", $content);
            $content = preg_replace('/\n{3,}/', "\n\n", $content);
            $content = trim($content);
        } else {
            $content = trim(preg_replace('/\s+/', ' ', $content));
        }
        return function_exists('mb_substr') ? mb_substr($content, 0, $max_length) : substr($content, 0, $max_length);
    }

    private static function sanitize_title($title) {
        $title = self::sanitize_message_content($title, 80);
        return $title !== '' ? $title : __('New chat', 'wp-ai-search');
    }
}
