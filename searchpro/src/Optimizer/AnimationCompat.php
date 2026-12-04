<?php

namespace BerqWP\Optimizer;

if (!defined('ABSPATH')) exit;

/**
 * Page builders and themes hide animated elements and preloaders until their scripts run.
 * BerqWP holds those scripts back, so the page would stay empty until they load.
 * These scripts and styles show the first screen right away.
 * Same fixes as the BerqWP cloud's integrations.
 */
class AnimationCompat
{
    /**
     * Shown on every page: themes that hide the whole page until their script runs.
     * The rules for specific themes and plugins live in src/Integrations:
     * animation_scripts (script file in assets/compat => text the page must contain) and
     * animation_styles (text the page must contain => CSS).
     */
    const ALWAYS = 'body{opacity:1!important;visibility:visible!important}';

    /**
     * Scripts this page needs, for the end of the body.
     */
    static function scripts($buffer)
    {
        $code = '';

        foreach (\BerqWP\Integration\Rules::get('animation_scripts') as $file => $marker) {
            if (strpos($buffer, $marker) !== false) {
                $code .= file_get_contents(optifer_PATH . 'assets/compat/' . $file) . "\n";
            }
        }

        if ($code === '') {
            return '';
        }

        // Shared by the scripts: is any part of the element on the screen
        $in_view = 'function berqwpInView(el){var r=el.getBoundingClientRect();return r.top<window.innerHeight&&r.bottom>0&&r.left<window.innerWidth&&r.right>0;}';

        return "<script id='berqwp-animations' data-berqwp>\n(function(){\n$in_view\n$code})();\n</script>";
    }

    /**
     * Styles this page needs, for the head.
     */
    static function styles($buffer)
    {
        $css = '';

        foreach (['' => self::ALWAYS] + \BerqWP\Integration\Rules::get('animation_styles') as $marker => $rule) {
            if ($marker === '' || strpos($buffer, $marker) !== false) {
                $css .= $rule;
            }
        }

        return "<style id='berqwp-animations-css'>$css</style>";
    }
}
