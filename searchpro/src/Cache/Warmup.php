<?php

namespace BerqWP\Cache;

if (!defined('ABSPATH'))
    exit;

use BerqWP\Queue\Runner;

/**
 * Cache preload: queues every optimizable page so the cache is built before visitors ask for it.
 */
class Warmup
{
    private static $instance = null;

    static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    function __construct()
    {
        add_action('berqwp_cache_warmup', [$this, 'warmup_all']);
        add_action('berqwp_flush_all_cache', [$this, 'warmup_all']);
        add_action('berqwp_activate_plugin', [$this, 'warmup_all']);
    }

    function warmup_all()
    {
        // The network admin turned BerqWP off for this site
        if (!empty(\BerqWP\Configs::getInstance()->get_configs()['disabled'])) {
            return;
        }

        // On activation the plugin's init hooks haven't run, so the queue table may not exist yet
        \BerqWP\Queue\Queue::install();

        // Remove require cache warning
        update_option('bwp_require_flush_cache', 0);

        $home_url = home_url('/');
        // Every language has its own homepage
        $urls = array_merge([$home_url], apply_filters('berqwp_page_translation_urls', [], $home_url));

        $query = new \WP_Query([
            'post_type' => get_option('berqwp_optimize_post_types', []),
            'post_status' => ['publish'],
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            // WPML limits queries to the current language with filters, this gets every language
            'suppress_filters' => true,
        ]);

        foreach ($query->posts as $post_id) {
            $url = get_permalink($post_id);
            $urls[] = $url;

            foreach (apply_filters('berqwp_page_translation_urls', [], $url, $post_id) as $translation_url) {
                if (bwp_can_optimize_page_url($translation_url)) {
                    $urls[] = $translation_url;
                }
            }
        }

        foreach (get_users(['role' => 'author', 'count_total' => false, 'fields' => 'ID']) as $user_id) {
            $urls[] = get_author_posts_url($user_id);
        }

        $urls = array_unique(array_map('berqwp_remove_ignore_params', berqwp_validate_url_array($urls)));

        $urls = array_filter($urls, function ($page_url) {
            try {
                return strpos($page_url, '?') === false && bwp_can_optimize_page_url($page_url);
            } catch (\Exception $e) {
                return false;
            }
        });

        global $berq_log;
        $berq_log->info("Warming cache for " . count($urls) . " pages.");

        foreach ($urls as $url) {
            Runner::getInstance()->add($url, $url === $home_url ? 1 : 10);
        }
    }
}
