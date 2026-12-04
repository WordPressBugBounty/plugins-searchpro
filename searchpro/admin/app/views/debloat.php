<?php
if (!defined('ABSPATH')) exit;

berqwp_ui_view_start('debloat', __('Debloat', 'searchpro'), 'debloat', __('Turn off WordPress features most sites never use. Fewer requests, lighter pages.', 'searchpro'));

berqwp_ui_select('berqwp_heartbeat_mode', __('Heartbeat API', 'searchpro'), __('How often WordPress checks in with your server while the admin is open. Reducing it lowers server load.', 'searchpro'), [
    'default' => __('Default', 'searchpro'),
    'restrict' => __('Only in the editor', 'searchpro'),
    /* translators: %s: seconds */
    'throttle' => sprintf(__('Every %s seconds', 'searchpro'), (int) get_option('berqwp_heartbeat_interval', 60)),
    'disable' => __('Off', 'searchpro'),
], get_option('berqwp_heartbeat_mode', 'default'));
berqwp_ui_switch('berqwp_disable_emojis', __('Disable Emojis', 'searchpro'), __('Removes the extra script WordPress loads to draw emojis. Browsers show emojis on their own.', 'searchpro'), get_option('berqwp_disable_emojis'));
berqwp_ui_switch('berqwp_disable_embeds', __('Disable Embeds', 'searchpro'), __('Stops other sites from embedding your posts and removes the embed script.', 'searchpro'), get_option('berqwp_disable_embeds'));
berqwp_ui_switch('berqwp_disable_xmlrpc', __('Disable XML-RPC', 'searchpro'), __('An old remote access feature that is often a target for attacks. Keep it on only if an app needs it.', 'searchpro'), get_option('berqwp_disable_xmlrpc'));
berqwp_ui_switch('berqwp_remove_rest_head_links', __('Remove REST API Discovery Link', 'searchpro'), __('Removes the REST API link from your page head. The API itself keeps working.', 'searchpro'), get_option('berqwp_remove_rest_head_links'));
berqwp_ui_switch('berqwp_remove_head_meta', __('Head Cleanup', 'searchpro'), __('Removes unneeded tags from your page head, like the WordPress version and shortlink.', 'searchpro'), get_option('berqwp_remove_head_meta'));
berqwp_ui_switch('berqwp_disable_self_pingbacks', __('Disable Self Pingbacks', 'searchpro'), __('Stops WordPress from notifying your own posts when you link between them.', 'searchpro'), get_option('berqwp_disable_self_pingbacks'));

berqwp_ui_view_end([
    __('What each option removes', 'searchpro') => \BerqWP\License::site('help-center/debloat-wordpress/'),
    __('Help center', 'searchpro') => \BerqWP\License::site('help-center/'),
]);
