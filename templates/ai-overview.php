<?php
/**
 * Inline AI overview template.
 *
 * Available variables: $overview_id, $overview_title, $query, $taxonomy_id.
 */
?>
<section
    id="<?php echo esc_attr($overview_id); ?>"
    class="wp-ai-search-overview"
    data-wp-ai-search-overview
    data-query="<?php echo esc_attr($query); ?>"
    data-title="<?php echo esc_attr($overview_title); ?>"
    data-taxonomy-id="<?php echo esc_attr((string) $taxonomy_id); ?>"
    aria-label="<?php echo esc_attr($overview_title); ?>"
></section>
