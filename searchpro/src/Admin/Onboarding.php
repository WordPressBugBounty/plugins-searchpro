<?php

namespace BerqWP\Admin;

if (!defined('ABSPATH')) exit;

use BerqWP\License;

/**
 * The first run after installing: a speed test, the results, then BerqWP Basic (name and
 * email) or BerqWP Premium (connect on berqwp.com), then the dashboard.
 *
 * The test scores the homepage three ways. Today: the homepage with a query string, which
 * BerqWP doesn't cache, so it's the page as WordPress makes it. Basic: the homepage BerqWP
 * has cached. Premium: a copy the BerqWP speed test optimizes. The browser runs Google
 * PageSpeed on the first two, berqwp.com runs the Premium one at the same time.
 *
 * berqwp.com is behind the Cloudflare browser check, so everything a person does there goes
 * through their browser: the test, the Basic sign up and the Premium connect. Only the
 * connect code exchange and license checks come from this server.
 *
 * Only new installs see it. Sites updating from 4.x never run the activation hook.
 */
class Onboarding
{
    const STATE = 'berqwp_onboarding';

    // Google PageSpeed API key for the "no BerqWP" and "Basic" scores, which the browser asks
    // Google for itself. Google refuses most tests without a key. They run in the browser because
    // Cloudflare stops requests to berqwp.com after 100 seconds, and a test can take longer.
    // Anyone can read it in the plugin, so it's restricted to the PageSpeed API in Google Cloud.
    const PAGESPEED_KEY = 'AIzaSyA8--BC9V14ndh-nGm6d8k1ORmBpWbI_cY';

    public static $instance = null;

    static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    function __construct()
    {
        foreach (['test', 'connect', 'status', 'finish'] as $action) {
            add_action('wp_ajax_berqwp_onb_' . $action, [$this, 'ajax_' . $action]);
        }
        add_action('admin_init', [$this, 'handle_return']);
    }

    // Shown instead of the settings until it's finished. "done" shows the last step.
    static function state()
    {
        // It's all about berqwp.com, so white-labelled sites skip it, see WHITE-LABEL.md
        if (!bwp_show_account()) {
            return '';
        }

        return (string) get_option(self::STATE, '');
    }

    static function start()
    {
        if (get_option('berqwp_onboarded') === false && License::key() === '' && bwp_show_account()) {
            update_option(self::STATE, 'test', false);
        }
    }

    // berqwp.com, or the staging copy License::api() points at
    static function site()
    {
        return License::site();
    }

    private function verify()
    {
        check_ajax_referer(App::NONCE, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('You are not allowed to do this.', 'searchpro')], 403);
        }
    }

    private static function api($method, $route, $body = [])
    {
        $url = License::api() . $route;
        $response = $method === 'GET'
            ? wp_remote_get(add_query_arg($body, $url), ['timeout' => 20])
            : wp_remote_post($url, ['timeout' => 20, 'body' => $body]);

        $data = json_decode(wp_remote_retrieve_body($response), true);

        if (is_wp_error($response) || !is_array($data)) {
            return new \WP_Error('berqwp_onb', sprintf(/* translators: %s: plugin name */ __('%s couldn’t reach its server. Try again in a moment.', 'searchpro'), berqwp_plugin_name()));
        }

        if (wp_remote_retrieve_response_code($response) !== 200) {
            return new \WP_Error('berqwp_onb', $data['message'] ?? __('Something went wrong. Please try again.', 'searchpro'));
        }

        return $data;
    }

    /**
     * The pages the browser tests on Google PageSpeed itself. "none" has ?nocache, which makes
     * BerqWP skip its cache and tells the host's caches to skip theirs, so it's the page as
     * WordPress makes it. Yoast SEO keeps the parameter (YoastSEO integration), where an unknown
     * one was redirected away and the test measured the cached page. The value changes every
     * time, so a CDN can't answer with an earlier copy.
     */
    static function test_urls()
    {
        $home = home_url('/');

        return [
            'none' => add_query_arg('nocache', strtolower(wp_generate_password(8, false)), $home),
            'basic' => $home,
        ];
    }

    /**
     * Asked every few seconds until the homepage is cached. Then the browser tests "none" and
     * "basic" on PageSpeed, and for "premium" asks berqwp.com for the cloud speed test's copy of the
     * homepage and tests that. berqwp.com is behind the Cloudflare browser check, so the visitor's
     * browser talks to it, not this server.
     */
    function ajax_test()
    {
        $this->verify();

        $home = home_url('/');
        $cached = bwp_get_cache_dir() . bwp_build_cache_path($home) . '/index.html.gz';

        if (!file_exists($cached)) {
            \BerqWP\Queue\Runner::getInstance()->add($home, 1);
            \BerqWP\Queue\Runner::dispatch();

            // Usually cached within seconds. Still waiting after 20, so find out why.
            $since = (int) get_transient('berqwp_onb_warming');
            if (!$since) {
                set_transient('berqwp_onb_warming', time(), HOUR_IN_SECONDS);
            }
            $reason = $since && time() - $since > 20 ? self::warming_reason($home) : '';

            // A run this server couldn't start by itself, the browser opens it instead
            wp_send_json_success(['phase' => 'warming', 'reason' => $reason, 'worker' => \BerqWP\Queue\Runner::stalled_worker_url()]);
        }

        delete_transient('berqwp_onb_warming');
        wp_send_json_success(['phase' => 'ready', 'home' => $home, 'urls' => self::test_urls()]);
    }

    /**
     * Why the homepage isn't cached yet. The queue optimizes a page by requesting it from this
     * server, so most of the time the site can't reach itself. Checked once a minute at most.
     */
    static function warming_reason($home)
    {
        $reason = get_transient('berqwp_onb_reason');
        if ($reason !== false) {
            return $reason;
        }

        $reason = self::reason_from_response(wp_remote_get($home, [
            'timeout' => 15,
            'redirection' => 0,
            'sslverify' => false,
            'user-agent' => 'BerqWP Queue',
        ]));

        if ($reason === '') {
            global $wpdb;
            $item = $wpdb->get_row($wpdb->prepare('SELECT status, attempts FROM ' . \BerqWP\Queue\Queue::table() . ' WHERE url_hash = %s', md5($home)), ARRAY_A);

            if (!empty($item) && $item['status'] === 'failed') {
                $reason = __('Your homepage loads, but optimizing it failed. The BerqWP log has the details.', 'searchpro');
            }
        }

        set_transient('berqwp_onb_reason', $reason, MINUTE_IN_SECONDS);

        return $reason;
    }

    // What a request from this server to its own homepage says about the queue. Empty when it looks fine.
    static function reason_from_response($response)
    {
        if (is_wp_error($response)) {
            /* translators: %s: the error */
            return sprintf(__('Your site can’t load its own homepage (%s). BerqWP optimizes pages by requesting them from your server, so ask your host to allow requests from the server to its own site.', 'searchpro'), $response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code >= 300 && $code < 400) {
            /* translators: %s: the address it redirects to */
            return sprintf(__('Your homepage redirects to %s. Make the WordPress Address and Site Address in Settings › General match your real address.', 'searchpro'), wp_remote_retrieve_header($response, 'location'));
        }

        if (in_array($code, [401, 403, 429, 503], true)) {
            /* translators: %d: HTTP status code */
            return sprintf(__('Your homepage answered %d to a request from your own server. A password, firewall or bot protection, like Cloudflare, is blocking it. Allow the user agent “BerqWP Queue”.', 'searchpro'), $code);
        }

        if ($code !== 200) {
            /* translators: %d: HTTP status code */
            return sprintf(__('Your homepage answered %d to a request from your own server.', 'searchpro'), $code);
        }

        return '';
    }

    /**
     * The Basic sign up form goes to berqwp.com in the browser, which signs the customer up
     * and sends them back here (handle_return), for the same Cloudflare reason as the test.
     */
    static function subscribe_url()
    {
        return License::api() . 'onboarding/subscribe';
    }

    static function subscribe_return_url()
    {
        return admin_url('admin.php?page=berqwp&berqwp_subscribed=1');
    }

    /**
     * The link to berqwp.com, from the onboarding or the License page. The state comes
     * back with the customer, so only this site's own request can finish the connection.
     */
    function ajax_connect()
    {
        $this->verify();

        wp_send_json_success(['url' => self::connect_url(self::new_state(), sanitize_key(wp_unslash($_POST['view'] ?? '')))]);
    }

    // A new one-time state for a connect, valid for two hours
    static function new_state()
    {
        $state = strtolower(wp_generate_password(32, false));
        set_transient('berqwp_onb_state', $state, 2 * HOUR_IN_SECONDS);

        return $state;
    }

    /**
     * A link that starts a connect from any admin page, like the "Download BerqWP Premium"
     * notice. It opens this site, which makes the state and sends the browser on to berqwp.com.
     * There the customer downloads Premium and adds the site, then comes back to the License page.
     */
    static function connect_start_url()
    {
        return wp_nonce_url(admin_url('admin.php?page=berqwp&view=license&berqwp_connect_start=1'), 'berqwp_connect_start');
    }

    // The customer comes back to the page they started from, the License page or the onboarding
    static function connect_url($state, $view = '')
    {
        $return = admin_url('admin.php?page=berqwp' . ($view !== '' ? '&view=' . $view : ''));

        return add_query_arg([
            'berqwp_connect' => 1,
            'site' => rawurlencode(home_url('/')),
            'return' => rawurlencode($return),
            'state' => $state,
        ], self::site());
    }

    /**
     * Back from berqwp.com: swap the one-time code for the license key and activate it.
     */
    function handle_return()
    {
        // From connect_start_url(): on to berqwp.com, a real visit like the Connect button's
        if (!empty($_GET['berqwp_connect_start']) && current_user_can('manage_options')
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'berqwp_connect_start')) {
            wp_redirect(self::connect_url(self::new_state(), 'license'));
            exit;
        }

        // Back from the Basic sign up on berqwp.com
        if (!empty($_GET['berqwp_subscribed']) && current_user_can('manage_options')) {
            if (self::state() !== '') {
                update_option(self::STATE, 'done', false);
            }
            wp_safe_redirect(remove_query_arg('berqwp_subscribed'));
            exit;
        }

        if (empty($_GET['berqwp_connect_code']) || !current_user_can('manage_options')) {
            return;
        }

        $state = get_transient('berqwp_onb_state');

        if (!$state || !hash_equals($state, sanitize_key(wp_unslash($_GET['berqwp_connect_state'] ?? '')))) {
            // Older than two hours, or a newer Connect click replaced it
            self::connect_failed(__('This connect link expired. Click Continue to berqwp.com again.', 'searchpro'));
        } else {
            delete_transient('berqwp_onb_state');

            $answer = self::api('POST', 'connect/exchange', [
                'code' => sanitize_key(wp_unslash($_GET['berqwp_connect_code'])),
                'site_url' => home_url('/'),
            ]);

            if (!is_wp_error($answer) && !empty($answer['license_key'])) {
                License::activate(sanitize_text_field($answer['license_key']));
                // From the License page there's no onboarding to finish
                if (self::state() !== '') {
                    update_option(self::STATE, 'done', false);
                }
                update_option('bwp_require_flush_cache', 1);
            } else {
                self::connect_failed(is_wp_error($answer) ? $answer->get_error_message() : __('Something went wrong. Please try again.', 'searchpro'));
            }
        }

        // Back to the same page, without the code
        wp_safe_redirect(remove_query_arg(['berqwp_connect_code', 'berqwp_connect_state']));
        exit;
    }

    /**
     * Kept for the next page, which shows it on the Premium step (or the License page) instead
     * of starting the onboarding over from the speed test.
     */
    static function connect_failed($message)
    {
        set_transient('berqwp_connect_error_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS);
    }

    // The message from a connect that didn't work, shown once
    static function connect_error()
    {
        $key = 'berqwp_connect_error_' . get_current_user_id();
        $message = (string) get_transient($key);
        delete_transient($key);

        return $message;
    }

    /**
     * The onboarding tab asks this while the customer finishes on berqwp.com in another tab.
     * Finished when the site came back connected, or came back with an error to show. The error
     * stays for the page to show after it reloads.
     */
    function ajax_status()
    {
        $this->verify();

        wp_send_json_success(['finished' => self::connect_finished()]);
    }

    // Back from berqwp.com: connected, or with an error. Peeks at the error without using it up.
    static function connect_finished()
    {
        return self::state() === 'done' || get_transient('berqwp_connect_error_' . get_current_user_id()) !== false;
    }

    function ajax_finish()
    {
        $this->verify();

        delete_option(self::STATE);
        update_option('berqwp_onboarded', 1, false);
        do_action('berqwp_cache_warmup');

        wp_send_json_success();
    }
}
