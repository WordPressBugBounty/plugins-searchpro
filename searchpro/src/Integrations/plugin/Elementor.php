<?php

namespace BerqWP\Integration\Plugin;

if (!defined('ABSPATH')) exit;

use BerqWP\Cache\PageCache;

// Elements Elementor's animation script reveals, and page transitions
\BerqWP\Integration\Rules::add('animation_scripts', [
    'elementor-animations.js' => 'elementor-invisible',
]);
\BerqWP\Integration\Rules::add('used_css_keep', [
    '/\.elementor-motion-effects-element-type-background/',
    '/\.elementor-social-icon/',
    '/^\.elementor-element:where/',
    '/^\.e-animation-bob/',
    '/^\.e-animation-bounce-in/',
    '/^\.e-animation-bounce-out/',
    '/^\.e-animation-buzz-out/',
    '/^\.e-animation-buzz/',
    '/^\.e-animation-float/',
    '/^\.e-animation-grow-rotate/',
    '/^\.e-animation-grow/',
    '/^\.e-animation-hang/',
    '/^\.e-animation-pop/',
    '/^\.e-animation-pulse-grow/',
    '/^\.e-animation-pulse-shrink/',
    '/^\.e-animation-pulse/',
    '/^\.e-animation-push/',
    '/^\.e-animation-rotate/',
    '/^\.e-animation-shrink/',
    '/^\.e-animation-sink/',
    '/^\.e-animation-skew-backward/',
    '/^\.e-animation-skew-forward/',
    '/^\.e-animation-skew/',
    '/^\.e-animation-wobble-bottom/',
    '/^\.e-animation-wobble-horizontal/',
    '/^\.e-animation-wobble-skew/',
    '/^\.e-animation-wobble-to-bottom-right/',
    '/^\.e-animation-wobble-to-top-right/',
    '/^\.e-animation-wobble-top/',
    '/^\.e-animation-wobble-vertical/',
]);
\BerqWP\Integration\Rules::add('used_css_fixes', [
    'elementor-post__thumbnail'   => 'body:not([data-elementor-device-mode]) .elementor-posts-container .elementor-post__thumbnail img{position:absolute}',
    'elementor-post__card'        => '.elementor-post__card a.elementor-post__thumbnail__link img{position:absolute}',
    'elementor-social-icon'       => '.elementor-social-icon{display:inline-flex}',
]);
\BerqWP\Integration\Rules::add('animation_styles', [
    '<e-page-transition' => 'e-page-transition{display:none!important}',
]);

/**
 * Elementor. When it rebuilds its CSS, cached pages still link the CSS files it just
 * deleted and would show unstyled, so the cache is flushed and rebuilt too.
 *
 * Elementor fires elementor/core/files/clear_cache on Tools › Regenerate CSS & Data,
 * when the global styles (the kit) or its settings are saved, when an experiment is
 * switched, after its own updates and after Replace URL.
 */
class berqElementor {

    // Several of those can happen in one request, the cache is flushed once
    private static $flushed = false;

    function __construct()
    {
        add_action('elementor/core/files/clear_cache', [__CLASS__, 'css_rebuilt']);
    }

    static function css_rebuilt()
    {
        if (self::should_flush()) {
            PageCache::getInstance()->delete_cache_files(false);
        }
    }

    // True the first time in a request, false after
    static function should_flush()
    {
        if (self::$flushed) {
            return false;
        }

        self::$flushed = true;

        return true;
    }

    // For the tests, a new request
    static function reset()
    {
        self::$flushed = false;
    }
}

new berqElementor();
