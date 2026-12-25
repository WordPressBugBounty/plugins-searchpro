<?php

namespace BerqWP\Integration\Plugin;

if (!defined('ABSPATH')) exit;

class bFilterEverything {
    function __construct() {
        add_filter('berqwp_bypass_cache', [$this, 'bypass_cache']);
    }

    // $bypass is true when another plugin or the site's own code already skips the cache
    function bypass_cache($bypass = false)
    {
        return $bypass || (function_exists('flrt_is_filter_request') && flrt_is_filter_request());
    }
}

new bFilterEverything();
