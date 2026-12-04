<?php
/**
 * Astra: Astra Pro's product gallery and the mobile header.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

// Astra Pro's product gallery needs jQuery right away, on product pages only
Rules::add('script_compat', [
    'Astra Pro product gallery' => [
        'when' => ['/wp-content/uploads/astra-addon/astra-addon-', ' single-product '],
        'scripts' => ['/wp-includes/js/jquery/jquery.min.js', 'var astraAddon = ', '/wp-content/uploads/astra-addon/astra-addon-'],
    ],
]);

// The header class Astra's script sets, the same way it does: below its break point the mobile
// header (ast-header-break-point), above it the desktop one (ast-desktop). Its script and its
// settings are delayed, so the break point is read from the settings' text. Also on resize.
Rules::add('page_scripts', [
    "function astraHeaderClass() {
        if (!document.querySelector('#ast-desktop-header, .main-header-bar-wrap')) return;
        var settings = document.getElementById('astra-theme-js-js-extra');
        var found = settings && settings.textContent.match(/\"break_point\":\"(\\d+)\"/);
        var mobile = window.matchMedia('(max-width: ' + ((found ? +found[1] : 921) + 0.99) + 'px)').matches;
        document.body.classList.toggle('ast-header-break-point', mobile);
        document.body.classList.toggle('ast-desktop', !mobile);
    }
    astraHeaderClass();
    window.addEventListener('resize', astraHeaderClass);",
]);

// Remove Unused CSS (Premium): selectors their scripts use, kept in the used CSS
Rules::add('used_css_keep', [
    '/^\.ast-header-break-point/',
]);

// Either header class can be on the page when it's optimized, the script sets the right one
Rules::add('used_css_js_classes', ['ast-desktop', 'ast-header-break-point']);
