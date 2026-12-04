<?php
if (!defined('ABSPATH')) exit;

use BerqWP\Optimizer\Database;

$revision_limit = (int) get_option('berqwp_db_revision_limit', 5);
$selected = Database::selected_tasks();
$last_run = (int) get_option('berqwp_db_optimize_last_run', 0);
$frequency = get_option('berqwp_db_schedule_enabled') ? get_option('berqwp_db_schedule_frequency', 'weekly') : 'off';
$next_run = $frequency !== 'off' ? wp_next_scheduled('berqwp_db_scheduled_optimize') : false;
$date_format = get_option('date_format') . ', ' . get_option('time_format');

berqwp_ui_view_start('database', __('Database', 'searchpro'), 'database', __('Remove clutter WordPress leaves behind, so your database stays small and fast.', 'searchpro'));
?>
<div class="bwp-db" data-db>
    <div class="bwp-dash-head bwp-dash-head-row">
        <div class="bwp-row-text">
            <span class="bwp-row-title"><?php esc_html_e('Database Cleanup', 'searchpro'); ?></span>
            <span class="bwp-row-desc"><?php esc_html_e('Pick what to remove. Nothing here is visible on your site.', 'searchpro'); ?></span>
        </div>
        <button type="button" class="bwp-btn bwp-btn-ghost bwp-btn-sm" data-action="db-clean"><?php esc_html_e('Clean up now', 'searchpro'); ?></button>
    </div>
    <input type="hidden" name="berqwp_db_tasks_field" value="1">
    <ul class="bwp-db-items">
        <?php foreach (Database::tasks() as $task => $label) { ?>
            <li>
                <label class="bwp-check"><input type="checkbox" name="berqwp_db_scheduled_tasks[]" value="<?php echo esc_attr($task); ?>" <?php checked(in_array($task, $selected, true)); ?>><span><?php echo esc_html($label); ?></span></label>
                <?php if ($task === 'revisions') { ?>
                    <label class="bwp-keep"><?php esc_html_e('Keep last', 'searchpro'); ?> <input type="number" name="berqwp_db_revision_limit" min="0" max="99" value="<?php echo esc_attr($revision_limit); ?>" aria-label="<?php esc_attr_e('Revisions to keep per post', 'searchpro'); ?>"></label>
                <?php } ?>
                <span class="bwp-num bwp-db-count" data-db-count="<?php echo esc_attr($task); ?>" data-tables="<?php esc_attr_e('%s tables', 'searchpro'); ?>"></span>
            </li>
        <?php } ?>
    </ul>
    <span class="bwp-row-desc" data-db-summary data-items="<?php /* translators: %s: number of items */ esc_attr_e('%s items can be removed', 'searchpro'); ?>" data-clean="<?php esc_attr_e('All clean', 'searchpro'); ?>" data-last="<?php echo esc_attr($last_run ? sprintf(__('last run %s', 'searchpro'), \BerqWP\Admin\App::ago($last_run, time())) : __('never run yet', 'searchpro')); ?>"></span>
</div>

<div class="bwp-row">
    <div class="bwp-row-text">
        <span class="bwp-row-title"><?php esc_html_e('Scheduled Cleanup', 'searchpro'); ?></span>
        <span class="bwp-row-desc"><?php esc_html_e('Runs the cleanup above automatically, using the same choices.', 'searchpro'); ?></span>
        <span class="bwp-row-meta">
            <span><?php esc_html_e('Last run', 'searchpro'); ?> <strong data-db-last><?php echo esc_html($last_run ? wp_date($date_format, $last_run) : __('Never', 'searchpro')); ?></strong></span>
            <span><?php esc_html_e('Next run', 'searchpro'); ?> <strong><?php echo esc_html($next_run ? wp_date($date_format, $next_run) : __('Not scheduled', 'searchpro')); ?></strong></span>
        </span>
    </div>
    <label class="bwp-select">
        <span class="screen-reader-text"><?php esc_html_e('Scheduled Cleanup', 'searchpro'); ?></span>
        <select name="berqwp_db_schedule_frequency">
            <?php foreach (['off' => __('Off', 'searchpro'), 'daily' => __('Daily', 'searchpro'), 'weekly' => __('Weekly', 'searchpro'), 'monthly' => __('Monthly', 'searchpro')] as $value => $label) { ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($frequency, $value); ?>><?php echo esc_html($label); ?></option>
            <?php } ?>
        </select>
    </label>
</div>
<?php
berqwp_ui_view_end([
    __('Database cleanup', 'searchpro') => \BerqWP\License::site('help-center/wordpress-database-optimization/'),
    __('Help center', 'searchpro') => \BerqWP\License::site('help-center/'),
]);
