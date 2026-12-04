<?php
/**
 * Smart Slider 3: it adds its CSS and scripts to the page in its own output buffer, which closes
 * after BerqWP's. BerqWP would optimize and cache the page without them, and the slider would
 * never start. Smart Slider's own step runs first. It adds them only once, so the page isn't
 * changed again when its buffer closes. Smart Slider does the same for WP Rocket.
 */

namespace BerqWP\Integration\Plugin;

if (!defined('ABSPATH')) exit;

class SmartSlider {
    static function add_assets($buffer) {
        return apply_filters('wordpress_prepare_output', $buffer);
    }
}

add_filter('berqwp_page_buffer', [SmartSlider::class, 'add_assets']);
