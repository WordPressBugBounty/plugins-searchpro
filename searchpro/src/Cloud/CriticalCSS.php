<?php

namespace BerqWP\Cloud;

if (!defined('ABSPATH')) exit;

use GuzzleHttp\Exception\RequestException;
use BerqWP\Cloud\Base;

class CriticalCSS extends Base {

    private static $instance = null;

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function purge_url($page_url) {
        $post_data = ['page_url' => $page_url, 'license_key' => $this->license_key];

        try {

            $response = self::getClient()->post('critical-css/flush-page', [
                'form_params'   => $post_data
            ]);

            if ($response->getStatusCode() === 200) {
                return true;
            }

        } catch (RequestException $e) {} catch (\Throwable $e) {}


        return false;
    }

    function purge_all($domain) {
        $post_data = ['domain' => $domain, 'license_key' => $this->license_key];

        try {

            $response = self::getClient()->post('critical-css/flush-all', [
                'form_params'   => $post_data
            ]);

            if ($response->getStatusCode() === 200) {
                return true;
            }

        } catch (RequestException $e) {} catch (\Throwable $e) {}

        return false;
    }
}
