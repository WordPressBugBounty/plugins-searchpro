<?php

namespace BerqWP\Integration\Plugin;

if (!defined('ABSPATH')) exit;

/**
 * Hide My WP Ghost (hide-my-wp) rewrites WordPress's paths in the page, like /wp-content/plugins/
 * to /bella-core/modules/ (bellagatti.us.com). No file exists at those paths, so BerqWP couldn't
 * read the stylesheets and left them all render blocking. While BerqWP optimizes a page, Ghost's
 * buffer is turned off, and Ghost rewrites the finished page just before it's cached.
 *
 * Ghost loads its classes when it needs them, so it's detected when the hooks run.
 */
class HideMyWPGhost {
    function __construct()
    {
        // BerqWP's buffer opens on 'wp' priority 2 (PageCache::html_cache), Ghost's on template_redirect
        add_action('wp', [__CLASS__, 'pause_while_optimizing'], 3);
        add_action('template_redirect', [__CLASS__, 'disable_plugin']);
        add_filter('berqwp_cache_buffer', [__CLASS__, 'findReplaceCache'], PHP_INT_MAX);
    }

    static function is_active()
    {
        return class_exists('HMWP_Classes_ObjController');
    }

    // BerqWP is optimizing this request: Ghost leaves the page as it is, findReplaceCache() does it
    static function pause_while_optimizing()
    {
        if (self::is_active() && \BerqWP\Optimizer\PageOptimizer::$buffer_state === 'started') {
            add_filter('hmwp_process_buffer', '__return_false');
        }
    }

    static function disable_plugin()
    {
        if (self::is_active() && apply_filters('berqwp_bypass_cache', false)) {
            add_filter('hmwp_process_buffer', '__return_false');
            add_filter('hmwp_process_find_replace', '__return_false');
        }
    }

    // Ghost's own rewrite, without its buffer check, which is off while BerqWP optimizes
    static function findReplaceCache($content)
    {
        if (!self::is_active()) {
            return $content;
        }

        return \HMWP_Classes_ObjController::getClass('HMWP_Models_Rewrite')->find_replace($content);
    }
}

new HideMyWPGhost();
