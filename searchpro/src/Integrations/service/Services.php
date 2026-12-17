<?php
/**
 * Lists that cover many third-party services: hosts Self-Host External Assets never copies, and
the services offered in the exclude pickers on the CSS & JavaScript page.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

// They serve content per visitor, check where they are loaded from, or load more files relative to themselves
Rules::add('self_host_skip', [
    'google.com/recaptcha',
    'gstatic.com/recaptcha',
    'hcaptcha.com',
    'challenges.cloudflare.com',
    'js.stripe.com',
    'paypal.com',
    'paypalobjects.com',
    'maps.googleapis.com',
    'maps.google.com',
    'apis.google.com',
    'accounts.google.com',
    'googletagmanager.com',
    'google-analytics.com',
    'googlesyndication.com',
    'googleadservices.com',
    'doubleclick.net',
    'connect.facebook.net',
    'youtube.com',
    'player.vimeo.com',
    // Analytics that find their server from the script's own address, a copy sends the tracking to the wrong place
    'rybbit.io',
    'plausible.io',
    'cloud.umami.is',
    'usefathom.com',
    // LeadConnector (GoHighLevel) chat loads chat-widget/chat-widget.esm.js next to its loader
    'leadconnectorhq.com',
]);

// The exclude pickers' Services: keyword in the script or stylesheet => name
Rules::add('exclude_services', [
    'googletagmanager.com' => 'Google Tag Manager',
    'google-analytics.com' => 'Google Analytics',
    'recaptcha' => 'reCAPTCHA',
    'js.stripe.com' => 'Stripe',
    'paypal.com/sdk' => 'PayPal',
    'connect.facebook.net' => 'Meta Pixel',
    'maps.googleapis.com' => 'Google Maps',
    'hotjar.com' => 'Hotjar',
]);
