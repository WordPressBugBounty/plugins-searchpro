<?php
/**
 * The BerqWP settings app. Every page is in this one document, the nav switches
 * between them without a reload, and all settings save over AJAX.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Configs;

require_once __DIR__ . '/ui.php';

$configs = Configs::getInstance()->get_configs();
$logo = berqwp_logo();

$nav = [
    'dashboard' => [__('Dashboard', 'searchpro'), 'dashboard'],
    'vitals' => [__('Web Vitals', 'searchpro'), 'vitals'],
    'cache' => [__('Cache', 'searchpro'), 'cache'],
    'css-js' => [__('CSS & JavaScript', 'searchpro'), 'css-js'],
    'media' => [__('Media', 'searchpro'), 'media'],
    'cdn' => [__('CDN', 'searchpro'), 'cdn'],
    'database' => [__('Database', 'searchpro'), 'database'],
    'debloat' => [__('Debloat', 'searchpro'), 'debloat'],
    'integration' => [__('Integration', 'searchpro'), 'integration'],
    'license' => [__('License', 'searchpro'), 'license'],
];

// Web Vitals and CDN show Basic users what Premium adds. Premium shows them once they're built.
if (berqwp_is_premium()) {
    foreach (['vitals', 'cdn'] as $view) {
        if (!has_action("berqwp_app_view_$view")) {
            unset($nav[$view]);
        }
    }
}

$nav = apply_filters('berqwp_app_nav', $nav);
?>
<div class="bwp-app" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(\BerqWP\Admin\App::NONCE)); ?>">

    <header class="bwp-header">
        <img src="<?php echo esc_url($logo); ?>" width="130" height="35" alt="<?php echo esc_attr(sprintf(/* translators: %s: plugin name */ __('%s Core Web Vitals Solution', 'searchpro'), berqwp_plugin_name())); ?>">
        <div class="bwp-header-actions">
            <button type="button" class="bwp-btn bwp-btn-ghost" data-action="flush"><?php esc_html_e('Flush cache', 'searchpro'); ?></button>
            <button type="button" class="bwp-btn bwp-btn-primary" data-action="warmup"><?php esc_html_e('Warmup cache', 'searchpro'); ?></button>
        </div>
    </header>

    <?php if (!empty($configs['disabled'])) { ?>
        <div class="bwp-banner is-off"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('%s is turned off for this site by your network admin. Pages are not cached or optimized.', 'searchpro'), berqwp_plugin_name())); ?></div>
    <?php } elseif (\BerqWP\Multisite::is_managed()) { ?>
        <div class="bwp-banner"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Your network admin manages %s settings for every site. You can see them here, but not change them.', 'searchpro'), berqwp_plugin_name())); ?></div>
    <?php } ?>

    <?php
    // BerqWP's notices, like Cloudflare blocking the queue or an unwritable cache folder.
    // AdminPanel::remove_admin_notices() hides WordPress's notices on this page, so they go here.
    ob_start();
    do_action('berqwp_notices');
    $notices = trim(ob_get_clean());
    if ($notices !== '') { ?>
        <div class="bwp-notices"><?php echo $notices; // phpcs:ignore WordPress.Security.EscapeOutput -- each notice escapes its own output ?></div>
    <?php } ?>

    <div class="bwp-body">
        <nav class="bwp-nav" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: plugin name */ __('%s settings', 'searchpro'), berqwp_plugin_name())); ?>">
            <?php foreach ($nav as $view => [$label, $icon]) { ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=berqwp&view=' . $view)); ?>" data-go="<?php echo esc_attr($view); ?>"><?php berqwp_ui_icon($icon); ?><?php echo esc_html($label); ?></a>
            <?php } ?>
            <?php if (bwp_show_docs()) { ?>
                <a href="https://www.facebook.com/groups/1660827728253423" target="_blank" rel="noopener"><?php berqwp_ui_icon('community'); ?><?php esc_html_e('Community', 'searchpro'); ?> ↗</a>
            <?php } ?>

            <?php if (berqwp_is_premium()) { ?>
                <a href="#" data-go="license" class="bwp-plan"><span class="bwp-plan-name"><?php esc_html_e('Premium', 'searchpro'); ?></span></a>
            <?php } else { ?>
                <div class="bwp-plan-card">
                    <span class="bwp-plan-card-title"><?php esc_html_e('Unlock with Premium', 'searchpro'); ?></span>
                    <ul>
                        <li><?php esc_html_e('Remove unused CSS', 'searchpro'); ?></li>
                        <li><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('%s CDN', 'searchpro'), berqwp_plugin_name())); ?></li>
                        <li><?php esc_html_e('Delay third-party scripts', 'searchpro'); ?></li>
                    </ul>
                    <a href="#" data-go="license" class="bwp-btn bwp-btn-primary bwp-btn-block"><?php esc_html_e('Upgrade to Premium', 'searchpro'); ?></a>
                </div>
            <?php } ?>
        </nav>

        <form class="bwp-views" novalidate>
            <fieldset class="bwp-fieldset" <?php disabled(\BerqWP\Multisite::is_managed()); ?>>
            <?php
            foreach (['dashboard', 'recent', 'vitals', 'cache', 'css-js', 'media', 'cdn', 'database', 'debloat', 'integration', 'license'] as $view) {
                if ($view === 'recent' || isset($nav[$view])) {
                    require __DIR__ . "/views/$view.php";
                }
            }

            // Pages added by BerqWP Premium
            do_action('berqwp_app_views', $configs);
            ?>
            </fieldset>
        </form>
    </div>

    <div class="bwp-toast" role="status" aria-live="polite" hidden></div>
</div>
