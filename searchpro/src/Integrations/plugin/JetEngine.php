<?php
/**
 * JetEngine: listing grid items its script reveals.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('animation_styles', [
    'jet-listing-grid__item'    => 'body:not(.wp-admin) .jet-listing-grid__item:not(.is-visible){visibility:visible!important}',
]);
