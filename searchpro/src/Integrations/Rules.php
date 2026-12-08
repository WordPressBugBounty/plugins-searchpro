<?php

namespace BerqWP\Integration;

if (!defined('ABSPATH')) exit;

/**
 * Compatibility rules for specific plugins, themes and services. Each integration file adds its
 * own when it's loaded, the optimizers read them by kind and stay generic:
 *
 *   script_compat       ScriptCompat: ['when' => text or [texts], 'scripts' => [keywords]] by name
 *   js_excludes         PageOptimizer: scripts that always run normally
 *   js_no_defer         PageOptimizer: excluded scripts that must not be deferred
 *   js_leave_alone      PageOptimizer: scripts left exactly as they are
 *   js_exclude_with     PageOptimizer: plugin folder => scripts excluded along with that plugin
 *   js_buffer           PageOptimizer: callables that clean the page before its scripts are handled
 *   page_scripts        PageOptimizer: JavaScript added at the end of the page
 *   lazyload_skip       PageOptimizer: images with this text in their tag aren't lazy loaded
 *   iframe_lazyload_skip PageOptimizer: iframes with this text in their tag aren't lazy loaded
 *   animation_scripts   AnimationCompat: script file in assets/compat => text the page must contain
 *   animation_styles    AnimationCompat: text the page must contain => CSS
 *   self_host_skip      SelfHostAssets: hosts that must load from their own servers
 *   exclude_services    The exclude pickers' services: keyword => name
 *   used_css_fixes      Premium RemoveUnusedCSS: text the page must contain => CSS
 *   css_excludes        Premium RemoveUnusedCSS: stylesheets that are never held back
 *   used_css_keep       Premium UsedCSS: selector patterns that are always kept
 *   used_css_js_classes Premium UsedCSS: classes scripts add to <html> or <body>
 *   third_party_scripts Premium ThirdPartyScripts: the services it can delay
 *   cookie_banners      Premium CookieBanner: the banners it can show on first paint
 *
 * Every kind can also be changed with the filter "berqwp_rules_<kind>". The prefix keeps them
 * apart from older filters with the same name, like berqwp_js_excludes, which take two arguments.
 */
class Rules
{
    private static $rules = [];

    /**
     * Adds rules of one kind. Lists are appended, keyed rules (name => rule) merged.
     */
    static function add($kind, array $items)
    {
        self::$rules[$kind] = array_merge(self::$rules[$kind] ?? [], $items);
    }

    static function get($kind)
    {
        return (array) apply_filters('berqwp_rules_' . $kind, self::$rules[$kind] ?? []);
    }
}
