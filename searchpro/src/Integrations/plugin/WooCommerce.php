<?php

namespace BerqWP\Integration\Plugin;

if (!defined('ABSPATH')) exit;

use BerqWP\Cache\PageCache;

// Switches the body class from woocommerce-no-js, product galleries rely on it
\BerqWP\Integration\Rules::add('script_compat', [
    'WooCommerce' => [
        'when' => "'woocommerce-js'",
        'scripts' => ["'woocommerce-js'"],
    ],
]);

// Remove Unused CSS (Premium): classes WooCommerce's scripts add, and the product gallery
\BerqWP\Integration\Rules::add('used_css_js_classes', ['woocommerce-js', 'woocommerce-product-gallery*']);
\BerqWP\Integration\Rules::add('used_css_keep', [
    '/\.woocommerce-js/',
]);
\BerqWP\Integration\Rules::add('used_css_fixes', [
    'woocommerce-product-gallery' => '.woocommerce-product-gallery{opacity:1!important}.woocommerce-product-gallery__wrapper>.woocommerce-product-gallery__image:not(:first-child){display:none}',
]);

class berqWooCommerce {
    function __construct() {
        add_action( 'woocommerce_product_set_stock_status', [$this, 'stock_update'] );
        // add_action( 'woocommerce_delete_product_transients', [$this, 'delete_transient'] );

        add_action('woocommerce_order_status_changed', function() {
            remove_action('woocommerce_delete_product_transients', [$this, 'delete_transient']);
        }, 1);

        add_action('woocommerce_order_status_changed', function() {
            add_action('woocommerce_delete_product_transients', [$this, 'delete_transient']);
        }, 999);

        add_action( 'wc_delete_related_product_transients_async', function () {
            add_filter( 'berqwp_can_flush_cache_on_post_update', '__return_false' );
        } );

        add_action('woocommerce_scheduled_sales', [$this, 'product_sale_end_actions']);

        // Account, cart and checkout show each customer their own data, they're never cached
        add_filter('berqwp_exclude_slug_match', [$this, 'exclude_customer_pages']);
        add_action('admin_init', [$this, 'purge_cached_customer_pages']);
        // add_filter('berqwp_purge_home_post_types', [$this, 'purge_home']);

    }

    // WooCommerce's names for its pages that show each customer their own data
    const CUSTOMER_PAGES = ['myaccount', 'cart', 'checkout'];

    /**
     * Adds each customer page's path, which also covers its subpages (/my-account/orders/ ...).
     */
    function exclude_customer_pages($exclude_items) {
        foreach (self::CUSTOMER_PAGES as $page) {
            $path = self::page_path($page);

            if ($path === null) {
                continue;
            }

            $exclude_items[] = $path;

            // Sites without trailing slashes have /cart itself, which "/cart/" doesn't match
            if (substr(wc_get_page_permalink($page), -1) !== '/') {
                $exclude_items[] = rtrim($path, '/');
            }
        }

        return $exclude_items;
    }

    /**
     * A page's path, e.g. "/my-account/". Null when the page isn't set up. WooCommerce would
     * return the home page then, /es/ in Spanish with WPML, and excluding that would exclude
     * the whole language. The empty fallback stops that.
     */
    static function page_path($page) {
        if (!function_exists('wc_get_page_permalink')) {
            return null;
        }

        $path = trim((string) wp_parse_url(wc_get_page_permalink($page, ''), PHP_URL_PATH), '/');

        return $path === '' ? null : '/' . $path . '/';
    }

    /**
     * Copies cached before these pages were excluded would still be served, so they're
     * removed once, and again if one of the pages changes.
     */
    function purge_cached_customer_pages() {
        $paths = array_filter(array_map([self::class, 'page_path'], self::CUSTOMER_PAGES));

        if (get_option('berqwp_purged_customer_pages') === array_values($paths)) {
            return;
        }

        foreach ($paths as $path) {
            PageCache::purge_page(home_url($path));
        }

        update_option('berqwp_purged_customer_pages', array_values($paths), false);
    }

    function purge_home($post_types) {

        if (!in_array('product', $post_types)) {
            $post_types[] = 'product';
        }

        return $post_types;

    }

    function stock_update($post_id) {

        global $berq_log;
        $berq_log->info("WC stock update fired: $post_id");

        $this->flush_product_cache($post_id);
    }

    function delete_transient($post_id) {

        if (class_exists('\JtlWooCommerceConnector\Controllers\ProductController')) {
            return;
        }

        global $berq_log;
        $berq_log->info("WC delete transients fired: $post_id");

        $this->flush_product_cache($post_id);
    }

    function flush_product_cache($post_id) {
        // Ensure it's a product
        if ( get_post_type( $post_id ) != 'product' ) {
            return;
        }

        global $berq_log;
        $berq_log->info("Flush product cache $post_id");

        // Get the full URL of the product
        $product_url = get_permalink( $post_id );
        PageCache::purge_page($product_url);
    }

    function product_sale_end_actions() {

		if (!function_exists('wc_get_products')) {
			return;
		}

        global $berq_log;
        $berq_log->info("Starting product_sale_end_actions");

        $current_time = time();
        $last_check = get_option( 'berqwp_product_sale_check', false );

        // If is first time run
        if (empty($last_check)) {
            $last_check = time() - DAY_IN_SECONDS;
        }

        $products = wc_get_products([
            'status' => 'publish',
            'meta_query' => [
                [
                    'key' => '_sale_price_dates_to',
                    'value' => $current_time,
                    'compare' => '<=',
                    'type' => 'NUMERIC'
                ]
            ]
        ]);

        $berq_log->info("Found " . count($products) . " products with expired sales");

        foreach ($products as $product) {
            $product_id = $product->get_id();
            $sale_end_date = get_post_meta( $product_id, '_sale_price_dates_to', true );
            if (!empty($sale_end_date) && $sale_end_date >= $last_check && $sale_end_date <= $current_time) {
                $berq_log->info("Flushing cache for product ID: $product_id");
                $this->flush_product_cache($product_id);
            }
        }

        update_option( 'berqwp_product_sale_check', $current_time );

        $berq_log->info("Completed product_sale_end_actions");
    }


}

new berqWooCommerce();
