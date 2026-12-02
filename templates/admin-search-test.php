<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap wp-ai-search-test">
    <?php require PLUGIN_DIR . 'templates/admin-header.php'; ?>
        <div class="wp-ai-search-content">
            <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=wp-ai-search-test')); ?>">
                <?php wp_nonce_field('wp_ai_search_run_test'); ?>
                <label for="wp-ai-search-test-query"><?php esc_html_e('Search query', 'wp-ai-search'); ?></label>
                <input type="text" id="wp-ai-search-test-query" name="test_query" class="large-text" required maxlength="500" value="<?php echo esc_attr($report['query'] ?? ''); ?>">
                <p class="description"><?php esc_html_e('Local search uses your query directly and never calls an AI provider. Results follow the same content visibility rules as visitor search.', 'wp-ai-search'); ?></p>
                <div class="wp-ai-search-test-actions">
                    <button type="submit" class="button button-primary" name="test_mode" value="local"><?php esc_html_e('Run local search', 'wp-ai-search'); ?></button>
                    <button type="submit" class="button" name="test_mode" value="ai" aria-describedby="wp-ai-search-test-provider-note"><?php esc_html_e('Run full AI test', 'wp-ai-search'); ?></button>
                </div>
                <p id="wp-ai-search-test-provider-note" class="description"><?php esc_html_e('A full AI test may send your query and matching site content to the configured provider and may incur charges. This screen does not save test runs.', 'wp-ai-search'); ?></p>
            </form>

            <?php if ($error !== null) : ?>
                <p class="wp-ai-search-test-error" role="alert"><?php echo esc_html($error); ?></p>
            <?php endif; ?>

            <?php if ($report !== null) : ?>
                <section class="wp-ai-search-test-report" aria-labelledby="wp-ai-search-test-report-title">
                    <h2 id="wp-ai-search-test-report-title"><?php echo esc_html($report['use_ai'] ? __('Full AI test results', 'wp-ai-search') : __('Local search results', 'wp-ai-search')); ?></h2>
                    <p><strong><?php esc_html_e('Submitted query:', 'wp-ai-search'); ?></strong> <?php echo esc_html($report['query']); ?></p>
                    <ol class="wp-ai-search-test-stages">
                        <li>
                            <h3><?php esc_html_e('Keyword extraction', 'wp-ai-search'); ?></h3>
                            <?php if ($report['extraction'] === null) : ?>
                                <p><?php esc_html_e('Skipped. Local search uses the submitted query.', 'wp-ai-search'); ?></p>
                            <?php else : ?>
                                <p><strong><?php echo esc_html($report['extraction']['error'] ? __('Configured provider / model:', 'wp-ai-search') : __('Provider / model used:', 'wp-ai-search')); ?></strong> <code><?php echo esc_html($report['extraction']['provider'] . ' / ' . $report['extraction']['model']); ?></code></p>
                                <?php if ($report['extraction']['error']) : ?>
                                    <p class="wp-ai-search-test-error"><?php esc_html_e('Extraction failed. Search fell back to the submitted query.', 'wp-ai-search'); ?> <?php echo esc_html($report['extraction']['error']); ?></p>
                                <?php else : ?>
                                    <p><?php esc_html_e('Extraction completed.', 'wp-ai-search'); ?></p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </li>
                        <li>
                            <h3><?php esc_html_e('Content search', 'wp-ai-search'); ?></h3>
                            <dl class="wp-ai-search-test-facts">
                                <dt><?php esc_html_e('Search terms', 'wp-ai-search'); ?></dt>
                                <dd><?php echo esc_html($report['terms'] ? implode(', ', $report['terms']) : __('None', 'wp-ai-search')); ?></dd>
                                <dt><?php esc_html_e('Searchable post types', 'wp-ai-search'); ?></dt>
                                <dd><?php echo esc_html($report['scope']['post_types'] ? implode(', ', $report['scope']['post_types']) : __('None selected', 'wp-ai-search')); ?></dd>
                                <dt><?php esc_html_e('Visibility', 'wp-ai-search'); ?></dt>
                                <dd><?php esc_html_e('Published, publicly viewable content without passwords. Products must be visible in search.', 'wp-ai-search'); ?></dd>
                                <dt><?php esc_html_e('Result limit', 'wp-ai-search'); ?></dt>
                                <dd><?php echo esc_html(number_format_i18n($report['scope']['max_results'])); ?></dd>
                            </dl>
                            <?php if ($report['search_failed']) : ?>
                                <p class="wp-ai-search-test-error"><?php esc_html_e('Search failed. Check the site configuration and try again.', 'wp-ai-search'); ?></p>
                            <?php elseif (!$report['results']) : ?>
                                <p><?php esc_html_e('No matching public content was found in this search scope.', 'wp-ai-search'); ?></p>
                            <?php else : ?>
                                <p><?php esc_html_e('Search completed. Results are listed in the order the plugin returned them.', 'wp-ai-search'); ?></p>
                                <ol class="wp-ai-search-test-matches">
                                    <?php foreach ($report['results'] as $index => $result) : ?>
                                        <li>
                                            <a href="<?php echo esc_url($result['permalink']); ?>"><?php echo esc_html($result['title'] ?: __('Untitled', 'wp-ai-search')); ?></a>
                                            <span class="description"><?php echo esc_html($result['type']); ?></span>
                                            <?php if ($index < $report['source_count']) : ?>
                                                <span class="wp-ai-search-test-source"><?php esc_html_e('Answer context', 'wp-ai-search'); ?></span>
                                            <?php endif; ?>
                                            <p><?php echo esc_html(wp_trim_words(wp_strip_all_tags($result['content']), 36, '...')); ?></p>
                                            <p class="description"><?php
                                                /* translators: 1: Exact title matches, 2: Title matches, 3: Terms matched in the title or content. */
                                                printf(esc_html__('Ranking signals: %1$d exact title, %2$d title, %3$d title or content.', 'wp-ai-search'), $result['exact_title_match_count'], $result['title_match_count'], $result['match_count']);
                                            ?></p>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            <?php endif; ?>
                        </li>
                        <li>
                            <h3><?php esc_html_e('Answer generation', 'wp-ai-search'); ?></h3>
                            <?php if ($report['generation'] === null) : ?>
                                <p><?php echo esc_html($report['use_ai'] ? __('Skipped because content search failed.', 'wp-ai-search') : __('Skipped in local-only mode.', 'wp-ai-search')); ?></p>
                            <?php else : ?>
                                <p><strong><?php echo esc_html($report['generation']['error'] ? __('Configured provider / model:', 'wp-ai-search') : __('Provider / model used:', 'wp-ai-search')); ?></strong> <code><?php echo esc_html($report['generation']['provider'] . ' / ' . $report['generation']['model']); ?></code></p>
                                <?php if ($report['generation']['error']) : ?>
                                    <p class="wp-ai-search-test-error"><?php esc_html_e('Answer generation failed.', 'wp-ai-search'); ?> <?php echo esc_html($report['generation']['error']); ?></p>
                                <?php else : ?>
                                    <p><?php echo esc_html($report['source_count'] ? __('Answer generated. Results marked “Answer context” were supplied to the model; they are not necessarily citations.', 'wp-ai-search') : __('Answer generated without matching site content.', 'wp-ai-search')); ?></p>
                                    <div class="wp-ai-search-test-answer"><?php echo esc_html($report['generation']['text']); ?></div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </li>
                    </ol>
                </section>
            <?php endif; ?>
        </div>
    </div>
</div>
