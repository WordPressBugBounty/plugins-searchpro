<?php

namespace BerqWP\Admin;

if (!defined('ABSPATH')) exit;

use BerqWP\Plugin;

class NetworkAdmin
{

    public static $instance = null;

    function __construct()
    {
        if (function_exists('is_multisite') && is_multisite()) {
            add_action('network_admin_menu', [$this, 'register_network_menu']);
            add_action('network_admin_edit_berqwp_network_save', [$this, 'save_network_settings']);
        }
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function register_network_menu()
    {
        $svg = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path fill-rule="evenodd" clip-rule="evenodd" d="M6.43896 0H17.561C21.1172 0 24 2.88287 24 6.43903V17.561C24 21.1171 21.1172 24 17.561 24H6.43896C2.88281 24 0 21.1171 0 17.561V6.43903C0 2.88287 2.88281 0 6.43896 0ZM15.7888 4.09753L8.59961 12.7534H12.3517L7.02441 20.4878L16.3903 11.0222L12.7814 10.3799L15.7888 4.09753Z" fill="#a7aaad"/>
            </svg>';

        $plugin_name = berqwp_plugin_name();

        add_menu_page(
            $plugin_name . ' Network',
            $plugin_name,
            'manage_network_options',
            'berqwp-network',
            [$this, 'network_admin_page'],
            berqwp_menu_icon('data:image/svg+xml;base64,' . base64_encode($svg)),
            80
        );
    }

    function network_admin_page()
    {
        require_once optifer_PATH . 'admin/app/network.php';
    }

    function save_network_settings()
    {
        check_admin_referer('berqwp_network_save');

        if (!current_user_can('manage_network_options')) {
            wp_die('Unauthorized');
        }

        // License activation
        if (!empty($_POST['berqwp_license_key'])) {
            \BerqWP\License::activate(sanitize_text_field(wp_unslash($_POST['berqwp_license_key'])));
        }

        // License deactivation
        if (!empty($_POST['berq_deactivate_key'])) {
            \BerqWP\License::deactivate();
        }

        // Flush all sites cache
        if (!empty($_POST['berqwp_flush_all_cache'])) {
            $cache_directory = WP_CONTENT_DIR . '/cache/berqwp/html/';
            if (is_dir($cache_directory)) {
                berqwp_unlink_recursive($cache_directory);
            }
        }

        wp_safe_redirect(network_admin_url('admin.php?page=berqwp-network&updated=true'));
        exit;
    }
}
