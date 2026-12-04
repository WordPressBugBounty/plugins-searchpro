<?php

namespace BerqWP\CLI;

if (!defined('ABSPATH')) exit;

use BerqWP\License;
use WP_CLI;

/**
 * The BerqWP Premium license on this site.
 *
 * Named LicenseCommand so it doesn't clash with \BerqWP\License.
 */
class LicenseCommand
{
    /**
     * Shows the license as berqwp.com last answered.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : table, json or yaml.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - yaml
     * ---
     *
     * ## EXAMPLES
     *
     *     wp berqwp license status
     */
    function status($args, $assoc)
    {
        if (License::key() === '') {
            WP_CLI::log('No license key on this site.');
            return;
        }

        $key = License::key();
        $data = License::data();
        // Like the License page, 1000 sites or more counts as unlimited
        $max = (int) ($data['sites_max'] ?? 0);
        $max = $max === 0 || $max >= 1000 ? 'unlimited' : $max;
        $rows = [
            'key' => strlen($key) > 8 ? substr($key, 0, 4) . '…' . substr($key, -4) : '••••',
            'status' => License::status() ?: 'not checked yet',
            'plan' => (string) ($data['plan'] ?? ''),
            'expires' => (string) ($data['expires'] ?? ''),
            'sites' => isset($data['sites_used']) ? $data['sites_used'] . ' of ' . $max : '',
            'last_checked' => !empty($data['checked']) ? human_time_diff((int) $data['checked']) . ' ago' : '',
        ];

        if ($assoc['format'] !== 'table') {
            WP_CLI::print_value($rows, ['format' => $assoc['format']]);
            return;
        }

        $table = [];
        foreach ($rows as $field => $value) {
            $table[] = ['field' => $field, 'value' => $value];
        }
        WP_CLI\Utils\format_items('table', $table, ['field', 'value']);
    }

    /**
     * Activates a license key on this site.
     *
     * ## OPTIONS
     *
     * <key>
     * : The license key.
     *
     * ## EXAMPLES
     *
     *     wp berqwp license activate ABCD-1234-EFGH-5678
     */
    function activate($args)
    {
        $answer = License::activate(sanitize_text_field($args[0]));

        if (is_wp_error($answer)) {
            WP_CLI::error($answer->get_error_message());
        }

        if (empty($answer['success'])) {
            WP_CLI::error($answer['message'] ?? 'This license key can\'t be used on this site.');
        }

        // Pages are built again with the premium optimizations
        update_option('bwp_require_flush_cache', 1);

        WP_CLI::success(sprintf('License activated. %s is on.', berqwp_premium_name()));
    }

    /**
     * Frees this site's slot on the license and removes the key.
     *
     * ## OPTIONS
     *
     * [--yes]
     * : Don't ask to confirm.
     *
     * ## EXAMPLES
     *
     *     wp berqwp license deactivate --yes
     */
    function deactivate($args, $assoc)
    {
        WP_CLI::confirm(sprintf('Deactivate the license on this site? %s turns off here.', berqwp_premium_name()), $assoc);
        License::deactivate();

        WP_CLI::success('License deactivated on this site.');
    }

    /**
     * Asks berqwp.com for the license now, instead of waiting for the daily check.
     *
     * ## EXAMPLES
     *
     *     wp berqwp license refresh
     */
    function refresh()
    {
        $answer = License::refresh();

        if ($answer === null) {
            WP_CLI::error('No license key on this site.');
        }

        if (is_wp_error($answer)) {
            WP_CLI::error($answer->get_error_message());
        }

        WP_CLI::success('License status: ' . License::status());
    }
}
