<?php
/**
 * Delta (deltatheme.com): designs are stored by Delta, not always as a post update, so BerqWP
 * clears the cache when Delta says something changed. See deltatheme.com/docs/developer-hooks/
 *
 *   21press_delta_content_changed  fires once per stored change, for cache plugins. $change has
 *                                  scope "post" (the posts in postIds changed) or "site" (a
 *                                  header, footer or other design every page uses changed)
 *   21press_delta_after_site_import  after a full site import or a rollback, Delta rebuilds its
 *                                    CSS and JS, so every page changes
 */

namespace BerqWP\Integration\Theme;

if (!defined('ABSPATH')) exit;

use BerqWP\Cache\PageCache;

class Delta
{
    function __construct()
    {
        add_action('21press_delta_content_changed', [__CLASS__, 'content_changed']);
        add_action('21press_delta_after_site_import', [__CLASS__, 'flush_all']);
    }

    static function content_changed($change)
    {
        $urls = self::urls_to_purge($change);

        if ($urls === null) {
            self::flush_all();
            return;
        }

        foreach ($urls as $url) {
            PageCache::purge_page($url);

            foreach (apply_filters('berqwp_page_translation_urls', [], $url) as $translation) {
                PageCache::purge_page($translation);
            }
        }
    }

    /**
     * The pages a change touches: the published posts it names, or null for every page.
     */
    static function urls_to_purge($change)
    {
        if (($change['scope'] ?? '') !== 'post') {
            return null;
        }

        $urls = [];
        foreach ((array) ($change['postIds'] ?? []) as $post_id) {
            if (get_post_status($post_id) === 'publish') {
                $urls[] = get_permalink($post_id);
            }
        }

        return $urls;
    }

    static function flush_all()
    {
        PageCache::getInstance()->delete_cache_files();
    }
}

new Delta();
