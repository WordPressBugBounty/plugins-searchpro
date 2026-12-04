<?php

namespace BerqWP\Admin;

if (!defined('ABSPATH')) exit;

use BerqWP\Configs;

class Ajax
{

    public static $instance = null;

    function __construct()
    {
        add_action('wp_ajax_berqwp_refresh_cache_stats', [$this, 'refresh_cache_stats']);

        add_action('wp_ajax_berqwp_get_optimized_pages', [$this, 'berqwp_get_optimized_pages']);
        add_action('wp_ajax_berqwp_recently_optimized_pages', [$this, 'ajax_recently_optimized_pages']);

    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function refresh_cache_stats()
    {

        check_ajax_referer('wp_rest', 'nonce');

        $post_types = get_option('berqwp_optimize_post_types');
        $args = array(
            'post_type' => $post_types,
            'posts_per_page' => -1,
            'fields' => 'ids',
            'post_status' => 'publish'
        );
        $query = new \WP_Query($args);
        $pages_to_exclude = get_option('berq_exclude_urls', []);
        $total_pages = (int) $query->found_posts - count($pages_to_exclude);
        $optimized_pages = bwp_cached_pages_count();

        if (get_option('show_on_front') !== 'page') {
            $total_pages++;
        }

        if (empty($total_pages) || $total_pages <= 0) {
            $cached_percentage = 0;
        } else {
            $cached_percentage = round(($optimized_pages / $total_pages) * 100, 2);
        }
        if ($cached_percentage > 100) {
            $cached_percentage = 100;
        }

        if ($cached_percentage < 0) {
            $cached_percentage = 0;
        }

        $server_queue = get_option('berqwp_server_queue', []);

        wp_send_json_success(['cache_count' => $optimized_pages, 'cache_percentage' => $cached_percentage, 'total' => $total_pages, 'server_queue' => count($server_queue)]);

        die(); // Always exit in AJAX functions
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

    function ajax_recently_optimized_pages()
    {
        check_ajax_referer('wp_rest', 'nonce');

        $search = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '';
        $start  = max(0, intval($_POST['start'] ?? 0));
        $length = max(1, intval($_POST['length'] ?? 10));

        $log = json_decode(get_option('berqwp_recently_optimized', '[]'), true);
        if (!is_array($log)) $log = [];

        if (!empty($search)) {
            $s         = strtolower(rtrim($search, '/'));
            $home      = strtolower(rtrim(home_url(), '/'));
            // Strip the site root from the search term so we compare paths only.
            // e.g. "http://plugin-berqwp.local/" → "", "/about" → "/about"
            $s_path    = ltrim(str_starts_with($s, $home) ? substr($s, strlen($home)) : $s, '/');

            $log = array_values(array_filter($log, function ($e) use ($s, $home, $s_path) {
                $url      = strtolower(rtrim($e['url'], '/'));
                $url_path = ltrim(str_starts_with($url, $home) ? substr($url, strlen($home)) : $url, '/');
                // Exact path match (covers homepage: both empty)
                if ($url_path === $s_path) return true;
                // Path starts with the search path (only if search is non-empty to avoid matching everything)
                if ($s_path !== '' && str_starts_with($url_path, $s_path)) return true;
                // Full URL substring fallback
                return $s_path === '' ? $url === $home : stripos($url_path, $s_path) !== false;
            }));

            // Sort: exact path match first, prefix match second, substring last
            usort($log, function ($a, $b) use ($home, $s_path) {
                $pa = ltrim(str_starts_with(strtolower(rtrim($a['url'], '/')), $home)
                    ? substr(strtolower(rtrim($a['url'], '/')), strlen($home)) : strtolower(rtrim($a['url'], '/')), '/');
                $pb = ltrim(str_starts_with(strtolower(rtrim($b['url'], '/')), $home)
                    ? substr(strtolower(rtrim($b['url'], '/')), strlen($home)) : strtolower(rtrim($b['url'], '/')), '/');
                $ra = $pa === $s_path ? 0 : (str_starts_with($pa, $s_path) ? 1 : 2);
                $rb = $pb === $s_path ? 0 : (str_starts_with($pb, $s_path) ? 1 : 2);
                return $ra <=> $rb;
            });
        }

        $total    = count($log);
        $page_log = array_slice($log, $start, $length);

        wp_send_json_success([
            'data'             => $page_log,
            'total'            => $total,
            'records_filtered' => $total,
        ]);
    }
}
