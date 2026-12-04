<?php
/**
 * Cookie banner plugins Preload Cookie Banner (BerqWP Premium) shows on first paint:
'when' the page contains this text, scripts with one of 'scripts' run right away.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('cookie_banners', [
    'Complianz' => [
        'when' => '/wp-content/plugins/complianz-gdpr-premium/cookiebanner/js/complianz.min.js',
        'scripts' => ['complianz', 'cmplz', 'complianz-gdpr-', 'cmplz_activated_divi_recaptcha'],
    ],
    'CookieYes' => [
        'when' => 'id="cookieyes"',
        'scripts' => ['id="cookieyes"'],
    ],
    'CYTRIO' => [
        'when' => 'cytrio-public/cookiescript/',
        'scripts' => ['cytrio-public/cookiescript/'],
    ],
    'GetTerms' => [
        'when' => 'https://gettermscmp.com/cookie-consent/embed/',
        'scripts' => ['https://gettermscmp.com/cookie-consent/embed/'],
    ],
    'My Agile Privacy' => [
        'when' => '/wp-content/plugins/myagileprivacy/',
        'scripts' => [
            'var map_full_config',
            '/wp-content/plugins/myagileprivacy/local-cache/my-agile-privacy/',
            '/wp-content/plugins/myagileprivacy/frontend/js/',
            'id="my-agile-privacy-js-extra"',
        ],
    ],
    'Real Cookie Banner' => [
        'when' => 'id="real-cookie-banner-pro-vendor-real-cookie-banner-pro-banner-js"',
        'scripts' => ['real-cookie-banner-pro', 'window.realCookieBanner'],
    ],

]);
