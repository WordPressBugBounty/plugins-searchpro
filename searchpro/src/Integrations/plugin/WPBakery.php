<?php
/**
 * WPBakery: background images it loads itself.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('lazyload_skip', ['class="background-image"']);
