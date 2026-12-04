<?php
/**
 * ShortPixel Adaptive Images: its loader runs normally.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('script_compat', [
    'ShortPixel adaptive images' => [
        'when' => 'cdn.shortpixel.ai',
        'scripts' => ['w.spaiDomain="cdn.shortpixel.ai"', 'w.spaiDomain = "cdn.shortpixel.ai"'],
    ],
]);
