<?php

namespace BerqWP\CLI;

if (!defined('ABSPATH')) exit;

use BerqWP\Admin\App;
use BerqWP\License;
use BerqWP\Queue\Runner;
use WP_CLI;

/**
 * Manages BerqWP: cache, queue, license, Cloudflare and the optimization mode.
 *
 * Each command does what the same button in the dashboard does.
 *
 * ## EXAMPLES
 *
 *     wp berqwp status
 *     wp berqwp cache flush
 *     wp berqwp optimize https://example.com/about/ --wait
 *     wp berqwp license activate ABCD-1234
 */
class Command
{
    // The optimization modes by the names the dashboard shows, stored as 1 to 4
    const MODES = ['standard' => 1, 'smart' => 2, 'blaze' => 3, 'turbo' => 4];

    static function register()
    {
        WP_CLI::add_command('berqwp', self::class);
        WP_CLI::add_command('berqwp cache', Cache::class);
        WP_CLI::add_command('berqwp queue', Queue::class);
        WP_CLI::add_command('berqwp license', LicenseCommand::class);
        WP_CLI::add_command('berqwp cloudflare', Cloudflare::class);
    }

    /**
     * Shows the plugin, license, cache, queue and Cloudflare at a glance.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : table, json or yaml.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - yaml
     * ---
     *
     * ## EXAMPLES
     *
     *     wp berqwp status
     *     wp berqwp status --format=json
     */
    function status($args, $assoc)
    {
        $stats = App::stats();
        $license = License::data();
        $premium = defined('BERQWP_PREMIUM_VERSION');
        $mode = array_search((int) get_option('berq_opt_mode', 2), self::MODES, true);

        $rows = [
            'plugin' => berqwp_plugin_name() . ' ' . BERQWP_VERSION,
            'premium' => $premium ? BERQWP_PREMIUM_VERSION : 'not installed',
            'license' => License::key() === '' ? 'none' : (License::status() ?: 'not checked yet'),
            'plan' => (string) ($license['plan'] ?? ''),
            'expires' => (string) ($license['expires'] ?? ''),
            'mode' => $premium && License::is_valid() ? (string) $mode : 'smart (Basic)',
            'cached_pages' => $stats['optimized'],
            'queued_pages' => $stats['queued'],
            'queued_images' => $stats['images'],
            'failed' => $stats['failed'],
            'progress' => $stats['percent'] . '%',
            'cloudflare' => \BerqWP\Cache\Cloudflare::connected() ? (get_option('berqwp_cf_creden')['zone'] ?? 'connected') : 'not connected',
        ];

        if ($assoc['format'] !== 'table') {
            WP_CLI::print_value($rows, ['format' => $assoc['format']]);
            return;
        }

        $table = [];
        foreach ($rows as $key => $value) {
            $table[] = ['field' => $key, 'value' => $value];
        }
        WP_CLI\Utils\format_items('table', $table, ['field', 'value']);
    }

    /**
     * Optimizes pages right away, ahead of the rest of the queue.
     *
     * ## OPTIONS
     *
     * <url>...
     * : One or more page URLs on this site.
     *
     * [--wait]
     * : Wait until the queue is empty.
     *
     * [--timeout=<seconds>]
     * : How long --wait waits at most.
     * ---
     * default: 600
     * ---
     *
     * ## EXAMPLES
     *
     *     wp berqwp optimize https://example.com/ https://example.com/shop/
     *     wp berqwp optimize https://example.com/pricing/ --wait
     */
    function optimize($urls, $assoc)
    {
        $queued = 0;
        foreach ($urls as $url) {
            $url = self::own_url($url);

            // The same checks warmup_cache_by_url() makes, so a skipped page is reported
            if (strpos($url, '?') !== false || berqwp_is_file_url(strtolower($url)) || !bwp_can_optimize_page_url(strtolower($url))) {
                WP_CLI::warning("Skipped $url. It's excluded in the settings, or it isn't a page that can be cached.");
                continue;
            }

            warmup_cache_by_url($url, true);
            WP_CLI::log("Queued $url");
            $queued++;
        }

        if ($queued === 0) {
            WP_CLI::error('Nothing was queued.');
        }

        Runner::dispatch();

        if (!empty($assoc['wait'])) {
            self::wait((int) $assoc['timeout']);
        }

        WP_CLI::success("$queued page(s) queued for optimization.");
    }

    /**
     * Shows or sets the optimization mode. Setting it needs BerqWP Premium.
     *
     * Picking a mode switches on the settings that come with it, the same as
     * picking it on the dashboard, and the cache is rebuilt.
     *
     * ## OPTIONS
     *
     * [<mode>]
     * : The mode to switch to.
     * ---
     * options:
     *   - standard
     *   - smart
     *   - blaze
     *   - turbo
     * ---
     *
     * ## EXAMPLES
     *
     *     wp berqwp mode
     *     wp berqwp mode turbo
     */
    function mode($args)
    {
        $current = array_search((int) get_option('berq_opt_mode', 2), self::MODES, true);

        if (empty($args)) {
            WP_CLI::line((string) $current);
            return;
        }

        if (!class_exists('\BerqWP\Premium\Modes') || !License::is_valid()) {
            WP_CLI::error(sprintf('Picking a mode needs %s with a license. %s always runs Smart.', berqwp_premium_name(), berqwp_plugin_name()));
        }

        $mode = self::MODES[$args[0]];
        update_option('berq_opt_mode', $mode);
        foreach (\BerqWP\Premium\Modes::DEFAULTS[$mode] as $option => $value) {
            update_option($option, $value);
        }

        if ($args[0] !== $current) {
            // Clears the cache so pages are built again in the new mode
            do_action('berqwp_on_update_optimization_mode');
        }

        WP_CLI::success("Mode set to {$args[0]}.");
    }

    /**
     * Waits until the queue is empty, showing the progress. Shared by the commands with --wait.
     */
    static function wait($timeout)
    {
        $end = time() + max(1, $timeout);
        $last = '';

        while (time() < $end) {
            $stats = App::stats();
            if (!$stats['running']) {
                WP_CLI::log(sprintf('Done. %d pages cached, %d failed.', $stats['optimized'], $stats['failed']));
                return;
            }

            $line = sprintf('%d%% · %d pages and %d images queued', $stats['percent'], $stats['queued'], $stats['images']);
            if ($line !== $last) {
                WP_CLI::log($line);
                $last = $line;
            }

            // Keeps the queue going if the background run stopped
            Runner::dispatch();
            sleep(5);
        }

        WP_CLI::warning("Still running after $timeout seconds. It carries on in the background.");
    }

    /**
     * A full URL on this site. A path like /about/ is turned into one.
     */
    static function own_url($url)
    {
        if (strpos($url, '/') === 0) {
            $url = home_url($url);
        }

        if (wp_parse_url($url, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            WP_CLI::error("$url isn't on this site (" . home_url() . ').');
        }

        return esc_url_raw($url);
    }
}
