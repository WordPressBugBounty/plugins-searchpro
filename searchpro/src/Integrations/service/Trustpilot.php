<?php
/**
 * Trustpilot: its widgets load right away.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('script_compat', [
    'Trustpilot widgets' => [
        'when' => 'tp.widget.bootstrap.min.js',
        'scripts' => ['tp.widget.bootstrap.min.js'],
    ],
]);
