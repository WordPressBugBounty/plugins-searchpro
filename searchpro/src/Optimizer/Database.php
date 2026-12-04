<?php

namespace BerqWP\Optimizer;

if (!defined('ABSPATH')) exit;

class Database
{
    public static $instance = null;

    function __construct()
    {
        // Database: manual cleanup AJAX actions
        add_action('wp_ajax_berqwp_db_run_action', [$this, 'ajax_db_run_action']);
        add_action('wp_ajax_berqwp_app_db_counts', [$this, 'ajax_counts']);
        add_action('wp_ajax_berqwp_app_db_clean', [$this, 'ajax_clean']);

        // Database: scheduled optimization via WP-Cron
        add_filter('cron_schedules', [$this, 'add_monthly_cron_schedule']);
        add_action('berqwp_db_scheduled_optimize', [$this, 'run_scheduled_db_optimize']);
        add_action('berqwp_reschedule_db_cron', [$this, 'reschedule_db_cron']);
        add_action('berqwp_activate_plugin', [$this, 'reschedule_db_cron']);
        add_action('berqwp_deactivate_plugin', [$this, 'clear_db_cron']);
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    // Dispatch a cleanup task by key. Returns an array with a 'count' and 'message',
    // or false if the task key is unknown. Shared by the AJAX handler and the cron callback
    // so manual and scheduled runs behave identically.
    public static function run_task($task, $args = [])
    {
        switch ($task) {
        case 'revisions':
            $count = self::clean_revisions(isset($args['limit']) ? (int) $args['limit'] : 5);
            return ['count' => $count, 'message' => sprintf(__('%d revision(s) deleted.', 'searchpro'), $count)];

        case 'auto_drafts':
            $count = self::delete_posts_with_status('auto-draft');
            return ['count' => $count, 'message' => sprintf(__('%d auto draft(s) deleted.', 'searchpro'), $count)];

        case 'trashed_posts':
            $count = self::delete_posts_with_status('trash');
            return ['count' => $count, 'message' => sprintf(__('%d trashed post(s) deleted.', 'searchpro'), $count)];

        case 'transients':
            $count = self::clean_transients();
            return ['count' => $count, 'message' => sprintf(__('%d expired transient(s) deleted.', 'searchpro'), $count)];

        case 'spam_comments':
            $count = self::delete_comments_with_status('spam');
            return ['count' => $count, 'message' => sprintf(__('%d spam comment(s) deleted.', 'searchpro'), $count)];

        case 'trashed_comments':
            $count = self::delete_comments_with_status('trash');
            return ['count' => $count, 'message' => sprintf(__('%d trashed comment(s) deleted.', 'searchpro'), $count)];

        case 'orphaned_meta':
            $count = self::clean_orphaned_postmeta();
            return ['count' => $count, 'message' => sprintf(__('%d orphaned meta row(s) deleted.', 'searchpro'), $count)];

        case 'optimize_tables':
            $tables = self::optimize_tables();
            return ['count' => $tables, 'message' => sprintf(__('%d table(s) optimized.', 'searchpro'), $tables)];

        default:
            return false;
        }
    }

    // Delete post revisions beyond the configured limit per post, oldest first.
    public static function clean_revisions($limit)
    {
        global $wpdb;

        $deleted = 0;

        $post_ids = $wpdb->get_col(
            "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent != 0"
        );

        foreach ($post_ids as $post_id) {
            $revisions = wp_get_post_revisions($post_id, ['order' => 'DESC']);

            if (count($revisions) <= $limit) {
                continue;
            }

            $excess = array_slice($revisions, $limit);

            foreach ($excess as $revision) {
                if (wp_delete_post_revision($revision->ID)) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    public static function delete_posts_with_status($status)
    {
        global $wpdb;

        $post_ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_status = %s", $status));

        $deleted = 0;
        foreach ($post_ids as $post_id) {
            if (wp_delete_post($post_id, true)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    // Delete expired transients (core helper) plus any orphaned timeout rows it leaves behind.
    public static function clean_transients()
    {
        global $wpdb;

        $before = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'"
        );

        delete_expired_transients(true);

        // Orphaned _transient_timeout_* rows with no matching _transient_ row
        $wpdb->query(
            "DELETE t FROM {$wpdb->options} t
            LEFT JOIN {$wpdb->options} v ON v.option_name = REPLACE(t.option_name, '_transient_timeout_', '_transient_')
            WHERE t.option_name LIKE '\\_transient\\_timeout\\_%' AND v.option_id IS NULL"
        );

        $after = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'"
        );

        return max(0, $before - $after);
    }

    public static function delete_comments_with_status($status)
    {
        global $wpdb;

        $comment_ids = $wpdb->get_col($wpdb->prepare("SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = %s", $status));

        $deleted = 0;
        foreach ($comment_ids as $comment_id) {
            if (wp_delete_comment($comment_id, true)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    // Delete postmeta rows whose parent post no longer exists.
    public static function clean_orphaned_postmeta()
    {
        global $wpdb;

        return (int) $wpdb->query(
            "DELETE pm FROM {$wpdb->postmeta} pm
            LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE p.ID IS NULL"
            );
        }

        // Run OPTIMIZE TABLE on every table owned by this WordPress install.
        public static function optimize_tables()
        {
            global $wpdb;

            $tables = $wpdb->get_col("SHOW TABLES LIKE '" . $wpdb->esc_like($wpdb->prefix) . "%'");

            $optimized = 0;
            foreach ($tables as $table) {
                if ($wpdb->query("OPTIMIZE TABLE `$table`") !== false) {
                    $optimized++;
                }
            }

            return $optimized;
        }

    /**
     * The cleanup items in the order the Database page lists them. [task => label]
     */
    public static function tasks()
    {
        return [
            'revisions' => __('Old post revisions', 'searchpro'),
            'auto_drafts' => __('Auto drafts', 'searchpro'),
            'trashed_posts' => __('Trashed posts', 'searchpro'),
            'spam_comments' => __('Spam comments', 'searchpro'),
            'trashed_comments' => __('Trashed comments', 'searchpro'),
            'transients' => __('Expired transients', 'searchpro'),
            'orphaned_meta' => __('Orphaned post meta', 'searchpro'),
            'optimize_tables' => __('Optimize tables', 'searchpro'),
        ];
    }

    /**
     * The picked cleanup items. Before they were split, one item also covered trashed
     * posts and another trashed comments, those carry over.
     */
    public static function selected_tasks()
    {
        $tasks = (array) get_option('berqwp_db_scheduled_tasks', ['revisions', 'transients', 'spam_comments']);

        if (!get_option('berqwp_db_tasks_split')) {
            if (in_array('auto_drafts', $tasks, true)) {
                $tasks[] = 'trashed_posts';
            }
            if (in_array('spam_comments', $tasks, true)) {
                $tasks[] = 'trashed_comments';
            }
        }

        return array_values(array_intersect(array_keys(self::tasks()), $tasks));
    }

    /**
     * How many rows each cleanup item would remove, tables for Optimize tables.
     */
    public static function counts($revision_limit)
    {
        global $wpdb;

        $revisions = 0;
        $per_post = $wpdb->get_col("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent != 0 GROUP BY post_parent");
        foreach ($per_post as $count) {
            $revisions += max(0, (int) $count - $revision_limit);
        }

        $post_status = function ($status) use ($wpdb) {
            return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = %s", $status));
        };
        $comment_status = function ($status) use ($wpdb) {
            return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = %s", $status));
        };

        return [
            'revisions' => $revisions,
            'auto_drafts' => $post_status('auto-draft'),
            'trashed_posts' => $post_status('trash'),
            'spam_comments' => $comment_status('spam'),
            'trashed_comments' => $comment_status('trash'),
            'transients' => (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE (option_name LIKE '\\_transient\\_timeout\\_%%' OR option_name LIKE '\\_site\\_transient\\_timeout\\_%%') AND option_value < %d",
                time()
            )),
            'orphaned_meta' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL"),
            'optimize_tables' => count($wpdb->get_col("SHOW TABLES LIKE '" . $wpdb->esc_like($wpdb->prefix) . "%'")),
        ];
    }

    private function verify_app()
    {
        check_ajax_referer(\BerqWP\Admin\App::NONCE, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'searchpro')], 403);
        }
    }

    function ajax_counts()
    {
        $this->verify_app();
        $limit = max(0, (int) ($_POST['limit'] ?? get_option('berqwp_db_revision_limit', 5)));

        wp_send_json_success(['counts' => self::counts($limit)]);
    }

    /**
     * Runs the items ticked on the Database page right now.
     */
    function ajax_clean()
    {
        $this->verify_app();
        $limit = max(0, (int) ($_POST['limit'] ?? get_option('berqwp_db_revision_limit', 5)));
        $tasks = array_intersect(array_keys(self::tasks()), array_map('sanitize_text_field', wp_unslash((array) ($_POST['tasks'] ?? []))));

        $removed = 0;
        foreach ($tasks as $task) {
            $result = self::run_task($task, ['limit' => $limit]);
            if ($task !== 'optimize_tables') {
                $removed += $result['count'];
            }
        }

        update_option('berqwp_db_optimize_last_run', time());

        wp_send_json_success([
            /* translators: %s: number of items */
            'message' => sprintf(_n('%s item removed.', '%s items removed.', $removed, 'searchpro'), number_format_i18n($removed)),
            'counts' => self::counts($limit),
            'last_run' => __('just now', 'searchpro'),
        ]);
    }

    // AJAX: run a single Database tab cleanup action on demand
    function ajax_db_run_action()
    {
        check_ajax_referer('wp_rest', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'searchpro')]);
        }

        $task = isset($_POST['task']) ? sanitize_text_field($_POST['task']) : '';
        $limit = isset($_POST['limit']) ? max(0, (int) $_POST['limit']) : (int) get_option('berqwp_db_revision_limit', 5);

        $result = self::run_task($task, ['limit' => $limit]);

        if ($result === false) {
            wp_send_json_error(['message' => __('Unknown cleanup task.', 'searchpro')]);
        }

        wp_send_json_success($result);
    }

    // Register a "once monthly" WP-Cron interval (core only ships hourly/twicedaily/daily)
    function add_monthly_cron_schedule($schedules)
    {
        $schedules['berqwp_monthly'] = [
            'interval' => 30 * DAY_IN_SECONDS,
            'display' => __('Once Monthly', 'searchpro'),
        ];
        return $schedules;
    }

    // (Re)schedule the Database tab's recurring optimization cron event based on current settings
    function reschedule_db_cron()
    {
        if (!get_option('berqwp_db_schedule_enabled')) {
            wp_clear_scheduled_hook('berqwp_db_scheduled_optimize');
            return;
        }

        $frequency = get_option('berqwp_db_schedule_frequency', 'weekly');
        $recurrence = 'weekly';
        if ($frequency === 'daily') {
            $recurrence = 'daily';
        } elseif ($frequency === 'monthly') {
            $recurrence = 'berqwp_monthly';
        }

        // Saving settings calls this too, an unchanged schedule keeps its next run
        $event = wp_get_scheduled_event('berqwp_db_scheduled_optimize');
        if ($event && $event->schedule === $recurrence) {
            return;
        }

        wp_clear_scheduled_hook('berqwp_db_scheduled_optimize');

        // The first run is one interval from now, not right away
        $schedules = wp_get_schedules();
        wp_schedule_event(time() + ($schedules[$recurrence]['interval'] ?? WEEK_IN_SECONDS), $recurrence, 'berqwp_db_scheduled_optimize');
    }

    // Clear the Database tab's cron event (called on plugin deactivation)
    function clear_db_cron()
    {
        wp_clear_scheduled_hook('berqwp_db_scheduled_optimize');
    }

    // WP-Cron callback: run every scheduled task and record the run timestamp
    function run_scheduled_db_optimize()
    {
        $tasks = self::selected_tasks();
        $limit = (int) get_option('berqwp_db_revision_limit', 5);

        foreach ($tasks as $task) {
            self::run_task($task, ['limit' => $limit]);
        }

        update_option('berqwp_db_optimize_last_run', time());
    }
}
