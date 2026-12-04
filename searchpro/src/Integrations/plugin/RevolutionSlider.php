<?php
/**
 * Slider Revolution: images it lazy loads itself.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('lazyload_skip', ['rs-lazyload']);
