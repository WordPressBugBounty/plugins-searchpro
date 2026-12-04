<?php
/**
 * Salient: hover images and its own lazy loading.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('animation_styles', [
    'img-with-aniamtion-wrap'   => '.hover-wrap{opacity:1!important}',
]);

// Images Salient lazy loads itself
Rules::add('lazyload_skip', ['data-nectar-img-src']);
