<?php

namespace BerqWP;

if (!defined('ABSPATH')) exit;

/**
 * The BerqWP Premium license. The site asks berqwp.com, berqwp.com never calls the site.
 *
 *   active                   premium features, updates and the BerqWP image servers and CDN
 *   expired                  premium features keep working with the installed version,
 *                            no updates, no image servers or CDN
 *   anything else            (blocked, invalid, not registered on this site) Basic only
 *
 * AppSumo licenses get fluid images only with the Fluid Images add-on subscription.
 * The last answer is kept, a check that can't reach berqwp.com changes nothing.
 */
class License
{
    const API = 'https://berqwp.com/wp-json/berqwp/v1/';
    const CHECK_HOOK = 'berqwp_license_check';
    const OPTION = 'berqwp_license';

    // The add-on AppSumo licenses need for fluid images
    const FLUID_ADDON = 'fluid_images';

    // "pending" after upgrading to Premium, "done" once Premium switched to Turbo
    const TURBO_OPTION = 'berqwp_premium_turbo';

    // The tier the cached pages were built with, "basic" or "premium"
    const TIER_OPTION = 'berqwp_cache_tier';

    static function init()
    {
        add_action(self::CHECK_HOOK, [__CLASS__, 'refresh']);
        add_action('init', [__CLASS__, 'schedule']);
        // After plugins_loaded, so BerqWP Premium had its chance to start
        add_action('wp_loaded', [__CLASS__, 'sync_cache_tier']);
    }

    // Premium optimizes pages only when it's installed and the site has a license
    static function tier()
    {
        return defined('BERQWP_PREMIUM_VERSION') && self::is_valid() ? 'premium' : 'basic';
    }

    /**
     * Pages are built again when the site moves between Basic and Premium: after upgrading
     * (license first or Premium plugin first), after renewing, and when Premium stops.
     * Cached pages would otherwise keep the old tier's optimizations until they expire.
     */
    static function sync_cache_tier()
    {
        if (isset($_GET[\BerqWP\Queue\Runner::PARAM]) || !self::tier_changed(self::tier())) {
            return;
        }

        global $berq_log;
        if ($berq_log) {
            $berq_log->info('The site is on ' . (self::tier() === 'premium' ? 'Premium' : 'Basic') . ' now, rebuilding the cache.');
        }

        \BerqWP\Cache\PageCache::getInstance()->delete_cache_files();
        do_action('berqwp_cache_warmup');
    }

    /**
     * Saves the tier, true when it's different from the one the cache was built with.
     * The first time there's nothing to compare with, so nothing is rebuilt.
     */
    static function tier_changed($tier)
    {
        $built = get_option(self::TIER_OPTION);

        if ($built === $tier) {
            return false;
        }

        update_option(self::TIER_OPTION, $tier);

        return $built !== false;
    }

    static function schedule()
    {
        $scheduled = wp_next_scheduled(self::CHECK_HOOK);

        if (self::key() !== '' && !$scheduled) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CHECK_HOOK);
        } elseif (self::key() === '' && $scheduled) {
            wp_clear_scheduled_hook(self::CHECK_HOOK);
        }

        // Sites from 4.1.20 have a key but no v5 answer yet
        if (self::key() !== '' && !self::data() && !get_transient('berqwp_license_first_check')) {
            set_transient('berqwp_license_first_check', 1, HOUR_IN_SECONDS);
            self::refresh();
        }
    }

    static function key()
    {
        return (string) berqwp_get_license_key();
    }

    /**
     * The last answer from berqwp.com: status, plan, appsumo, addons, expires, message, checked.
     */
    static function data()
    {
        $data = berqwp_get_network_option(self::OPTION);

        return is_array($data) ? $data : [];
    }

    static function status()
    {
        return (string) (self::data()['status'] ?? '');
    }

    // Premium features are on
    static function is_valid()
    {
        return in_array(self::status(), ['active', 'expired'], true);
    }

    // Updates and the BerqWP image servers and CDN
    static function can_use_cloud()
    {
        return self::status() === 'active';
    }

    // This site's Page CDN status on berqwp.com, empty when it was never connected
    static function page_cdn()
    {
        $status = (string) (self::data()['page_cdn'] ?? '');

        return $status === 'not_connected' ? '' : $status;
    }

    static function can_use_fluid_images()
    {
        $data = self::data();

        return self::can_use_cloud() && (empty($data['appsumo']) || in_array(self::FLUID_ADDON, (array) ($data['addons'] ?? []), true));
    }

    /**
     * Registers this site on the license and saves the key.
     *
     * @return array|\WP_Error the answer
     */
    static function activate($key)
    {
        $was_valid = self::is_valid();
        $answer = self::request('activate', $key);

        if (is_wp_error($answer)) {
            return $answer;
        }

        if (!empty($answer['success'])) {
            berqwp_update_license_key($key);
            self::save($answer);

            // Upgraded from Basic. BerqWP Premium starts in Turbo, see \BerqWP\Premium\Modes::start_turbo().
            // Only once per site, so a mode picked later is never changed.
            if (!$was_valid && self::is_valid() && get_option(self::TURBO_OPTION) === false) {
                update_option(self::TURBO_OPTION, 'pending', false);
            }
        }

        return $answer;
    }

    /**
     * Frees this site's slot on the license and forgets the key.
     */
    static function deactivate()
    {
        if (self::key() !== '') {
            self::request('deactivate', self::key());
        }

        berqwp_remove_license_key();
        berqwp_delete_network_option(self::OPTION);
        self::forget_updates();
        wp_clear_scheduled_hook(self::CHECK_HOOK);
    }

    /**
     * The daily check, and the Refresh button on the License page. Without an answer
     * from berqwp.com the last one stays.
     *
     * @return array|\WP_Error|null the answer, null without a key
     */
    static function refresh()
    {
        if (self::key() === '') {
            return null;
        }

        $answer = self::request('check', self::key());

        if (!is_wp_error($answer)) {
            self::save($answer);
        }

        return $answer;
    }

    private static function save($answer)
    {
        // A new status can change whether updates come with a download link
        if (sanitize_key($answer['status'] ?? '') !== self::status()) {
            self::forget_updates();
        }

        berqwp_update_network_option(self::OPTION, [
            'status' => sanitize_key($answer['status'] ?? ''),
            'plan' => sanitize_text_field($answer['plan'] ?? ''),
            'appsumo' => !empty($answer['appsumo']),
            'addons' => array_map('sanitize_key', (array) ($answer['addons'] ?? [])),
            'expires' => sanitize_text_field($answer['expires'] ?? ''),
            'message' => sanitize_text_field($answer['message'] ?? ''),
            'email' => sanitize_email($answer['email'] ?? ''),
            'sites_used' => (int) ($answer['sites_used'] ?? 0),
            'sites_max' => (int) ($answer['sites_max'] ?? 0),
            // Page CDN on berqwp.com for this site: active, dns_pending, disconnecting...
            'page_cdn' => sanitize_key($answer['page_cdn'] ?? ''),
            'checked' => time(),
        ]);
    }

    /**
     * @return array|\WP_Error
     */
    // WordPress asks for updates again, with the license as it is now
    private static function forget_updates()
    {
        delete_site_transient('berqwp_premium_update');
        delete_site_transient('update_plugins');
    }

    // berqwp.com, or a staging copy set with the BERQWP_API_URL constant
    static function api()
    {
        return defined('BERQWP_API_URL') ? trailingslashit(BERQWP_API_URL) : self::API;
    }

    /**
     * A page on berqwp.com, like site('license-key/'). On the staging copy that BERQWP_API_URL
     * points at, the same page there, so testing never sends anyone to the live site.
     */
    static function site($path = '')
    {
        return preg_replace('#/wp-json/.*$#', '/', self::api()) . ltrim($path, '/');
    }

    private static function request($action, $key)
    {
        $response = wp_remote_post(self::api() . 'license', [
            'timeout' => 20,
            'body' => ['license_key' => $key, 'site_url' => home_url(), 'action' => $action],
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $answer = json_decode(wp_remote_retrieve_body($response), true);

        if (wp_remote_retrieve_response_code($response) !== 200 || !is_array($answer) || !isset($answer['status'])) {
            return new \WP_Error('berqwp_license', sprintf(/* translators: %s: plugin name */ __('%s couldn’t reach its license server. Try again in a moment.', 'searchpro'), berqwp_plugin_name()));
        }

        return $answer;
    }
}
