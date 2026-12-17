<?php

use BerqWP\Configs;
use BerqWP\Plugin;
use BerqWP\Cache\PageCache;
use BerqWP\Cache\Cloudflare;

if (!defined('ABSPATH'))
    exit;

if (isset($_POST['berqwp_save_nonce'])) {
    if (!wp_verify_nonce($_POST['berqwp_save_nonce'], 'berqwp_save_settings')) {
        die('Invalid nonce value');
    }

    $plugin_name = berqwp_plugin_name();

    // The license is activated and deactivated on the License page, see License and App

    if (!empty($_POST['bwp_cf_apitoken']) && !empty($_POST['bwp_cf_zoneid']) && !empty($_POST['bwp_cf_email'])) {
        $apitoken = sanitize_text_field( $_POST['bwp_cf_apitoken'] );
        $zoneid = sanitize_text_field( $_POST['bwp_cf_zoneid'] );
        $email = sanitize_text_field( $_POST['bwp_cf_email'] );

        $berqCloudflareAPIHandler = new Cloudflare($email, $apitoken, $zoneid);

        if ($berqCloudflareAPIHandler->verify_credentials()) {
            update_option( 'berqwp_cf_creden', [
                'apitoken'  => $apitoken,
                'zoneid'    => $zoneid,
                'email'     => $email,
            ], false );

            $berqCloudflareAPIHandler->add_rule();
            $berqCloudflareAPIHandler->purge_all_cache();

            global $berqNotifications;
            $berqNotifications->success('Cloudflare account connected.');

            ?>
            <script>
                location.href = '<?php echo esc_html(get_admin_url() . 'admin.php?page=berqwp'); ?>';
            </script>
            <?php
            exit();

        } else {

            global $berqNotifications;
            $berqNotifications->error('Invalid Cloudflare credentials.');

            ?>
            <script>
                location.href = '<?php echo esc_html(get_admin_url() . 'admin.php?page=berqwp'); ?>';
            </script>
            <?php
            exit();
        }
    }

    if (!empty($_POST['bwp_disable_cf'])) {

        if (!empty(get_option( 'berqwp_cf_creden' ))) {
            $email = get_option( 'berqwp_cf_creden' )['email'];
            $apitoken = get_option( 'berqwp_cf_creden' )['apitoken'];
            $zoneid = get_option( 'berqwp_cf_creden' )['zoneid'];

            $berqCloudflareAPIHandler = new Cloudflare($email, $apitoken, $zoneid);
            $berqCloudflareAPIHandler->purge_all_cache();
            $berqCloudflareAPIHandler->delete_rule_by_description('BerqWP cache rules');

            delete_option( 'berqwp_cf_creden' );
        }

        global $berqNotifications;
        $berqNotifications->success('Cloudflare Edge Cache disabled.');

        ?>
        <script>
            location.href = '<?php echo esc_html(get_admin_url() . 'admin.php?page=berqwp'); ?>';
        </script>
        <?php
        exit();
    }

    global $berq_log;

    // If the option is changed
    if (bwp_is_option_updated('berqwp_enable_sandbox') === true) {
        $berq_log->info('Updated berqwp_enable_sandbox');
        do_action('berqwp_on_update_sandbox_mode');
    }

    if (isset($_POST['berqwp_enable_sandbox'])) {
        update_option('berqwp_enable_sandbox', 1);
    } else {
        update_option('berqwp_enable_sandbox', 0);
    }

    if (isset($_POST['berqwp_cache_lifespan'])) {
        $val = (int) sanitize_text_field($_POST['berqwp_cache_lifespan']);
        update_option('berqwp_cache_lifespan', $val);
    }

    if (isset($_POST['berqwp_webp_max_width'])) {
        $val = (int) sanitize_text_field($_POST['berqwp_webp_max_width']);
        update_option('berqwp_webp_max_width', $val);
    }

    if (isset($_POST['berqwp_webp_quality'])) {
        $val = (int) sanitize_text_field($_POST['berqwp_webp_quality']);
        update_option('berqwp_webp_quality', $val);
    }

    // If the option is changed require flush cache
    if (bwp_is_option_updated('berqwp_image_lazyloading') === true) {
        $berq_log->info('Updated berqwp_image_lazyloading');
        update_option('bwp_require_flush_cache', 1);
    }

    if (isset($_POST['berqwp_image_lazyloading'])) {
        update_option('berqwp_image_lazyloading', 1);
    } else {
        update_option('berqwp_image_lazyloading', 0);
    }






    if (isset($_POST['berqwp_disable_emojis'])) {
        update_option('berqwp_disable_emojis', 1);
    } else {
        update_option('berqwp_disable_emojis', 0);
    }

    if (isset($_POST['berqwp_heartbeat_mode'])) {
        $heartbeat_mode = sanitize_text_field($_POST['berqwp_heartbeat_mode']);
        if (!in_array($heartbeat_mode, ['default', 'restrict', 'throttle', 'disable'], true)) {
            $heartbeat_mode = 'default';
        }
        update_option('berqwp_heartbeat_mode', $heartbeat_mode);
    }

    if (isset($_POST['berqwp_heartbeat_interval'])) {
        $heartbeat_interval = max(15, min(300, (int) sanitize_text_field($_POST['berqwp_heartbeat_interval'])));
        update_option('berqwp_heartbeat_interval', $heartbeat_interval);
    }

    foreach ([
        'berqwp_disable_embeds',
        'berqwp_disable_xmlrpc',
        'berqwp_remove_rest_head_links',
        'berqwp_remove_head_meta',
        'berqwp_disable_self_pingbacks',
    ] as $bwp_debloat_option) {
        update_option($bwp_debloat_option, isset($_POST[$bwp_debloat_option]) ? 1 : 0);
    }

    // "off" turns the schedule off, any other choice turns it on at that frequency
    if (isset($_POST['berqwp_db_schedule_frequency'])) {
        $db_schedule_frequency = sanitize_text_field(wp_unslash($_POST['berqwp_db_schedule_frequency']));

        update_option('berqwp_db_schedule_enabled', in_array($db_schedule_frequency, ['daily', 'weekly', 'monthly'], true) ? 1 : 0);

        if ($db_schedule_frequency !== 'off') {
            update_option('berqwp_db_schedule_frequency', in_array($db_schedule_frequency, ['daily', 'weekly', 'monthly'], true) ? $db_schedule_frequency : 'weekly');
        }
    }

    if (isset($_POST['berqwp_db_revision_limit'])) {
        update_option('berqwp_db_revision_limit', max(0, (int) sanitize_text_field($_POST['berqwp_db_revision_limit'])));
    }

    if (isset($_POST['berqwp_db_tasks_field'])) {
        $db_tasks = array_map('sanitize_text_field', wp_unslash((array) ($_POST['berqwp_db_scheduled_tasks'] ?? [])));
        update_option('berqwp_db_scheduled_tasks', array_values(array_intersect(array_keys(\BerqWP\Optimizer\Database::tasks()), $db_tasks)));
        update_option('berqwp_db_tasks_split', 1);
    }

    do_action('berqwp_reschedule_db_cron');

    // If the option is changed require flush cache
    if (bwp_is_option_updated('berqwp_lazyload_youtube_embed')) {
        $berq_log->info('Updated berqwp_lazyload_youtube_embed');
        update_option('bwp_require_flush_cache', 1);
    }

    if (isset($_POST['berqwp_lazyload_youtube_embed'])) {
        update_option('berqwp_lazyload_youtube_embed', 1);
    } else {
        update_option('berqwp_lazyload_youtube_embed', 0);
    }

    // If the option is changed require flush cache
    if (bwp_is_option_updated('berqwp_preload_yt_poster')) {
        $berq_log->info('Updated berqwp_preload_yt_poster');
        update_option('bwp_require_flush_cache', 1);
    }

    if (isset($_POST['berqwp_preload_yt_poster'])) {
        update_option('berqwp_preload_yt_poster', 1);
    } else {
        update_option('berqwp_preload_yt_poster', 0);
    }

    // If the option is changed require flush cache
    if (bwp_is_option_updated('berqwp_self_host_assets')) {
        $berq_log->info('Updated berqwp_self_host_assets');
        update_option('bwp_require_flush_cache', 1);
    }

    update_option('berqwp_self_host_assets', isset($_POST['berqwp_self_host_assets']) ? 1 : 0);

    if (isset($_POST['berqwp_self_host_exclude'])) {
        $keywords = explode("\n", sanitize_textarea_field(wp_unslash($_POST['berqwp_self_host_exclude'])));
        $keywords = array_values(array_filter(array_map('trim', $keywords)));

        if (bwp_is_option_updated('berqwp_self_host_exclude')) {
            update_option('bwp_require_flush_cache', 1);
        }

        update_option('berqwp_self_host_exclude', $keywords);
    }

    if (isset($_POST['berqwp_defer_excluded_js'])) {
        update_option('berqwp_defer_excluded_js', 1);
    } else {
        update_option('berqwp_defer_excluded_js', 0);
    }



    if (isset($_POST['berqwp_prerender_on_hover'])) {
        update_option('berqwp_prerender_on_hover', 1);
    } else {
        update_option('berqwp_prerender_on_hover', 0);
    }

    if (isset($_POST['berqwp_lazy_load_videos'])) {
        update_option('berqwp_lazy_load_videos', 1);
    } else {
        update_option('berqwp_lazy_load_videos', 0);
    }

    if (isset($_POST['berqwp_exclude_lazy_load_images'])) {
        $keywords = sanitize_textarea_field($_POST['berqwp_exclude_lazy_load_images']);
        $keywords = explode("\n", $keywords);

        $keywords = array_map(function ($kw) {
            return trim($kw);
        }, $keywords);

        $keywords = array_filter($keywords, function ($kw) {
            return !empty($kw);
        });

        if (bwp_is_option_updated('berqwp_exclude_lazy_load_images')) {

            update_option('bwp_require_flush_cache', 1);
        }

        update_option('berqwp_exclude_lazy_load_images', $keywords);
    }

    if (isset($_POST['berqwp_exclude_js'])) {
        // Unslashed like the CSS list, so a keyword with quotes, like id="my-script", still matches
        $keywords = sanitize_textarea_field(wp_unslash($_POST['berqwp_exclude_js']));
        $keywords = explode("\n", $keywords);

        $keywords = array_map(function ($kw) {
            return trim($kw);
        }, $keywords);

        $keywords = array_filter($keywords, function ($kw) {
            return !empty($kw);
        });

        if (bwp_is_option_updated('berqwp_exclude_js')) {

            update_option('bwp_require_flush_cache', 1);
        }

        update_option('berqwp_exclude_js', $keywords);
    }

    berqwp_save_sources('berqwp_exclude_js_sources');

    $_POST['berqwp_optimize_post_types'] = $_POST['berqwp_optimize_post_types'] ?? [];
    if (isset($_POST['berqwp_optimize_post_types']) && is_array($_POST['berqwp_optimize_post_types'])) {
        update_option('berqwp_optimize_post_types', $_POST['berqwp_optimize_post_types']);
    }

    $_POST['berqwp_optimize_taxonomies'] = $_POST['berqwp_optimize_taxonomies'] ?? [];
    if (isset($_POST['berqwp_optimize_taxonomies']) && is_array($_POST['berqwp_optimize_taxonomies'])) {
        update_option('berqwp_optimize_taxonomies', $_POST['berqwp_optimize_taxonomies']);
    }

    if (isset($_POST['berqwp_interaction_delay'])) {
        $val = sanitize_text_field($_POST['berqwp_interaction_delay']);
        update_option('berqwp_interaction_delay', $val);
    }

    if (isset($_POST['berq_opt_mode'])) {

        $val = sanitize_text_field($_POST['berq_opt_mode']);
        $current_val = get_option( 'berq_opt_mode' );

        update_option('berq_opt_mode', $val);

        if ($val !== $current_val) {
            do_action( 'berqwp_on_update_optimization_mode' );
            delete_option( 'bwp_require_flush_cache' );
        }
    }

    if (isset($_POST['berq_exclude_cdn'])) {
        $keywords = sanitize_textarea_field($_POST['berq_exclude_cdn']);
        $keywords = explode("\n", $keywords);

        $keywords = array_map(function ($kw) {
            return trim($kw);
        }, $keywords);

        $keywords = array_filter($keywords, function ($kw) {
            return !empty($kw);
        });

        if (bwp_is_option_updated('berq_exclude_cdn')) {
            $berq_log->info('Updated berq_exclude_cdn');

            update_option('bwp_require_flush_cache', 1);
        }

        update_option('berq_exclude_cdn', $keywords);
    }

    if (isset($_POST['berq_exclude_urls'])) {
        $urls = sanitize_textarea_field($_POST['berq_exclude_urls']);
        $urls_array = explode("\n", $urls);

        // Add trailing slash to each URL
        $urls_array = array_map(function ($url) {
            if (!empty ($url)) {
                $url = trim($url);

                // Delete cache for this url
                // Configs::delete_page_cache_files(bwp_url_into_path($url));
                PageCache::purge_page($url);

                return $url;
            }
        }, $urls_array);

        $urls_array = array_filter($urls_array, function($item) {
            return !empty($item);
        });

        $urls_array = array_unique($urls_array);

        if (empty($urls_array)) {
            $urls_array = [];
        }

        $berqconfigs = Configs::getInstance();
        $berqconfigs->update_configs(['exclude_urls'=>$urls_array]);

        if (isset($urls_array)) {
            update_option('berq_exclude_urls', $urls_array);
        }

    }


    if (isset($_POST['berq_ignore_urls_params'])) {
        $params = preg_split("/\r\n|\n|\r/", sanitize_textarea_field(wp_unslash($_POST['berq_ignore_urls_params'])));
        update_option('berq_ignore_urls_params', array_values(array_filter(array_map('trim', $params))));
    }

    if (isset($_POST['berqwp_dynamic_params'])) {
        $params = preg_split("/\r\n|\n|\r/", sanitize_textarea_field(wp_unslash($_POST['berqwp_dynamic_params'])));
        // Parameter names only, "?orderby=price" becomes "orderby"
        $params = array_map(function ($param) {
            return preg_replace('/[^A-Za-z0-9_\-\[\]]/', '', strtok(ltrim(trim($param), '?&'), '='));
        }, $params);
        update_option('berqwp_dynamic_params', array_values(array_unique(array_filter($params))));
    }

    if (isset($_POST['berqwp_crawler_ready_field'])) {
        Configs::getInstance()->update_configs(['crawler_ready' => isset($_POST['berqwp_crawler_ready'])]);
    }

    if (isset($_POST['berq_exclude_cookies'])) {
        $cookie_ids = sanitize_textarea_field($_POST['berq_exclude_cookies']);
        // $cookie_ids_array = explode("\n", $cookie_ids);
        $cookie_ids_array = preg_split("/\r\n|\n|\r/", trim($cookie_ids));

        if (isset($cookie_ids_array) && is_array($cookie_ids_array)) {
            $berqconfigs = Configs::getInstance();
            $berqconfigs->update_configs(['exclude_cookies'=>$cookie_ids_array]);
        }

    }

    if (isset($_POST['berq_exclude_user_agents'])) {
        $user_agents = preg_split("/\r\n|\n|\r/", sanitize_textarea_field(wp_unslash($_POST['berq_exclude_user_agents'])));
        $user_agents = array_values(array_filter(array_map('trim', $user_agents)));

        $berqconfigs = Configs::getInstance();

        if ($berqconfigs->get_configs()['exclude_user_agents'] !== $user_agents) {
            $berqconfigs->update_configs(['exclude_user_agents' => $user_agents]);

            // The server's own cache rules check user agents too
            bwp_write_htaccess_rules();
        }
    }

    if (!empty($_POST['berqwp_cache_lifespan'])) {
        $cache_lifespan = (int) sanitize_textarea_field($_POST['berqwp_cache_lifespan']);

        // Sanitize
        if (!in_array($cache_lifespan, [MONTH_IN_SECONDS, WEEK_IN_SECONDS, DAY_IN_SECONDS])) {
            $cache_lifespan = MONTH_IN_SECONDS;
        }

        // Update settings
        $berqconfigs = Configs::getInstance();
        $berqconfigs->update_configs(['cache_lifespan'=>$cache_lifespan]);

    }

    // If the option is changed require flush cache
    if (bwp_is_option_updated('berq_exclude_js_css')) {
        $berq_log->info('Updated berq_exclude_js_css');
        update_option('bwp_require_flush_cache', 1);
    }

    if (isset($_POST['berq_exclude_js_css'])) {
        $urls = sanitize_textarea_field($_POST['berq_exclude_js_css']);
        $urls_array = explode("\n", $urls);

        $urls_array = array_map(function ($kw) {
            return trim($kw);
        }, $urls_array);

        $urls_array = array_filter($urls_array, function ($kw) {
            return !empty($kw);
        });

        update_option('berq_exclude_js_css', $urls_array);

    }

    // If the option is changed require flush cache
    if (bwp_is_option_updated('berq_js_optimization')) {
        $berq_log->info('Updated berq_js_optimization');
        update_option('bwp_require_flush_cache', 1);
    }

    if (!empty($_POST['berq_js_optimization'])) {
        $css_optimization = sanitize_textarea_field($_POST['berq_js_optimization']);
        update_option('berq_js_optimization', $css_optimization);
    }

    // Add-ons save their own fields here
    do_action('berqwp_save_settings');

    if (wp_doing_ajax()) {
        wp_send_json_success([
            'message' => __('Changes saved.', 'searchpro'),
            'flush' => (bool) get_option('bwp_require_flush_cache'),
            // A new mode flushes the cache, so the dashboard shows the rebuild without a reload
            'stats' => \BerqWP\Admin\App::stats(),
        ]);
    }

    global $berqNotifications;
    $berqNotifications->success('Changes have been saved.');

    $tab_id = '';
    if (!empty($_POST['bwp_current_tab_id'])) {
        $tab_id = "&tab_id=".sanitize_text_field( $_POST['bwp_current_tab_id'] );
    }


    ?>
        <script>
            location.href = '<?php echo get_admin_url() . 'admin.php?page=berqwp'.$tab_id; ?>';
        </script>
        <?php
        exit;

}
