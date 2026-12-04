<?php
/**
 * The Plus Addons for Elementor: its off-canvas panel keeps its styles.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('used_css_keep', [
    '/^\.plus-canvas-content-wrap/',
]);
