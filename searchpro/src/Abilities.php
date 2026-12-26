<?php

namespace BerqWP;

if (!defined('ABSPATH')) exit;

use BerqWP\Cache\PageCache;
use BerqWP\Integration\Plugin\MainWPChild;
use BerqWP\Queue\Queue;
use BerqWP\Queue\Runner;

/**
 * BerqWP's tools for AI assistants, registered with the WordPress Abilities API (WordPress 6.9+).
 * With the MCP Adapter plugin an assistant like Claude can use them, and they're in the REST API
 * under /wp-json/wp-abilities/v1/. On older WordPress the hooks below never run.
 *
 * Each tool does what the same button on the dashboard or in the admin bar does.
 */
class Abilities
{
    static function init()
    {
        add_action('wp_abilities_api_categories_init', [__CLASS__, 'register_category']);
        add_action('wp_abilities_api_init', [__CLASS__, 'register']);
    }

    static function register_category()
    {
        wp_register_ability_category('berqwp', [
            'label' => berqwp_plugin_name(),
            'description' => __('Page cache and speed optimization.', 'searchpro'),
        ]);
    }

    static function register()
    {
        $urls = [
            'type' => 'object',
            'properties' => [
                'urls' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'minItems' => 1,
                    'maxItems' => 50,
                    'description' => __('Page addresses on this site, full or as a path like /about/.', 'searchpro'),
                ],
            ],
            'required' => ['urls'],
            'additionalProperties' => false,
        ];
        $url = [
            'type' => 'object',
            'properties' => [
                'url' => [
                    'type' => 'string',
                    'description' => __('A page address on this site, full or as a path like /about/.', 'searchpro'),
                ],
            ],
            'required' => ['url'],
            'additionalProperties' => false,
        ];

        self::add('get-status', __('Get cache status', 'searchpro'), __('Shows how many pages are cached, waiting in the queue or failed, the progress, the optimization mode, the plugin version and whether Cloudflare is connected.', 'searchpro'), 'get_status', true);
        self::add('check-page', __('Check a page', 'searchpro'), __('Shows whether a page is cached and since when, whether the settings exclude it, and its place in the queue: pending, processing, failed or none.', 'searchpro'), 'check_page', true, $url);
        self::add('purge-pages', __('Purge pages', 'searchpro'), __('Deletes the cached copy of the given pages, so visitors see the latest version. Prefer this over flushing the whole cache when only some pages changed.', 'searchpro'), 'purge_pages', false, $urls);
        self::add('optimize-pages', __('Optimize pages', 'searchpro'), __('Puts the given pages first in the queue to be optimized and cached again. It runs in the background, check-page shows when a page is done.', 'searchpro'), 'optimize_pages', false, $urls);
        self::add('preload-cache', __('Preload the cache', 'searchpro'), __('Queues every page of the site to be optimized and cached. It runs in the background, get-status shows the progress.', 'searchpro'), 'preload_cache', false);
        self::add('retry-failed', __('Retry failed items', 'searchpro'), __('Puts the pages and images that failed back in the queue.', 'searchpro'), 'retry_failed', false);
        self::add('flush-cache', __('Flush the whole cache', 'searchpro'), __('Deletes every cached page of this site. All pages are built again in the background, which is heavy on large sites. Use purge-pages when only some pages changed.', 'searchpro'), 'flush_cache', false, [], true);
    }

    private static function add($name, $label, $description, $method, $readonly, $input = [], $destructive = false)
    {
        wp_register_ability('berqwp/' . $name, [
            'label' => $label,
            'description' => $description,
            'category' => 'berqwp',
            // Tools without input accept an empty object too, some assistants send one
            'input_schema' => $input ?: ['type' => 'object', 'default' => [], 'additionalProperties' => false],
            'execute_callback' => [__CLASS__, $method],
            'permission_callback' => [__CLASS__, 'allowed'],
            'meta' => [
                'annotations' => ['readonly' => $readonly, 'destructive' => $destructive, 'idempotent' => $readonly],
                // WordPress 7.1 has one switch, public. 6.9 and 7.0 need the other two.
                'public' => true,
                'show_in_rest' => true,
                'mcp' => ['public' => true],
            ],
        ]);
    }

    /**
     * The same people who can flush the cache from the admin bar, Editors and up.
     */
    static function allowed()
    {
        return Admin\AdminBar::can_flush();
    }

    static function get_status()
    {
        $status = MainWPChild::status();

        // For the site's administrators, an Editor's assistant doesn't need them
        unset($status['license'], $status['plan'], $status['expires'], $status['checked']);

        return $status;
    }

    static function check_page($input)
    {
        $url = self::own_url($input['url']);
        if (is_wp_error($url)) {
            return $url;
        }

        $file = bwp_get_cache_dir() . bwp_build_cache_path($url) . '/index.html.gz';
        $cached = file_exists($file);

        return [
            'url' => $url,
            'cached' => $cached,
            'cached_at' => $cached ? gmdate('c', filemtime($file)) : '',
            'can_be_cached' => self::can_be_cached($url),
            'queue' => Queue::page_status($url),
        ];
    }

    static function purge_pages($input)
    {
        $urls = self::own_urls($input['urls']);
        if (is_wp_error($urls)) {
            return $urls;
        }

        foreach ($urls as $url) {
            PageCache::purge_page($url);
        }

        return ['purged' => $urls];
    }

    static function optimize_pages($input)
    {
        $urls = self::own_urls($input['urls']);
        if (is_wp_error($urls)) {
            return $urls;
        }

        $queued = array_values(array_filter($urls, [__CLASS__, 'can_be_cached']));
        foreach ($queued as $url) {
            warmup_cache_by_url($url, true);
        }
        Runner::dispatch();

        // Skipped: excluded in the settings, or not a page that can be cached
        return ['queued' => $queued, 'skipped' => array_values(array_diff($urls, $queued))];
    }

    static function preload_cache()
    {
        do_action('berqwp_cache_warmup');

        return ['started' => true];
    }

    static function retry_failed()
    {
        $count = Queue::retry_failed();
        Runner::dispatch();

        return ['retried' => $count];
    }

    // This site only, also for a network admin on Multisite
    static function flush_cache()
    {
        PageCache::getInstance()->delete_cache_files(false);
        wp_cache_flush();

        return ['flushed' => true];
    }

    // The checks warmup_cache_by_url() makes, so a skipped page is reported
    private static function can_be_cached($url)
    {
        return strpos($url, '?') === false && !berqwp_is_file_url($url) && bwp_can_optimize_page_url($url);
    }

    // Every address has to be on this site, one that isn't stops the whole request
    private static function own_urls($urls)
    {
        $own = [];
        foreach ($urls as $url) {
            $url = self::own_url($url);
            if (is_wp_error($url)) {
                return $url;
            }
            $own[] = $url;
        }

        return array_values(array_unique($own));
    }

    /**
     * A full address on this site, in lowercase like the cache stores it. /about/ becomes one.
     */
    static function own_url($url)
    {
        $url = trim((string) $url);
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            // Not home_url(), language plugins add the current language to it
            $url = untrailingslashit(get_option('home')) . $url;
        }

        $url = strtolower(esc_url_raw($url));
        if (!PageCache::is_own_address($url)) {
            return new \WP_Error('berqwp_not_this_site', __('That address is not a page on this site.', 'searchpro'), ['status' => 400]);
        }

        return bwp_canonicalize_page_url($url);
    }
}
