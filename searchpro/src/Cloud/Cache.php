<?php

namespace BerqWP\Cloud;
use BerqWP\Dependencies\GuzzleHttp\Pool;
use BerqWP\Dependencies\GuzzleHttp\Psr7\Request;
use BerqWP\Dependencies\GuzzleHttp\Exception\RequestException;
use BerqWP\Cloud\Base;

class Cache extends Base {

    private static $instance = null;

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function request_cache($post_data, $timeout = 30)
    {

        try {
            $response = self::getClient()->post('cache/request', [
                'timeout' => $timeout,
                'form_params' => $post_data
            ]);

            if ($response->getStatusCode() === 200) {
                return true;
            }

        } catch (RequestException $e) {} catch (\Throwable $e) {}


        return false;
    }

    function queue_count($site_id, $timeout = 30)
    {

        try {

            $response = self::getClient()->post('status/queue-count', [
                'timeout' => $timeout,
                'form_params' => ['site_id' => $site_id]
            ]);

            $body = $response->getBody();
            $json = json_decode($body, true);

            if (!empty($json) && $json['status'] == 'success') {
                return (int) $json['count'];
            }

        } catch (RequestException $e) {} catch (\Throwable $e) {}


        return false;
    }

    function request_multi_cache($post_data_arr)
    {
        if (empty($post_data_arr)) {
            return;
        }

        $endpoint = 'cache/request';

        try {
            $requests = function ($post_data_arr) use ($endpoint) {
                foreach ($post_data_arr as $post_data) {
                    yield new Request(
                        'POST',
                        $endpoint,
                        ['Content-Type' => 'application/x-www-form-urlencoded'],
                        http_build_query($post_data)
                    );
                }
            };

            $results = [];
            $errors = [];

            $pool = new Pool(self::getClient(), $requests($post_data_arr), [
                'concurrency' => 5, // Adjust as needed
                'fulfilled' => function ($response, $index) use (&$results, $post_data_arr) {
                    $results[$index] = $response->getBody()->getContents();
                },
                'rejected' => function ($reason, $index) use (&$errors, $post_data_arr) {
                    $errors[$index] = $reason;
                },
            ]);

            $promise = $pool->promise();
            $promise->wait();

        } catch (RequestException $e) {} catch (\Throwable $e) {}

    }

    function store_cache($page_url, $html)
    {
        // Create the cache directory if it doesn't exist
        if (!file_exists($this->cache_directory)) {
            mkdir($this->cache_directory, 0755, true);
        }

        // $cache_file = $this->cache_directory . md5($page_url) . '.html';

        // file_put_contents($cache_file, $html);

        $cache_path = $this->cache_directory . bwp_build_cache_path($page_url);

        if (!is_dir($cache_path)) {
            wp_mkdir_p($cache_path);
        }

        $cache_file = $cache_path . '/index.html.gz';
        $html = gzencode($html, 9);
        file_put_contents($cache_file, $html);

    }

    function request_cache_warmup($post_data, $async = false)
    {

        try {
            $response = self::getClient()->post('cache/warmup', [
                'timeout' => $async ? 5 : 30,
                'form_params' => $post_data
            ]);

            return $response;

        } catch (RequestException $e) {} catch (\Throwable $e) {}

    }

    function clear_queue($site_url, $site_id) {
        try {
            $post_data = [
                'site_url'          => $site_url,
                'site_id'          => $site_id,
                'clear_queue'       => true,
                'license_key'       => $this->license_key,
            ];
            $response = self::getClient()->post('cache/discard-queue', [
                'form_params' => $post_data
            ]);

            return $response;

        } catch (RequestException $e) {} catch (\Throwable $e) {}
    }

}
