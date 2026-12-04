<?php
/**
 * Blocksy: its main script runs normally.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('script_compat', [
    'Blocksy' => [
        'when' => '/wp-content/themes/blocksy/static/bundle/main.js',
        'scripts' => ['/wp-content/themes/blocksy/static/bundle/main.js', 'var ct_localizations'],
    ],
]);
