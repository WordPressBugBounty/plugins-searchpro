<?php
/**
 * Stackable: its block styles and video backgrounds.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('css_excludes', [
    '/wp-content/plugins/stackable-ultimate-gutenberg-blocks-premium/dist/frontend_blocks.css',
    '/wp-content/plugins/stackable-v3-rc1/dist/frontend_blocks.css',
    '/wp-content/plugins/stackable-v3-rc1/dist/frontend_blocks_responsive.css',
]);

Rules::add('used_css_keep', [
    '/^\.stk-video-background/',
    '/^\.stk-row/',
]);

Rules::add('used_css_fixes', [
    'stk-block'                   => '.stk-block{text-align:start}',
]);
