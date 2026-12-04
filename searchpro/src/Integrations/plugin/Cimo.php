<?php
/**
 * Cimo Image Optimizer: gallery images it loads itself, from a blurred placeholder.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('lazyload_skip', ['data-cimo-lqip-src']);
