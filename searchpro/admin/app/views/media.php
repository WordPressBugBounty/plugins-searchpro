<?php
if (!defined('ABSPATH')) exit;

$lazy_exclude = array_filter((array) get_option('berqwp_exclude_lazy_load_images', []));

berqwp_ui_view_start('media', __('Media', 'searchpro'), 'media', __('Images, videos and embeds load as the visitor scrolls, so the first screen shows up sooner.', 'searchpro'));

if (berqwp_is_premium()) {
    do_action('berqwp_app_image_rows', $configs);
} else {
    berqwp_ui_group(__('Images', 'searchpro'));
    berqwp_ui_locked(__('Image Optimization', 'searchpro'), sprintf(/* translators: %s: plugin name */ __('How %s prepares and serves your images.', 'searchpro'), berqwp_plugin_name()));
    berqwp_ui_locked(__('Max Image Width', 'searchpro'), __('Images wider than this are scaled down when optimized.', 'searchpro'));
    berqwp_ui_locked(__('Image Quality', 'searchpro'), __('Lower means smaller files. Around 80 looks the same as the original for most photos.', 'searchpro'));
}

berqwp_ui_group(__('Lazy loading', 'searchpro'));
berqwp_ui_switch('berqwp_image_lazyloading', __('Lazy Load Images', 'searchpro'), __('Images, including CSS background images, load as the visitor scrolls near them.', 'searchpro'), get_option('berqwp_image_lazyloading'));
berqwp_ui_manage('media-lazy', __('Exclude Images From Lazy Load', 'searchpro'), __('Images that should always load right away, like a logo or a hero image.', 'searchpro'), 'berqwp_exclude_lazy_load_images', count($lazy_exclude), __('%s keyword', 'searchpro'), __('%s keywords', 'searchpro'), __('Nothing excluded', 'searchpro'));
berqwp_ui_switch('berqwp_lazy_load_videos', __('Lazy Load Videos', 'searchpro'), __('Self-hosted videos load when they come into view.', 'searchpro'), get_option('berqwp_lazy_load_videos'));
berqwp_ui_switch('berqwp_lazyload_youtube_embed', __('Lazy Load Iframes', 'searchpro'), __('Maps, forms and other embeds load when they come into view.', 'searchpro'), get_option('berqwp_lazyload_youtube_embed'));
berqwp_ui_switch('berqwp_preload_yt_poster', __('YouTube Embed Posters', 'searchpro'), __('Shows a lightweight preview image. The YouTube player loads only on click.', 'searchpro'), get_option('berqwp_preload_yt_poster'));

berqwp_ui_view_end([
    __('Converting images to WebP', 'searchpro') => \BerqWP\License::site('help-center/should-i-bulk-convert-all-images-into-webp/'),
    __('Removing WebP images', 'searchpro') => \BerqWP\License::site('help-center/delete-all-webp-images-created-by-the-berqwp-plugin/'),
    __('Help center', 'searchpro') => \BerqWP\License::site('help-center/'),
]);

berqwp_ui_sub_start('media-lazy', 'media', __('Media', 'searchpro'), __('Exclude Images From Lazy Load', 'searchpro'), __('These images always load right away, even when they sit lower on the page. Good for logos and hero images.', 'searchpro'));
berqwp_ui_lines('berqwp_exclude_lazy_load_images', __('Keywords', 'searchpro'), __('Image file names, CSS classes or IDs. Any image that matches loads right away. One per line.', 'searchpro'), $lazy_exclude, 6, "logo\nhero-image");
berqwp_ui_sub_end();
