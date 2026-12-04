<?php

namespace BerqWP\CLI;

if (!defined('ABSPATH')) exit;

use BerqWP\Cache\Cloudflare as Api;
use WP_CLI;

/**
 * The Cloudflare Edge Cache connection. Connecting is done on the Integration page.
 */
class Cloudflare
{
    /**
     * Shows the connected zone and the cache rule version.
     *
     * ## EXAMPLES
     *
     *     wp berqwp cloudflare status
     */
    function status()
    {
        $saved = get_option('berqwp_cf_creden');
        if (!Api::connected()) {
            WP_CLI::log('Cloudflare isn\'t connected.');
            return;
        }

        WP_CLI\Utils\format_items('table', [
            ['field' => 'zone', 'value' => $saved['zone'] ?? $saved['zoneid']],
            ['field' => 'sign in', 'value' => empty($saved['email']) ? 'API token' : 'Global API key (from 4.x)'],
            ['field' => 'rule', 'value' => Api::rule_is_outdated() ? 'outdated, updates in the background' : 'version ' . Api::RULE_VERSION],
        ], ['field', 'value']);
    }

    /**
     * Purges everything from the Cloudflare cache.
     *
     * ## EXAMPLES
     *
     *     wp berqwp cloudflare purge
     */
    function purge()
    {
        $cloudflare = Api::connected();
        if (!$cloudflare) {
            WP_CLI::error('Cloudflare isn\'t connected.');
        }

        $result = $cloudflare->purge_all_cache();
        if (empty($result['success'])) {
            WP_CLI::error($result['message']);
        }

        WP_CLI::success('Cloudflare cache purged.');
    }

    /**
     * Writes the cache rule to the zone now, even when it's current. Use it after
     * the rule was edited or deleted in the Cloudflare dashboard.
     *
     * ## EXAMPLES
     *
     *     wp berqwp cloudflare sync
     */
    function sync()
    {
        $cloudflare = Api::connected();
        if (!$cloudflare) {
            WP_CLI::error('Cloudflare isn\'t connected.');
        }

        $result = $cloudflare->update_cache_rules();
        if (empty($result['success'])) {
            WP_CLI::error('Cloudflare refused the rule: ' . $result['message']);
        }

        WP_CLI::success('Cache rule written, version ' . Api::RULE_VERSION . '.');
    }
}
