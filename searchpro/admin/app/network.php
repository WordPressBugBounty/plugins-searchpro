<?php
/**
 * BerqWP in the network admin: how settings are managed, and BerqWP on or off per site.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Multisite;

require_once __DIR__ . '/ui.php';

$configs = [];
$logo = berqwp_logo();
$sites = Multisite::sites();
$mode = Multisite::mode();
$active = count(array_filter(array_column($sites, 'enabled')));
$pages = array_sum(array_column($sites, 'pages'));
$main_settings = get_admin_url(get_main_site_id(), 'admin.php?page=berqwp&view=css-js');
?>
<div class="bwp-app" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(\BerqWP\Admin\App::NONCE)); ?>">

    <header class="bwp-header">
        <div class="bwp-header-brand">
            <img src="<?php echo esc_url($logo); ?>" width="130" height="35" alt="<?php echo esc_attr(sprintf(/* translators: %s: plugin name */ __('%s Core Web Vitals Solution', 'searchpro'), berqwp_plugin_name())); ?>">
            <span class="bwp-pill"><?php esc_html_e('Network Admin', 'searchpro'); ?></span>
        </div>
        <div class="bwp-header-actions">
            <button type="button" class="bwp-btn bwp-btn-ghost" data-action="network-flush"><?php esc_html_e('Flush all caches', 'searchpro'); ?></button>
        </div>
    </header>

    <div class="bwp-body">
        <nav class="bwp-nav" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: plugin name */ __('%s network', 'searchpro'), berqwp_plugin_name())); ?>">
            <a href="<?php echo esc_url(network_admin_url('admin.php?page=berqwp-network&view=network')); ?>" data-go="network"><?php berqwp_ui_icon('dashboard'); ?><?php esc_html_e('Network', 'searchpro'); ?></a>
            <a href="<?php echo esc_url(network_admin_url('admin.php?page=berqwp-network&view=license')); ?>" data-go="license"><?php berqwp_ui_icon('license'); ?><?php esc_html_e('License', 'searchpro'); ?></a>
            <?php if (bwp_show_docs()) { ?>
                <a href="https://www.facebook.com/groups/1660827728253423" target="_blank" rel="noopener"><?php berqwp_ui_icon('community'); ?><?php esc_html_e('Community', 'searchpro'); ?> ↗</a>
            <?php } ?>
        </nav>

        <form class="bwp-views" novalidate>
            <section class="bwp-view" data-view="network" data-title="<?php esc_attr_e('Network', 'searchpro'); ?>" hidden>
                <div class="bwp-main bwp-main-wide">
                    <h1 class="bwp-h1"><?php berqwp_ui_icon('dashboard'); ?><?php esc_html_e('Network', 'searchpro'); ?></h1>
                    <p class="bwp-intro"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Manage %s across every site in this network. One license covers them all.', 'searchpro'), berqwp_plugin_name())); ?></p>

                    <div class="bwp-stats bwp-network-stats">
                        <div class="bwp-stat"><span><?php esc_html_e('Sites', 'searchpro'); ?></span><strong class="bwp-num"><?php echo esc_html(number_format_i18n(count($sites))); ?></strong></div>
                        <div class="bwp-stat"><span><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('%s active on', 'searchpro'), berqwp_plugin_name())); ?></span><strong class="bwp-num" data-active-count data-text="<?php /* translators: %s: number of sites */ esc_attr_e('%s sites', 'searchpro'); ?>"><?php echo esc_html(sprintf(__('%s sites', 'searchpro'), number_format_i18n($active))); ?></strong></div>
                        <div class="bwp-stat"><span><?php esc_html_e('Pages optimized', 'searchpro'); ?></span><strong class="bwp-num"><?php echo esc_html(number_format_i18n($pages)); ?></strong></div>
                    </div>

                    <section class="bwp-dash-block">
                        <div class="bwp-row-text">
                            <span class="bwp-row-title"><?php esc_html_e('Settings', 'searchpro'); ?></span>
                            <span class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Choose who controls %s settings on each site.', 'searchpro'), berqwp_plugin_name())); ?></span>
                        </div>
                        <div class="bwp-choices" role="radiogroup" aria-label="<?php esc_attr_e('Settings', 'searchpro'); ?>">
                            <label class="bwp-choice">
                                <input type="radio" name="berqwp_network_mode" value="shared" <?php checked($mode, 'shared'); ?>>
                                <span class="bwp-choice-text"><span class="bwp-row-title"><?php esc_html_e('Same settings for every site', 'searchpro'); ?></span><span class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('You set everything on the main site. Site admins can see %s but not change it.', 'searchpro'), berqwp_plugin_name())); ?></span></span>
                            </label>
                            <label class="bwp-choice">
                                <input type="radio" name="berqwp_network_mode" value="own" <?php checked($mode, 'own'); ?>>
                                <span class="bwp-choice-text"><span class="bwp-row-title"><?php esc_html_e('Each site manages its own settings', 'searchpro'); ?></span><span class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Site admins configure %s on their own site.', 'searchpro'), berqwp_plugin_name())); ?></span></span>
                            </label>
                        </div>
                        <a href="<?php echo esc_url($main_settings); ?>" class="bwp-edit-network" <?php echo $mode === 'shared' ? '' : 'hidden'; ?>><?php esc_html_e('Edit network settings', 'searchpro'); ?> ›</a>
                    </section>

                    <section class="bwp-dash-block bwp-dash-last">
                        <div class="bwp-dash-head bwp-dash-head-row">
                            <h2 class="bwp-dash-title"><?php esc_html_e('Sites', 'searchpro'); ?></h2>
                            <label class="bwp-search bwp-search-sm">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
                                <span class="screen-reader-text"><?php esc_html_e('Search sites', 'searchpro'); ?></span>
                                <input type="search" data-sites-search placeholder="<?php esc_attr_e('Search sites', 'searchpro'); ?>">
                            </label>
                        </div>
                        <div class="bwp-table bwp-sites" role="table" aria-label="<?php esc_attr_e('Sites', 'searchpro'); ?>">
                            <div class="bwp-table-head" role="row"><span role="columnheader"><?php esc_html_e('Site', 'searchpro'); ?></span><span role="columnheader"><?php esc_html_e('Pages', 'searchpro'); ?></span><span role="columnheader"><?php esc_html_e('Active', 'searchpro'); ?></span><span role="columnheader"></span></div>
                            <?php foreach ($sites as $site) { ?>
                                <div class="bwp-table-row" role="row" data-site-row data-name="<?php echo esc_attr(strtolower($site['name'] . ' ' . $site['url'])); ?>">
                                    <span class="bwp-site" role="cell"><strong><?php echo esc_html($site['name']); ?></strong><span><?php echo esc_html($site['url']); ?></span></span>
                                    <span class="bwp-num" role="cell"><?php echo $site['enabled'] ? esc_html(number_format_i18n($site['pages'])) : '—'; ?></span>
                                    <span role="cell">
                                        <label class="bwp-switch">
                                            <input type="checkbox" role="switch" data-site="<?php echo (int) $site['id']; ?>" <?php checked($site['enabled']); ?> aria-label="<?php echo esc_attr(sprintf(/* translators: 1: plugin name, 2: site name */ __('%1$s on %2$s', 'searchpro'), berqwp_plugin_name(), $site['name'])); ?>">
                                            <span class="bwp-switch-track" aria-hidden="true"></span>
                                        </label>
                                    </span>
                                    <span role="cell"><a href="<?php echo esc_url($site['admin']); ?>"><?php esc_html_e('Open', 'searchpro'); ?> ›</a></span>
                                </div>
                            <?php } ?>
                            <div class="bwp-table-empty" data-sites-empty hidden><?php esc_html_e('No sites match.', 'searchpro'); ?></div>
                        </div>
                        <span class="bwp-row-count"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('New sites in the network get %s turned on automatically.', 'searchpro'), berqwp_plugin_name())); ?></span>
                    </section>
                </div>
                <?php if (bwp_show_docs()) { ?>
                <aside class="bwp-aside">
                    <span class="bwp-aside-title"><?php esc_html_e('Documentation', 'searchpro'); ?></span>
                    <a href="<?php echo esc_url(\BerqWP\License::site('help-center/bulk-activate-license-key-on-multisite-network/')); ?>" target="_blank" rel="noopener"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Using %s on multisite', 'searchpro'), berqwp_plugin_name())); ?> ↗</a>
                    <a href="<?php echo esc_url(\BerqWP\License::site('help-center/')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Help center', 'searchpro'); ?> ↗</a>
                </aside>
                <?php } ?>
            </section>

            <?php require __DIR__ . '/views/license.php'; ?>
        </form>
    </div>

    <div class="bwp-toast" role="status" aria-live="polite" hidden></div>
</div>
