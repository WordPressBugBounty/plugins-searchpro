<?php
/**
 * Plugin Name:       BerqWP
 * Plugin URI:        https://berqwp.com/
 * Description:       Automatically boost your WordPress website speed. Includes full-page caching, image optimization, CSS/JS delivery, and Core Web Vitals improvements.
 * Version:           5.0.10
 * Requires at least: 5.3
 * Requires PHP:      7.4
 * Author:            BerqWP
 * Author URI:        https://berqwp.com/
 * Text Domain:       searchpro
 * Domain Path:       /languages
 * Network:           true
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) exit;

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action( 'admin_notices', function () {
		echo '<div class="notice notice-error"><p>';
		echo esc_html( sprintf( '%s requires PHP 7.4 or higher. Your server runs PHP %s.', defined( 'BERQWP_PLUGIN_NAME' ) && BERQWP_PLUGIN_NAME ? BERQWP_PLUGIN_NAME : 'BerqWP', PHP_VERSION ) );
		echo '</p></div>';
	} );
	return;
}

if (!defined('BERQWP_VERSION')) {
	define('BERQWP_VERSION', '5.0.10');
}

if (!defined('optifer_PATH')) {
	define('optifer_PATH', plugin_dir_path(__FILE__));
}

if (!defined('optifer_URL')) {
	define('optifer_URL', plugin_dir_url(__FILE__));
}

if (!defined('optifer_cache')) {
	define('optifer_cache', WP_CONTENT_DIR . '/cache/berqwp/');
}

if (!defined('BERQ_SERVER')) {
	define('BERQ_SERVER', 'https://berqwp.com/');
}

if (!defined('BERQ_SECRET')) {
	define('BERQ_SECRET', '64bc22f838e982.66069471');
}

if (!file_exists(optifer_cache)) {
	mkdir(optifer_cache, 0755, true);
}

if (isset($_GET['disable_berqwp'])) {
	// Yoast SEO can remove unknown URL parameters with a redirect, which would drop this one and
	// load the page with BerqWP after all. No integration has loaded here, so it's registered now.
	add_filter('Yoast\\WP\\SEO\\allowlist_permalink_vars', function ($vars) {
		$vars[] = 'disable_berqwp';
		return $vars;
	});
	return;
}

/* $output = shell_exec("/Users/hamzamairaj/.n/bin/node /Users/hamzamairaj/nodejs/page-optimizer/optimize.js 'https://callwaynes.com/blog/annual-vs-perennial-weeds/?nocache'"); */
/* $json = json_decode($output); */
/* var_dump($json); */
/* /1* echo $json->usedCss; *1/ */
/* exit; */

global $bwp_current_page;
$bwp_current_page = null;

/* require_once optifer_PATH . '/vendor/autoload.php'; */
// The cache drop-in may have loaded it already, through another path to the same file
if (!defined('BERQWP_AUTOLOADED')) {
	require_once optifer_PATH . 'build/vendor/autoload.php';
	define('BERQWP_AUTOLOADED', true);
}
require_once optifer_PATH . 'inc/helper-functions.php';
require_once optifer_PATH . 'inc/common-functions.php';
require_once optifer_PATH . 'inc/dropin-functions.php';

bwp_keep_queue_worker_running();

if (!wp_doing_cron() && !wp_doing_ajax()) {
    \BerqWP\Init::getInstance();
}

global $berq_log;
$berq_log = \BerqWP\Logs::getInstance();

global $berqNotifications;
$berqNotifications = \BerqWP\Admin\Notifications::getInstance();

\BerqWP\License::init();
\BerqWP\Plugin::getInstance();
\BerqWP\Admin\AdminBar::getInstance();
\BerqWP\Admin\AdminPanel::getInstance();
\BerqWP\Admin\Notifications::getInstance();
\BerqWP\Cache\PageCache::getInstance();
\BerqWP\Cache\Cloudflare::init();
// Slow outgoing requests and page loads go to the BerqWP log
\BerqWP\SlowLog::init();

// wp berqwp ..., see WP-CLI.md
if (defined('WP_CLI') && WP_CLI) {
    \BerqWP\CLI\Command::register();
}
\BerqWP\Admin\Ajax::getInstance();
\BerqWP\Admin\App::getInstance();
\BerqWP\Admin\Onboarding::getInstance();
\BerqWP\Admin\NetworkAdmin::getInstance();
\BerqWP\Optimizer\Debloat::getInstance();
\BerqWP\Optimizer\Database::getInstance();
\BerqWP\Multisite::getInstance();
\BerqWP\Queue\Runner::getInstance();
\BerqWP\Cache\Warmup::getInstance();
// Tools for AI assistants through the WordPress Abilities API
\BerqWP\Abilities::init();

require_once optifer_PATH . 'src/Integrations/load.php';



/* // Initialize BerqWP SDK */

/* require_once optifer_PATH . '/inc/crawler/berqDetectCrawler.php'; */
/* require_once optifer_PATH . '/inc/class-berqconfigs.php'; */
/* require_once optifer_PATH . '/inc/class-berqdatabase.php'; */
/* require_once optifer_PATH . '/inc/class-berqlogs.php'; */
/* require_once optifer_PATH . '/inc/helper-functions.php'; */
/* require_once optifer_PATH . '/inc/common-functions.php'; */
/* require_once optifer_PATH . '/inc/dropin-functions.php'; */
/* require_once optifer_PATH . '/inc/photon/class-berqUsedCSS.php'; */
/* require_once optifer_PATH . '/inc/photon/class-berqPageOptimizer.php'; */
/* require_once optifer_PATH . '/inc/class-berqintegrations.php'; */
/* require_once optifer_PATH . '/inc/class-berqwp.php'; */
/* require_once optifer_PATH . '/inc/class-berqnotifications.php'; */

/* // cache */
/* require_once optifer_PATH . '/inc/cache/class-berqcache.php'; */
/* require_once optifer_PATH . '/inc/cache/class-berqwarmup.php'; */
/* require_once optifer_PATH . '/inc/cache/class-berqCloudflareAPIHandler.php'; */
/* require_once optifer_PATH . '/inc/cache/class-berqreverseproxy.php'; */
/* require_once optifer_PATH . '/inc/cache/class-ignoreparams.php'; */

/* // queue */
/* require_once optifer_PATH . '/inc/queue/class-berqUpload.php'; */
/* require_once optifer_PATH . '/inc/queue/class-berqHeartbeat.php'; */

/* // admin */
/* require_once optifer_PATH . '/admin/class-berqPageRules.php'; */
/* require_once optifer_PATH . '/admin/admin-bar.php'; */

if (get_option('berqwp_enable_sandbox') == 0) {
	bwp_serve_advanced_cache();
}

// Redirect to BerqWP admin page after activation
register_activation_hook(__FILE__, 'berqwp_activation');
register_deactivation_hook(__FILE__, 'berqwp_deactivate_plugin');

function berqwp_activation($network_wide = false)
{
	if (function_exists('is_multisite') && is_multisite() && $network_wide) {
		// Network-wide activation: activate for each site
		$sites = get_sites(['fields' => 'ids', 'number' => 0]);
		foreach ($sites as $site_id) {
			switch_to_blog($site_id);
			berqwp_activate_single_site();
			restore_current_blog();
		}
	} else {
		berqwp_activate_single_site();
	}

	// Install the advanced-cache.php drop-in (shared across network)
	berqwp_install_dropin();
}

function berqwp_install_dropin()
{
	if (defined('BERQWP_ADVANCED_CACHE_PATH')) {
		$dropin_file = BERQWP_ADVANCED_CACHE_PATH;
	} else {
		$dropin_file = WP_CONTENT_DIR . '/advanced-cache.php';
	}

	if (!file_exists($dropin_file) || (file_exists($dropin_file) && is_writable($dropin_file))) {
		$dropin_content = file_get_contents(optifer_PATH . 'advanced-cache.php');
		file_put_contents($dropin_file, $dropin_content);
		berqwp_enable_advanced_cache(true);
	}
}

function berqwp_deactivate_plugin($network_wide = false) {

	// Remove the shared drop-in
	if (defined('BERQWP_ADVANCED_CACHE_PATH')) {
		$dropin_file = BERQWP_ADVANCED_CACHE_PATH;
	} else {
		$dropin_file = WP_CONTENT_DIR . '/advanced-cache.php';
	}

	if (file_exists($dropin_file)) {
		unlink($dropin_file);
	}

	berqwp_enable_advanced_cache(false);

	if (function_exists('is_multisite') && is_multisite() && $network_wide) {
		$sites = get_sites(['fields' => 'ids', 'number' => 0]);
		foreach ($sites as $site_id) {
			switch_to_blog($site_id);
			do_action('berqwp_deactivate_plugin');
			restore_current_blog();
		}
	} else {
		do_action('berqwp_deactivate_plugin');
	}
}

bwp_lock_cache_directory();
