<?php
/**
 * Smush: images it lazy loads and fades in itself.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('animation_styles', [
    '--smush-placeholder-width' => '.lazyloading{opacity:1!important}',
]);

Rules::add('lazyload_skip', ['--smush-placeholder-width']);
