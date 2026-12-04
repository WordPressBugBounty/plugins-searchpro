<?php

namespace BerqWP;

if (!defined('ABSPATH')) exit;

/**
 * Writes slow outgoing HTTP requests and slow page loads to the BerqWP log, so a site that
 * hangs shows why: the address, how long it took, what came back and which plugin file sent
 * it. Nothing is written while things are fast.
 */
class SlowLog
{
    const SLOW_REQUEST = 2.0;
    const SLOW_PAGE = 10.0;

    private static $started = [];

    static function init()
    {
        add_filter('pre_http_request', [__CLASS__, 'start'], 1, 3);
        add_action('http_api_debug', [__CLASS__, 'finish'], 10, 5);
        add_action('shutdown', [__CLASS__, 'page'], 9999);
    }

    static function start($pre, $args, $url)
    {
        self::$started[$url] = [microtime(true), self::sender()];

        return $pre;
    }

    static function finish($response, $context, $class, $args, $url)
    {
        if (!isset(self::$started[$url])) {
            return;
        }

        [$start, $sender] = self::$started[$url];
        unset(self::$started[$url]);

        $seconds = microtime(true) - $start;
        if (!self::is_slow($seconds, self::SLOW_REQUEST) || !self::tracking() || self::is_queue_request($url)) {
            return;
        }

        $result = is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($response);
        $method = strtoupper($args['method'] ?? 'GET');

        self::log(sprintf('Slow request, %.1f s: %s %s, %s, sent by %s', $seconds, $method, $url, $result, $sender));
    }

    static function page()
    {
        if (empty($_SERVER['REQUEST_TIME_FLOAT'])) {
            return;
        }

        $seconds = microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT'];
        if (self::is_slow($seconds, self::SLOW_PAGE) && self::tracking() && !self::is_queue_request($_SERVER['REQUEST_URI'] ?? '')) {
            self::log(sprintf('Slow page load, %.1f s: %s', $seconds, sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? ''))));
        }
    }

    static function is_slow($seconds, $limit)
    {
        return $seconds >= $limit;
    }

    /**
     * The queue starting a page. It stops waiting on purpose after a few seconds, and the queue
     * log already has its timings, so these would only fill the log.
     */
    static function is_queue_request($url)
    {
        return strpos((string) $url, \BerqWP\Queue\Runner::PARAM . '=') !== false;
    }

    /**
     * Only what visitors get is logged. Logged-in users and admin pages are often slow for
     * reasons visitors never see, like editors, imports and updates, and would fill the log.
     * Visitors' AJAX requests (admin-ajax.php) are still logged.
     */
    static function is_tracked($logged_in, $admin_page)
    {
        return !$logged_in && !$admin_page;
    }

    private static function tracking()
    {
        // A request sent before WordPress loads its user functions is logged, it can't tell yet
        $logged_in = function_exists('is_user_logged_in') && is_user_logged_in();

        return self::is_tracked($logged_in, is_admin() && !wp_doing_ajax());
    }

    /**
     * The first plugin or theme file in the call stack, like "berqwp-premium/src/Updater.php:65".
     */
    static function sender($trace = null)
    {
        $trace = $trace ?? debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 30);
        $content = wp_normalize_path(WP_CONTENT_DIR) . '/';

        foreach ($trace as $frame) {
            $file = wp_normalize_path($frame['file'] ?? '');
            if ($file === '' || strpos($file, $content) !== 0 || strpos($file, 'searchpro/src/SlowLog.php') !== false) {
                continue;
            }

            $relative = preg_replace('#^(plugins|themes|mu-plugins)/#', '', substr($file, strlen($content)));

            return $relative . ':' . ($frame['line'] ?? 0);
        }

        return 'WordPress';
    }

    private static function log($message)
    {
        global $berq_log;

        if ($berq_log) {
            $berq_log->warning($message);
        }
    }
}
