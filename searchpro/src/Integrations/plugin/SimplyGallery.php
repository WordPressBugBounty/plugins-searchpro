<?php
/**
 * Simply Gallery: its gallery scripts run normally.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('script_compat', [
    'Simply Gallery' => [
        'when' => 'class="sgb-gallery"',
        'scripts' => ['/wp-content/plugins/simply-gallery-block/blocks/pgcsgb.min.js', 'simply-gallery-block-script'],
    ],
    'Simply Gallery inline' => [
        'when' => 'const processGallery',
        'scripts' => ['const processGallery'],
    ],
]);
