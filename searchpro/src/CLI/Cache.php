<?php

namespace BerqWP\CLI;

if (!defined('ABSPATH')) exit;

use BerqWP\Cache\PageCache;
use WP_CLI;

/**
 * Flushes, purges and warms up the page cache. Cloudflare is purged along with it when connected.
 */
class Cache
{
    /**
     * Deletes every cached page. Pages are built again in the background.
     *
     * ## OPTIONS
     *
     * [--network]
     * : On multisite, flush every site in the network.
     *
     * ## EXAMPLES
     *
     *     wp berqwp cache flush
     *     wp berqwp cache flush --network
     */
    function flush($args, $assoc)
    {
        $network = !empty($assoc['network']);
        if ($network && !is_multisite()) {
            WP_CLI::error('--network only works on multisite.');
        }

        PageCache::getInstance()->delete_cache_files($network);

        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }

        WP_CLI::success($network ? 'Cache flushed for every site.' : 'Cache flushed. It\'s rebuilt in the background.');
    }

    /**
     * Deletes the cached copy of one or more pages.
     *
     * ## OPTIONS
     *
     * <url>...
     * : Page URLs or paths on this site, like /about/.
     *
     * ## EXAMPLES
     *
     *     wp berqwp cache purge https://example.com/about/
     *     wp berqwp cache purge /about/ /contact/
     */
    function purge($urls)
    {
        foreach ($urls as $url) {
            $url = Command::own_url($url);
            PageCache::purge_page($url);
            WP_CLI::log("Purged $url");
        }

        WP_CLI::success(sprintf('%d page(s) purged.', count($urls)));
    }

    /**
     * Queues every page for optimization, like Warmup on the dashboard.
     *
     * ## OPTIONS
     *
     * [--wait]
     * : Wait until every page is optimized.
     *
     * [--timeout=<seconds>]
     * : How long --wait waits at most.
     * ---
     * default: 3600
     * ---
     *
     * ## EXAMPLES
     *
     *     wp berqwp cache warmup
     *     wp berqwp cache warmup --wait --timeout=1800
     */
    function warmup($args, $assoc)
    {
        do_action('berqwp_cache_warmup');
        WP_CLI::log('Warmup started. Pages are optimized one by one in the background.');

        if (!empty($assoc['wait'])) {
            Command::wait((int) $assoc['timeout']);
        }

        WP_CLI::success('Warmup queued.');
    }
}
