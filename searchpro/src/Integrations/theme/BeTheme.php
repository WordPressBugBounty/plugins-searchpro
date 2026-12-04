<?php
/**
 * BeTheme: images it lazy loads itself.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('lazyload_skip', ['mfn-lazy']);
