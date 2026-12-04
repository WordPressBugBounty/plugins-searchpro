<?php

namespace BerqWP;

if (!defined('ABSPATH')) exit;

class Multisite
{

    public static $instance = null;

    function __construct()
    {
        if (function_exists('is_multisite') && is_multisite()) {
            add_action('wp_initialize_site', [$this, 'on_new_site_created'], 10, 1);
            add_action('wp_delete_site', [$this, 'regenerate_blog_map']);
            add_action('berqwp_activate_plugin', [$this, 'regenerate_blog_map']);
            // After BerqWP Premium has saved its own settings
            add_action('berqwp_save_settings', [$this, 'share_after_save'], 100);
        }
    }

    // State that belongs to each site, never copied between sites
    const OWN_OPTIONS = [
        'berqwp_recently_optimized', 'berqwp_queue_lock', 'berqwp_cf_creden', 'berqwp_cf_rule_version', 'berqwp_db_optimize_last_run',
        'bwp_require_flush_cache', 'berqwp_purged_customer_pages', 'berqwp_license_cache', 'berqwp_license', 'berqwp_license_key',
    ];

    // Config.json settings that are copied. The rest (site ID, URLs) belong to each site.
    const SHARED_CONFIGS = ['exclude_cookies', 'exclude_user_agents', 'exclude_urls', 'cache_lifespan', 'crawler_ready'];

    /**
     * "shared": the network admin sets everything, sites follow the main site.
     * "own": each site manages its own settings.
     */
    static function mode()
    {
        return get_site_option('berqwp_network_mode', 'own') === 'shared' ? 'shared' : 'own';
    }

    /**
     * True on a site whose settings come from the network admin.
     */
    static function is_managed()
    {
        return is_multisite() && self::mode() === 'shared' && !is_main_site();
    }

    /**
     * Another site's config.json. The shared Configs instance keeps the current
     * site's file, so it's read fresh inside switch_to_blog().
     */
    static function site_configs($blog_id, $update = null)
    {
        switch_to_blog($blog_id);
        $configs = new Configs();
        if ($update !== null) {
            $configs->update_configs($update);
        }
        $values = $configs->get_configs();
        restore_current_blog();

        // Back to the current site's config
        new Configs();

        return $values;
    }

    static function site_enabled($blog_id)
    {
        return empty(self::site_configs($blog_id)['disabled']);
    }

    /**
     * Turns BerqWP on or off for one site. Off means no cache and no optimization there.
     */
    static function set_site_enabled($blog_id, $enabled)
    {
        self::site_configs($blog_id, ['disabled' => !$enabled]);

        if (!$enabled) {
            switch_to_blog($blog_id);
            \BerqWP\Cache\PageCache::getInstance()->delete_cache_files();
            \BerqWP\Queue\Queue::clear();
            restore_current_blog();
        }
    }

    /**
     * Copies the main site's settings to every other site, or to one site.
     */
    static function share_settings($only_blog_id = null)
    {
        global $wpdb;

        $main = get_main_site_id();
        switch_to_blog($main);
        $rows = $wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE (option_name LIKE 'berq%' OR option_name LIKE 'bwp\\_%') AND option_name NOT LIKE '%transient%'", ARRAY_A);
        restore_current_blog();

        $options = [];
        foreach ($rows as $row) {
            if (!in_array($row['option_name'], self::OWN_OPTIONS, true)) {
                $options[$row['option_name']] = maybe_unserialize($row['option_value']);
            }
        }

        $configs = array_intersect_key(self::site_configs($main), array_flip(self::SHARED_CONFIGS));
        $sites = $only_blog_id ? [$only_blog_id] : get_sites(['fields' => 'ids', 'number' => 0, 'site__not_in' => [$main]]);

        foreach ($sites as $blog_id) {
            switch_to_blog($blog_id);
            foreach ($options as $name => $value) {
                update_option($name, $value);
            }
            update_option('bwp_require_flush_cache', 1);
            restore_current_blog();

            self::site_configs($blog_id, $configs);
        }
    }

    function share_after_save()
    {
        if (self::mode() === 'shared' && is_main_site()) {
            self::share_settings();
        }
    }

    /**
     * Every site with its name, address, cached pages and whether BerqWP is on.
     */
    static function sites()
    {
        $rows = [];

        foreach (get_sites(['number' => 0]) as $site) {
            switch_to_blog($site->blog_id);
            $rows[] = [
                'id' => (int) $site->blog_id,
                'name' => get_bloginfo('name'),
                'url' => untrailingslashit(preg_replace('#^https?://#', '', home_url())),
                'pages' => bwp_cached_pages_count(),
                'admin' => admin_url('admin.php?page=berqwp'),
            ];
            restore_current_blog();
        }

        foreach ($rows as &$row) {
            $row['enabled'] = self::site_enabled($row['id']);
        }

        return $rows;
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function regenerate_blog_map()
    {
        if (!function_exists('is_multisite') || !is_multisite()) {
            return;
        }

        $sites = get_sites(['fields' => 'ids', 'number' => 0]);
        $map = [
            'subdomains' => [],
            'subdirs' => [],
        ];

        $is_subdomain = defined('SUBDOMAIN_INSTALL') && SUBDOMAIN_INSTALL;

        foreach ($sites as $site_id) {
            $site = get_site($site_id);
            if (!$site) continue;

            if ($is_subdomain) {
                $map['subdomains'][strtolower($site->domain)] = (int) $site_id;
            } else {
                $path = rtrim($site->path, '/') . '/';
                if ($path !== '/') {
                    $map['subdirs'][$path] = (int) $site_id;
                }
            }
        }

        $map_file = WP_CONTENT_DIR . '/cache/berqwp/blog-map.json';
        $map_dir = dirname($map_file);
        if (!is_dir($map_dir)) {
            wp_mkdir_p($map_dir);
        }
        file_put_contents($map_file, json_encode($map, JSON_PRETTY_PRINT));
    }

    function on_new_site_created($new_site)
    {
        if (function_exists('is_plugin_active_for_network') && is_plugin_active_for_network('searchpro/berqwp.php')) {
            switch_to_blog($new_site->blog_id);
            berqwp_activate_single_site();
            restore_current_blog();

            // New sites follow the network settings right away
            if (self::mode() === 'shared') {
                self::share_settings($new_site->blog_id);
            }
        }
        $this->regenerate_blog_map();
    }
}
