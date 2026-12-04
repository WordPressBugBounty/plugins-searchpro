<?php
/**
 * Deleting BerqWP removes everything it stored. Deactivating, which WordPress always does
 * first, already removed the cache drop-in, the .htaccess rules, the Cloudflare cache rule
 * and the cron jobs. This removes the rest:
 *
 *   the site's slot on the BerqWP license, so the key can be used elsewhere
 *   every option, transient and user setting, on every site of a network
 *   the queue table and cron jobs, also ones left from 4.1.20
 *   wp-content/cache/berqwp/ and the folders 4.1.20 used
 *   the WP_CACHE line BerqWP added to wp-config.php
 *
 * BerqWP Premium removes its own data in its own uninstall.php.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    die;
}

/**
 * One site's data.
 */
function berqwp_uninstall_site()
{
    global $wpdb;

    // Frees this site's slot on the license
    $key = is_multisite() ? get_site_option('berqwp_license_key', '') : get_option('berqwp_license_key', '');
    if ($key !== '') {
        wp_remote_post('https://berqwp.com/wp-json/berqwp/v1/license', [
            'timeout' => 5,
            'body' => ['license_key' => $key, 'site_url' => home_url(), 'action' => 'deactivate'],
        ]);
    }

    $patterns = ['berqwp\_%', 'berq\_%', 'bwp\_warmup\_lock\_%'];
    $names = ['bwp_hide_feedback_notice', 'bwp_quit_feedback', 'bwp_require_flush_cache', 'cache_warmup_in_progress'];

    foreach ($patterns as $pattern) {
        $wpdb->query($wpdb->prepare(
            "DELETE FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
            $pattern, '\_transient\_' . $pattern, '\_transient\_timeout\_' . $pattern
        ));
    }
    foreach ($names as $name) {
        delete_option($name);
        delete_transient($name);
    }

    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}berqwp_queue");

    foreach (['berqwp_queue_watchdog', 'berqwp_license_check', 'berqwp_db_scheduled_optimize', 'berqwp_daily_maintenance_hook', 'berqwp_cf_sync'] as $hook) {
        wp_clear_scheduled_hook($hook);
    }

    // Action Scheduler jobs from 4.1.20, when another plugin still provides Action Scheduler
    if (function_exists('as_unschedule_all_actions')) {
        foreach (['bwp_warmup_sitemap', 'warmup_cache_quickly', 'berqwp_daily_maintenance_hook'] as $hook) {
            as_unschedule_all_actions($hook);
        }
    }
}

function berqwp_uninstall_delete_folder($dir)
{
    if (!is_dir($dir)) {
        return;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site_id) {
        switch_to_blog($site_id);
        berqwp_uninstall_site();
        restore_current_blog();
    }

    global $wpdb;
    $wpdb->query("DELETE FROM $wpdb->sitemeta WHERE meta_key LIKE 'berqwp\_%' OR meta_key LIKE 'berq\_%' OR meta_key LIKE '\_site\_transient\_berqwp\_%' OR meta_key LIKE '\_site\_transient\_timeout\_berqwp\_%'");
} else {
    berqwp_uninstall_site();
}

// User settings, like a dismissed notice
global $wpdb;
$wpdb->query("DELETE FROM $wpdb->usermeta WHERE meta_key LIKE 'berqwp\_%'");

// Files: the cache, configs, logs and stored images, and the folders 4.1.20 used
berqwp_uninstall_delete_folder(WP_CONTENT_DIR . '/cache/berqwp');
berqwp_uninstall_delete_folder(WP_CONTENT_DIR . '/cache/berqwp-assets');
$uploads = wp_upload_dir(null, false);
berqwp_uninstall_delete_folder($uploads['basedir'] . '/berqwp-images');

// Deactivating sets WP_CACHE to false, the line BerqWP added goes away completely
$config = defined('BERQWP_WP_CONFIG') ? BERQWP_WP_CONFIG : ABSPATH . 'wp-config.php';
if (is_file($config) && is_writable($config)) {
    $contents = (string) file_get_contents($config);
    $cleaned = preg_replace("/^define\(\s*'WP_CACHE',\s*(true|false)\s*\);\s*\/\* Added by BerqWP \*\/\R?/m", '', $contents);
    if ($cleaned !== null && $cleaned !== $contents) {
        file_put_contents($config, $cleaned);
    }
}
