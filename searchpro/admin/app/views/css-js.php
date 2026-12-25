<?php
if (!defined('ABSPATH')) exit;

$exclude_js = array_filter((array) get_option('berqwp_exclude_js', []));
$exclude_js_sources = (array) get_option('berqwp_exclude_js_sources', []);
$self_host_exclude = array_filter((array) get_option('berqwp_self_host_exclude', []));
$js_excluded = count($exclude_js) + count($exclude_js_sources);

berqwp_ui_view_start('css-js', __('CSS & JavaScript', 'searchpro'), 'css-js', berqwp_is_premium()
    ? __('Defaults follow your optimization mode. Change only what you need.', 'searchpro')
    : sprintf(/* translators: %s: plugin name */ __('%s Basic loads scripts without blocking your pages and self-hosts external assets.', 'searchpro'), berqwp_plugin_name()));

berqwp_ui_group(__('CSS', 'searchpro'));
if (berqwp_is_premium()) {
    do_action('berqwp_app_css_rows', $configs);
} else {
    berqwp_ui_locked(__('Remove Unused CSS', 'searchpro'), __('Strips the CSS rules each page doesn’t use, so visitors download far less CSS.', 'searchpro'));
    berqwp_ui_locked(__('CSS Delivery Method', 'searchpro'), __('How the rest of your stylesheets load.', 'searchpro'));
    berqwp_ui_locked(__('Exclude CSS Files', 'searchpro'), sprintf(/* translators: %s: plugin name */ __('Stylesheets %s should leave untouched. Use it if a section looks broken after optimization.', 'searchpro'), berqwp_plugin_name()));
}

berqwp_ui_group(__('JavaScript', 'searchpro'));
if (berqwp_is_premium()) {
    do_action('berqwp_app_js_delivery', $configs);
} else {
    berqwp_ui_locked(__('JavaScript Delivery Method', 'searchpro'), __('How scripts load so they don’t block the page.', 'searchpro'));
}
berqwp_ui_manage('js-exclude', __('Exclude JavaScript Files', 'searchpro'), sprintf(/* translators: %s: plugin name */ __('Scripts %s should leave out of JavaScript optimization. Use it for sliders, menus or forms that break.', 'searchpro'), berqwp_plugin_name()), 'js-exclude', $js_excluded, __('%s script excluded', 'searchpro'), __('%s scripts excluded', 'searchpro'), __('None', 'searchpro'));
if (berqwp_is_premium()) {
    do_action('berqwp_app_js_rows', $configs);
} else {
    berqwp_ui_locked(__('Delay Third-Party Scripts', 'searchpro'), __('Analytics, chat and pixels load after the first interaction.', 'searchpro'));
}

berqwp_ui_group(__('Loading', 'searchpro'));
berqwp_ui_switch('berqwp_self_host_assets', __('Self-Host External Assets', 'searchpro'), __('Serves fonts, scripts and styles from other domains through your own site, so the browser makes fewer connections.', 'searchpro'), get_option('berqwp_self_host_assets'),
    berqwp_ui_configure('self-host', berqwp_ui_count_text(count($self_host_exclude), __('%s excluded', 'searchpro'), __('%s excluded', 'searchpro'), __('Nothing excluded', 'searchpro')), ' data-count="berqwp_self_host_exclude" data-one="' . esc_attr__('%s excluded', 'searchpro') . '" data-many="' . esc_attr__('%s excluded', 'searchpro') . '" data-none="' . esc_attr__('Nothing excluded', 'searchpro') . '"'));
if (berqwp_is_premium()) {
    do_action('berqwp_app_loading_rows', $configs);
} else {
    berqwp_ui_locked(__('Preload Fonts', 'searchpro'), __('Preloads the fonts used in above-the-fold content, so text shows in the right font straight away.', 'searchpro'));
    berqwp_ui_locked(__('Preload Cookie Banner', 'searchpro'), __('Show the cookie banner on first paint. May slightly lower PageSpeed score.', 'searchpro'));
}
berqwp_ui_switch('berqwp_prerender_on_hover', __('Prerender on Hover', 'searchpro'), __('Loads the next page while the visitor hovers a link, so it opens instantly. Needs WordPress 6.8 or newer.', 'searchpro'), get_option('berqwp_prerender_on_hover'));
if (berqwp_is_premium()) {
    do_action('berqwp_app_loading_rows_end', $configs);
} else {
    berqwp_ui_locked(__('Lazy Render Below the Fold', 'searchpro'), __('Skips rendering off-screen content until the visitor scrolls near it.', 'searchpro'));
}

berqwp_ui_view_end([
    __('Optimization modes', 'searchpro') => \BerqWP\License::site('help-center/berqwp-optimization-modes/'),
    __('Preload cookie banner', 'searchpro') => \BerqWP\License::site('help-center/preload-cookie-banner/'),
    __('Must Have Cookie banner', 'searchpro') => \BerqWP\License::site('help-center/preload-must-have-cookie-banner/'),
    __('Help center', 'searchpro') => \BerqWP\License::site('help-center/'),
]);

// Sub pages

berqwp_ui_sub_start('js-exclude', 'css-js', __('CSS & JavaScript', 'searchpro'), __('Exclude JavaScript Files', 'searchpro'), __('Scripts you exclude skip JavaScript optimization. Use it for sliders, menus or forms that stop working after optimization.', 'searchpro'));
berqwp_ui_sources('berqwp_exclude_js_sources', $exclude_js_sources, __('Scripts from', 'searchpro'));
berqwp_ui_lines('berqwp_exclude_js', __('Custom keywords', 'searchpro'), __('Script URLs, filenames or keywords to exclude. One per line.', 'searchpro'), $exclude_js, 4, "jquery.min.js\nswiper");
berqwp_ui_switch('berqwp_defer_excluded_js', __('Defer excluded JavaScript', 'searchpro'), __('Excluded scripts still load without blocking the page from rendering.', 'searchpro'), get_option('berqwp_defer_excluded_js'));
berqwp_ui_sub_end();

berqwp_ui_sub_start('self-host', 'css-js', __('CSS & JavaScript', 'searchpro'), __('Exclude From Self-Hosting', 'searchpro'), __('Self-Host External Assets serves fonts, scripts and styles from other domains through your own site. Excluded files keep loading from their original source.', 'searchpro'));
berqwp_ui_lines('berqwp_self_host_exclude', __('Exclude', 'searchpro'), __('Domains, file names or keywords, one per line.', 'searchpro'), $self_host_exclude, 5, "maps.googleapis.com\njs.stripe.com");
berqwp_ui_sub_end();

do_action('berqwp_app_css_js_subpages', $configs);
