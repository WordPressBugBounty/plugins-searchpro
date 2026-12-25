<?php
/**
 * Page CDN: berqwp.com's Cloudflare in front of the whole site, set up in the berqwp.com
 * dashboard. It caches pages for 7 days, so the site tells Photon (boost.berqwp.com) which
 * pages it rebuilt and Photon purges them. The site asks, the BerqWP servers never call the site.
 */

namespace BerqWP\Integration\Service;

if (!defined('ABSPATH')) exit;

use BerqWP\License;

class PageCdn
{
    // Shown on the License page while the site is disconnecting
    const RESTORE_OPTION = 'berqwp_page_cdn_restore';

    // Photon, the BerqWP server next to Page CDN, purges it. berqwp.com is behind Cloudflare's
    // bot checks, Photon isn't.
    const PURGE_URL = 'https://boost.berqwp.com/optimize/page-cdn/purge-site';

    private static $urls = [];
    private static $all = false;

    // Page CDN caches this site
    static function active()
    {
        return License::key() !== '' && License::page_cdn() === 'active';
    }

    // A page got a fresh copy. A page stored for the first time has no older copy to purge.
    static function page_stored($slug = '', $replaced = true)
    {
        if ($replaced && self::active()) {
            self::queue(\BerqWP\Cache\PageCache::page_address($slug));
        }
    }

    /**
     * One page purged, like from the admin bar. Its file is gone, so the rebuild that follows
     * counts as a first copy and page_stored() skips it. Page CDN is purged now instead.
     */
    static function page_flushed($slug = '')
    {
        if (self::active()) {
            self::queue(\BerqWP\Cache\PageCache::page_address($slug));
        }
    }

    static function flush_all()
    {
        if (self::active()) {
            self::queue(null);
        }
    }

    // One request at the end of the request for every page, null for the whole site
    static function queue($url)
    {
        if (!self::$urls && !self::$all) {
            register_shutdown_function([self::class, 'send']);
        }

        if ($url === null) {
            self::$all = true;
        } else {
            self::$urls[$url] = true;
        }
    }

    static function send()
    {
        $body = ['license_key' => License::key(), 'site_url' => home_url()];

        if (self::$all) {
            $body['all'] = 1;
        } elseif (self::$urls) {
            // Each page's cache tag. Cloudflare answered a purge by URL with success on a custom
            // hostname but kept the page, a purge by tag clears it.
            $body['tags'] = array_values(array_unique(array_map('bwp_page_cache_tag', array_keys(self::$urls))));
        } else {
            return;
        }

        self::$urls = [];
        self::$all = false;

        // The visitor or editor gets the response now, the purge doesn't hold it up
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        $response = wp_remote_post(self::PURGE_URL, ['timeout' => 15, 'body' => $body]);
        $answer = json_decode((string) wp_remote_retrieve_body($response), true);

        if (empty($answer['success'])) {
            global $berq_log;
            if ($berq_log) {
                $berq_log->warning('Page CDN didn\'t purge. ' . ($answer['message'] ?? (is_wp_error($response) ? $response->get_error_message() : 'Photon (boost.berqwp.com) didn\'t answer.')));
            }
        }
    }

    /**
     * Disconnects Page CDN from the plugin, also when the customer can't log in on berqwp.com.
     * The site keeps loading through Page CDN, uncached, until its DNS points back to its
     * server. The records to put back are kept for the License page.
     *
     * @return array|\WP_Error berqwp.com's answer
     */
    static function disconnect()
    {
        $response = wp_remote_post(License::api() . 'page-cdn/disconnect', [
            'timeout' => 20,
            'body' => ['license_key' => License::key(), 'site_url' => home_url()],
        ]);
        $answer = json_decode((string) wp_remote_retrieve_body($response), true);

        if (empty($answer['success'])) {
            return new \WP_Error('berqwp_page_cdn', $answer['message'] ?? sprintf(/* translators: %s: plugin name */ __('%s couldn’t reach berqwp.com. Try again in a moment.', 'searchpro'), berqwp_plugin_name()));
        }

        update_option(self::RESTORE_OPTION, (array) ($answer['records'] ?? []), false);
        License::refresh();

        return $answer;
    }

    /**
     * The Page CDN proxy tells the site its status in a request header. Anyone could send
     * that header, so it's never trusted: a status that differs from the license's only makes
     * the site ask berqwp.com again, at most once an hour. So purges start as soon as Page CDN
     * caches the site, not at the next daily license check.
     */
    static function notice_proxy()
    {
        $seen = sanitize_key($_SERVER['HTTP_X_BERQWP_PAGE_CDN'] ?? '');

        if (!self::should_recheck($seen)) {
            return;
        }

        set_transient('berqwp_page_cdn_recheck', 1, HOUR_IN_SECONDS);

        register_shutdown_function(function () {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            License::refresh();
        });
    }

    static function should_recheck($seen)
    {
        return $seen !== ''
            && License::key() !== ''
            && $seen !== License::page_cdn()
            && !get_transient('berqwp_page_cdn_recheck');
    }

    // The DNS records to put back while disconnecting, nothing once it's done
    static function restore_records()
    {
        if (License::page_cdn() !== 'disconnecting') {
            return [];
        }

        return (array) get_option(self::RESTORE_OPTION, []);
    }
}

add_action('init', [PageCdn::class, 'notice_proxy']);
add_action('berqwp_stored_page_cache', [PageCdn::class, 'page_stored'], 10, 2);
add_action('berqwp_flush_page_cache', [PageCdn::class, 'page_flushed']);
add_action('berqwp_flush_all_cache', [PageCdn::class, 'flush_all']);
