<?php
if (!defined('ABSPATH')) exit;

$cloudflare = get_option('berqwp_cf_creden');
$connected = !empty($cloudflare);

berqwp_ui_view_start('integration', __('Integration', 'searchpro'), 'integration', sprintf(/* translators: %s: plugin name */ __('Connect %s with the services your site runs on, so caches stay in sync.', 'searchpro'), berqwp_plugin_name()));
?>
<div class="bwp-integration" data-cloudflare>
    <div class="bwp-row bwp-row-flat">
        <div class="bwp-row-text">
            <span class="bwp-row-title"><?php esc_html_e('Cloudflare Edge Cache', 'searchpro'); ?>
                <span class="bwp-pill<?php echo $connected ? ' is-on' : ''; ?>"><?php echo $connected ? esc_html__('Connected', 'searchpro') : esc_html__('Not connected', 'searchpro'); ?></span>
            </span>
            <span class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Connect your Cloudflare account and %s sets up and manages the cache rules for you. Cached pages are served from Cloudflare, close to every visitor.', 'searchpro'), berqwp_plugin_name())); ?></span>
        </div>
    </div>

    <?php if (!$connected) { ?>
        <div class="bwp-panel">
            <ol class="bwp-steps">
                <li><?php echo wp_kses(__('In Cloudflare, open <b>My Profile › API Tokens</b> and click <b>Create Token</b>.', 'searchpro'), ['b' => []]); ?></li>
                <li><?php esc_html_e('Give it these permissions for your site\'s zone:', 'searchpro'); ?>
                    <span class="bwp-codes"><code><?php esc_html_e('Zone · Read', 'searchpro'); ?></code><code><?php esc_html_e('Cache Settings · Edit', 'searchpro'); ?></code><code><?php esc_html_e('Cache · Purge', 'searchpro'); ?></code></span>
                </li>
                <li><?php esc_html_e('Copy the token and paste it below.', 'searchpro'); ?></li>
            </ol>
            <label class="bwp-field">
                <span class="bwp-field-label"><?php esc_html_e('API token', 'searchpro'); ?></span>
                <input type="password" data-cf-token autocomplete="off" placeholder="<?php esc_attr_e('Paste your Cloudflare API token', 'searchpro'); ?>">
            </label>
            <div class="bwp-panel-actions">
                <button type="button" class="bwp-btn bwp-btn-primary" data-action="cf-connect"><?php esc_html_e('Connect Cloudflare', 'searchpro'); ?></button>
                <?php if (bwp_show_docs()) { ?><a href="<?php echo esc_url(\BerqWP\License::site('help-center/cloudflare-edge-cache/')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Step-by-step guide', 'searchpro'); ?> ↗</a><?php } ?>
            </div>
        </div>
    <?php } else { ?>
        <div class="bwp-panel">
            <dl class="bwp-facts">
                <?php if (!empty($cloudflare['account'])) { ?>
                    <div><dt><?php esc_html_e('Account', 'searchpro'); ?></dt><dd><?php echo esc_html($cloudflare['account']); ?></dd></div>
                <?php } ?>
                <div>
                    <dt><?php esc_html_e('Zone', 'searchpro'); ?></dt>
                    <dd>
                        <?php if (!empty($cloudflare['zones']) && count($cloudflare['zones']) > 1) { ?>
                            <label class="bwp-select"><span class="screen-reader-text"><?php esc_html_e('Zone', 'searchpro'); ?></span>
                                <select data-cf-zone>
                                    <?php foreach ($cloudflare['zones'] as $id => [$name]) { ?>
                                        <option value="<?php echo esc_attr($id); ?>" <?php selected($cloudflare['zoneid'], $id); ?>><?php echo esc_html($name); ?></option>
                                    <?php } ?>
                                </select>
                            </label>
                        <?php } else { ?>
                            <?php echo esc_html($cloudflare['zone'] ?? $cloudflare['zoneid']); ?>
                        <?php } ?>
                    </dd>
                </div>
                <div>
                    <dt><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Rules managed by %s', 'searchpro'), berqwp_plugin_name())); ?></dt>
                    <dd class="bwp-ticks">
                        <span><?php esc_html_e('Cache pages at the edge', 'searchpro'); ?></span>
                        <span><?php esc_html_e('Bypass cache for logged-in users', 'searchpro'); ?></span>
                        <span><?php esc_html_e('Bypass pages with URL parameters', 'searchpro'); ?></span>
                    </dd>
                </div>
            </dl>
            <div class="bwp-panel-actions">
                <button type="button" class="bwp-btn bwp-btn-ghost" data-action="cf-purge"><?php esc_html_e('Purge Cloudflare cache', 'searchpro'); ?></button>
                <button type="button" class="bwp-btn bwp-btn-text bwp-danger" data-action="cf-disconnect"><?php esc_html_e('Disconnect', 'searchpro'); ?></button>
            </div>
        </div>
    <?php } ?>
</div>
<?php
berqwp_ui_view_end([
    __('Cloudflare setup', 'searchpro') => \BerqWP\License::site('help-center/cloudflare-edge-cache/'),
    __('Hosting provider compatibility', 'searchpro') => \BerqWP\License::site('help-center/hosting-provider-compatibility/'),
    __('Redis Object Cache', 'searchpro') => \BerqWP\License::site('help-center/redis-object-cache-compatibility/'),
    __('WP-CLI commands', 'searchpro') => \BerqWP\License::site('help-center/wp-cli-commands/'),
    __('Cache API for developers', 'searchpro') => \BerqWP\License::site('help-center/cache-api-developer-reference/'),
    __('Help center', 'searchpro') => \BerqWP\License::site('help-center/'),
], false);
