<?php

namespace BerqWP\Queue;

if (!defined('ABSPATH')) exit;

/**
 * Tasks waiting to run: pages to optimize, and other types like images to convert.
 *
 * Stored in its own table so visitors adding pages and the runner taking
 * them can never overwrite each other, which a single option array would.
 * The url column holds what a task is about: a page URL, or an image and its width.
 */
class Queue
{
    const DB_VERSION = '2';
    const MAX_ATTEMPTS = 3;

    // Visits move a page up to this priority at most, 1 stays reserved for the home page and forced pages
    const MIN_VISIT_PRIORITY = 2;

    // A page's data while it's being built and was asked for again
    const AGAIN = '{"again":true}';

    static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'berqwp_queue';
    }

    static function install()
    {
        if (get_option('berqwp_queue_db_version') === self::DB_VERSION) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta(self::schema());

        update_option('berqwp_queue_db_version', self::DB_VERSION);
    }

    /**
     * The queue table. Also used by the tests, so they test the real table.
     */
    static function schema()
    {
        global $wpdb;
        $table = self::table();
        $charset = $wpdb->get_charset_collate();

        return "CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            type varchar(20) NOT NULL DEFAULT 'page',
            url text NOT NULL,
            url_hash char(32) NOT NULL,
            data longtext NULL,
            priority tinyint(3) unsigned NOT NULL DEFAULT 10,
            status varchar(20) NOT NULL DEFAULT 'pending',
            attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
            started_at int(10) unsigned NOT NULL DEFAULT 0,
            created_at int(10) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY url_hash (url_hash),
            KEY status_priority (status,priority,id),
            KEY type_status (type,status)
        ) $charset;";
    }

    /**
     * Add a page, or move it up if it's already waiting.
     * Lower priority numbers run first.
     *
     * $visit is true when a visitor asked for the page. Each visit moves a waiting page
     * one step up, so the pages people actually visit are optimized first.
     */
    static function add($url, $priority = 10, $visit = false)
    {
        global $wpdb;
        $table = self::table();

        // A page that failed before gets a fresh start. A page being built may have changed
        // since its build started, it's marked to be built once more when that build finishes.
        $wpdb->query($wpdb->prepare(
            "INSERT INTO $table (url, url_hash, priority, status, created_at) VALUES (%s, %s, %d, 'pending', %d)
            ON DUPLICATE KEY UPDATE
                priority = IF(%d AND LEAST(priority, VALUES(priority)) > %d, LEAST(priority, VALUES(priority)) - 1, LEAST(priority, VALUES(priority))),
                attempts = IF(status = 'processing', attempts, 0),
                data = IF(status = 'processing', %s, data),
                status = IF(status = 'processing', status, 'pending')",
            $url, md5($url), $priority, time(), $visit ? 1 : 0, self::MIN_VISIT_PRIORITY, self::AGAIN
        ));
    }

    /**
     * Add a task of another type. $key says what it's about, $data is stored with it.
     * If the task is already queued, the lists in $data are merged into what's there.
     * A failed task stays failed until Retry, so page builds don't keep asking for it.
     */
    static function add_task($type, $key, $priority, $data = [])
    {
        global $wpdb;
        $table = self::table();
        $hash = self::hash($type, $key);

        $existing = $wpdb->get_row($wpdb->prepare("SELECT id, data FROM $table WHERE url_hash = %s", $hash), ARRAY_A);

        if ($existing) {
            $merged = (array) json_decode((string) $existing['data'], true);
            foreach ($data as $name => $value) {
                $merged[$name] = is_array($value) ? array_values(array_unique(array_merge((array) ($merged[$name] ?? []), $value))) : $value;
            }
            $wpdb->update($table, ['data' => wp_json_encode($merged, JSON_UNESCAPED_SLASHES)], ['id' => $existing['id']]);
            return (int) $existing['id'];
        }

        $wpdb->insert($table, [
            'type' => $type,
            'url' => $key,
            'url_hash' => $hash,
            // Plain slashes, so count_open_mentioning() can search for a URL
            'data' => wp_json_encode($data, JSON_UNESCAPED_SLASHES),
            'priority' => $priority,
            'status' => 'pending',
            'created_at' => time(),
        ]);

        return (int) $wpdb->insert_id;
    }

    // Where a page is in the queue: pending, processing, failed, or none
    static function page_status($url)
    {
        global $wpdb;
        $table = self::table();

        return $wpdb->get_var($wpdb->prepare("SELECT status FROM $table WHERE url_hash = %s", self::hash('page', $url))) ?: 'none';
    }

    // Pages keep the plain URL hash they always had
    static function hash($type, $key)
    {
        return $type === 'page' ? md5($key) : md5($type . '|' . $key);
    }

    /**
     * Mark the next waiting task as processing and return it, or null.
     * Up to $batch[type] tasks of the same type are taken together, returned as a list.
     *
     * @param array $batch The task types that can run and how many run together, [type => count].
     *                     Pages can always run, one at a time.
     */
    static function claim($batch = [])
    {
        global $wpdb;
        $table = self::table();

        // Pages, and the types something can run. Tasks of a type whose plugin is off just wait.
        $types = array_merge(['page'], array_keys($batch));
        $in_types = implode(',', array_map(function ($type) use ($wpdb) {
            return $wpdb->prepare('%s', $type);
        }, $types));

        $item = $wpdb->get_row("SELECT * FROM $table WHERE status = 'pending' AND type IN ($in_types) ORDER BY priority ASC, id ASC LIMIT 1", ARRAY_A);

        if (empty($item)) {
            return null;
        }

        $size = max(1, (int) ($batch[$item['type']] ?? 1));
        $ids = [(int) $item['id']];

        if ($size > 1) {
            $ids = array_map('intval', $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM $table WHERE status = 'pending' AND type = %s ORDER BY priority ASC, id ASC LIMIT %d",
                $item['type'], $size
            )));
        }

        $in = implode(',', $ids);
        $claimed = $wpdb->query($wpdb->prepare(
            // The build that starts now reads the page as it is, an earlier "build again" mark is done with
            "UPDATE $table SET status = 'processing', started_at = %d, attempts = attempts + 1, data = IF(type = 'page', NULL, data) WHERE id IN ($in) AND status = 'pending'",
            time()
        ));

        if (!$claimed) {
            return null;
        }

        if ($size === 1) {
            return $item;
        }

        return $wpdb->get_results("SELECT * FROM $table WHERE id IN ($in) AND status = 'processing'", ARRAY_A);
    }

    static function get($id)
    {
        global $wpdb;
        $table = self::table();

        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id), ARRAY_A);
    }

    /**
     * Done. A page that was asked for again during its build waits for one more build.
     * Deleting first keeps this safe while add() runs at the same time: a request that
     * comes after the delete simply adds the page again.
     */
    static function complete($id)
    {
        global $wpdb;
        $table = self::table();

        $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE id = %d AND (data IS NULL OR data <> %s)", $id, self::AGAIN));
        $wpdb->query($wpdb->prepare("UPDATE $table SET status = 'pending', attempts = 0, data = NULL WHERE id = %d", $id));
    }

    /**
     * Put a page back to wait, or mark it failed after too many attempts.
     * Pass $count_attempt false when the page never ran, for example when resources were low.
     */
    static function release($id, $count_attempt = true)
    {
        global $wpdb;
        $table = self::table();
        $attempts = $count_attempt ? 'attempts' : 'GREATEST(attempts - 1, 0)';

        $wpdb->query($wpdb->prepare(
            "UPDATE $table SET attempts = $attempts, status = IF(attempts >= %d, 'failed', 'pending') WHERE id = %d",
            self::MAX_ATTEMPTS, $id
        ));
    }

    /**
     * Ids of the tasks in processing longer than $timeout. Their request died.
     */
    static function stuck($timeout)
    {
        global $wpdb;
        $table = self::table();

        return array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM $table WHERE status = 'processing' AND started_at < %d",
            time() - $timeout
        )));
    }

    /**
     * Pages stuck in processing longer than $timeout crashed, send them back.
     */
    static function release_stuck($timeout)
    {
        global $wpdb;
        $table = self::table();

        // How many were sent back, for the log
        return (int) $wpdb->query($wpdb->prepare(
            "UPDATE $table SET status = IF(attempts >= %d, 'failed', 'pending') WHERE status = 'processing' AND started_at < %d",
            self::MAX_ATTEMPTS, time() - $timeout
        ));
    }

    static function count($status = 'pending', $type = null)
    {
        global $wpdb;
        $table = self::table();

        if ($type !== null) {
            return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status = %s AND type = %s", $status, $type));
        }

        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE status = %s", $status));
    }

    /**
     * Tasks of a type that are waiting or running and whose data mentions $text.
     */
    static function count_open_mentioning($type, $text)
    {
        global $wpdb;
        $table = self::table();

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE type = %s AND status IN ('pending', 'processing') AND data LIKE %s",
            $type, '%' . $wpdb->esc_like(wp_json_encode($text, JSON_UNESCAPED_SLASHES)) . '%'
        ));
    }

    /**
     * Gives every failed page a fresh start.
     */
    static function retry_failed()
    {
        global $wpdb;
        $table = self::table();

        return (int) $wpdb->query("UPDATE $table SET status = 'pending', attempts = 0 WHERE status = 'failed'");
    }

    /**
     * Removes failed pages and images. A full flush does it: pages are built again from
     * scratch, so old failures no longer say anything. Waiting and running tasks stay.
     *
     * @return int how many were removed
     */
    static function clear_failed()
    {
        global $wpdb;
        $table = self::table();

        return (int) $wpdb->query("DELETE FROM $table WHERE status = 'failed'");
    }

    /**
     * A full flush starts over: failed pages are removed, and pages stuck in processing longer
     * than $timeout go back to waiting. A stuck page otherwise survives every flush, because
     * adding it again only marks it to be built once more.
     */
    static function reset_after_flush($timeout)
    {
        self::clear_failed();
        self::release_stuck($timeout);
    }

    static function clear()
    {
        global $wpdb;
        $table = self::table();

        $wpdb->query("DELETE FROM $table");
    }
}
