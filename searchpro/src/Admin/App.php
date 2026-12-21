<?php

namespace BerqWP\Admin;

if (!defined('ABSPATH')) exit;

use BerqWP\Cache\Cloudflare;
use BerqWP\Cache\PageCache;
use BerqWP\Queue\Queue;

/**
 * AJAX actions behind the settings app: saving, cache actions and the live dashboard.
 */
class App
{
    const NONCE = 'berqwp_app';

    public static $instance = null;

    static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    function __construct()
    {
        add_action('wp_ajax_berqwp_save_settings', [$this, 'save_settings']);
        add_action('wp_ajax_berqwp_app_stats', [$this, 'ajax_stats']);
        add_action('wp_ajax_berqwp_app_recent', [$this, 'ajax_recent']);
        add_action('wp_ajax_berqwp_app_flush', [$this, 'ajax_flush']);
        add_action('wp_ajax_berqwp_app_warmup', [$this, 'ajax_warmup']);
        add_action('wp_ajax_berqwp_app_retry', [$this, 'ajax_retry']);
        add_action('wp_ajax_berqwp_app_cf_connect', [$this, 'ajax_cf_connect']);
        add_action('wp_ajax_berqwp_app_license_activate', [$this, 'ajax_license_activate']);
        add_action('wp_ajax_berqwp_app_license_deactivate', [$this, 'ajax_license_deactivate']);
        add_action('wp_ajax_berqwp_app_license_refresh', [$this, 'ajax_license_refresh']);
        add_action('wp_ajax_berqwp_app_page_cdn_disconnect', [$this, 'ajax_page_cdn_disconnect']);
        add_action('wp_ajax_berqwp_network_mode', [$this, 'ajax_network_mode']);
        add_action('wp_ajax_berqwp_network_site', [$this, 'ajax_network_site']);
        add_action('wp_ajax_berqwp_network_flush', [$this, 'ajax_network_flush']);
        add_action('wp_ajax_berqwp_app_cf_disconnect', [$this, 'ajax_cf_disconnect']);
        add_action('wp_ajax_berqwp_app_cf_purge', [$this, 'ajax_cf_purge']);
    }

    private function verify()
    {
        check_ajax_referer(self::NONCE, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('You are not allowed to do this.', 'searchpro')], 403);
        }
    }

    /**
     * The whole settings form is posted, every page at once, so unticked
     * switches on other pages keep their real value.
     */
    function save_settings()
    {
        $this->verify();

        if (\BerqWP\Multisite::is_managed()) {
            wp_send_json_error(['message' => sprintf(/* translators: %s: plugin name */ __('Your network admin manages %s settings for every site.', 'searchpro'), berqwp_plugin_name())]);
        }
        $_POST['berqwp_save_nonce'] = wp_create_nonce('berqwp_save_settings');
        require_once optifer_PATH . 'admin/app/ui.php';

        require optifer_PATH . 'admin/save-settings.php';
    }

    /**
     * Change the license. On a network every site shares one license, so only a network admin
     * changes it. A site's own admin could otherwise turn Premium off for every site.
     */
    static function can_change_license()
    {
        return current_user_can('manage_options') && (!is_multisite() || current_user_can('manage_network_options'));
    }

    private function verify_license()
    {
        $this->verify();

        if (!self::can_change_license()) {
            wp_send_json_error(['message' => __('Your network admin manages the license for every site.', 'searchpro')], 403);
        }
    }

    private function verify_network()
    {
        check_ajax_referer(self::NONCE, 'nonce');

        if (!is_multisite() || !current_user_can('manage_network_options')) {
            wp_send_json_error(['message' => __('You are not allowed to do this.', 'searchpro')], 403);
        }
    }

    function ajax_network_mode()
    {
        $this->verify_network();
        $mode = ($_POST['mode'] ?? '') === 'shared' ? 'shared' : 'own';
        update_site_option('berqwp_network_mode', $mode);

        if ($mode === 'shared') {
            \BerqWP\Multisite::share_settings();
            wp_send_json_success(['message' => __('Every site now uses the main site\'s settings.', 'searchpro')]);
        }

        wp_send_json_success(['message' => __('Each site manages its own settings now.', 'searchpro')]);
    }

    function ajax_network_site()
    {
        $this->verify_network();
        $blog_id = (int) ($_POST['site'] ?? 0);

        if (!get_site($blog_id)) {
            wp_send_json_error(['message' => __('That site doesn\'t exist.', 'searchpro')]);
        }

        $enabled = !empty($_POST['enabled']);
        \BerqWP\Multisite::set_site_enabled($blog_id, $enabled);

        wp_send_json_success(['message' => $enabled ? sprintf(/* translators: %s: plugin name */ __('%s is on for this site.', 'searchpro'), berqwp_plugin_name()) : sprintf(/* translators: %s: plugin name */ __('%s is off for this site. Its cache was cleared.', 'searchpro'), berqwp_plugin_name())]);
    }

    function ajax_network_flush()
    {
        $this->verify_network();
        PageCache::getInstance()->delete_cache_files(true);

        wp_send_json_success(['message' => __('Cache flushed for every site.', 'searchpro')]);
    }

    function ajax_stats()
    {
        $this->verify();
        wp_send_json_success(self::stats());
    }

    function ajax_flush()
    {
        $this->verify();

        // Every site only for a network admin, a site's own admin flushes their site
        PageCache::getInstance()->delete_cache_files(AdminBar::can_flush_network());

        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }

        wp_send_json_success(['message' => sprintf(/* translators: %s: plugin name */ __('Cache flushed. %s is rebuilding it in the background.', 'searchpro'), berqwp_plugin_name()), 'stats' => self::stats()]);
    }

    function ajax_warmup()
    {
        $this->verify();
        do_action('berqwp_cache_warmup');

        wp_send_json_success(['message' => __('Warmup started. Pages are optimized one by one in the background.', 'searchpro'), 'stats' => self::stats()]);
    }

    function ajax_retry()
    {
        $this->verify();
        $count = Queue::retry_failed();
        \BerqWP\Queue\Runner::dispatch();

        wp_send_json_success(['message' => sprintf(_n('%d page goes back in the queue.', '%d pages go back in the queue.', $count, 'searchpro'), $count), 'stats' => self::stats()]);
    }

    /**
     * Registers this site on a license key. The page reloads after, so the premium
     * settings that come with it show up.
     */
    function ajax_license_activate()
    {
        $this->verify_license();

        $key = sanitize_text_field(wp_unslash($_POST['key'] ?? ''));
        if ($key === '') {
            wp_send_json_error(['message' => __('Enter your license key.', 'searchpro')]);
        }

        $answer = \BerqWP\License::activate($key);

        if (is_wp_error($answer)) {
            wp_send_json_error(['message' => $answer->get_error_message()]);
        }

        if (empty($answer['success'])) {
            wp_send_json_error(['message' => $answer['message'] ?? __('This license key can’t be used on this site.', 'searchpro')]);
        }

        // Pages are built again with the premium optimizations
        update_option('bwp_require_flush_cache', 1);

        wp_send_json_success(['message' => sprintf(/* translators: %s: plugin name */ __('License activated. %s is on.', 'searchpro'), berqwp_premium_name()), 'reload' => true]);
    }

    /**
     * Asks berqwp.com for the license now, instead of waiting for the daily check.
     * After a renewal, an upgrade or a site removed in the account.
     */
    function ajax_license_refresh()
    {
        $this->verify_license();

        $was_valid = \BerqWP\License::is_valid();
        $answer = \BerqWP\License::refresh();

        if ($answer === null) {
            wp_send_json_error(['message' => __('Enter your license key first.', 'searchpro')]);
        }

        if (is_wp_error($answer)) {
            wp_send_json_error(['message' => sprintf(/* translators: %s: plugin name */ __('%s couldn’t reach its license server. Try again in a moment.', 'searchpro'), berqwp_plugin_name())]);
        }

        // Premium turned on or off, so pages are built again
        if (\BerqWP\License::is_valid() !== $was_valid) {
            update_option('bwp_require_flush_cache', 1);
        }

        wp_send_json_success(['message' => __('License details are up to date.', 'searchpro'), 'reload' => true]);
    }

    // Disconnects Page CDN, the License page then shows the DNS records to put back
    function ajax_page_cdn_disconnect()
    {
        $this->verify();

        $answer = \BerqWP\Integration\Service\PageCdn::disconnect();

        if (is_wp_error($answer)) {
            wp_send_json_error(['message' => $answer->get_error_message()]);
        }

        wp_send_json_success(['message' => __('Page CDN is disconnecting. Your site keeps loading while you change your DNS.', 'searchpro'), 'reload' => true]);
    }

    /**
     * Frees this site's slot on the license, so the key can be used on another site.
     */
    function ajax_license_deactivate()
    {
        $this->verify_license();

        \BerqWP\License::deactivate();
        update_option('bwp_require_flush_cache', 1);

        wp_send_json_success(['message' => __('License deactivated on this site.', 'searchpro'), 'reload' => true]);
    }

    /**
     * Connects Cloudflare with an API token. Without a zone it returns the token's
     * zones, the site's own domain is picked when it's one of them.
     */
    function ajax_cf_connect()
    {
        $this->verify();

        $saved = get_option('berqwp_cf_creden');
        $token = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
        // Switching zones reuses the saved token
        if ($token === '' && !empty($saved['apitoken']) && empty($saved['email'])) {
            $token = $saved['apitoken'];
        }

        $zones = $token !== '' ? Cloudflare::zones($token) : false;
        if (empty($zones)) {
            wp_send_json_error(['message' => __('Cloudflare didn\'t accept this token, or it can\'t read any zone. Check its permissions and try again.', 'searchpro')]);
        }

        $zone = sanitize_text_field(wp_unslash($_POST['zone'] ?? ''));
        if ($zone === '' || !isset($zones[$zone])) {
            $host = wp_parse_url(home_url(), PHP_URL_HOST);
            foreach ($zones as $id => [$name]) {
                if ($host === $name || substr($host, -strlen('.' . $name)) === '.' . $name) {
                    $zone = $id;
                }
            }
        }

        if ($zone === '' || !isset($zones[$zone])) {
            wp_send_json_error(['message' => __('None of this token\'s zones match your site\'s domain. Give the token access to your site\'s zone.', 'searchpro')]);
        }

        // Moving to another zone takes BerqWP's rule out of the old one
        if (!empty($saved['zoneid']) && $saved['zoneid'] !== $zone) {
            (new Cloudflare($saved['email'] ?? '', $saved['apitoken'], $saved['zoneid']))->delete_rule_by_description('BerqWP cache rules');
        }

        $cloudflare = new Cloudflare('', $token, $zone);
        $rules = $cloudflare->update_cache_rules();
        if (empty($rules['success'])) {
            wp_send_json_error(['message' => sprintf(/* translators: %s: plugin name */ __('%s couldn\'t add its cache rule. Make sure the token can edit cache rules.', 'searchpro'), berqwp_plugin_name())]);
        }
        $cloudflare->purge_all_cache();

        update_option('berqwp_cf_creden', [
            'apitoken' => $token,
            'zoneid' => $zone,
            'email' => '',
            'zone' => $zones[$zone][0],
            'account' => $zones[$zone][1],
            'zones' => $zones,
        ], false);

        wp_send_json_success(['message' => __('Cloudflare connected. Cached pages are now served from Cloudflare.', 'searchpro'), 'reload' => true]);
    }

    function ajax_cf_disconnect()
    {
        $this->verify();
        $saved = get_option('berqwp_cf_creden');

        if (!empty($saved)) {
            $cloudflare = new Cloudflare($saved['email'] ?? '', $saved['apitoken'], $saved['zoneid']);
            $cloudflare->purge_all_cache();
            $cloudflare->delete_rule_by_description('BerqWP cache rules');
            delete_option('berqwp_cf_creden');
        }

        wp_send_json_success(['message' => __('Cloudflare disconnected.', 'searchpro'), 'reload' => true]);
    }

    function ajax_cf_purge()
    {
        $this->verify();
        $saved = get_option('berqwp_cf_creden');

        if (empty($saved)) {
            wp_send_json_error(['message' => __('Cloudflare isn\'t connected.', 'searchpro')]);
        }

        $result = (new Cloudflare($saved['email'] ?? '', $saved['apitoken'], $saved['zoneid']))->purge_all_cache();

        if (empty($result['success'])) {
            wp_send_json_error(['message' => $result['message']]);
        }

        wp_send_json_success(['message' => __('Cloudflare cache purged.', 'searchpro')]);
    }

    function ajax_recent()
    {
        $this->verify();

        $search = strtolower(sanitize_text_field(wp_unslash($_POST['search'] ?? '')));
        $page = max(1, (int) ($_POST['page'] ?? 1));
        $per_page = 20;

        $log = self::recent_log();

        if ($search !== '') {
            $log = array_values(array_filter($log, function ($entry) use ($search) {
                return strpos(strtolower($entry['path']), $search) !== false;
            }));
        }

        wp_send_json_success([
            'rows' => array_slice($log, ($page - 1) * $per_page, $per_page),
            'total' => count($log),
            'page' => $page,
            'per_page' => $per_page,
        ]);
    }

    /**
     * The recently optimized log, newest first, as rows for the tables.
     */
    static function recent_log($now = null)
    {
        $now = $now ?? time();
        $log = json_decode(get_option('berqwp_recently_optimized', '[]'), true);

        if (!is_array($log)) {
            return [];
        }

        $home = untrailingslashit(home_url());

        return array_map(function ($entry) use ($home, $now) {
            $url = $entry['url'] ?? '';
            $path = strpos($url, $home) === 0 ? substr($url, strlen($home)) : $url;
            // Older entries only have the date
            $time = $entry['time'] ?? strtotime(get_gmt_from_date($entry['cached_at'] ?? 'now') . ' UTC');

            return [
                'url' => $url,
                'path' => $path === '' ? '/' : $path,
                'status' => ($entry['status'] ?? 'optimized') === 'failed' ? 'failed' : 'optimized',
                'reason' => (string) ($entry['reason'] ?? ''),
                'time' => (int) $time,
                'when' => self::ago((int) $time, $now),
            ];
        }, $log);
    }

    static function ago($time, $now)
    {
        $seconds = max(0, $now - $time);

        if ($seconds < 60) {
            return __('just now', 'searchpro');
        }

        /* translators: %s: time like "5 min" */
        return sprintf(__('%s ago', 'searchpro'), human_time_diff($time, $now));
    }

    /**
     * Numbers for the dashboard: progress, queue and the latest pages.
     */
    static function stats($now = null)
    {
        $now = $now ?? time();
        $optimized = bwp_cached_pages_count();
        $queued = Queue::count('pending', 'page') + Queue::count('processing', 'page');
        $images = Queue::count('pending', 'image') + Queue::count('processing', 'image');
        // Images that failed too, Retry gives them a fresh start along with pages
        $failed = Queue::count('failed');
        // A cached page in the queue is being rebuilt, after its images were converted
        // or it was measured. It's optimized already, so it doesn't lower the progress.
        $total = $optimized + self::queued_not_cached();
        $log = self::recent_log($now);

        // Pages optimized over the last 10 minutes
        $recent = array_filter($log, function ($entry) use ($now) {
            return $entry['status'] === 'optimized' && $entry['time'] >= $now - 600;
        });

        return [
            'optimized' => $optimized,
            'queued' => $queued,
            'failed' => $failed,
            'total' => $total,
            'percent' => $total > 0 ? (int) floor($optimized / $total * 100) : 100,
            'images' => $images,
            'running' => $queued + $images > 0,
            'per_minute' => self::per_minute($recent, $now),
            'last' => !empty($log) ? $log[0]['when'] : '',
            'current' => self::current_page(),
            'recent' => array_slice($log, 0, 5),
        ];
    }

    /**
     * Pages a minute over the recent entries. A run that started a minute ago
     * divides by one minute, not by the whole ten.
     */
    static function per_minute($entries, $now)
    {
        if (empty($entries)) {
            return 0;
        }

        $oldest = min(array_column($entries, 'time'));
        $minutes = max(1, ($now - $oldest) / 60);

        return round(count($entries) / $minutes, 1);
    }

    /**
     * Pages waiting in the queue that have no cached copy yet.
     */
    private static function queued_not_cached()
    {
        global $wpdb;
        $urls = $wpdb->get_col("SELECT url FROM " . Queue::table() . " WHERE type = 'page' AND status IN ('pending', 'processing')");
        $dir = bwp_get_cache_dir();

        return count(array_filter($urls, function ($url) use ($dir) {
            return !file_exists($dir . bwp_build_cache_path($url) . '/index.html.gz');
        }));
    }

    private static function current_page()
    {
        global $wpdb;
        $url = $wpdb->get_var("SELECT url FROM " . Queue::table() . " WHERE status = 'processing' AND type = 'page' LIMIT 1");

        if (empty($url)) {
            return '';
        }

        $home = untrailingslashit(home_url());
        $path = strpos($url, $home) === 0 ? substr($url, strlen($home)) : $url;

        return $path === '' ? '/' : $path;
    }
}
