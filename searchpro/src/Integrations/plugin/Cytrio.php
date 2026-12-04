<?php
/**
 * CYTRIO cookie banner: one banner and one revisit icon, not two.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('used_css_fixes', [
    '/cytrio-public/cookiescript/' => '.cyt-revisitIcon~.cyt-revisitIcon{display:none!important}.cyt-consent-container.cyt-main-wrapper~.cyt-consent-container.cyt-main-wrapper{display:none!important}',
]);
