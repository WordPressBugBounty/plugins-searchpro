<?php

namespace BerqWP\Admin;

if (!defined('ABSPATH')) exit;

use BerqWP\Configs;

class Ajax
{

    public static $instance = null;

    function __construct()
    {
        add_action('wp_ajax_berqwp_get_optimized_pages', [$this, 'berqwp_get_optimized_pages']);

    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function berqwp_get_optimized_pages()
    {
        check_ajax_referer('berqwp_get_optimized_pages_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized', 403);
            return;
        }

        if (!isset($_POST['start']) || !isset($_POST['length'])) {
            wp_send_json_error('Invalid parameters');
            return;
        }

        $start = intval($_POST['start']); // Offset for the query
        $length = intval($_POST['length']); // Number of records to fetch per request
        $search = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : ''; // Search term if present

        $post_types = get_option('berqwp_optimize_post_types');
        $optimized_pages = [];

        // Build the query arguments
        $args = array(
            'post_type' => $post_types,
            'posts_per_page' => $length, // Limit the number of posts per request
            'offset' => $start, // Set the offset for pagination
            'post_status' => array('publish'), // Only published pages
        );

        // Add search filtering, if applicable
        if (!empty($search)) {
            $args['s'] = $search; // Add the search parameter to the query
        }

        if ($start === 0 && empty($search)) {
            $url = bwp_admin_home_url('/');

            if (strpos($url, bwp_admin_home_url()) === false) {
                $url = str_replace(home_url(), bwp_admin_home_url(), $url);
            }

            $slug = bwp_url_into_path($url);

            $cache_directory = bwp_get_cache_dir();
            $cache_key = md5($url);
            // $cache_key = md5($slug);
            $cache_file = $cache_directory . $cache_key . '.gz';

            if (is_file($cache_file)) {
                $status = '<span class="bwp-cache-tag completed">Completed</span>';

                // if (bwp_is_partial_cache($url) === true) {
                // 	$status = '<span class="bwp-cache-tag part-completed">Partial cache</span>';
                // }
            } else {
                $status = '<span class="bwp-cache-tag">Pending</span>';
            }

            $parsed_url = parse_url($url);
            $decoded_path = isset($parsed_url['path']) ? urldecode($parsed_url['path']) : '';
            $decoded_query = isset($parsed_url['query']) ? urldecode($parsed_url['query']) : '';

            $decoded_url = $parsed_url['scheme'] . '://' . $parsed_url['host'];
            if (isset($parsed_url['port'])) {
                $decoded_url .= ':' . $parsed_url['port'];
            }
            $decoded_url .= $decoded_path;
            if ($decoded_query) {
                $decoded_url .= '?' . $decoded_query;
            }
            if (isset($parsed_url['fragment'])) {
                $decoded_url .= '#' . $parsed_url['fragment'];
            }

            $page_arr = [
                'url' => $decoded_url,
                'status' => $status,
                'last_modified' => file_exists($cache_file) ? date('Y-m-d H:i:s', filemtime($cache_file)) : ''
            ];

            array_push($optimized_pages, $page_arr);
        }

        $query = new \WP_Query($args);
        $total_posts = $query->found_posts; // Get the total number of records

        $valid_posts_query = new \WP_Query([
            'post_type' => $post_types,
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'post_status' => ['publish'],
        ]);
        $valid_posts = array_filter($valid_posts_query->posts, function ($post_id) {
            $url = get_permalink($post_id);
            return bwp_can_optimize_page_url($url);
        });
        $total_posts = count($valid_posts);

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();

                $url = get_permalink();

                if (strpos($url, bwp_admin_home_url()) === false) {
                    $url = str_replace(home_url(), bwp_admin_home_url(), $url);
                }

                if (bwp_admin_home_url('/') == $url) {
                    continue;
                }

                $slug = bwp_url_into_path($url);

                if (!bwp_can_optimize_page_url($url)) {
                    continue;
                }

                $cache_directory = bwp_get_cache_dir();
                $cache_key = md5($url);
                // $cache_key = md5($slug);
                $cache_file = $cache_directory . $cache_key . '.gz';

                if (is_file($cache_file)) {
                    $status = '<span class="bwp-cache-tag completed">Completed</span>';

                    // if (bwp_is_partial_cache($url) === true) {
                    // 	$status = '<span class="bwp-cache-tag part-completed">Partial cache</span>';
                    // }
                } else {
                    $status = '<span class="bwp-cache-tag">Pending</span>';
                }

                $parsed_url = parse_url($url);
                $decoded_path = isset($parsed_url['path']) ? urldecode($parsed_url['path']) : '';
                $decoded_query = isset($parsed_url['query']) ? urldecode($parsed_url['query']) : '';

                $decoded_url = $parsed_url['scheme'] . '://' . $parsed_url['host'];
                if (isset($parsed_url['port'])) {
                    $decoded_url .= ':' . $parsed_url['port'];
                }
                $decoded_url .= $decoded_path;
                if ($decoded_query) {
                    $decoded_url .= '?' . $decoded_query;
                }
                if (isset($parsed_url['fragment'])) {
                    $decoded_url .= '#' . $parsed_url['fragment'];
                }

                $page_arr = [
                    'url' => $decoded_url,
                    'status' => $status,
                    'last_modified' => file_exists($cache_file) ? date('Y-m-d H:i:s', filemtime($cache_file)) : ''
                ];

                array_push($optimized_pages, $page_arr);
            }
        }

        wp_reset_postdata();

        // Send the response with the optimized pages and total entries
        wp_send_json_success([
            'optimized_pages' => $optimized_pages,
            'total_entries' => $total_posts, // Total number of posts (unfiltered)
            'records_filtered' => $total_posts // Adjust if filtered by search
        ]);
    }

}
