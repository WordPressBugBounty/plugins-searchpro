<?php

namespace BerqWP\Integration\Plugin;

if (!defined('ABSPATH')) exit;

// WPForms prints its settings in a script with no id and no plugin path. Excluded with the plugin,
// or WPForms' code runs first and the form fails with "wpforms_settings is not defined".
\BerqWP\Integration\Rules::add('js_exclude_with', [
    '/plugins/wpforms-lite/' => ['var wpforms_settings'],
    '/plugins/wpforms/' => ['var wpforms_settings'],
]);

class berqWPformsInt {
    function __construct() {
        add_filter( 'wpforms_form_token_check_before_today', [$this, 'increase_token_ttl'] );
    }

    function increase_token_ttl( $times ) {
        // Add token lifespans for each day up to 30 days.
        for ( $day = 1; $day <= 30; $day++ ) {
            $times[] = $day * DAY_IN_SECONDS;
        }
        return $times;
    }

    
}

new berqWPformsInt();
