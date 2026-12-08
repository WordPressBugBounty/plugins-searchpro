<?php
/**
 * Gravity Forms: AJAX forms post into a hidden iframe by its name, it has to be in the page.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('iframe_lazyload_skip', ['gform_ajax_frame_']);
