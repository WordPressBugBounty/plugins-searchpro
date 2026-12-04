<?php

namespace BerqWP\Optimizer;

if (!defined('ABSPATH')) exit;

class Debloat
{

    public static $instance = null;

    function __construct()
    {
        // Debloat: WordPress feature toggles
        if (get_option('berqwp_disable_emojis')) {
            add_action('init', [$this, 'disable_emoji']);
        }
        add_action('init', [$this, 'apply_heartbeat_settings'], 1);
        add_action('init', [$this, 'apply_debloat_settings'], 1);
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    // Disable emoji functionality
    function disable_emoji()
    {
        // Remove emoji-related actions and filters
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('admin_print_scripts', 'print_emoji_detection_script');
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('admin_print_styles', 'print_emoji_styles');
        remove_filter('the_content_feed', 'wp_staticize_emoji');
        remove_filter('comment_text_rss', 'wp_staticize_emoji');
        remove_filter('wp_mail', 'wp_staticize_emoji_for_email');

        // Remove emoji-related TinyMCE plugins
        add_filter('tiny_mce_plugins', [$this, 'disable_emoji_tinymce']);
    }

    // Filter function to disable emoji-related TinyMCE plugins
    function disable_emoji_tinymce($plugins)
    {
        if (is_array($plugins)) {
            return array_diff($plugins, array('wpemoji'));
        } else {
            return array();
        }
    }

    // Apply the selected Heartbeat API mode (default / restrict / throttle / disable)
    function apply_heartbeat_settings()
    {
        $mode = get_option('berqwp_heartbeat_mode', 'default');

        if ($mode === 'default') {
            return;
        }

        if ($mode === 'disable') {
            wp_deregister_script('heartbeat');
            return;
        }

        if ($mode === 'restrict') {
            global $pagenow;
            if (!in_array($pagenow, ['post.php', 'post-new.php'], true)) {
                wp_deregister_script('heartbeat');
            }
            return;
        }

        if ($mode === 'throttle') {
            add_filter('heartbeat_settings', [$this, 'throttle_heartbeat_interval']);
        }
    }

    // Filter callback: clamp Heartbeat interval to the configured value
    function throttle_heartbeat_interval($settings)
    {
        $settings['interval'] = max(15, min(300, (int) get_option('berqwp_heartbeat_interval', 60)));
        return $settings;
    }

    // Apply the remaining Debloat toggles (embeds, XML-RPC, REST head links, head meta, self pingbacks)
    function apply_debloat_settings()
    {
        if (get_option('berqwp_disable_embeds')) {
            add_action('wp_footer', [$this, 'deregister_embed_script']);
            remove_action('wp_head', 'wp_oembed_add_discovery_links');
            remove_action('wp_head', 'wp_oembed_add_host_js');
            add_filter('embed_oembed_discover', '__return_false');
        }

        if (get_option('berqwp_disable_xmlrpc')) {
            add_filter('xmlrpc_enabled', '__return_false');
        }

        if (get_option('berqwp_remove_rest_head_links')) {
            remove_action('wp_head', 'rest_output_link_wp_head');
            remove_action('template_redirect', 'rest_output_link_header', 11);
        }

        if (get_option('berqwp_remove_head_meta')) {
            remove_action('wp_head', 'rsd_link');
            remove_action('wp_head', 'wlwmanifest_link');
            remove_action('wp_head', 'wp_shortlink_wp_head');
            remove_action('wp_head', 'wp_generator');
        }

        if (get_option('berqwp_disable_self_pingbacks')) {
            add_action('pre_ping', [$this, 'remove_self_pingbacks']);
        }
    }

    // Callback: deregister the embed.min.js frontend script
    function deregister_embed_script()
    {
        wp_deregister_script('wp-embed');
    }

    // Callback: strip links pointing back to this site from the pingback target list
    function remove_self_pingbacks(&$links)
    {
        $home = get_option('home');
        foreach ($links as $key => $link) {
            if (strpos($link, (string) $home) === 0) {
                unset($links[$key]);
            }
        }
    }
}
