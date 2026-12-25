<?php
if (!defined('ABSPATH')) exit;

use BerqWP\License;

$license = License::data();
$installed = defined('BERQWP_PREMIUM_VERSION');
$account_url = \BerqWP\License::site('license-key/');

berqwp_ui_view_start('license', __('License', 'searchpro'), 'license', berqwp_is_premium()
    ? sprintf(/* translators: %s: plugin name */ __('Your %s license and account.', 'searchpro'), berqwp_premium_name())
    : sprintf(/* translators: %s: plugin name */ __('You are using the free version of %s.', 'searchpro'), berqwp_plugin_name()));
?>
<div class="bwp-panel bwp-license" data-license>
    <?php if (berqwp_is_premium()) {
        $key = License::key();
        $masked = strlen($key) > 8 ? substr($key, 0, 4) . '-••••-••••-' . substr($key, -4) : '••••';
        $expired = License::status() === 'expired';
        $max = (int) ($license['sites_max'] ?? 0);
        $expires = !empty($license['expires']) && strtotime($license['expires']) ? date_i18n(get_option('date_format'), strtotime($license['expires'])) : '';
        $facts = [
            __('Plan', 'searchpro') => esc_html($license['plan'] ?: __('Premium', 'searchpro')),
            __('Status', 'searchpro') => $expired
                ? '<span class="bwp-pill is-bad">' . esc_html__('Expired', 'searchpro') . '</span>'
                : '<span class="bwp-pill is-good">' . esc_html__('Active', 'searchpro') . '</span>',
            __('Account', 'searchpro') => esc_html($license['email'] ?? ''),
            __('License key', 'searchpro') => '<span class="bwp-mono">' . esc_html($masked) . '</span>',
            ($expired ? __('Expired', 'searchpro') : __('Renews', 'searchpro')) => esc_html($expires),
            berqwp_premium_name() => '<span class="bwp-num">' . esc_html(BERQWP_PREMIUM_VERSION) . '</span>',
            /* translators: %s: time since, like "3 hours" */
            __('Last checked', 'searchpro') => !empty($license['checked']) ? esc_html(sprintf(__('%s ago', 'searchpro'), human_time_diff((int) $license['checked']))) : '',
        ];
        ?>
        <dl class="bwp-facts">
            <?php foreach ($facts as $label => $value) {
                if ($value === '') {
                    continue;
                } ?>
                <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo wp_kses_post($value); ?></dd></div>
            <?php } ?>
        </dl>
        <?php if ($expired) { ?>
            <p class="bwp-note"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Premium features keep working. Updates, image optimization and the %s CDN are paused until you renew.', 'searchpro'), berqwp_plugin_name())); ?></p>
        <?php } ?>
        <?php if (!empty($license['sites_used'])) { ?>
            <div class="bwp-license-sites">
                <span><?php esc_html_e('Sites using this license', 'searchpro'); ?></span>
                <span class="bwp-num"><?php echo esc_html($max >= 1000 || $max === 0
                    /* translators: %s: number of sites */
                    ? sprintf(__('%s of unlimited', 'searchpro'), number_format_i18n($license['sites_used']))
                    /* translators: 1: sites used, 2: sites allowed */
                    : sprintf(__('%1$s of %2$s', 'searchpro'), number_format_i18n($license['sites_used']), number_format_i18n($max))); ?></span>
            </div>
        <?php } ?>
        <?php
        $page_cdn = License::page_cdn();
        $page_cdn_records = \BerqWP\Integration\Service\PageCdn::restore_records();
        if ($page_cdn !== '' && bwp_show_account()) { ?>
            <div class="bwp-row">
                <span class="bwp-row-title"><?php esc_html_e('Page CDN', 'searchpro'); ?>
                    <span class="bwp-pill <?php echo $page_cdn === 'active' ? 'is-good' : ''; ?>"><?php echo esc_html(ucwords(str_replace('_', ' ', $page_cdn))); ?></span>
                </span>
                <?php if ($page_cdn === 'disconnecting') { ?>
                    <span class="bwp-row-desc"><?php esc_html_e('Your site keeps loading through Page CDN, without its cache, until your DNS points back to your server. At your DNS provider, replace the CNAME records to cdn.berqwp.com with these. Page CDN finishes disconnecting within an hour after that.', 'searchpro'); ?></span>
                    <?php if ($page_cdn_records) { ?>
                        <dl class="bwp-facts">
                            <?php foreach ($page_cdn_records as $record) { ?>
                                <div><dt><?php echo esc_html(($record['type'] ?? '') . ' ' . ($record['name'] ?? '')); ?></dt><dd class="bwp-mono"><?php echo esc_html($record['value'] ?? ''); ?></dd></div>
                            <?php } ?>
                        </dl>
                    <?php } ?>
                <?php } else { ?>
                    <span class="bwp-row-desc"><?php esc_html_e('berqwp.com\'s CDN serves your whole site. Disconnect at any time, your site keeps loading while you change your DNS back.', 'searchpro'); ?></span>
                    <div class="bwp-panel-actions">
                        <button type="button" class="bwp-link-button" data-action="license-page-cdn-disconnect" data-confirm="<?php esc_attr_e('Disconnect Page CDN? Your site keeps loading while you change your DNS back to your server.', 'searchpro'); ?>"><?php esc_html_e('Disconnect Page CDN', 'searchpro'); ?></button>
                    </div>
                <?php } ?>
            </div>
        <?php } ?>
        <?php do_action('berqwp_app_license'); ?>
        <div class="bwp-panel-actions">
            <?php if (bwp_show_account()) { ?>
                <a href="<?php echo esc_url($account_url); ?>" target="_blank" rel="noopener" class="bwp-btn bwp-btn-ghost bwp-btn-sm"><?php echo esc_html($expired ? __('Renew on berqwp.com', 'searchpro') : __('Manage on berqwp.com', 'searchpro')); ?> ↗</a>
            <?php } ?>
            <button type="button" class="bwp-btn bwp-btn-ghost bwp-btn-sm" data-action="license-refresh"><?php esc_html_e('Refresh', 'searchpro'); ?></button>
            <button type="button" class="bwp-link-button" data-action="license-deactivate" data-confirm="<?php echo esc_attr(sprintf(/* translators: %s: plugin name */ __('Deactivate the license on this site? %s turns off here, and the license can be used on another site.', 'searchpro'), berqwp_premium_name())); ?>"><?php esc_html_e('Deactivate on this site', 'searchpro'); ?></button>
        </div>

    <?php } elseif ($installed) {
        $reasons = [
            'site_not_registered' => __('This site isn’t registered on your license anymore. Activate it again to turn Premium back on.', 'searchpro'),
            'blocked' => sprintf(/* translators: %s: plugin name */ __('Your license is blocked. Contact %s support.', 'searchpro'), berqwp_plugin_name()),
            'invalid' => bwp_show_account()
                ? __('This license key doesn’t exist. Check the key in your berqwp.com account.', 'searchpro')
                : __('This license key doesn’t exist. Check the key and try again.', 'searchpro'),
            'free_account' => sprintf(/* translators: %s: plugin name */ __('This is a free account key. %s Basic is free and unlimited without one, Premium needs a paid plan.', 'searchpro'), berqwp_plugin_name()),
        ];
        ?>
        <dl class="bwp-facts">
            <div><dt><?php echo esc_html(berqwp_premium_name()); ?></dt><dd><?php esc_html_e('Installed, needs a license key', 'searchpro'); ?></dd></div>
        </dl>
        <?php if (isset($reasons[License::status()])) { ?>
            <p class="bwp-note"><?php echo esc_html($reasons[License::status()]); ?></p>
        <?php } ?>
        <?php if (License::key() !== '') { ?>
            <div class="bwp-panel-actions">
                <span class="bwp-row-desc"><?php esc_html_e('Renewed or fixed the license?', 'searchpro'); ?></span>
                <button type="button" class="bwp-btn bwp-btn-ghost bwp-btn-sm" data-action="license-refresh"><?php esc_html_e('Refresh', 'searchpro'); ?></button>
            </div>
        <?php } ?>
        <?php if (bwp_show_account()) { ?>
            <div class="bwp-license-form">
                <span class="bwp-row-title"><?php esc_html_e('Connect your account', 'searchpro'); ?></span>
                <span class="bwp-row-desc"><?php esc_html_e('Log in on berqwp.com and this site is added to your license. No key to copy.', 'searchpro'); ?></span>
                <?php if (($connect_error = \BerqWP\Admin\Onboarding::connect_error()) !== '') { ?>
                    <p class="bwp-note"><?php echo esc_html($connect_error); ?></p>
                <?php } ?>
                <div class="bwp-panel-actions">
                    <button type="button" class="bwp-btn bwp-btn-primary" data-action="license-connect"><?php esc_html_e('Connect with berqwp.com', 'searchpro'); ?></button>
                </div>
            </div>
        <?php } ?>
        <div class="bwp-license-form">
            <label for="bwp-license-key" class="bwp-row-title"><?php echo esc_html(bwp_show_account() ? __('Or enter a license key', 'searchpro') : __('License key', 'searchpro')); ?></label>
            <?php if (bwp_show_account()) { ?>
                <span class="bwp-row-desc"><?php echo wp_kses(sprintf(__('Find it on the <a href="%s" target="_blank" rel="noopener">License key page</a> of your berqwp.com account.', 'searchpro'), esc_url($account_url)), ['a' => ['href' => [], 'target' => [], 'rel' => []]]); ?></span>
            <?php } ?>
            <div class="bwp-license-field">
                <input type="text" id="bwp-license-key" class="bwp-input bwp-mono" autocomplete="off" spellcheck="false" value="<?php echo esc_attr(License::key()); ?>" data-license-key>
                <button type="button" class="bwp-btn bwp-btn-primary" data-action="license-activate"><?php esc_html_e('Activate', 'searchpro'); ?></button>
            </div>
        </div>

    <?php } else { ?>
        <dl class="bwp-facts">
            <div><dt><?php esc_html_e('Version', 'searchpro'); ?></dt><dd><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('%s Basic', 'searchpro'), berqwp_plugin_name())); ?> <span class="bwp-pill"><?php esc_html_e('Free', 'searchpro'); ?></span></dd></div>
        </dl>
        <div class="bwp-upsell">
            <span class="bwp-row-title"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Get %s', 'searchpro'), berqwp_premium_name())); ?></span>
            <ul class="bwp-ticks">
                <li><?php esc_html_e('Remove unused CSS and delay JavaScript', 'searchpro'); ?></li>
                <li><?php esc_html_e('Fluid images in WebP and AVIF', 'searchpro'); ?></li>
                <li><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('%s CDN', 'searchpro'), berqwp_plugin_name())); ?></li>
                <li><?php esc_html_e('Priority support', 'searchpro'); ?></li>
            </ul>
            <?php if (bwp_show_account() && License::is_valid()) { ?>
                <?php // A paid license from 4.x: Premium is included, it only needs downloading ?>
                <div class="bwp-panel-actions">
                    <button type="button" class="bwp-btn bwp-btn-primary" data-action="license-connect"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Download %s', 'searchpro'), berqwp_premium_name())); ?></button>
                </div>
                <span class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Your license includes it. Log in on berqwp.com to download %s, and this site is added to your license.', 'searchpro'), berqwp_premium_name())); ?></span>
                <?php if (($connect_error = \BerqWP\Admin\Onboarding::connect_error()) !== '') { ?>
                    <p class="bwp-note"><?php echo esc_html($connect_error); ?></p>
                <?php } ?>
            <?php } elseif (bwp_show_account()) { ?>
                <div class="bwp-panel-actions">
                    <a href="<?php echo esc_url(\BerqWP\License::site('pricing/?referrer=plugin')); ?>" target="_blank" rel="noopener" class="bwp-btn bwp-btn-primary"><?php esc_html_e('Upgrade to Premium', 'searchpro'); ?></a>
                    <button type="button" class="bwp-btn bwp-btn-ghost" data-action="license-connect"><?php esc_html_e('Connect your account', 'searchpro'); ?></button>
                </div>
                <span class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Already bought it? Connect your berqwp.com account. It adds this site to your license and gives you the %s download.', 'searchpro'), berqwp_premium_name())); ?></span>
                <?php if (($connect_error = \BerqWP\Admin\Onboarding::connect_error()) !== '') { ?>
                    <p class="bwp-note"><?php echo esc_html($connect_error); ?></p>
                <?php } ?>
            <?php } else { ?>
                <span class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Ask the person who manages this site about %s.', 'searchpro'), berqwp_premium_name())); ?></span>
            <?php } ?>
        </div>
    <?php } ?>
</div>
<?php
berqwp_ui_view_end([
    __('Staging sites', 'searchpro') => \BerqWP\License::site('help-center/staging-site-support/'),
    __('Multisite license', 'searchpro') => \BerqWP\License::site('help-center/bulk-activate-license-key-on-multisite-network/'),
    __('White label', 'searchpro') => \BerqWP\License::site('help-center/whitelabel-plugin-settings-page/'),
    __('Help center', 'searchpro') => \BerqWP\License::site('help-center/'),
], false);
