<?php

namespace BerqWP;

if (!defined('ABSPATH')) exit;

use BerqWP\Configs;

class Plugin
{
    // The license itself lives in License. These mirror it for older code.
    public $is_key_verified = false;
    public $key_response = false;
    private static $instance = null;

    public $conflicting_plugins = [
        'autoptimize/autoptimize.php', // Autoptimize
        'wp-super-cache/wp-cache.php', // WP Super Cache
        'w3-total-cache/w3-total-cache.php', // W3 Total Cache
        'wp-fastest-cache/wpFastestCache.php', // WP Fastest Cache
        'litespeed-cache/litespeed-cache.php', // LiteSpeed Cache
        'cache-enabler/cache-enabler.php', // Cache Enabler
        'hummingbird-performance/wp-hummingbird.php', // Hummingbird – Speed up, Cache, Optimize Your CSS and JS
        'sg-cachepress/sg-cachepress.php', // SiteGround Optimizer (for those hosted on SiteGround)
        'wp-rocket/wp-rocket.php', // WP Rocket
        'breeze/breeze.php', // Breeze (Cloudways)
        'comet-cache/comet-cache.php', // Comet Cache
        'hyper-cache/plugin.php', // Hyper Cache
        'simple-cache/simple-cache.php', // Simple Cache
        'wp-optimize/wp-optimize.php', // WP-Optimize
        'swift-performance-lite/performance.php', // Swift Performance Lite
        'nitropack/nitropack.php', // NitroPack
        'nitropack/main.php', // NitroPack
        'jetpack-boost/jetpack-boost.php', // Jetpack Boost
        'tenweb-speed-optimizer/tenweb_speed_optimizer.php', // 10Web Booster
        'speed-booster-pack/speed-booster-pack.php', // Speed booster pack
        'wp-speed-of-light/wp-speed-of-light.php', // WP speed of light
        'speedycache/speedycache.php', // Speedy cache
        'powered-cache/powered-cache.php', // Powered cache
        'clearfy/clearfy.php', // Clearfy
        'rabbit-loader/rabbit-loader.php',
        'psn-pagespeed-ninja/pagespeedninja.php',
        'jch-optimize/jch-optimize.php',
        'cache-enabler/cache-enabler.php',
        'core-web-vitals-pagespeed-booster/core-web-vitals-pagespeed-booster.php',
        'surge/surge.php',
        'speedien/speedien.php',
        'wpspeed/wpspeed.php',
        'debloat/debloat.php',
        'perfmatters/perfmatters.php',
        'phastpress/phastpress.php',
        'wp-meteor/wp-meteor.php',
    ];

    function __construct()
    {

        add_action('init', [$this, 'initialize']);


        // Sitemap for cache warmup
        // add_action('wp', 'bwp_get_sitemap');
        add_action('wp_loaded', 'bwp_get_sitemap', 999);

        // BerqWP display logs
        add_action('init', 'bwp_display_logs');

        // add_action('init', [$this, 'berq_post_types'], 20);
        // add_action('wp_ajax_berqwp_fetch_remote_html', [$this, 'fetch_remote_html']);

        // add_filter( 'action_scheduler_queue_runner_concurrent_batches', [$this, 'ashp_increase_concurrent_batches'] );

        // add_filter('action_scheduler_retention_period', function ($period) {
        // 	return DAY_IN_SECONDS;
        // });

        // add_filter('action_scheduler_default_cleaner_statuses', function ($statuses) {
        // 	$statuses[] = 'failed';
        // 	return $statuses;
        // });

        // add_filter('action_scheduler_cleanup_batch_size', function ($batch_size) {
        // 	return 100;
        // });

        // Increase nonce life
        add_filter('nonce_life', [$this, 'increase_nonce_life']);

        add_filter('wp_speculation_rules_configuration', [__CLASS__, 'speculation_rules']);

        // Page compression test

        // Run daily maintenance tasks
        // add_action('init', [$this, 'schedule_daily_maintenance']);
        // add_action('berqwp_daily_maintenance_hook', [$this, 'daily_maintenance']);

        // Create dropin plugin file
        add_action('init', 'berqwp_setup_dropin');

        // v5 has no cloud: berqwp.com and the BerqWP servers never call the site. The 4.1.20
        // webhooks (settings updates, status checks, license revokes) are gone, a request to
        // their old URLs loads like any other page. The daily license check sees revoked sites.
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }



    function daily_maintenance()
    {

        // Perform connection test
        bwp_check_connection(true);

        $log_file = optifer_cache . 'berqwp.log';
        if (file_exists($log_file)) {
            @unlink($log_file);
        }

        $log_dir = optifer_cache . 'logs/';

        // Check if directory exists
        if (is_dir($log_dir)) {
            // Get all files in the directory
            $files = glob($log_dir . '*.log.php');

            // Check if there are more than 10 files
            if (count($files) > 10) {
                // Sort files by modified time, newest first
                usort($files, function ($a, $b) {
                    return filemtime($b) - filemtime($a);
                });

                // Get files beyond the first 10
                $files_to_delete = array_slice($files, 10);

                // Delete the extra files
                foreach ($files_to_delete as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }
        }
    }

    function schedule_daily_maintenance()
    {
        if (!as_next_scheduled_action('berqwp_daily_maintenance_hook')) {
            as_schedule_recurring_action(time(), DAY_IN_SECONDS, 'berqwp_daily_maintenance_hook');
        }
    }

    /**
     * "Prerender on hover" switches WordPress's own speculative loading (6.8+) to prerender
     * pages on hover. WordPress's exclusions (wp-admin, links with query strings) still apply.
     * A null config means WordPress turned it off for this visitor, that's kept.
     */
    static function speculation_rules($config)
    {
        if (!is_array($config) || !get_option('berqwp_prerender_on_hover')) {
            return $config;
        }

        return ['mode' => 'prerender', 'eagerness' => 'moderate'];
    }

    function increase_nonce_life($default_life)
    {

        // if (!is_user_logged_in() && bwp_pass_account_requirement()) {
        if (!is_user_logged_in()) {
            return 30 * DAY_IN_SECONDS;
        }

        return $default_life;
    }

    function ashp_increase_concurrent_batches($concurrent_batches)
    {
        return $concurrent_batches * 2;
    }

    function fetch_remote_html()
    {

        check_ajax_referer('wp_rest', 'nonce');

        $url = get_option('berqwp_enable_sandbox') ? bwp_admin_home_url('/?berqwp') : bwp_admin_home_url('/');

        $response = wp_remote_get($url);
        // $response = bwp_wp_remote_get($url);

        if (is_array($response) && !is_wp_error($response)) {
            $html = wp_remote_retrieve_body($response);
            echo $html;
        } else {
            echo 'Error fetching HTML.';
        }

        die(); // Always exit in AJAX functions
    }

    function activate_license_from_multi_site()
    {
        if (berq_is_localhost()) {
            return;
        }

        $berqwp_license_key_from_parent = constant('BERQWP_LICENSE_KEY');

        if (!empty($berqwp_license_key_from_parent) && empty(berqwp_get_license_key())) {
            $key = sanitize_text_field($berqwp_license_key_from_parent);
            $key_response = $this->verify_license_key($key, 'slm_activate');


            if (!empty($key_response) && $key_response->result == 'success') {
                berqwp_update_license_key($key);

                if (is_admin()) {
?>
                        <div class="notice notice-success is-dismissible">
                            <?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('The %s license has been activated for your parent multisite.', 'searchpro'), berqwp_plugin_name())); ?>
                        </div>
<?php
                }
            } elseif ($key_response->result == 'error') {
                $error = $key_response->message;

                if (is_admin()) {
?>
                        <div class="notice notice-error is-dismissible">
                            <?php echo esc_html($error); ?>
                        </div>
<?php

                }
            }
        }
    }


    function initialize()
    {

        if (defined('DOING_CRON') && DOING_CRON) {
            return;
        }

        if (defined('DOING_AJAX') && DOING_AJAX) {
            return;
        }

        $this->is_key_verified = License::is_valid();
        $this->key_response = License::data() ? (object) License::data() : false;

        // Activate the license from parent site
        // if (defined('BERQWP_LICENSE_KEY')) {
        // 	$this->activate_license_from_multi_site();
        // }

        if (is_admin()) {
            $this->berq_post_types();
        }

        // if (is_admin() && isset($_GET['bwp_get_ip'])) {
        // 	$ip = file_get_contents('https://api.ipify.org');
        // 	echo 'Server Public IP Address: ' . $ip;
        // 	exit;
        // }

        // if (is_admin() && !empty(berqwp_get_license_key())) {
        // 	$license_key = berqwp_get_license_key();

        // 	global $berq_log;
        // 	// $berq_log->info("License key check from initialize function.");

        // 	$key_response = $this->verify_license_key($license_key);

        // 	if (!empty($key_response) && $key_response->result == 'success' && $key_response->status == 'active') {
        // 		$this->is_key_verified = true;
        // 		$this->key_response = $key_response;

        // 		// Fresh installation
        // 		if (get_option('berqwp_can_use_fluid_images') === false) {

        // 			if ($key_response->product_ref !== 'AppSumo Deal') {
        // 				update_option('berqwp_can_use_fluid_images', 1);
        // 			} else {
        // 				update_option('berqwp_can_use_fluid_images', 0);
        // 				update_option('berqwp_sync_addons', true);
        // 			}
        // 		}

        // 	} else {
        // 		$this->is_key_verified = false;

        // 		if (!empty($key_response) && $key_response->result == 'error') {
        // 			berqwp_delete_license_key();
        // 		}
        // 	}
        // }

        // redirect to berqwp admin page, only on an admin page load so that
        // visitors and WP-CLI commands right after activation aren't redirected
        if (is_admin() && get_transient('berqwp_redirect')) {
            delete_transient('berqwp_redirect');
            // Set the URL to redirect to after activation
            $redirect_url = admin_url('admin.php?page=berqwp');

            // Redirect after activation
            wp_redirect($redirect_url);

            // Make sure to exit after the redirect
            exit;
        }

        // Deactivate conflicting plugins
        if (is_admin() && current_user_can('activate_plugins') && isset($_POST['berqwp_plugins_deactivate']) && wp_verify_nonce($_POST['berqwp_plugins_deactivate'], 'berqwp_plugins_deactivate')) {
            // Admin functions, WordPress loads them after init
            require_once ABSPATH . 'wp-admin/includes/plugin.php';

            foreach ($this->conflicting_plugins as $plugin) {
                // Deactivate each conflicting plugin
                if (is_plugin_active($plugin)) {
                    deactivate_plugins($plugin);
                }
            }
            header('location: ' . esc_url(admin_url('admin.php') . add_query_arg(['page' => 'berqwp', 'tab_id' => sanitize_text_field(wp_unslash($_GET['tab_id'] ?? ''))])));
            exit;
        }
    }


    function berq_post_types()
    {
        // Get post type names
        $post_type_names = get_post_types(['public' => true, 'exclude_from_search' => false], 'names');
        unset($post_type_names['attachment']);

        // var_dump($post_type_names);

        // Modify which post types to optimize
        $post_type_names = apply_filters('berqwp_post_types', $post_type_names);

        // Save the names in a WordPress option
        update_option('berqwp_post_type_names', $post_type_names);
    }



    // function clear_cache(WP_REST_Request $request)
    // {
    // 	require_once optifer_PATH . 'api/clear_cache.php';
    // }

    // function warmup_cache(WP_REST_Request $request)
    // {
    // 	require_once optifer_PATH . 'api/warmup_cache.php';
    // }

    // function store_cache(WP_REST_Request $request)
    // {
    // 	require_once optifer_PATH . 'api/store_cache.php';
    // }

    // function store_javascript_cache(WP_REST_Request $request)
    // {
    // 	require_once optifer_PATH . 'api/store_javascript_cache.php';
    // }

}

