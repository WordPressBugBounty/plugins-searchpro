<?php
/**
 * Woodmart: elements its animation script reveals.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('animation_scripts', [
    'woodmart-animations.js'    => '/wp-content/themes/woodmart/js/scripts/global/animations.min.js',
]);
