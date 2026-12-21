<?php

namespace BerqWP\Admin;

use BerqWP\Configs;
use BerqWP\Plugin;

if (!defined('ABSPATH')) exit;

class AdminPanel {

    public static $instance = null;

    // License state read by the admin page templates
    public $is_key_verified = false;
    public $key_response = false;

    function __construct() {

        add_action('admin_enqueue_scripts', [$this, 'admin_scripts']);

        add_filter('plugin_action_links_searchpro/berqwp.php', [$this, 'plugin_settings_links']);

        add_action('in_admin_header', [$this, 'remove_admin_notices']);
        add_action('admin_init', [$this, 'redirect_old_tab']);
        add_action('admin_init', [$this, 'open_license_first']);

        // Refresh license key
        add_action('admin_post_bwp_refresh_license', [$this, 'handle_refresh_license_action']);

        add_action('admin_menu', [$this, 'register_menu']);
        
        // Save settings
        add_action('admin_init', [$this, 'save_settings']);
    
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function save_settings() {

        require_once optifer_PATH . '/admin/save-settings.php';
    }

    function register_menu() {

        $svg = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path fill-rule="evenodd" clip-rule="evenodd" d="M6.43896 0H17.561C21.1172 0 24 2.88287 24 6.43903V17.561C24 21.1171 21.1172 24 17.561 24H6.43896C2.88281 24 0 21.1171 0 17.561V6.43903C0 2.88287 2.88281 0 6.43896 0ZM15.7888 4.09753L8.59961 12.7534H12.3517L7.02441 20.4878L16.3903 11.0222L12.7814 10.3799L15.7888 4.09753Z" fill="#a7aaad"/>
            </svg>';

        $plugin_name = berqwp_plugin_name();

        add_menu_page($plugin_name, $plugin_name, 'manage_options', 'berqwp', [$this, 'admin_page'], berqwp_menu_icon('data:image/svg+xml;base64,' . base64_encode($svg)), 80);
    }

    function admin_page()
    {
        $plugin = Plugin::getInstance();
        $this->is_key_verified = $plugin->is_key_verified;
        $this->key_response = $plugin->key_response;

        // A new install finishes the onboarding first
        if (Onboarding::state() !== '' && !\BerqWP\Multisite::is_managed()) {
            require_once optifer_PATH . 'admin/app/onboarding.php';
            return;
        }

        require_once optifer_PATH . 'admin/app/page.php';
    }

    // A file of this plugin with its version in the address, see berqwp_asset_url()
    static function asset_url($file)
    {
        return berqwp_asset_url(optifer_URL . $file, optifer_PATH . $file, BERQWP_VERSION);
    }

    function admin_scripts()
    {

        // settings page specific assets
        if ( isset($_GET['page']) && in_array($_GET['page'], ['berqwp', 'berqwp-network'], true) ) {

            wp_enqueue_style('bwp-app', self::asset_url('admin/css/app.css'), [], null);
            wp_enqueue_script('bwp-app', self::asset_url('admin/js/app.js'), [], null, true);
            if (Onboarding::state() !== '') {
                wp_enqueue_script('bwp-onboarding', self::asset_url('admin/js/onboarding.js'), ['bwp-app'], null, true);
            }

            wp_localize_script('bwp-app', 'berqwpApp', [
                'save' => __('Save changes', 'searchpro'),
                'saving' => __('Saving…', 'searchpro'),
                'failed' => __('Something went wrong. Please try again.', 'searchpro'),
                'savedFlush' => __('Changes saved. Flush the cache so every page uses them.', 'searchpro'),
                'flush' => __('Flush cache', 'searchpro'),
                'confirmFlush' => sprintf(/* translators: %s: plugin name */ __('Flush the cache for every page? %s rebuilds it in the background.', 'searchpro'), berqwp_plugin_name()),
                /* translators: %s: pages per minute */
                'optimizingRate' => __('Optimizing · about %s pages a minute', 'searchpro'),
                'optimizing' => __('Optimizing', 'searchpro'),
                /* translators: %s: number of images */
                'convertingImages' => __('Converting images · %s left', 'searchpro'),
                /* translators: %s: number of images */
                'imagesLeft' => __('%s images to convert', 'searchpro'),
                'caughtUp' => __('All caught up · watching for new and updated pages', 'searchpro'),
                /* translators: 1: pages optimized, 2: all pages */
                'progress' => __('%1$s of %2$s pages optimized', 'searchpro'),
                /* translators: 1: pages optimized, 2: time like "3 min ago" */
                'allDone' => __('All %1$s pages optimized · last one %2$s', 'searchpro'),
                'nothingYet' => __('No pages optimized yet', 'searchpro'),
                'now' => __('now', 'searchpro'),
                'noPages' => __('No pages optimized yet.', 'searchpro'),
                /* translators: %s: search text */
                'noMatch' => __('No pages match "%s".', 'searchpro'),
                /* translators: 1: first row, 2: last row, 3: all rows */
                'range' => __('%1$s to %2$s of %3$s', 'searchpro'),
                'previous' => __('Previous page', 'searchpro'),
                'next' => __('Next page', 'searchpro'),
                'status' => [
                    'optimized' => __('Optimized', 'searchpro'),
                    'failed' => __('Failed', 'searchpro'),
                    'running' => __('Optimizing', 'searchpro'),
                ],
                'pickSomething' => __('Tick at least one item to clean up.', 'searchpro'),
                'cleaning' => __('Cleaning…', 'searchpro'),
                'cleanNow' => __('Clean up now', 'searchpro'),
                'lastRunNow' => __('last run just now', 'searchpro'),
                'confirmFlushAll' => __('Flush the cache on every site in the network? Each site rebuilds it in the background.', 'searchpro'),
                'cfToken' => __('Paste your Cloudflare API token first.', 'searchpro'),
                'licenseKey' => __('Enter your license key first.', 'searchpro'),
                'cfDisconnect' => sprintf(/* translators: %s: plugin name */ __('Disconnect Cloudflare? %s removes its cache rule and purges the Cloudflare cache.', 'searchpro'), berqwp_plugin_name()),
            ]);
        }

        wp_enqueue_style('bwp-global-styles', self::asset_url('admin/css/global.css'), [], null);
    }

    function plugin_settings_links($links)
    {
        $mylinks = array(
            '<a target="_blank" href="' . esc_url(\BerqWP\License::site('help-center/')) . '">' . __('Help Center', 'searchpro') . '</a>',
            '<a href="' . admin_url('admin.php?page=berqwp') . '">' . __('Settings', 'searchpro') . '</a>',
        );

        return array_merge($links, $mylinks);
    }

    /**
     * Links from 4.1.20 (docs, notices, bookmarks) point at its tabs, ?page=berqwp&tab_id=...
     */
    function redirect_old_tab()
    {
        if (($_GET['page'] ?? '') !== 'berqwp' || empty($_GET['tab_id']) || isset($_GET['view'])) {
            return;
        }

        $views = [
            'activate-license' => 'license', 'cache-management' => 'cache', 'content-delivery-network' => 'cdn',
            'css-javascript' => 'css-js', 'script-manager' => 'js-exclude', 'image-optimization' => 'media',
            'media-optimization' => 'media', 'optimization-guide' => 'dashboard', 'dashboard' => 'dashboard',
            'database' => 'database', 'debloat' => 'debloat', 'integration' => 'integration',
        ];
        $view = $views[sanitize_key(wp_unslash($_GET['tab_id']))] ?? 'dashboard';

        wp_safe_redirect(admin_url('admin.php?page=berqwp&view=' . $view));
        exit;
    }

    /**
     * With Premium installed and no license yet, the BerqWP menu opens the License page, so the
     * customer connects it right away. Once there's a key it opens the dashboard again.
     * Returns the address to go to, or '' to stay.
     */
    static function license_first_url()
    {
        if (($_GET['page'] ?? '') !== 'berqwp' || isset($_GET['view']) || !defined('BERQWP_PREMIUM_VERSION')) {
            return '';
        }

        if (\BerqWP\License::key() !== '' || !bwp_show_account() || \BerqWP\Multisite::is_managed()) {
            return '';
        }

        return admin_url('admin.php?page=berqwp&view=license');
    }

    function open_license_first()
    {
        $url = self::license_first_url();

        if ($url !== '') {
            wp_safe_redirect($url);
            exit;
        }
    }

    function remove_admin_notices()
    {

        if (current_user_can('manage_options')) {
            $screen = get_current_screen();
            if ($screen->id === 'toplevel_page_berqwp') {
                remove_all_actions('user_admin_notices');
                remove_all_actions('admin_notices');
                remove_all_actions('all_admin_notices');
            } else {
                add_action('admin_notices', function () {
                    do_action('berqwp_notices');
                }, 10);
            }
        }
    }

    function handle_refresh_license_action()
    {
        // Check if the user has the necessary nonce and the action matches
        if (current_user_can('manage_options') && isset($_GET['action']) && $_GET['action'] === 'bwp_refresh_license' && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'bwp_refresh_license_action')) {

            // $transient_key = 'berq_lic_response_cache';
            // $expire_transient_key = 'berq_lic_cache_expire';

            // berqwp_delete_network_option($transient_key);
            // berqwp_delete_network_option($expire_transient_key);

            \BerqWP\License::refresh();

            global $berqNotifications;
            $berqNotifications->success('License key successfully refreshed.');

            $redirect_url = add_query_arg('berq_refresh_license', '', wp_get_referer());

            // Redirect back to the referring page after clearing the cache
            wp_safe_redirect($redirect_url);
            exit;
        }
    }
}
