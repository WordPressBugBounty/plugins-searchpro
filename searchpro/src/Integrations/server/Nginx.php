<?php 

namespace BerqWP\Integration\Server;

if (!defined('ABSPATH')) exit;

use BerqWP\Cache\ReverseProxy;

class Nginx {
    function __construct() {
        /* add_action('berqwp_flush_all_cache', [$this, 'flush_cache']); */
        add_action('berqwp_stored_page_cache', [$this, 'flush_page_cache']);
    }
    
    function flush_cache()
    {
        $is_nginx = stripos($_SERVER['SERVER_SOFTWARE'], 'nginx') !== false;

        if ($is_nginx) {
            // Clear nginx cache

            // Common cache dirs
            $dirs = ['/var/run/nginx-cache', '/var/cache/nginx', '/var/lib/nginx/cache'];

            foreach ($dirs as $dir) {
                berqwp_unlink_recursive($dir);
            }

        }
    }

    function flush_page_cache($slug)
    {
        $is_nginx = stripos($_SERVER['SERVER_SOFTWARE'], 'nginx') !== false;

        if (!$is_nginx) {
            return;
        }

        if (empty($slug)) {
            $slug = '/';
        }

        ReverseProxy::purge_cache(\BerqWP\Cache\PageCache::page_address($slug));
    }
}

new Nginx();
