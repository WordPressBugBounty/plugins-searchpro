<?php

namespace BerqWP;

if (!defined('ABSPATH')) exit;

/**
 * Writes slow page loads to the BerqWP log, so a site that hangs shows which pages.
 * Nothing is written while things are fast.
 */
class SlowLog
{
    const SLOW_PAGE = 10.0;

    static function init()
    {
        add_action('shutdown', [__CLASS__, 'page'], 9999);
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
     * A page the queue is optimizing. The queue log already has its timings, so these would
     * only fill the log.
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
        $logged_in = function_exists('is_user_logged_in') && is_user_logged_in();

        return self::is_tracked($logged_in, is_admin() && !wp_doing_ajax());
    }

    private static function log($message)
    {
        global $berq_log;

        if ($berq_log) {
            $berq_log->warning($message);
        }
    }
}
