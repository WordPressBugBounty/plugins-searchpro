<?php
if (!defined('ABSPATH')) exit;

$stats = \BerqWP\Admin\App::stats();
$modes = [
    1 => [__('Standard', 'searchpro'), __('Standard optimizations like image optimization, page cache and URL prefetch.', 'searchpro')],
    2 => [__('Smart', 'searchpro'), __('Highly stable mode for many cases with deferred JavaScript loading.', 'searchpro')],
    3 => [__('Blaze', 'searchpro'), __('Design first optimization with prioritized CSS loading and delayed third-party scripts.', 'searchpro')],
    4 => [__('Turbo', 'searchpro'), __('Delivers the best performance possible by using minimal requests on initial page load.', 'searchpro')],
];
?>
<section class="bwp-view" data-view="dashboard" data-title="<?php esc_attr_e('Dashboard', 'searchpro'); ?>" hidden>
<div class="bwp-main bwp-main-wide">
    <h1 class="bwp-h1"><?php berqwp_ui_icon('dashboard'); ?><?php esc_html_e('Dashboard', 'searchpro'); ?></h1>

    <section class="bwp-dash-block bwp-queue" data-stats>
        <div class="bwp-dash-head">
            <h2 class="bwp-dash-title"><?php esc_html_e('Optimization queue', 'searchpro'); ?></h2>
            <span class="bwp-status" data-stat="status"></span>
        </div>
        <p class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('%s optimizes your pages one by one, right on your server. New and updated pages join the queue automatically.', 'searchpro'), berqwp_plugin_name())); ?></p>
        <div class="bwp-progress">
            <div class="bwp-progress-text"><span data-stat="progress"></span><span class="bwp-num" data-stat="percent"></span></div>
            <div class="bwp-progress-track"><div class="bwp-progress-bar" data-stat="bar"><span class="bwp-sweep" aria-hidden="true"></span></div></div>
        </div>
        <div class="bwp-stats">
            <div class="bwp-stat"><span><?php esc_html_e('Optimized', 'searchpro'); ?></span><strong class="bwp-num" data-stat="optimized"></strong></div>
            <div class="bwp-stat"><span><?php esc_html_e('In queue', 'searchpro'); ?></span><strong class="bwp-num" data-stat="queued"></strong></div>
            <div class="bwp-stat"><span><?php esc_html_e('Failed', 'searchpro'); ?></span><span class="bwp-stat-line"><strong class="bwp-num" data-stat="failed"></strong><button type="button" class="bwp-link" data-action="retry" hidden><?php esc_html_e('Retry', 'searchpro'); ?></button></span></div>
        </div>
        <script type="application/json" class="bwp-initial-stats"><?php echo wp_json_encode($stats); ?></script>
    </section>

    <section class="bwp-dash-block">
        <div class="bwp-dash-head bwp-dash-head-row">
            <h2 class="bwp-dash-title<?php echo berqwp_is_premium() ? '' : ' bwp-muted'; ?>"><?php esc_html_e('Optimization mode', 'searchpro'); ?><?php if (!berqwp_is_premium()) { ?><span class="bwp-badge"><?php esc_html_e('Premium', 'searchpro'); ?></span><?php } ?></h2>
            <?php if (bwp_show_docs()) { ?><a href="<?php echo esc_url(\BerqWP\License::site('help-center/berqwp-optimization-modes/')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Learn more', 'searchpro'); ?></a><?php } ?>
        </div>
        <p class="bwp-row-desc<?php echo berqwp_is_premium() ? '' : ' bwp-faded'; ?>"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Pick how far %s goes. Higher modes are faster, but test your site after switching.', 'searchpro'), berqwp_plugin_name())); ?></p>
        <?php if (berqwp_is_premium()) { ?>
            <?php do_action('berqwp_app_mode_picker', $modes); ?>
        <?php } else { ?>
            <div class="bwp-segment bwp-segment-locked" role="radiogroup" aria-label="<?php esc_attr_e('Optimization mode', 'searchpro'); ?>">
                <?php foreach ($modes as $value => [$label]) { ?>
                    <button type="button" role="radio" aria-checked="false" class="bwp-lock-trigger"><?php echo esc_html($label); ?></button>
                <?php } ?>
            </div>
            <span class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('%s Basic runs the Smart mode.', 'searchpro'), berqwp_plugin_name())); ?></span>
            <div class="bwp-upgrade-note" hidden>
                <span><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Available with %s.', 'searchpro'), berqwp_premium_name())); ?></span>
                <a href="#" data-go="license"><?php esc_html_e('Upgrade', 'searchpro'); ?> ›</a>
            </div>
        <?php } ?>
    </section>

    <section class="bwp-dash-block">
        <div class="bwp-dash-head bwp-dash-head-row">
            <h2 class="bwp-dash-title"><?php esc_html_e('Recently optimized', 'searchpro'); ?></h2>
            <a href="#" data-go="recent"><?php esc_html_e('View all', 'searchpro'); ?></a>
        </div>
        <div class="bwp-table" role="table" aria-label="<?php esc_attr_e('Recently optimized', 'searchpro'); ?>">
            <div class="bwp-table-head" role="row"><span role="columnheader"><?php esc_html_e('Page', 'searchpro'); ?></span><span role="columnheader"><?php esc_html_e('Status', 'searchpro'); ?></span><span role="columnheader"><?php esc_html_e('When', 'searchpro'); ?></span></div>
            <div data-stat="recent"></div>
        </div>
    </section>

    <section class="bwp-dash-block bwp-dash-last">
        <?php
        // A link to the optimized homepage while sandbox is on. Admins see it logged in, see
        // PageCache::is_sandbox_preview(). app.js shows or hides it after saving, no reload needed.
        $sandbox_preview = '<a class="bwp-configure" href="' . esc_url(add_query_arg('berqwp', '', home_url('/'))) . '" target="_blank" rel="noopener" data-sandbox-preview' . (get_option('berqwp_enable_sandbox') ? '' : ' hidden') . '><span class="bwp-configure-label">' . esc_html__('Preview your optimized homepage', 'searchpro') . '</span><span aria-hidden="true">↗</span></a>';
        berqwp_ui_switch('berqwp_enable_sandbox', __('Sandbox', 'searchpro'), __('Test optimizations before visitors see them. Visitors get your pages without optimization. Add ?berqwp to any address on your site to see it optimized.', 'searchpro'), get_option('berqwp_enable_sandbox'), $sandbox_preview);
        ?>
        <button type="submit" class="bwp-btn bwp-btn-primary bwp-save"><?php esc_html_e('Save changes', 'searchpro'); ?></button>
    </section>
</div>
<?php if (bwp_show_docs()) { ?>
<aside class="bwp-aside">
    <span class="bwp-aside-title"><?php esc_html_e('Documentation', 'searchpro'); ?></span>
    <a href="<?php echo esc_url(\BerqWP\License::site('help-center/get-started-with-berqwp/')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Getting started', 'searchpro'); ?> ↗</a>
    <a href="<?php echo esc_url(\BerqWP\License::site('help-center/sandbox-mode-and-how-to-use-it/')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Sandbox mode', 'searchpro'); ?> ↗</a>
    <a href="<?php echo esc_url(\BerqWP\License::site('help-center/admin-bar-menu-options/')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Admin bar menu', 'searchpro'); ?> ↗</a>
    <a href="<?php echo esc_url(\BerqWP\License::site('help-center/')); ?>" target="_blank" rel="noopener"><?php esc_html_e('Help center', 'searchpro'); ?> ↗</a>
</aside>
<?php } ?>
</section>
