<?php

namespace BerqWP\Integration\Host;

if (!defined('ABSPATH')) exit;

use BerqWP\Cache\ReverseProxy;

class WPEngine {
    function __construct() {
        add_action('berqwp_flush_all_cache', [$this, 'flush_cache']);
        add_action('berqwp_stored_page_cache', [$this, 'flush_page_cache']);
        add_action('berqwp_flush_page_cache', [$this, 'flush_cache']);
    }


    function flush_cache() {

        if (class_exists('WpeCommon')) {
            if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
                \WpeCommon::purge_memcached();
            }

            if ( method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
                \WpeCommon::purge_varnish_cache();
            }
        }
    }

    function flush_page_cache($slug) {

        if (empty($slug)) {
            $slug = '/';
        }

        if (class_exists('WpeCommon')) {
            if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
                \WpeCommon::purge_memcached();
            }

            // WpeCommon::purge_varnish_cache() does not support per-URL purge; using reverse proxy purge instead
            // WpeCommon::purge_varnish_cache();
            ReverseProxy::purge_cache(\BerqWP\Cache\PageCache::page_address($slug));
        }
    }

}

new WPEngine();
