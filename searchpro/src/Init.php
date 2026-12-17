<?php

namespace BerqWP;

if (!defined('ABSPATH')) exit;

use BerqWP\Configs;

class Init {
    public static $instance = null;

    function __construct() {

        add_action('init', [$this, 'set_initials']);
        add_action('admin_init', [__CLASS__, 'clean_up_4x']);
        add_action('init', [__CLASS__, 'flush_after_update']);
    }

    /**
     * Once after every update: cached pages carry the old version's scripts, so a security fix
     * in them only reaches visitors after the pages are optimized again (5.0.4, lazy iframes).
     */
    static function flush_after_update()
    {
        if (get_option('berqwp_flushed_version') === BERQWP_VERSION) {
            return;
        }

        // Saved first, so requests arriving during the flush don't start another one
        update_option('berqwp_flushed_version', BERQWP_VERSION, false);

        \BerqWP\Cache\PageCache::getInstance()->delete_cache_files();
    }

    /**
     * Once after updating from 4.x: the Action Scheduler jobs it scheduled (they stay when
     * WooCommerce or another plugin provides Action Scheduler) and its cloud license caches.
     */
    static function clean_up_4x()
    {
        if (get_option('berqwp_cleaned_up_4x')) {
            return;
        }

        if (function_exists('as_unschedule_all_actions')) {
            foreach (['bwp_warmup_sitemap', 'warmup_cache_quickly', 'berqwp_daily_maintenance_hook'] as $hook) {
                as_unschedule_all_actions($hook);
            }
        }

        foreach (['berqwp_license_cache', 'berqwp_lic_response_cache', 'berqwp_lic_cache_expire', 'berq_lic_response_cache', 'berq_lic_cache_expire'] as $option) {
            berqwp_delete_network_option($option);
        }
        delete_option('berqwp_can_use_fluid_images');
        delete_option('berqwp_sync_addons');

        // A free site runs Smart in v5, Blaze and Turbo need Premium. Its saved mode is set to
        // match, quietly. Only without a license key, a paying customer keeps their mode even
        // before v5 has checked their license.
        if (\BerqWP\License::key() === '' && (int) get_option('berq_opt_mode') > 2) {
            update_option('berq_opt_mode', 2);
        }

        update_option('berqwp_cleaned_up_4x', 1, false);
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function set_initials() {

        $berqconfigs = Configs::getInstance();
        $berqwp_configs = $berqconfigs->get_configs();

        if (get_option('berqwp_enable_sandbox') === false) {
            update_option('berqwp_enable_sandbox', 0, false);
        }

        if (get_option('berqwp_webp_max_width') === false) {
            update_option('berqwp_webp_max_width', 1920, false);
        }

        if (get_option('berqwp_webp_quality') === false) {
            update_option('berqwp_webp_quality', 70, false);
        }

        if (get_option('berqwp_image_lazyloading') === false) {
            update_option('berqwp_image_lazyloading', 1, false);
        }

        // Privacy first: new sites start with the CDN off. Sites from 4.1.20 keep their setting.
        if (get_option('berqwp_enable_cdn') === false) {
            update_option('berqwp_enable_cdn', 0, false);
        }

        if (get_option('berqwp_enable_cwv') === false) {
            update_option('berqwp_enable_cwv', 0, false);
        }

        if (get_option('berqwp_preload_fontfaces') === false) {
            update_option('berqwp_preload_fontfaces', 1, false);
        }

        if (get_option('berq_css_optimization') === false) {
            update_option('berq_css_optimization', 'auto', false);
        }

        if (get_option('berq_js_optimization') === false) {
            update_option('berq_js_optimization', 'auto', false);
        }

        // WordPress's emojis stay, sites that rely on them look the same
        if (get_option('berqwp_disable_emojis') === false) {
            update_option('berqwp_disable_emojis', 0, false);
        }

        if (get_option('berqwp_lazyload_youtube_embed') === false) {
            update_option('berqwp_lazyload_youtube_embed', 1, false);
        }

        if (get_option('berqwp_fluid_images') === false) {
            update_option('berqwp_fluid_images', 1, false);
        }

        if (get_option('berqwp_preload_yt_poster') === false) {
            update_option('berqwp_preload_yt_poster', 0, false);
        }

        // JavaScript always runs in execution mode 5, the setting was removed
        if (get_option('berqwp_javascript_execution_mode') !== false) {
            delete_option('berqwp_javascript_execution_mode');
        }

        if (get_option('berqwp_interaction_delay') === false) {
            update_option('berqwp_interaction_delay', '', false);
        }

        if (get_option('berq_opt_mode') === false) {
            update_option('berq_opt_mode', 2, false);
        }

        if (get_option('berqwp_optimize_taxonomies') === false) {

            $taxonomy_names = get_taxonomies([
                'public'             => true,
                'publicly_queryable' => true,
                'rewrite'            => true,
                'show_ui'            => true, // optional but useful
            ], 'names');

            $taxonomy_names = array_keys($taxonomy_names);

            update_option('berqwp_optimize_taxonomies', $taxonomy_names, false);

        }

        if (get_option('berqwp_optimize_post_types') === false) {
            // update_option('berqwp_optimize_post_types', ['post', 'page', 'product'], false);

            $post_type_names = get_post_types(array(
                'public' => true,
                'exclude_from_search' => false,
            ), 'names');
            unset($post_type_names['attachment']);
            unset($post_type_names['e-floating-buttons']);

            $post_type_names = array_keys($post_type_names);
            $post_type_names = array_merge($post_type_names, ['post', 'page']);
            $post_type_names = array_unique($post_type_names);

            $post_type_names = array_filter($post_type_names, function ($slug) {
                // Get a sample post of this type
                $sample = get_posts( [
                    'post_type'      => $slug,
                    'posts_per_page' => 1,
                    'post_status'    => 'publish',
                ] );

                if ( empty( $sample ) ) {
                    return false;
                }

                $url = get_permalink( $sample[0]->ID );

                return strpos($url, '?') === false;

            });

            update_option('berqwp_optimize_post_types', $post_type_names, false);

        }

        if (get_option('berqwp_heartbeat_mode') === false) {
            update_option('berqwp_heartbeat_mode', 'default', false);
        }

        // No automatic database cleanup until the admin turns it on
        if (get_option('berqwp_db_schedule_enabled') === false) {
            update_option('berqwp_db_schedule_enabled', 0, false);
        }

        if (get_option('berqwp_db_schedule_frequency') === false) {
            update_option('berqwp_db_schedule_frequency', 'weekly', false);
        }

        if (get_option('berqwp_db_revision_limit') === false) {
            update_option('berqwp_db_revision_limit', 5, false);
        }

        if (get_option('berqwp_db_scheduled_tasks') === false) {
            update_option('berqwp_db_scheduled_tasks', ['revisions', 'transients', 'spam_comments'], false);
        }



        if (get_option('berq_exclude_cdn') === false) {
            update_option('berq_exclude_cdn', [], false);
        }

        if (get_option('berqwp_optimize_taxonomies') === false) {
            update_option('berqwp_optimize_taxonomies', ['category', 'product_cat'], false);
        }

        if (get_option('berq_ignore_urls_params') === false) {
            update_option('berq_ignore_urls_params', ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'msclkid'], false);
        }


        if (!empty(get_option('berq_exclude_js_css'))) {
            $css_js_excludes = get_option('berq_exclude_js_css');
            update_option('berqwp_exclude_css', $css_js_excludes, false);
            update_option('berqwp_exclude_js', $css_js_excludes, false);

            delete_option('berq_exclude_js_css');
        }

        if (get_option('berqwp_exclude_css') === false) {
            update_option('berqwp_exclude_css', [], false);
        }

        if (get_option('berqwp_exclude_js') === false) {
            update_option('berqwp_exclude_js', [], false);
        }

        // Fonts and scripts from other servers load from the site itself, Smart mode's setting
        if (get_option('berqwp_self_host_assets') === false) {
            update_option('berqwp_self_host_assets', 1, false);
        }

        if (get_option('berqwp_self_host_exclude') === false) {
            update_option('berqwp_self_host_exclude', [], false);
        }

        if (get_option('berqwp_defer_excluded_styles') === false) {
            update_option('berqwp_defer_excluded_styles', 1, false);
        }

        if (get_option('berqwp_defer_excluded_js') === false) {
            update_option('berqwp_defer_excluded_js', 0, false);
        }

        if (get_option('berqwp_lazy_render') === false) {
            update_option('berqwp_lazy_render', 0, false);
        }

        if (get_option('berqwp_prerender_on_hover') === false) {
            update_option('berqwp_prerender_on_hover', 1, false);
        }

        if (get_option('berqwp_enable_webp') === false) {

            $bwp_enable_webp = 1;
            if (get_option('berqwp_disable_webp') !== false) {
                $bwp_enable_webp = !get_option('berqwp_disable_webp');
                delete_option('berqwp_disable_webp');
            }

            update_option('berqwp_enable_webp', (int) $bwp_enable_webp, false);
        }

        if (get_option('berqwp_exclude_lazy_load_images') === false) {
            update_option('berqwp_exclude_lazy_load_images', [], false);
        }

        if (get_option('berqwp_lazy_load_videos') === false) {
            update_option('berqwp_lazy_load_videos', 1, false);
        }


        if (get_option('berq_exclude_urls') === false) {
            $urls = get_option('berq_exclude_urls', []);

            if (class_exists('WooCommerce')) {
                $page_excludes = [
                    wc_get_cart_url(),
                    wc_get_checkout_url(),
                    trailingslashit(wc_get_cart_url()),
                    trailingslashit(wc_get_checkout_url()),
                ];

                $page_excludes = array_unique($page_excludes);

                $page_excludes = array_filter($page_excludes, function ($url) use ($urls) {
                    return !empty($url) && !in_array($url, $urls) && $url !== trailingslashit(home_url());
                });

                $should_update = !empty($page_excludes);
                $urls = array_merge($urls, $page_excludes);


                if ($should_update) {
                    $berqconfigs->update_configs(['exclude_urls' => $urls]);
                    update_option('berq_exclude_urls', $urls, false);

                }

            }
        }


        if (!empty(get_option('berqwp_optimize_queue'))) {
            delete_option('berqwp_optimize_queue');
        }
    }

}
