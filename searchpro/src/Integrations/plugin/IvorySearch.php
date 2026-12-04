<?php
/**
 * Ivory Search: its stylesheet loads normally and its menu search keeps its styles.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('css_excludes', [
    '/public/css/ivory-search.min.css',
]);

Rules::add('used_css_keep', [
    '/^\.is-menu$/',
    '/^\.is-menu.is-dropdown/',
]);
