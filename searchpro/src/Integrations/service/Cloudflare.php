<?php
/**
 * Cloudflare: email address protection and Rocket Loader.
 */

namespace BerqWP\Integration\Service;

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

class Cloudflare
{
    /**
     * Cloudflare Rocket Loader renames script types (e.g. "a1b2-text/javascript") and loads
     * them itself. BerqWP can't optimize those scripts, and both delaying the same scripts
     * breaks pages. So Rocket Loader is removed and the scripts get their real type back.
     */
    static function remove_rocket_loader($buffer)
    {
        if (strpos($buffer, '/cloudflare-static/rocket-loader.min.js') === false) {
            return $buffer;
        }

        $buffer = preg_replace('#<script\b[^>]*/cloudflare-static/rocket-loader\.min\.js[^>]*>\s*</script>#i', '', $buffer);

        return preg_replace('/(<script\b[^>]*\btype\s*=\s*["\'])[^"\']*-text\/javascript(["\'])/i', '$1text/javascript$2', $buffer);
    }
}

Rules::add('script_compat', [
    'Cloudflare email protection' => [
        'when' => 'cloudflare-static/email-decode.min.js',
        'scripts' => ['cloudflare-static/email-decode.min.js'],
    ],
]);

Rules::add('js_buffer', [[Cloudflare::class, 'remove_rocket_loader']]);
