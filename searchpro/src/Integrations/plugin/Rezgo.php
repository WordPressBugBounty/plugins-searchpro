<?php
/**
 * Rezgo: the booking page loads in an iframe the plugin resizes and talks to.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('iframe_lazyload_skip', ['rezgo_content_frame']);
