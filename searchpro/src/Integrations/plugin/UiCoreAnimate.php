<?php
/**
 * UiCore Animate: elements its script reveals.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('animation_scripts', [
    'uicore-animate.js'         => '/wp-content/plugins/uicore-animate/assets/js/split.js',
]);
