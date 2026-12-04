<?php
/**
 * Avada: the mobile menu and animations, and its own lazy loading.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('script_compat', [
    'Avada mobile menu' => [
        'when' => 'var fusionNavIsCollapsed',
        'scripts' => ['var fusionNavIsCollapsed'],
    ],
]);

Rules::add('animation_scripts', [
    'avada-animations.js'       => 'id="fusion-scripts-js"',
]);

// Images Avada lazy loads itself
Rules::add('lazyload_skip', ['data-orig-src=']);

// Remove Unused CSS (Premium): selectors their scripts use, kept in the used CSS
Rules::add('used_css_keep', [
    '/^\.awb-menu.collapse-enabled/',
    '/^\.collapse-enabled/',
]);
