<?php

namespace BerqWP\Integration\Plugin;

if (!defined('ABSPATH')) exit;

use BerqWP\Admin\App;
use BerqWP\Cache\PageCache;
use BerqWP\License;
use BerqWP\Queue\Queue;
use BerqWP\Queue\Runner;

/**
 * MainWP, on the managed site. BerqWP on the MainWP Dashboard (MainWPDashboard.php)
 * shows each site's BerqWP status and runs its buttons remotely.
 *
 *   mainwp_site_sync_others_data  adds the status to every MainWP sync
 *   mainwp_child_extra_execution  runs a command the Dashboard sent, then sends the new status
 *   upgrader_process_complete     flushes the cache after updates, when MainWP's Cache Control
 *                                 has auto purge on. MainWP can't purge BerqWP itself.
 *
 * MainWP Child checks the Dashboard's signature before either filter runs, so
 * only the connected Dashboard can send commands. See MAINWP.md.
 */
class MainWPChild
{
    // The commands the Dashboard can send, in berqwp_action
    const ACTIONS = ['status', 'flush', 'warmup', 'purge', 'optimize', 'retry', 'license_refresh'];

    function __construct()
    {
        add_filter('mainwp_site_sync_others_data', [__CLASS__, 'sync'], 10, 2);
        add_filter('mainwp_child_extra_execution', [__CLASS__, 'execute'], 10, 2);
        add_action('upgrader_process_complete', [__CLASS__, 'after_update'], 10, 2);
    }

    /**
     * MainWP's Cache Control purges the cache after updates, but only for the cache plugins
     * it knows, and it has no way to add BerqWP. So BerqWP follows its switch itself.
     */
    static function after_update($upgrader, $hook_extra)
    {
        if (self::flushes_after($hook_extra)) {
            PageCache::getInstance()->delete_cache_files(false);
        }
    }

    // Updates, not installs, and only with auto purge on in MainWP Cache Control
    static function flushes_after($hook_extra)
    {
        return (($hook_extra['action'] ?? '') === 'update') && (string) get_option('mainwp_child_auto_purge_cache') === '1';
    }

    static function sync($information, $data = [])
    {
        $information['berqwp'] = self::status();

        return $information;
    }

    /**
     * @param array $information What goes back to the Dashboard
     * @param array $post        The Dashboard's request
     */
    static function execute($information, $post)
    {
        // Other extensions use this filter too, only BerqWP's requests are answered
        if (empty($post['berqwp_action'])) {
            return $information;
        }

        $action = sanitize_key($post['berqwp_action']);
        if (!in_array($action, self::ACTIONS, true)) {
            return ['error' => 'Unknown BerqWP action: ' . $action];
        }

        $result = self::run($action, $post);
        if (isset($result['error'])) {
            return $result;
        }

        return ['success' => true, 'message' => $result['message'] ?? '', 'berqwp' => self::status()];
    }

    /**
     * The command itself, the same code as the dashboard button.
     *
     * @return array ['message' => ...] or ['error' => ...]
     */
    static function run($action, $post)
    {
        switch ($action) {
            case 'status':
                return ['message' => ''];

            case 'flush':
                PageCache::getInstance()->delete_cache_files(false);
                if (function_exists('wp_cache_flush')) {
                    wp_cache_flush();
                }
                return ['message' => 'Cache flushed. It\'s rebuilt in the background.'];

            case 'warmup':
                do_action('berqwp_cache_warmup');
                return ['message' => 'Warmup started.'];

            case 'retry':
                $count = Queue::retry_failed();
                Runner::dispatch();
                return ['message' => "$count item(s) back in the queue."];

            case 'license_refresh':
                $answer = License::refresh();
                if ($answer === null) {
                    return ['error' => 'No license key on this site.'];
                }
                if (is_wp_error($answer)) {
                    return ['error' => $answer->get_error_message()];
                }
                return ['message' => 'License status: ' . License::status()];

            case 'purge':
            case 'optimize':
                $urls = self::own_urls($post['urls'] ?? []);
                if (empty($urls)) {
                    return ['error' => 'No page on this site was given.'];
                }
                foreach ($urls as $url) {
                    $action === 'purge' ? PageCache::purge_page($url) : warmup_cache_by_url($url, true);
                }
                if ($action === 'optimize') {
                    Runner::dispatch();
                }
                return ['message' => sprintf('%d page(s) %s.', count($urls), $action === 'purge' ? 'purged' : 'queued')];
        }

        return ['error' => 'Unknown BerqWP action.'];
    }

    /**
     * Only URLs on this site. A path like /about/ becomes a full URL.
     */
    static function own_urls($urls)
    {
        $host = wp_parse_url(home_url(), PHP_URL_HOST);
        $own = [];

        foreach ((array) $urls as $url) {
            $url = trim((string) $url);
            if ($url === '') {
                continue;
            }
            if (strpos($url, '/') === 0) {
                $url = home_url($url);
            }
            if (wp_parse_url($url, PHP_URL_HOST) === $host) {
                $own[] = esc_url_raw($url);
            }
        }

        return $own;
    }

    /**
     * What the Dashboard shows for this site.
     */
    static function status()
    {
        $stats = App::stats();
        $license = License::data();
        $premium = defined('BERQWP_PREMIUM_VERSION');
        $modes = [1 => 'standard', 2 => 'smart', 3 => 'blaze', 4 => 'turbo'];

        return [
            'version' => BERQWP_VERSION,
            'name' => berqwp_plugin_name(),
            'premium' => $premium ? BERQWP_PREMIUM_VERSION : '',
            'license' => License::key() === '' ? 'none' : (License::status() ?: 'unchecked'),
            'plan' => (string) ($license['plan'] ?? ''),
            'expires' => (string) ($license['expires'] ?? ''),
            'mode' => $premium && License::is_valid() ? ($modes[(int) get_option('berq_opt_mode', 2)] ?? 'smart') : 'smart',
            'cached' => (int) $stats['optimized'],
            'queued' => (int) $stats['queued'] + (int) $stats['images'],
            'failed' => (int) $stats['failed'],
            'percent' => (int) $stats['percent'],
            'cloudflare' => \BerqWP\Cache\Cloudflare::connected() !== null,
            'checked' => time(),
        ];
    }
}

// The filters only run on sites with MainWP Child, so they're always added
new MainWPChild();
