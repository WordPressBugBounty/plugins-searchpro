<?php

namespace BerqWP\Cache;

if (!defined('ABSPATH')) exit;

use BerqWP\Configs;
use BerqWP\Crawler\Detector as crawlerDetector;
use BerqWP\Cache\ReverseProxy;
use BerqWP\Cache\IgnoreParams;
use BerqWP\Optimizer\PageOptimizer;
use BerqWP\Queue\Runner;
use BerqWP\Queue\Queue;

class PageCache
{
    public static $instance = null;

    function __construct()
    {

        $this->process_migration();

        add_filter('berqwp_ignored_urls_params', [$this, 'ingore_tracking_params']);

        if (!isset($_GET['bwp_preload'])) {
            add_action('wp', [$this, 'html_cache'], 2);
        }

        // Clear page cache on update
        add_action('save_post', [$this, 'clear_cache_on_post_update'], 10, 3);

        // Clear it when a published post goes offline: unpublished, trashed or deleted
        add_action('pre_post_update', [$this, 'purge_unpublished_post'], 10, 2);
        add_action('wp_trash_post', [$this, 'purge_unpublished_post'], 10, 2);
        add_action('before_delete_post', [$this, 'purge_unpublished_post'], 10, 2);

        // // Automatic cache warmup
        // // add_action('init', [$this, 'warmup_home']);
        // add_action('berqwp_flush_all_cache', [$this, 'warmup_home']);
        // add_action('warmup_cache_quickly', 'warmup_cache_by_url');
        // add_action('bwp_warmup_sitemap', [$this, 'warmup_sitemap']);
        // add_action('berqwp_flush_all_cache', [$this, 'request_warmup_cache']);
        // add_action('berqwp_cache_warmup', [$this, 'request_warmup_cache']);

        // Delete cache files when the mode changes
        // add_action('berqwp_before_update_optimization_mode', [$this, 'delete_cache_files']);
        add_action('berqwp_on_update_optimization_mode', [$this, 'delete_cache_files']);

        // The flush actions delete the cache files first, then everything else hooked to them runs
        add_action('berqwp_flush_all_cache', [self::class, 'delete_all_files'], 1);
        add_action('berqwp_flush_page_cache', [self::class, 'delete_page_files'], 1);

        // Reverse proxy cache support
        add_action('berqwp_stored_page_cache', [$this, 'flush_reverse_proxy_cache']);
        add_action('berqwp_flush_all_cache', [ReverseProxy::class, 'flush_all']);
        add_action('berqwp_flush_page_cache', [$this, 'flush_reverse_proxy_cache']);

        // Clear cache warmup lock after storing the cache
        add_action('berqwp_stored_page_cache', 'bwp_clear_warmup_lock');

        // Log recently optimized pages
        add_action('berqwp_stored_page_cache', 'bwp_log_recently_optimized_page', 20, 1);
        add_action('berqwp_flush_all_cache',   'bwp_clear_recently_optimized_log');
        add_action('berqwp_flush_page_cache',  'bwp_remove_recently_optimized_entry', 10, 1);

        add_action('init', [$this, 'bypass_cache']);

        // add_action('init', [$this, 'bypass_cache']);

        // Flush cache when there's a new comment
        add_action('wp_set_comment_status', [$this, 'handle_new_comment'], 10, 2);

        // Flush cache when theme changes
        add_action('switch_theme', [$this, 'delete_cache_files']);

        // Request cache when a post is published
        // clear_cache_on_post_update and handle_post_status_update almost do the same thing
        // add_action( 'transition_post_status', [$this, 'handle_post_status_update'], 10, 3 );

        add_action('send_headers', [$this, 'brust_cache_for_loggedin']);

        // Purge home page when new post is published
        add_action('transition_post_status', [$this, 'purge_home'], 10, 3);

        // flush cloudflare edge cache
        add_action('berqwp_stored_page_cache', [$this, 'flush_cf_page'], 10, 2);
        add_action('berqwp_flush_page_cache', [$this, 'flush_cf_page']);
        add_action('berqwp_flush_all_cache', 'bwp_cf_flush_all');
        add_action('berqwp_on_update_sandbox_mode', 'bwp_cf_flush_all');
        add_action('berqwp_deactivate_plugin', 'bwp_cf_delete_rules');
        add_action('berqwp_activate_plugin', [$this, 'check_cf_rules']);

        // Apache htaccess cache rules (skip on LiteSpeed — remove any existing rules)
        add_action('berqwp_activate_plugin',     'bwp_write_htaccess_rules');
        add_action('berqwp_flush_all_cache',     'bwp_write_htaccess_rules');
        add_action('berqwp_flush_all_cache',     'bwp_delete_php_files_in_cache');
        add_action('berqwp_deactivate_plugin',   'bwp_remove_htaccess_rules');

        // Keep the dropin's cached permalink convention in sync with WordPress
        add_action('init', 'bwp_sync_permalink_config');
        add_action('update_option_permalink_structure', 'bwp_sync_permalink_config');
        add_action('berqwp_activate_plugin', 'bwp_sync_permalink_config');

        if (bwp_is_openlitespeed_server()) {
            add_action('berqwp_activate_plugin', 'bwp_remove_htaccess_rules');
        }

        add_action('berqwp_on_update_sandbox_mode', 'bwp_sync_htaccess_on_sandbox_change');

        // Clear queue list on cloud
        add_action('berqwp_deactivate_plugin', 'berqwp_clear_cache_queue');

        // Edit post type list custom links
        $bwp_post_types = get_option('berqwp_optimize_post_types');

        if (is_admin() && !empty($bwp_post_types)) {
            foreach ($bwp_post_types as $post_type) {
                add_filter("{$post_type}_row_actions", [$this, 'post_type_action_links'], 10, 2);
            }
        }

        // handle menu update
        add_action( 'wp_update_nav_menu', [$this, 'handle_menu_update'], 10, 2 );

        // handle customizer save
        add_action( 'customize_save', [$this, 'handle_customizer_update'] );

    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new PageCache();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function handle_customizer_update( $wp_customize ) {

        global $berq_log;
        $berq_log->info("Customizer updated");

        $this->flush_all();

    }

    function handle_menu_update( $menu_id, $menu_data = null ) {

        global $berq_log;
        $berq_log->info("Site menu updated");

        $this->flush_all();

    }

    function flush_all() {

        global $berq_log;
        $berq_log->info("Flushing everything");

        // clear cache
        $this->delete_cache_files();
    }

    function process_migration() {
        $raw_home = get_option('home');

        if (defined('WP_HOME')) {
            $raw_home = WP_HOME;
        }

        // detect migration when home changes
        if (get_option('berqwp_raw_home', $raw_home) !== $raw_home) {
            global $berq_log;
            $berq_log->info('Raw home url change detected, flushing all cache');

            if (get_option('berqwp_raw_home', $raw_home) !== null) {
                $berq_log->info('Home url change detected, flushing all cache');
            }

            // regenerate site id
            $berqconfigs = Configs::getInstance();
            $blog_id     = get_current_blog_id();
            $network_id  = function_exists('get_current_network_id') ? get_current_network_id() : 1;
            $siteurl     = get_option('siteurl');
            $site_id = md5("berqwp|$network_id|$blog_id|$siteurl");

            $berqconfigs->update_configs(['site_id' => $site_id, 'secret' => '']);


            // Flush page cache
            $this->delete_cache_files();

            update_option('berqwp_raw_home', $raw_home);
            delete_transient('berq_lic_response_cache');
            delete_transient('berqwp_lic_response_cache');
        }
    }

    function post_type_action_links($actions, $post)
    {

        $page_url = get_permalink($post->ID);
        $url = wp_nonce_url(admin_url('admin-post.php?action=berq_purge_page&uri=' . urlencode($page_url)), 'berq_purge_page_action');

        $actions['berqwp_flush_cache'] = '<a href="' . esc_url($url) . '">Flush Cache</a>';

        $url = wp_nonce_url(admin_url('admin-post.php?action=berq_request_cache&uri=' . urlencode($page_url)), 'berq_request_cache_action');

        $actions['berqwp_force_cache'] = '<a href="' . esc_url($url) . '">Force Cache</a>';

        return $actions;
    }

    function check_cf_rules()
    {
        if (!empty(get_option('berqwp_cf_creden'))) {
            $email = get_option('berqwp_cf_creden')['email'];
            $apitoken = get_option('berqwp_cf_creden')['apitoken'];
            $zoneid = get_option('berqwp_cf_creden')['zoneid'];
            $berqCloudflareAPIHandler = new Cloudflare($email, $apitoken, $zoneid);

            if ($berqCloudflareAPIHandler->verify_credentials()) {
                $berqCloudflareAPIHandler->add_rule();
                $berqCloudflareAPIHandler->purge_all_cache();
                return;
            }

            delete_option('berqwp_cf_creden');
        }
    }

    function flush_author_cache($post_id)
    {
        // Bail out on autosaves and revisions
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            return;
        if (wp_is_post_revision($post_id))
            return;

        $post = get_post($post_id);
        if (!$post)
            return;

        global $berq_log;

        // Get current author ID
        $current_author_id = $post->post_author;

        // Get original author ID before any potential changes
        $original_post = wp_get_post_revision($post_id);
        $original_author_id = $original_post ? $original_post->post_author : $current_author_id;

        // Collect all author IDs that need flushing
        $author_ids = array_unique([$current_author_id, $original_author_id]);

        foreach ($author_ids as $author_id) {
            // Skip invalid author IDs
            if (!$author_id || !get_userdata($author_id))
                continue;

            // Get author archive URL
            $author_link = get_author_posts_url($author_id);
            if (!is_wp_error($author_link) && !empty($author_link)) {
                $berq_log->info("Purging author cache: $author_link");
                self::purge_page($author_link);

                // Handle translations for multilingual author archives
                $translation_urls = apply_filters('berqwp_page_translation_urls', [], $author_link);
                if (!empty($translation_urls)) {
                    foreach ($translation_urls as $url) {
                        $berq_log->info("Purging author translation cache: $url");
                        self::purge_page($url);
                    }
                }
            }
        }
    }

    function flush_post_taxonomy_cache($post_id)
    {
        // Bail out on autosaves and revisions.
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (wp_is_post_revision($post_id)) {
            return;
        }

        $post = get_post($post_id);
        if (!$post) {
            return;
        }

        global $berq_log;

        // Get all taxonomies registered for this post type.
        $taxonomies = get_object_taxonomies($post->post_type);
        if (!empty($taxonomies)) {
            // Clear the object term cache for the post.
            clean_object_term_cache($post_id, $taxonomies);

            // Loop through each taxonomy.
            foreach ($taxonomies as $taxonomy) {

                if (!in_array($taxonomy, get_option('berqwp_optimize_taxonomies'))) {
                    continue;
                }

                // Get all terms for this post in the current taxonomy.
                $terms = get_the_terms($post_id, $taxonomy);
                if (empty($terms) || is_wp_error($terms)) {
                    continue;
                }

                foreach ($terms as $term) {
                    // Clear the term cache for the original term.
                    clean_object_term_cache($term->term_id, $taxonomy);

                    // Collect terms to purge: original term and its ancestors (if hierarchical)
                    $terms_to_purge = array($term);

                    // Check if taxonomy is hierarchical to process ancestors
                    if (is_taxonomy_hierarchical($taxonomy)) {
                        $ancestor_ids = get_ancestors($term->term_id, $taxonomy, 'taxonomy');
                        foreach ($ancestor_ids as $ancestor_id) {
                            $ancestor_term = get_term($ancestor_id, $taxonomy);
                            if ($ancestor_term && !is_wp_error($ancestor_term)) {
                                $terms_to_purge[] = $ancestor_term;
                            }
                        }
                    }

                    // Process each term (original and ancestors)
                    foreach ($terms_to_purge as $term_to_purge) {
                        $term_link = get_term_link($term_to_purge);
                        if (is_wp_error($term_link)) {
                            continue;
                        }

                        $berq_log->info("Purging cache for term $term_link");
                        self::purge_page($term_link);

                        // Handle translations
                        $translation_urls = apply_filters('berqwp_page_translation_urls', array(), $term_link);
                        if (!empty($translation_urls)) {
                            foreach ($translation_urls as $url) {
                                $berq_log->info("Purging taxonomy translation for $url");
                                self::purge_page($url);
                            }
                        }
                    }
                }
            }
        }
    }

    // $replaced is false when a page was stored for the first time, see bwp_cf_flush_page()
    function flush_cf_page($slug = '', $replaced = true)
    {
        if (empty($slug)) {
            $slug = '/';
        }
        $url = self::page_address($slug);
        bwp_cf_flush_page($url, $replaced);
    }

    function purge_home($new_status, $old_status, $post)
    {

        $can_flush_cache = apply_filters('berqwp_can_flush_home_cache_on_post_update', true);

        if (!$can_flush_cache) {
            return;
        }

        if ($new_status == 'draft' && $old_status == 'draft') {
            return;
        }

        if ($new_status == 'auto-draft') {
            return;
        }

        if ($new_status == 'trash') {
            return;
        }

        if ($new_status == 'publish' && $old_status == 'publish') {
            return;
        }

        // if ($old_status == 'new' && $new_status == 'draft') {
        //     return;
        // }

        // if statement skips when scheduled post publishes
        // with admin wp cron request
        // if (!is_admin()) {
        //     $berq_log->info('Trasition post status admin' . ' ' . $new_status);
        //     return;
        // }

        $post_types = apply_filters('berqwp_purge_home_post_types', ['post']);

        if (in_array($post->post_type, $post_types)) {
            global $berq_log;
            $berq_log->info('Purging homepage. Triggered by post type: ' . $post->post_type . ' ' . $old_status . ' ' . $new_status);
            $home_url = home_url('/');
            self::purge_page($home_url);
            warmup_cache_by_url($home_url, true);
        }

        $blog_page_id = get_option('page_for_posts');

        if ($blog_page_id) {

            $blog_url = get_permalink($blog_page_id);

            global $berq_log;
            $berq_log->info('Purging blog page: ' . $blog_url);

            self::purge_page($blog_url);
            warmup_cache_by_url($blog_url);
        }
    }

    function brust_cache_for_loggedin()
    {
        if (is_user_logged_in()) {
            // Add Vary: Cookie header to differentiate cached versions for logged-in users
            header('Vary: Accept-Encoding, Cookie');
            // header("Cache-Control: no-cache, no-store, must-revalidate");
            // header("Pragma: no-cache");
            // header("Expires: 0");
        }
    }

    function handle_post_status_update($new_status, $old_status, $post)
    {
        // Get the post types that should be optimized from BerqWP settings
        $post_types = get_option('berqwp_optimize_post_types');

        // Get the published post URL
        $post_url = get_permalink($post);

        // Only proceed if the post is being published (from any status to 'publish')
        if ('publish' === $new_status && 'publish' !== $old_status) {

            // Check if the post type is in the list of types to be optimized
            if (in_array($post->post_type, $post_types)) {

                // We need path with query parameters
                $parsed_url = parse_url($post_url);
                $path = isset($parsed_url['path']) ? $parsed_url['path'] : '';
                $query = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';
                $path_with_query = $path . $query;

                if (berqwp_is_slug_excludable($path_with_query)) {
                    return;
                }

                global $berq_log;
                $berq_log->info("Post status updated $post_url");

                if (bwp_can_optimize_page_url($post_url)) {
                    warmup_cache_by_url($post_url);
                }

                self::purge_page($post_url);

                $this->flush_post_taxonomy_cache($post->ID);
                $this->flush_author_cache($post->ID);
            }
        }
    }

    public static function delete_page_cache_files($page_url)
    {
        $cache_file = bwp_get_cache_dir() . bwp_build_cache_path($page_url) . '/index.html.gz';

        if (file_exists($cache_file)) {
            unlink($cache_file);
        }
    }

    // True while purge_page() fires berqwp_flush_page_cache, it deletes the file itself
    private static $purging = false;

    // The full address of the page being purged or stored, see page_address()
    private static $page_url = null;

    /**
     * Fires a page's action, berqwp_flush_page_cache or berqwp_stored_page_cache, and
     * remembers the page's full address while it runs.
     */
    public static function do_page_action($page_url, $action, ...$args)
    {
        $previous = self::$page_url;
        self::$page_url = $page_url;
        do_action($action, ...$args);
        self::$page_url = $previous;
    }

    /**
     * The full address of the page a flush or stored action is about. The actions only pass its
     * path, and home_url() adds the current language with WPML and Polylang: a French page
     * purged during a Spanish request became /es/fr/. When other code fires the action itself,
     * the path is all there is.
     */
    public static function page_address($slug = '/')
    {
        if (self::$page_url === null) {
            return home_url($slug ?: '/');
        }

        // Behind a proxy a request can look like http, caches know the page by the site's scheme
        return preg_replace('#^https?(?=://)#i', wp_parse_url(home_url('/'), PHP_URL_SCHEME), self::$page_url);
    }

    /**
     * The first thing on berqwp_flush_page_cache, so a plugin firing the action itself
     * flushes the page too, as the Cache API docs say. $slug is the page's path, like /about-us/.
     */
    public static function delete_page_files($slug)
    {
        if (!self::$purging) {
            self::delete_page_cache_files(home_url(strtolower($slug)));
        }
    }

    public static function purge_page($page_url)
    {

        $page_url = strtolower($page_url);

        // $page_path = bwp_intersect_str(home_url(), $page_path);
        $slug = bwp_url_into_path($page_url);

        self::delete_page_cache_files($page_url);

        // Purges it at Cloudflare and other caches in front of the site (flush_cf_page). The file
        // is gone, delete_page_files() is skipped: it would build the address from the path,
        // which loses a translation's own domain.
        self::$purging = true;
        self::do_page_action($page_url, 'berqwp_flush_page_cache', $slug);
        self::$purging = false;
    }

    function handle_new_comment($comment_id, $comment_status)
    {
        if ($comment_status === 'approve') {
            $comment = get_comment($comment_id);
            $post_id = $comment->comment_post_ID;
            $post_url = get_permalink($post_id);

            self::purge_page($post_url);

            global $berq_log;
            $berq_log->info("New comment added, deleting cache for $post_url");
        }
    }

    function bypass_cache()
    {
        if (
            isset($_GET['nocache'])
            || isset($_GET['bwp_preload'])
            // || isset($_GET['creating_cache'])
            || crawlerDetector::is_crawler() ||
            (get_option('berqwp_enable_sandbox') == 1 && !isset($_GET['berqwp']) && !is_admin() && !isset($_POST))
        ) {

            add_filter('berqwp_bypass_cache', function () {
                return true;
            });

            // if (ReverseProxy::is_reverse_proxy_cache_enabled()) {
            ReverseProxy::bypass();
            // }

        }
    }

    function flush_reverse_proxy_cache($slug = '/.*')
    {

        if (empty($slug)) {
            $slug = '/';
        }

        // if ($slug == '/') {
        //     $slug = '';
        // }

        $page_url = self::page_address($slug);
        $host = !empty($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
        ReverseProxy::purge_cache($page_url);
    }

    function ingore_tracking_params($tracking_params)
    {
        $tracking_params = array_merge($tracking_params, IgnoreParams::$query_params);
        return $tracking_params;
    }

    function clear_cache_on_post_update($post_id, $post, $update)
    {

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // if (!$update) {
        //     return;
        // }

        $can_flush_cache = apply_filters('berqwp_can_flush_cache_on_post_update', true);

        if (!$can_flush_cache) {
            return;
        }

        // If this is just a revision, don't run the function.
        if (wp_is_post_revision($post_id)) {
            return;
        }

        // prevents scheduled post public 
        // via wp cron
        // if (!is_admin()) {
        //     return;
        // }

        $post_type = get_post_type($post_id);
        $post_url = get_permalink($post_id);

        // We need path with query parameters
        $parsed_url = parse_url($post_url);
        $path = isset($parsed_url['path']) ? $parsed_url['path'] : '';
        $query = isset($parsed_url['query']) ? '?' . $parsed_url['query'] : '';
        $path_with_query = $path . $query;

        if (berqwp_is_slug_excludable($path_with_query)) {
            return;
        }

        // Potentially cachable post types
        $cachable_post_type_names = get_post_types(array(
            'public' => true,
        ), 'names');
        unset($cachable_post_type_names['attachment']);

        if (!in_array($post_type, $cachable_post_type_names)) {
            return;
        }

        global $berq_log;
        $berq_log->info("Post updated [Post type - $post_type]: $post_url $post->post_status");

        self::purge_page($post_url);

        if (bwp_can_optimize_page_url($post_url)) {
            warmup_cache_by_url($post_url);
        }

        $translation_urls = apply_filters('berqwp_page_translation_urls', [], $post_url, $post_id);

        if (!empty($translation_urls)) {
            foreach ($translation_urls as $url) {

                $berq_log->info("Purging translation for $post_url");
                self::purge_page($url);
                warmup_cache_by_url($url);
            }
        }

        $this->flush_post_taxonomy_cache($post_id);
        $this->flush_author_cache($post_id);
    }

    /**
     * A published post going offline: unpublished, made private, trashed or deleted.
     * By save_post its address is already ?page_id=, so clear_cache_on_post_update can't
     * find the cached page. This runs just before, while the post still has its address.
     * $data is the post's new data on pre_post_update, something else on the other hooks.
     */
    function purge_unpublished_post($post_id, $data = null)
    {
        $post = get_post($post_id);

        if (!$post || $post->post_status !== 'publish' || $post->post_type === 'attachment' || !is_post_type_viewable($post->post_type)) {
            return;
        }

        // Still published after the update, save_post handles it. Trashing is handled on
        // wp_trash_post, by pre_post_update the address already ends in __trashed.
        if (is_array($data) && in_array($data['post_status'] ?? '', ['publish', 'trash'], true)) {
            return;
        }

        if (!apply_filters('berqwp_can_flush_cache_on_post_update', true)) {
            return;
        }

        $post_url = get_permalink($post);

        global $berq_log;
        $berq_log->info("Post going offline [Post type - $post->post_type]: $post_url");

        self::purge_page($post_url);

        foreach (apply_filters('berqwp_page_translation_urls', [], $post_url, $post_id) as $url) {
            self::purge_page($url);
        }

        $this->flush_post_taxonomy_cache($post_id);
        $this->flush_author_cache($post_id);
    }

    function flush_cdn()
    {
        $parsed_url = wp_parse_url(home_url());
        $domain = $parsed_url['host'];

        // The same request 4.1.20 sent. The license key goes over HTTPS, so the certificate is checked.
        $args = [
            'timeout' => 30,
            'body' => ['flush_cdn' => $domain, 'license_key' => berqwp_get_license_key()]
        ];

        wp_remote_post('https://boost.berqwp.com/photon/', $args);

        // Flush cache
        $this->delete_cache_files();

        // clear local static files

        $dir = optifer_cache . '/static/';

        if (! is_dir($dir)) {
            return;
        }

        $files = glob(rtrim($dir, '/') . '/*');

        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        update_option('berqwp_uploaded_assets', [], false);

        do_action('berqwp_purge_cdn');
    }

    // True while a flush covers every site of a network, read by delete_all_files()
    private static $flush_all_sites = false;

    function delete_cache_files($flush_all_sites = false)
    {
        // delete_all_files() runs first on this action and deletes the files. That way a plugin
        // firing the action itself flushes too, as the Cache API docs say.
        self::$flush_all_sites = $flush_all_sites;
        do_action('berqwp_flush_all_cache');
        self::$flush_all_sites = false;
    }

    static function delete_all_files()
    {
        $flush_all_sites = self::$flush_all_sites;

        global $berq_log;
        $berq_log->info("Flushing all cache.");

        // Define the cache directory
        $cache_directory = bwp_get_cache_dir();

        if (is_multisite() && $flush_all_sites) {
            $cache_directory = optifer_cache . '/html/';
        }

        // Delete all cache files within the directory
        berqwp_unlink_recursive($cache_directory);

        // Delete external CSS cache
        $external_cache_dir = optifer_cache . 'external/';
        if (is_dir($external_cache_dir)) {
            berqwp_unlink_recursive($external_cache_dir);
        }

        delete_transient('berqwp_warmup_running');
        delete_transient('cache_warmup_in_progress');
        delete_transient('berqwp_doing_cache_warmup');

        // Every page is built again, so old failures go too. Each site has its own queue.
        if (is_multisite() && $flush_all_sites) {
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $blog_id) {
                switch_to_blog($blog_id);
                Queue::reset_after_flush(Runner::LOCK_TIMEOUT);
                restore_current_blog();
            }
        } else {
            Queue::reset_after_flush(Runner::LOCK_TIMEOUT);
        }

        // Remove require cache warning
        update_option('bwp_require_flush_cache', 0);
    }

    /**
     * Is $url on a host and port this site answers on? Its home and site address, the
     * language domains of WPML and Polylang (they change home_url() for the visited
     * language) and translation addresses. With or without www.
     */
    static function is_own_address($url) {
        $address = function ($url) {
            $parts = wp_parse_url((string) $url);
            if (empty($parts['host'])) {
                return '';
            }
            $port = $parts['port'] ?? '';
            if (($port === 80 && ($parts['scheme'] ?? '') === 'http') || ($port === 443 && ($parts['scheme'] ?? '') === 'https')) {
                $port = '';
            }

            return preg_replace('/^www\./', '', strtolower($parts['host'])) . ($port !== '' ? ':' . $port : '');
        };

        $own = array_merge(
            [home_url('/'), site_url('/'), get_option('home'), berqwp_home_url()],
            (array) apply_filters('berqwp_page_translation_urls', [], home_url('/'))
        );

        $wanted = $address($url);

        foreach ($own as $own_url) {
            if ($wanted !== '' && $address($own_url) === $wanted) {
                return true;
            }
        }

        return false;
    }

    /**
     * An admin looking at the optimized pages in sandbox mode, with ?berqwp. They get the
     * cached page visitors would get, without the admin bar. Visitors still get pages
     * without optimization, see bypass_cache().
     */
    static function is_sandbox_preview() {
        return get_option('berqwp_enable_sandbox') == 1
            && isset($_GET['berqwp'])
            && is_user_logged_in()
            && current_user_can('manage_options');
    }

    static function should_cache() {
        return self::not_cached_reason() === '';
    }

    /**
     * Why this request isn't cached, or '' when it is. The queue writes it to the log when a
     * page it requested wasn't stored.
     */
    static function not_cached_reason() {
        // Logged-in users get the real page, except an admin's sandbox preview. Only GET requests.
        if (is_user_logged_in() && !self::is_sandbox_preview()) {
            return 'a user is logged in';
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            return 'not a GET request';
        }

        if (isset($_GET['creating_cache'])) {
            return 'creating_cache is in the address';
        }

        if (is_admin()) {
            return 'an admin page';
        }

        if (is_preview()) {
            return 'a preview';
        }

        if (is_404()) {
            return 'WordPress treats it as not found (404)';
        }

        if (is_search()) {
            return 'a search page';
        }

        if ((defined('DOING_CRON') && DOING_CRON) || (defined('DOING_AJAX') && DOING_AJAX) || (defined('REST_REQUEST') && REST_REQUEST)) {
            return 'a cron, AJAX or REST request';
        }

        if (php_sapi_name() === 'cli' || defined('WP_CLI')) {
            return 'a command line request';
        }

        if (!bwp_is_webpage()) {
            return 'its Content-Type isn\'t text/html';
        }

        if (!bwp_pass_cookie_requirement()) {
            return 'a cookie excluded from caching is set';
        }

        if (!bwp_pass_user_agent_requirement()) {
            return 'its user agent is excluded from caching';
        }

        if (apply_filters('berqwp_bypass_cache', false)) {
            return 'the berqwp_bypass_cache filter skips it, set by an integration or another plugin';
        }

        return '';
    }

    static function get_page_url() {
        $page_url = bwp_get_request_url();

        // For sitemaps
        if (strpos($page_url, '.xml') !== false || strpos($page_url, '.xsl') !== false) {
            return;
        }

        // Return if page is excluded from cache
        $current_page_url = bwp_get_request_url();

        if (strpos($current_page_url, '?') !== false) {
            $current_page_url = explode('?', $current_page_url)[0];
        }

        if (berqwp_is_page_url_excluded($current_page_url)) {
            return;
        }

        // Remove ignored params from the slug
        // $slug = berqwp_remove_ignore_params($slug_uri);
        $page_url = berqwp_remove_ignore_params($page_url);

        if (get_option('berqwp_enable_sandbox') == 1 && isset($_GET['berqwp'])) {
            $page_url = explode('?berqwp', $page_url)[0];
        } elseif (get_option('berqwp_enable_sandbox') == 1 && !isset($_GET['creating_cache'])) {
            return false;
        }

        if (berqwp_is_slug_excludable($page_url)) {
            return false;
        }

        return $page_url;
    }

    // A cached page can be kept by browsers and CDNs, an admin's sandbox preview can't
    static function hit_cache_headers($page_url) {
        if (self::is_sandbox_preview()) {
            header('Cache-Control: private, no-store', true);
            header('CDN-Cache-Control: no-store', true);
            return;
        }

        header('Cache-Control: public, max-age=600, s-maxage=2592000, stale-while-revalidate=86400', true);
        header('cdn-cache-control: max-age=2592000');
        header('Cache-Tag: ' . wp_parse_url(home_url())['host'] . ',' . bwp_page_cache_tag($page_url));
    }

    static function miss_cache_headers() {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true);
        header('CDN-Cache-Control: no-store', true);     // Cloudflare
        header('Surrogate-Control: no-store', true);      // Varnish
        header('X-Accel-Expires: 0', true);               // Nginx FastCGI
        header("X-BerqWP-Cache: MISS");
    }

    function html_cache()
    {
        // The network admin turned BerqWP off for this site
        if (!empty(Configs::getInstance()->get_configs()['disabled'])) {
            self::miss_cache_headers();
            return;
        }

        // Bypass cache for Photon
        if (!empty($_COOKIE['berqwpnocache'])) {
            self::miss_cache_headers();
            return;
        }

        if (!self::should_cache()) {
            self::miss_cache_headers();
            return;
        }

        // Started by the queue, optimize this page instead of serving its cache.
        // The queue's requests are logged out, a logged-in page is never stored.
        $worker_url = is_user_logged_in() ? false : Runner::getInstance()->worker_url();

        if ($worker_url) {
            self::miss_cache_headers();
            self::optimize_page($worker_url);
            return;
        }

        $page_url = self::get_page_url();

        if (empty($page_url)) {
            self::miss_cache_headers();
            return;
        }

        // Only parameters listed under Dynamic Caching get their own cached copy
        if (!bwp_query_is_cacheable($page_url, get_option('berqwp_dynamic_params', []))) {
            self::miss_cache_headers();
            return;
        }


        // Redirect non-canonical URLs (wrong trailing slash) the same way WordPress would,
        // before ever touching the cache — works for both trailing-slash and non-trailing-slash
        // permalink structures.
        $canonical_url = bwp_canonicalize_page_url($page_url);
        if ($canonical_url !== $page_url) {
            wp_safe_redirect($canonical_url, 301);
            exit();
        }

        if (is_singular()) {
            $post_type = get_post_type();

            if (empty($post_type) || !in_array($post_type, get_option('berqwp_optimize_post_types'))) {
                self::miss_cache_headers();
                return;
            }
        } elseif (is_archive()) {
            $queried_object = get_queried_object();

            if ($queried_object instanceof \WP_Term && !empty($queried_object->taxonomy)) {
                $current_taxonomy = $queried_object->taxonomy;

                if (!in_array($current_taxonomy, get_option('berqwp_optimize_taxonomies'))) {
                    self::miss_cache_headers();
                    return;
                }
            }
        }


        $status_code = http_response_code();

        if ($status_code !== 200) {
            self::miss_cache_headers();
            return;
        }

        $berqconfigs = Configs::getInstance();
        $configs = $berqconfigs->get_configs();
        $cache_key = md5($page_url);
        $cache_directory = bwp_get_cache_dir();

        $cache_file = $cache_directory . bwp_build_cache_path($page_url) . '/index.html.gz';
        $cache_max_life = file_exists($cache_file) ? @filemtime($cache_file) + $configs['cache_lifespan'] : null;

        if (file_exists($cache_file) && $cache_max_life > time()) {
            header_remove('Content-Encoding');

            $lastModified = filemtime($cache_file);
            $etag = md5_file($cache_file);
            header('ETag: ' . $etag);
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
            header('X-File-Size: ' . filesize($cache_file), true);
            header('Content-Type: text/html; charset=utf-8');
            header("X-served: WP Hook");
            header('Vary: Accept-Encoding, Cookie');
            header("X-BerqWP-Cache: HIT");

            if ((isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $lastModified) || (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag)) {
                // The client's cache is still valid based on Last-Modified, respond with a 304 Not Modified
                header('HTTP/1.1 304 Not Modified');
                // header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
                // header("Expires: 0");
                // header('Cache-Control: no-cache, must-revalidate');

                self::hit_cache_headers($page_url);

                exit();
            }

            // Prevent PHP/Apache from re-compressing the already-gzipped cache file
            if (ini_get('zlib.output_compression')) {
                ini_set('zlib.output_compression', 'Off');
            }

            while (ob_get_level()) {
                ob_end_clean();
            }

            self::hit_cache_headers($page_url);
            // header("Content-Security-Policy: script-src 'self' blob: 'unsafe-inline'");
            header('Content-Encoding: gzip', true);
            header('Content-Length: ' . filesize($cache_file), true);
            readfile($cache_file);
            exit();
        }

        self::miss_cache_headers();

        // The address comes from the request's Host header. The queue requests it from the
        // server, so another host would have the server request any address an attacker sends.
        if (!self::is_own_address($page_url)) {
            return;
        }

        self::purge_page($page_url);

        // A visitor asked for this page, every visit moves it up the queue
        Runner::getInstance()->add($page_url, $page_url === bwp_admin_home_url('/') ? 1 : 10, true);

        return;
    }

    /**
     * Optimizes the current request's output and stores it as the page cache.
     */
    static function optimize_page($page_url)
    {
        try {

            $berqPageOptimizer = new PageOptimizer();
            $berqPageOptimizer->set_slug(bwp_url_into_path($page_url));
            $berqPageOptimizer->set_page($page_url);
            // Started now, not on template_redirect, so a page a plugin prints there and stops
            // (pages that skip the theme, landing page builders) is captured and optimized too
            $berqPageOptimizer->buffer_start();
            unset($berqPageOptimizer);

        } catch (\Throwable $e) {
            global $berq_log;
            $berq_log->error($e->getMessage());
        }
    }

}

$cache = PageCache::getInstance();
