<?php
/**
 * Google Partner badge: its script loads the badge image itself.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('lazyload_skip', ['mti-google-partner-logo']);
