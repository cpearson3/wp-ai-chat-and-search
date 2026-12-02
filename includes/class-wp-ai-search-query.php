<?php
if (!defined('ABSPATH')) {
    exit;
}

class WP_AI_Search_Query {
    const KNOWLEDGE_TAG_TAXONOMY = 'wp_ai_search_knowledge_tag';

    public static function search($search_term, $post_ids = null, $taxonomy_id = 0) {
        $scope = self::get_search_scope();
        $max_results = $scope['max_results'];
        $search_terms = self::split_search_terms($search_term);
        $ranked_results = array();
        $candidate_limit = max($max_results * 3, $max_results);
        $searchable_post_types = $scope['post_types'];
        if (!$searchable_post_types) {
            return [];
        }
        $taxonomy_id = absint($taxonomy_id);

        if (!empty($post_ids) && is_array($post_ids)) {
            $post_ids = array_map('intval', $post_ids);
            $args = array(
                'post_type' => $searchable_post_types,
                'post_status' => 'publish',
                'has_password' => false,
                'posts_per_page' => -1,
                'post__in' => $post_ids,
                'orderby' => 'post__in',
            );
            $args = self::add_taxonomy_filter($args, $taxonomy_id);

            $query = new WP_Query($args);
            self::process_query_posts($query, $search_terms, $ranked_results);
        } else {
            foreach ($search_terms as $term) {
                if (empty($term)) {
                    continue;
                }

                $args = array(
                    's' => $term,
                    'post_type' => $searchable_post_types,
                    'post_status' => 'publish',
                    'has_password' => false,
                    'posts_per_page' => $candidate_limit,
                );
                $args = self::add_taxonomy_filter($args, $taxonomy_id);

                $query = new WP_Query($args);
                self::process_query_posts($query, array($term), $ranked_results);
            }
        }

        $all_results = array_values($ranked_results);
        usort($all_results, function($a, $b) {
            if ($a['exact_title_match_count'] !== $b['exact_title_match_count']) {
                return $b['exact_title_match_count'] <=> $a['exact_title_match_count'];
            }

            if ($a['title_match_count'] !== $b['title_match_count']) {
                return $b['title_match_count'] <=> $a['title_match_count'];
            }

            if ($a['match_count'] !== $b['match_count']) {
                return $b['match_count'] <=> $a['match_count'];
            }

            if ($a['best_position'] !== $b['best_position']) {
                return $a['best_position'] <=> $b['best_position'];
            }

            if ($a['position_total'] !== $b['position_total']) {
                return $a['position_total'] <=> $b['position_total'];
            }

            return strcasecmp($a['title'], $b['title']);
        });

        return array_slice($all_results, 0, $max_results);
    }

    public static function split_search_terms($search_term) {
        $terms = array_values(array_filter(array_map('trim', explode(',', $search_term))));
        return !$terms && !empty($search_term) ? [trim($search_term)] : $terms;
    }

    public static function get_search_scope() {
        return [
            'max_results' => get_option('wp_ai_search_plugin_max_search_results', 3),
            'post_types' => self::get_searchable_post_types(),
        ];
    }

    private static function add_taxonomy_filter($args, $taxonomy_id) {
        $taxonomy_id = absint($taxonomy_id);
        if ($taxonomy_id <= 0 || !taxonomy_exists(self::KNOWLEDGE_TAG_TAXONOMY)) {
            return $args;
        }

        $args['tax_query'] = array(
            array(
                'taxonomy' => self::KNOWLEDGE_TAG_TAXONOMY,
                'field' => 'term_id',
                'terms' => array($taxonomy_id),
                'include_children' => false,
            ),
        );

        return $args;
    }

    private static function process_query_posts($query, $search_terms, &$ranked_results) {
        if (!$query->have_posts()) {
            wp_reset_postdata();
            return;
        }

        while ($query->have_posts()) {
            $query->the_post();
            $post = get_post();
            if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || !is_post_publicly_viewable($post)) {
                continue;
            }

            $post_id = $post->ID;
            $post_type = $post->post_type;
            $product = $post_type === 'product' && function_exists('wc_get_product') ? wc_get_product($post_id) : null;
            if ($post_type === 'product' && (!$product || !in_array($product->get_catalog_visibility(), ['visible', 'search'], true))) {
                continue;
            }

            $title = get_the_title();
            $content = wp_strip_all_tags(get_the_content());
            $content = apply_filters('wp_ai_search_pre_ai_content', $content, $post_id);

            if (!isset($ranked_results[$post_id])) {
                $ranked_results[$post_id] = array(
                    'title' => $title,
                    'content' => $content,
                    'permalink' => get_permalink(),
                    'type' => $post_type,
                    'post_id' => $post_id,
                    'match_count' => 0,
                    'title_match_count' => 0,
                    'exact_title_match_count' => 0,
                    'best_position' => PHP_INT_MAX,
                    'position_total' => 0,
                );

                if ($product) {
                    $ranked_results[$post_id] = self::add_product_data($ranked_results[$post_id], $product);
                }
                $content = $ranked_results[$post_id]['content'];
            }

            foreach ($search_terms as $term_index => $term) {
                $term_lower = function_exists('mb_strtolower') ? mb_strtolower($term) : strtolower($term);
                $title_lower = function_exists('mb_strtolower') ? mb_strtolower($title) : strtolower($title);
                $content_lower = function_exists('mb_strtolower') ? mb_strtolower($content) : strtolower($content);

                $title_match = false !== strpos($title_lower, $term_lower);
                $content_match = false !== strpos($content_lower, $term_lower);

                if ($title_match || $content_match) {
                    $ranked_results[$post_id]['match_count']++;
                    $ranked_results[$post_id]['best_position'] = min($ranked_results[$post_id]['best_position'], $term_index + 1);
                    $ranked_results[$post_id]['position_total'] += $term_index + 1;

                    if ($title_match) {
                        $ranked_results[$post_id]['title_match_count']++;
                    }

                    if ($title_lower === $term_lower) {
                        $ranked_results[$post_id]['exact_title_match_count']++;
                    }
                }
            }
        }

        wp_reset_postdata();
    }

    private static function get_searchable_post_types() {
        $post_types = get_option('wp_ai_search_plugin_searchable_post_types', array('post', 'page'));
        $post_types = is_array($post_types) ? $post_types : array('post', 'page');

        return array_values(array_intersect(
            get_post_types(['public' => true, 'exclude_from_search' => false]),
            $post_types
        ));
    }

    private static function add_product_data($result, $product) {
        $image_id = $product->get_image_id();
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail') : '';

        $result['product'] = array(
            'price_html' => wp_kses_post($product->get_price_html()),
            'price_text' => wp_strip_all_tags($product->get_price_html()),
            'image_url' => $image_url ? esc_url_raw($image_url) : '',
            'sku' => sanitize_text_field($product->get_sku()),
            'short_description' => wp_strip_all_tags($product->get_short_description()),
            'stock_status' => $product->is_in_stock() ? __('In stock', 'wp-ai-search') : __('Out of stock', 'wp-ai-search'),
            'is_in_stock' => $product->is_in_stock(),
            'average_rating' => (float) $product->get_average_rating(),
            'review_count' => (int) $product->get_review_count(),
            'button_text' => $product->add_to_cart_text(),
        );
        $product_context = array_filter(array(
            $result['product']['price_text'] ? sprintf(__('Price: %s', 'wp-ai-search'), $result['product']['price_text']) : '',
            $result['product']['sku'] ? sprintf(__('SKU: %s', 'wp-ai-search'), $result['product']['sku']) : '',
            sprintf(__('Stock: %s', 'wp-ai-search'), $result['product']['stock_status']),
            $result['product']['short_description'] ? sprintf(__('Short description: %s', 'wp-ai-search'), $result['product']['short_description']) : '',
            $result['product']['average_rating'] > 0 ? sprintf(__('Average rating: %s', 'wp-ai-search'), $result['product']['average_rating']) : '',
            $result['product']['review_count'] > 0 ? sprintf(__('Review count: %d', 'wp-ai-search'), $result['product']['review_count']) : '',
        ));

        if (!empty($product_context)) {
            $result['content'] = trim($result['content'] . "\n\n" . implode("\n", $product_context));
        }

        return $result;
    }
}
