<?php
/**
 * Media Grid: its lightbox fills the video iframe itself.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('iframe_lazyload_skip', ['mg_video_iframe']);
