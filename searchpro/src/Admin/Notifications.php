<?php

namespace BerqWP\Admin;

if (!defined('ABSPATH')) exit;

use BerqWP\Configs;
use BerqWP\Plugin;

class Notifications {

    public static $instance = null;

    private $transient_key = 'berqwp_user_notice'; // Define a unique key for the transient

    function __construct() {
        add_action('admin_notices', [$this, 'install_premium_notice']);
        add_action('network_admin_notices', [$this, 'install_premium_notice']);
        add_action('berqwp_notices', [$this, 'notification']);
        add_action('berqwp_notices', [$this, 'notices']);
        add_action('shutdown', [$this, 'maybe_clear_transient']); // Clear transient if empty after rendering notices
        add_action('admin_post_berqwp_review_notice', [$this, 'handle_review_notice']);
    }

    /**
     * The review request's buttons. They go through admin-post.php and back to the page the
     * notice was on. They used to link to the settings page, so a click on any admin page
     * landed there.
     */
    function review_buttons()
    {
        $url = function ($choice) {
            return wp_nonce_url(admin_url('admin-post.php?action=berqwp_review_notice&choice=' . $choice), 'berqwp_review_notice');
        };

        return [
            ['href' => 'https://wordpress.org/support/plugin/searchpro/reviews/#new-post', 'text' => '❤️ You deserve it', 'classes' => '', 'target' => '_blank'],
            ['href' => $url('done'), 'text' => '👍 Already done', 'classes' => '', 'target' => ''],
            ['href' => $url('later'), 'text' => 'Not Now', 'classes' => '', 'target' => ''],
        ];
    }

    function handle_review_notice()
    {
        check_admin_referer('berqwp_review_notice');

        if (current_user_can('manage_options')) {
            if (($_GET['choice'] ?? '') === 'done') {
                update_option('bwp_quit_feedback', true);
            } else {
                set_transient('bwp_hide_feedback_notice', true, DAY_IN_SECONDS * 14);
            }
        }

        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function notification() {
        // Get the notices from the transient
        $notices = get_transient($this->transient_key);

        if (empty($notices)) {
            return;
        }

        if (!empty($notices)) {
            foreach ($notices as $notice) {
                $msg = $notice[1];
                $class = $notice[0];

                bwp_notice($class, '', $msg);

                // $notice_html = '<div class="notice notice-'.$class.' is-dismissible">';
                // $notice_html .= '<p>';
                // $notice_html .= esc_html__($msg, 'searchpro');
                // $notice_html .= '</p>';
                // $notice_html .= '</div>';
                // echo wp_kses_post($notice_html);
            }

            // Clear the notices after displaying them by removing the transient
            set_transient($this->transient_key, []);
        }
    }

    // Store a new notice in the transient
    function notice($text) {
        $this->add_notice('info', $text);
    }

    function error($text) {
        $this->add_notice('error', $text);
    }

    function warning($text) {
        $this->add_notice('warning', $text);
    }

    function success($text) {
        $this->add_notice('success', $text);
    }

    // Add a notice to the transient
    private function add_notice($type, $text) {
        // Get current notices
        $notices = get_transient($this->transient_key);

        if (!$notices) {
            $notices = [];
        }

        // Add the new notice
        $notices[] = [$type, $text];

        // Store the notices back in the transient (with no expiration, so it persists until explicitly cleared)
        set_transient($this->transient_key, $notices);
    }

    // Optionally clear transient if it's empty after rendering notices
    function maybe_clear_transient() {
        $notices = get_transient($this->transient_key);
        if (empty($notices)) {
            delete_transient($this->transient_key);
        }
    }

    /**
     * Sites that paid for BerqWP before v5 have a license key, but the premium features
     * now come in their own plugin. Shown on every admin page until it's installed.
     */
    function install_premium_notice()
    {
        // Only paid licenses, berqwp.com says which (Free Account keys from 4.x aren't)
        if (defined('BERQWP_PREMIUM_VERSION') || !\BerqWP\License::is_valid() || !current_user_can('manage_options')) {
            return;
        }

        $user = get_current_user_id();
        if (isset($_GET['berqwp_dismiss_premium']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'berqwp_dismiss_premium')) {
            update_user_meta($user, 'berqwp_dismissed_premium_notice', 1);
        }
        if (get_user_meta($user, 'berqwp_dismissed_premium_notice', true)) {
            return;
        }

        $dismiss = wp_nonce_url(add_query_arg('berqwp_dismiss_premium', 1), 'berqwp_dismiss_premium');
        ?>
        <div class="notice notice-warning">
            <p><strong><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Install %s to keep your premium features', 'searchpro'), berqwp_premium_name())); ?></strong></p>
            <p><?php echo esc_html(sprintf(/* translators: 1: plugin name, 2: plugin name with Premium */ __('%1$s 5 moved Remove Unused CSS, Delay JavaScript, image optimization, the %1$s CDN and the other premium features into their own plugin, %2$s. Your license includes it. Until it\'s installed, your site runs %1$s Basic.', 'searchpro'), berqwp_plugin_name(), berqwp_premium_name())); ?></p>
            <p>
                <?php if (bwp_show_account()) { ?>
                    <a href="<?php echo esc_url(\BerqWP\Admin\Onboarding::connect_start_url()); ?>" class="button button-primary"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Download %s', 'searchpro'), berqwp_premium_name())); ?></a>
                <?php } ?>
                <a href="<?php echo esc_url(admin_url('plugin-install.php?tab=upload')); ?>" class="button"><?php esc_html_e('Upload it here', 'searchpro'); ?></a>
                <a href="<?php echo esc_url($dismiss); ?>" style="margin-left:8px"><?php esc_html_e('Dismiss', 'searchpro'); ?></a>
            </p>
        </div>
        <?php
    }

    function notices()
    {

        $plugin_name = berqwp_plugin_name();


        if (\BerqWP\License::status() === 'expired' && defined('BERQWP_PREMIUM_VERSION')) {
?>
                <div class="notice notice-warning">
                    <p><?php echo esc_html(sprintf(/* translators: 1: plugin name with Premium, 2: plugin name */ __('Your %1$s license has expired. Premium features keep working, but updates, image optimization and the %2$s CDN are paused until you renew.', 'searchpro'), berqwp_premium_name(), berqwp_plugin_name())); ?><?php if (bwp_show_account()) { ?> <a href="<?php echo esc_url(\BerqWP\License::site('manage-plan/')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Renew', 'searchpro'); ?></a><?php } ?></p>
                </div>
<?php
        }

        // Check connection
        // $check_rest = bwp_check_connection(false, !empty($_GET['bwp_connection_test']) === true);
        // if ($check_rest['status'] == 'error') {
        // 	bwp_notice('error', 'Website Unreachable: Connection Blocked', "<p>$plugin_name server is unable to access this website, please whitelist our server IP address. <a href=\BerqWP\License::site('help-center/get-started-with-berqwp/') target='_blank'>Find our server IP address here.</a></p>", [
        // 		[
        // 			'href' => esc_attr(add_query_arg(['bwp_connection_test' => true], get_admin_url())),
        // 			'text' => 'Check again',
        // 			'classes' => '',
        // 		]
        // 	]);
        // }

        // Check Permissions
        $cache_directory = WP_CONTENT_DIR . '/cache/berqwp/';
        $wp_config_file = defined('BERQWP_WP_CONFIG') ? BERQWP_WP_CONFIG : ABSPATH . 'wp-config.php';

        if (!is_writable($cache_directory)) {
            bwp_notice('error', 'Cache directory is not writable', "<p>The $plugin_name cache directory at /wp-content/cache/berqwp/ is not writable. Please update the directory permissions to allow the plugin to store cached files.</p>", []);
        }

        if (!defined('WP_CACHE') && !is_writable($wp_config_file)) {
            bwp_notice('warning', 'wp-config.php is not writable', "<p>The wp-config.php file is not writable. $plugin_name needs to write configuration settings to this file. Please adjust the file permissions or manually add the WP_CACHE constant and set it to true.</p>", []);
        }

        if (defined('BERQWP_ADVANCED_CACHE_PATH')) {
            $adv_cache_path = BERQWP_ADVANCED_CACHE_PATH;
        } else {
            $adv_cache_path = WP_CONTENT_DIR . '/advanced-cache.php';
        }

        // if (file_exists($adv_cache_path) && !is_writable($adv_cache_path)) {
        // 	bwp_notice('warning', 'advanced-cache.php is not writable', "<p>$plugin_name can't write to wp-content/advanced-cache.php — please check file permissions or re-save settings to regenerate it.</p>", []);
        // }

        // Set by the queue when Cloudflare answers the server's own request for a page
        if (get_option(\BerqWP\Queue\Runner::CLOUDFLARE_BLOCKED)) {
            bwp_notice('error', sprintf(/* translators: %s: plugin name */ __('Cloudflare is blocking %s', 'searchpro'), $plugin_name), '<p>' . esc_html(sprintf(/* translators: %s: plugin name */ __('%s builds each page by requesting it from your own server. Cloudflare answered that request with a challenge or a block, so your pages can\'t be optimized and cached. This usually comes from Browser Integrity Check, I\'m Under Attack mode, Bot Fight Mode or a WAF rule.', 'searchpro'), $plugin_name)) . '</p><p>' . esc_html__('In Cloudflare, go to Security, then WAF, then Custom rules. Add a rule for requests with the user agent "BerqWP Queue" coming from your server\'s IP address, and set it to skip those checks. If your host runs Cloudflare for you, like Cloudways, ask their support to add this rule. This message goes away once the next request gets through.', 'searchpro') . '</p>', []);
        }

        if (bwp_is_home_cached() && !get_transient('bwp_hide_feedback_notice') && !get_option('bwp_quit_feedback') && bwp_show_account()) {
            bwp_notice('info bwp_feedback', 'Loving BerqWP\'s performance?', '<p>Show some love and help us grow 👉 <a href="https://wordpress.org/support/plugin/searchpro/reviews/#new-post" target="_blank">Rate BerqWP Plugin</a>. Your insights shape our journey.</p>', $this->review_buttons());

            // $notice = '<div class="bwp-notice bwp_feedback">';
            // $notice .= '<p>';
            // $notice .= __('🎉 <b>Loving BerqWP\'s performance? 🚀</b> Show some love and help us grow 👉 - <a href="https://wordpress.org/support/plugin/searchpro/reviews/#new-post" target="_blank">Rate BerqWP Plugin</a>. Your insights shape our journey.', 'searchpro');
            // $notice .= '<a href="'.get_admin_url().'admin.php?page=berqwp&dismiss_feedback" style="display: table;margin-left: 50px;color: #969595;display: table;">Dismiss</a>';
            // $notice .= '</p>';
            // $notice .= '</div>';
            // echo wp_kses_post($notice);
        }

        // purge single page notice
        if (get_transient('berq_purge_page_notice')) {
            $flushed_page = esc_url(get_transient('berq_purge_page_notice'));
            delete_transient('berq_purge_page_notice');
            bwp_notice('success', '', "<p>Page cache has been flushed for $flushed_page.</p>", []);
        }

        // purge all cache notice
        if (get_transient('berq_cache_cleared_notice')) {
            delete_transient('berq_cache_cleared_notice');
            bwp_notice('success', '', '<p>The cache has been cleared. Our automatic cache warm-up system will generate the cache. Alternatively, you can
                visit any page to create its cache immediately.</p>', []);
        }

        // purge cdn cache notice
        if (get_transient('berq_purge_cdn_notice')) {
            delete_transient('berq_purge_cdn_notice');
            bwp_notice('success', '', '<p>The CDN and page cache have been flushed.</p>', []);
        }

        // purge critical css cache notice
        if (get_transient('berq_purge_criticalcss_notice')) {
            delete_transient('berq_purge_criticalcss_notice');
            bwp_notice('success', '', '<p>Critical CSS cache has been flushed from the cloud.</p>', []);
        }

        // cache warmup notice
        if (get_transient('berq_cache_warmup_notice')) {
            delete_transient('berq_cache_warmup_notice');
            bwp_notice('success', 'Cache Warmup Queued', '<p>The cache warmup has been added to the queue. Your website pages will be optimized in the background and ready soon.</p>', []);
        }

        // force page cache notice
        if (get_transient('berq_force_cache_notice')) {
            $forced_page = esc_url(get_transient('berq_force_cache_notice'));
            delete_transient('berq_force_cache_notice');
            bwp_notice('success', '', "<p>The cache for page ($forced_page) has been queued with high priority and will be generated soon.</p>", []);
        }

        if (get_option('bwp_require_flush_cache', false)) {
            $cache_rebuild_btns = [
                [
                    'href' => esc_attr(wp_nonce_url(admin_url('admin-post.php?action=clear_cache'), 'clear_cache_action')),
                    'text' => 'Flush cache',
                    'classes' => '',
                ],
                [
                    'href' => esc_attr(wp_nonce_url(admin_url('admin-post.php?action=warmup_cache'), 'warmup_cache_action')),
                    'text' => 'Warmup cache',
                    'classes' => '',
                ],
            ];

            bwp_notice('warning', 'Cache Flush Required', '<p>To apply the changes, please flush the cache.</p>', $cache_rebuild_btns);
        }

        $plugins_to_deactivate = '';

        foreach (Plugin::getInstance()->conflicting_plugins as $plugin) {
            if (is_plugin_active($plugin)) {
                $plugins_to_deactivate .= '<li><b>' . basename(dirname($plugin)) . '</b></li>';
            }
        }

        if (!empty($plugins_to_deactivate)) {
            echo "<style>.berqwp-plugin-conflict ul {
            list-style: disc;
            margin-left: 20px;
        }.berqwp-plugin-conflict form {
        padding: 10px;
        }
        .berqwp-plugin-conflict {
        display: grid;
        grid-template-columns: auto min-content;
        }</style>";
            echo '<div class="bwp-notice notice notice-error berqwp-plugin-conflict">';
            echo wp_kses_post(sprintf(/* translators: %s: plugin name */ __('<p><strong>%1$s Plugin Conflict:</strong> The following plugins have a same nature as %1$s plugin. Having multiple plugins of the same type can cause unexpected results.</p>', 'searchpro'), berqwp_plugin_name()));
?>
                <form action="<?php echo esc_url(admin_url('admin.php') . add_query_arg(['page' => 'berqwp', 'tab_id' => sanitize_text_field(wp_unslash($_GET['tab_id'] ?? ''))])); ?>" method="post">

<?php
            $my_nonce = wp_create_nonce('berqwp_plugins_deactivate');
            echo '<input type="hidden" name="berqwp_plugins_deactivate" value="' . esc_attr($my_nonce) . '" />';
?>

                    <input type="submit" class="button-secondary alignright" value="Deactivate Conflicting Plugins">
                </form>
<?php
            echo wp_kses_post("<ul>$plugins_to_deactivate</ul>");
            echo '</div>';
        }
    }
}
