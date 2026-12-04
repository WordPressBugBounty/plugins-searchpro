<?php
/**
 * Lordicon: its icon element script runs normally.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('script_compat', [
    'Lordicon icons' => [
        'when' => '/wp-content/plugins/lordicon-interactive-icons/dist/element.js',
        'scripts' => ['/wp-content/plugins/lordicon-interactive-icons/dist/element.js'],
    ],
]);
