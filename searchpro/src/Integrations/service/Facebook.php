<?php
/**
 * Facebook: images from facebook.com, like the Pixel's tracking image, are never lazy loaded.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('lazyload_skip', ['facebook.com']);
