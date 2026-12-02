<?php
/**
 * Admin Header Template
 */
$current_tab = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : 'wp-ai-search';

$header_subtitles = array(
    'wp-ai-search'          => __('AI chat, search, and summarization overview', 'wp-ai-search'),
    'wp-ai-search-settings' => __('Configure chat behavior, AI models, and integrations', 'wp-ai-search'),
    'wp-ai-search-logs'     => __('Review stored conversations and cited sources', 'wp-ai-search'),
    'wp-ai-search-test'     => __('See what the plugin searches and what it finds', 'wp-ai-search'),
    'wp-ai-search-error-logs' => __('Review search queries and operational events', 'wp-ai-search')
);

$current_subtitle = isset($header_subtitles[$current_tab]) ? $header_subtitles[$current_tab] : __('AI chat, search, and summarization', 'wp-ai-search');
?>
<div class="wp-ai-search-admin wp-ai-search-admin">
    <div class="wp-ai-search-header wp-ai-search-header">
        <div class="wp-ai-search-header-title wp-ai-search-header-title">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <div class="subtitle"><?php echo esc_html($current_subtitle); ?></div>
        </div>
    </div>

    <nav class="nav-tab-wrapper wp-clearfix wp-ai-search-nav wp-ai-search-nav" aria-label="<?php esc_attr_e('Secondary menu', 'wp-ai-search'); ?>">
        <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-search')); ?>" class="nav-tab wp-ai-search-nav-item wp-ai-search-nav-item <?php echo $current_tab === 'wp-ai-search' ? 'nav-tab-active active' : ''; ?>">
            <?php _e('Dashboard', 'wp-ai-search'); ?>
        </a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-search-settings')); ?>" class="nav-tab wp-ai-search-nav-item wp-ai-search-nav-item <?php echo $current_tab === 'wp-ai-search-settings' ? 'nav-tab-active active' : ''; ?>">
            <?php _e('Settings', 'wp-ai-search'); ?>
        </a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-search-logs')); ?>" class="nav-tab wp-ai-search-nav-item wp-ai-search-nav-item <?php echo $current_tab === 'wp-ai-search-logs' ? 'nav-tab-active active' : ''; ?>">
            <?php _e('Conversations', 'wp-ai-search'); ?>
        </a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-search-error-logs')); ?>" class="nav-tab wp-ai-search-nav-item wp-ai-search-nav-item <?php echo $current_tab === 'wp-ai-search-error-logs' ? 'nav-tab-active active' : ''; ?>">
            <?php _e('Logs', 'wp-ai-search'); ?>
        </a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-search-test')); ?>" class="nav-tab wp-ai-search-nav-item <?php echo $current_tab === 'wp-ai-search-test' ? 'nav-tab-active active' : ''; ?>">
            <?php esc_html_e('Search Test', 'wp-ai-search'); ?>
        </a>
    </nav>
