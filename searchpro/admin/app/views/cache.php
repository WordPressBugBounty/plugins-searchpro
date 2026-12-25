<?php
if (!defined('ABSPATH')) exit;

$exclude_urls = array_filter((array) get_option('berq_exclude_urls', []));
$ignore_params = array_filter(array_map('trim', (array) get_option('berq_ignore_urls_params', [])));
$exclude_cookies = array_filter((array) ($configs['exclude_cookies'] ?? []));
$exclude_agents = array_filter((array) ($configs['exclude_user_agents'] ?? []));
$dynamic_params = array_filter((array) get_option('berqwp_dynamic_params', []));

$post_types = get_post_types(['public' => true], 'objects');
unset($post_types['attachment'], $post_types['e-floating-buttons']);
$taxonomies = get_taxonomies(['public' => true, 'publicly_queryable' => true, 'rewrite' => true, 'show_ui' => true], 'objects');
$cached_post_types = (array) get_option('berqwp_optimize_post_types', []);
$cached_taxonomies = (array) get_option('berqwp_optimize_taxonomies', []);
$types_total = count($post_types) + count($taxonomies);
$types_cached = count(array_intersect(array_keys($post_types), $cached_post_types)) + count(array_intersect(array_keys($taxonomies), $cached_taxonomies));
/* translators: 1: content types cached, 2: all content types */
$types_text = __('%1$s of %2$s types cached', 'searchpro');

berqwp_ui_view_start('cache', __('Cache', 'searchpro'), 'cache', sprintf(/* translators: %s: plugin name */ __('%s builds a ready-made copy of every page in the background and refreshes it automatically when you edit content. Cart, checkout and account pages are never cached.', 'searchpro'), berqwp_plugin_name()));

berqwp_ui_group(__('Page cache', 'searchpro'));
berqwp_ui_select('berqwp_cache_lifespan', __('Cache Lifespan', 'searchpro'), __('How long a cached page is kept before it is rebuilt, even if nothing changed.', 'searchpro'), [
    MONTH_IN_SECONDS => __('30 days', 'searchpro'),
    WEEK_IN_SECONDS => __('7 days', 'searchpro'),
    DAY_IN_SECONDS => __('1 day', 'searchpro'),
], $configs['cache_lifespan'] ?? MONTH_IN_SECONDS);
?>
<input type="hidden" name="berqwp_crawler_ready_field" value="1">
<?php
berqwp_ui_switch('berqwp_crawler_ready', __('Crawler-Ready Pages', 'searchpro'), __('Search engine crawlers get your cached pages with lazy loading removed, so they see everything at once. This optimizes your crawl budget.', 'searchpro'), !empty($configs['crawler_ready']));
do_action('berqwp_app_cache_rows', $configs);

berqwp_ui_group(__('URL parameters', 'searchpro'));
berqwp_ui_manage('cache-dynamic', __('Dynamic Caching', 'searchpro'), __('Keep a separate cached copy for each value of these parameters, like shop filters and sorting.', 'searchpro'), 'berqwp_dynamic_params', count($dynamic_params), __('%s parameter', 'searchpro'), __('%s parameters', 'searchpro'), __('None', 'searchpro'));
berqwp_ui_manage('cache-params', __('Ignore URL Parameters', 'searchpro'), __('Tracking links share one cached copy instead of making new ones.', 'searchpro'), 'berq_ignore_urls_params', count($ignore_params), __('%s parameter', 'searchpro'), __('%s parameters', 'searchpro'), __('None', 'searchpro'));

berqwp_ui_group(__('Exclusions', 'searchpro'));
berqwp_ui_manage('cache-pages', __('Exclude Pages', 'searchpro'), __('Pages that should never be cached.', 'searchpro'), 'berq_exclude_urls', count($exclude_urls), __('%s URL excluded', 'searchpro'), __('%s URLs excluded', 'searchpro'), __('None', 'searchpro'));
?>
<div class="bwp-row">
    <div class="bwp-row-text">
        <span class="bwp-row-title"><?php esc_html_e('Content Types', 'searchpro'); ?></span>
        <span class="bwp-row-desc"><?php esc_html_e('Choose which kinds of pages get cached.', 'searchpro'); ?></span>
        <span class="bwp-row-count" data-count-checks="cache-types" data-text="<?php echo esc_attr($types_text); ?>"><?php echo esc_html(sprintf($types_text, number_format_i18n($types_cached), number_format_i18n($types_total))); ?></span>
    </div>
    <a href="#" class="bwp-btn bwp-btn-ghost bwp-btn-sm" data-go="cache-types"><?php esc_html_e('Manage', 'searchpro'); ?></a>
</div>
<?php
berqwp_ui_manage('cache-cookies', __('Exclude Cookies', 'searchpro'), __('Visitors with these cookies always get a fresh page.', 'searchpro'), 'berq_exclude_cookies', count($exclude_cookies), __('%s cookie', 'searchpro'), __('%s cookies', 'searchpro'), __('None', 'searchpro'));
berqwp_ui_manage('cache-agents', __('Exclude User Agents', 'searchpro'), __('Bots or apps that should never get a cached page.', 'searchpro'), 'berq_exclude_user_agents', count($exclude_agents), __('%s user agent', 'searchpro'), __('%s user agents', 'searchpro'), __('None', 'searchpro'));

berqwp_ui_view_end([
    __('Check if the cache is working', 'searchpro') => \BerqWP\License::site('help-center/how-to-check-if-cache-is-working/'),
    __('Cache exclusions', 'searchpro') => \BerqWP\License::site('help-center/exclude-pages-from-being-cached/'),
    __('Ignore URL parameters', 'searchpro') => \BerqWP\License::site('help-center/ignore-url-parameters/'),
    __('Exclude cookies', 'searchpro') => \BerqWP\License::site('help-center/exclude-cookies/'),
    __('Cache lifespan', 'searchpro') => \BerqWP\License::site('help-center/max-cache-lifespan/'),
    __('Choose what gets cached', 'searchpro') => \BerqWP\License::site('help-center/content-types-caching/'),
    __('Serving cached pages with Nginx', 'searchpro') => \BerqWP\License::site('help-center/serve-cached-pages-directly-from-nginx/'),
    __('Serving cached pages with Apache', 'searchpro') => \BerqWP\License::site('help-center/wordpress-apache-cache/'),
    __('Help center', 'searchpro') => \BerqWP\License::site('help-center/'),
]);

// Sub pages

berqwp_ui_sub_start('cache-params', 'cache', __('Cache', 'searchpro'), __('Ignore URL Parameters', 'searchpro'), __('Links that only differ by these parameters share one cached copy, so tracking links still load from cache.', 'searchpro'));
berqwp_ui_lines('berq_ignore_urls_params', __('Parameters', 'searchpro'), __('Parameter names. One per line.', 'searchpro'), $ignore_params, 6, "utm_source\nfbclid");
berqwp_ui_sub_end();

berqwp_ui_sub_start('cache-dynamic', 'cache', __('Cache', 'searchpro'), __('Dynamic Caching', 'searchpro'), __('Pages with these URL parameters get their own cached copy for each value, like ?orderby=price or ?filter_color=red. Useful for shop filters, sorting and pagination.', 'searchpro'));
berqwp_ui_lines('berqwp_dynamic_params', __('Parameters to cache', 'searchpro'), __('Parameter names. One per line. URLs with any other unknown parameter are not cached.', 'searchpro'), $dynamic_params, 6, "orderby\nfilter_color");
berqwp_ui_sub_end();

berqwp_ui_sub_start('cache-pages', 'cache', __('Cache', 'searchpro'), __('Exclude Pages', 'searchpro'), __('Pages you exclude are always built fresh. Use it for pages that change for every visitor or every few minutes.', 'searchpro'));
berqwp_ui_lines('berq_exclude_urls', __('Page URLs', 'searchpro'), __('One URL per line. Add * at the end to exclude everything under that path.', 'searchpro'), $exclude_urls, 6, home_url('/members/*'));
berqwp_ui_sub_end();

berqwp_ui_sub_start('cache-types', 'cache', __('Cache', 'searchpro'), __('Content Types', 'searchpro'), sprintf(/* translators: %s: plugin name */ __('Choose which kinds of pages %s caches. Untick a type to always build it fresh.', 'searchpro'), berqwp_plugin_name()));
?>
<fieldset class="bwp-field">
    <legend class="bwp-field-label"><?php esc_html_e('Cache these', 'searchpro'); ?></legend>
    <div class="bwp-checks" data-checks="cache-types">
        <?php foreach ($post_types as $name => $type) {
            $count = wp_count_posts($name)->publish ?? 0; ?>
            <label class="bwp-check"><input type="checkbox" name="berqwp_optimize_post_types[]" value="<?php echo esc_attr($name); ?>" <?php checked(in_array($name, $cached_post_types, true)); ?>><span><?php echo esc_html($type->labels->name); ?></span><span class="bwp-check-meta"><?php echo esc_html(number_format_i18n($count)); ?></span></label>
        <?php } ?>
        <?php foreach ($taxonomies as $name => $taxonomy) { ?>
            <label class="bwp-check"><input type="checkbox" name="berqwp_optimize_taxonomies[]" value="<?php echo esc_attr($name); ?>" <?php checked(in_array($name, $cached_taxonomies, true)); ?>><span><?php echo esc_html($taxonomy->labels->name); ?></span><span class="bwp-check-meta"><?php esc_html_e('Archive', 'searchpro'); ?></span></label>
        <?php } ?>
    </div>
</fieldset>
<?php
berqwp_ui_sub_end();

berqwp_ui_sub_start('cache-cookies', 'cache', __('Cache', 'searchpro'), __('Exclude Cookies', 'searchpro'), __('Visitors who have one of these cookies always get a fresh page, never a cached one.', 'searchpro'));
berqwp_ui_lines('berq_exclude_cookies', __('Cookie names', 'searchpro'), __('Full or partial cookie names. One per line.', 'searchpro'), $exclude_cookies, 6, 'woocommerce_items_in_cart');
berqwp_ui_sub_end();

berqwp_ui_sub_start('cache-agents', 'cache', __('Cache', 'searchpro'), __('Exclude User Agents', 'searchpro'), __('Bots, apps or browsers that should never get a cached page.', 'searchpro'));
berqwp_ui_lines('berq_exclude_user_agents', __('User agents', 'searchpro'), __('Full or partial user agent strings. One per line. Upper and lower case don\'t matter.', 'searchpro'), $exclude_agents, 6, 'MyMonitoringBot');
berqwp_ui_sub_end();

do_action('berqwp_app_cache_subpages', $configs);
