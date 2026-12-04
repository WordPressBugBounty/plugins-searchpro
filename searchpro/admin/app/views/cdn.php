<?php
if (!defined('ABSPATH')) exit;

// BerqWP Premium shows its own CDN page once it's built
if (has_action('berqwp_app_view_cdn')) {
    do_action('berqwp_app_view_cdn', $configs);
    return;
}

berqwp_ui_view_start('cdn', __('CDN', 'searchpro'), 'cdn', __('Serves your static files (images, CSS, JavaScript and fonts) from servers close to each visitor.', 'searchpro'));
berqwp_ui_group(__('CDN', 'searchpro'));
berqwp_ui_locked(sprintf(/* translators: %s: plugin name */ __('Enable %s CDN', 'searchpro'), berqwp_plugin_name()), __('Images, CSS, JavaScript and fonts load from the CDN instead of your server.', 'searchpro'));
berqwp_ui_locked(__('Exclude From CDN', 'searchpro'), __('Files that should always load from your own server.', 'searchpro'));
berqwp_ui_view_end([
    __('What is the CDN', 'searchpro') => \BerqWP\License::site('help-center/what-is-berqwp-cdn/'),
    __('CDN exclusions', 'searchpro') => \BerqWP\License::site('help-center/cdn-exclusions/'),
    __('Help center', 'searchpro') => \BerqWP\License::site('help-center/'),
], false);
