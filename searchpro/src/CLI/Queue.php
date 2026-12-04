<?php

namespace BerqWP\CLI;

if (!defined('ABSPATH')) exit;

use BerqWP\Admin\App;
use BerqWP\Queue\Queue as Tasks;
use BerqWP\Queue\Runner;
use WP_CLI;

/**
 * The optimization queue: pages and images waiting to be optimized.
 */
class Queue
{
    /**
     * Shows what's waiting, running and failed.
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
     *     wp berqwp queue status
     */
    function status($args, $assoc)
    {
        $rows = [];
        foreach (['page', 'image'] as $type) {
            $rows[] = [
                'type' => $type,
                'pending' => Tasks::count('pending', $type),
                'processing' => Tasks::count('processing', $type),
                'failed' => Tasks::count('failed', $type),
            ];
        }

        WP_CLI\Utils\format_items($assoc['format'], $rows, ['type', 'pending', 'processing', 'failed']);

        $current = App::stats()['current'];
        if ($assoc['format'] === 'table' && $current) {
            // Paths in other alphabets are stored encoded, like /%d7%9e.../
            WP_CLI::log('Now optimizing: ' . rawurldecode(is_array($current) ? ($current['url'] ?? '') : $current));
        }
    }

    /**
     * Starts the queue now, instead of waiting for the next background run.
     *
     * ## OPTIONS
     *
     * [--wait]
     * : Wait until the queue is empty.
     *
     * [--timeout=<seconds>]
     * : How long --wait waits at most.
     * ---
     * default: 600
     * ---
     *
     * ## EXAMPLES
     *
     *     wp berqwp queue run --wait
     */
    function run($args, $assoc)
    {
        Runner::dispatch();

        if (!empty($assoc['wait'])) {
            Command::wait((int) $assoc['timeout']);
        }

        WP_CLI::success('Queue started.');
    }

    /**
     * Puts failed pages and images back in the queue.
     *
     * ## EXAMPLES
     *
     *     wp berqwp queue retry
     */
    function retry()
    {
        $count = Tasks::retry_failed();
        Runner::dispatch();

        WP_CLI::success("$count item(s) back in the queue.");
    }

    /**
     * Empties the queue. Cached pages stay, nothing is optimized until the next change or warmup.
     *
     * ## OPTIONS
     *
     * [--yes]
     * : Don't ask to confirm.
     *
     * ## EXAMPLES
     *
     *     wp berqwp queue clear --yes
     */
    function clear($args, $assoc)
    {
        WP_CLI::confirm('Remove every page and image from the queue?', $assoc);
        Tasks::clear();

        WP_CLI::success('Queue cleared.');
    }
}
