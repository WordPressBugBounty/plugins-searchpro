<?php

namespace BerqWP\Cloud;

use GuzzleHttp\Exception\RequestException;
use BerqWP\Cloud\Client;
use BerqWP\Cloud\Base;

class CDN extends Base {

    private static $instance = null;

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    function purge_all($domain) {
        $post_data = ['domain' => $domain, 'license_key' => $this->license_key];

        try {

            $response = self::getClient()->post('cdn/flush', [
                'form_params'   => $post_data
            ]);

            if ($response->getStatusCode() === 200) {
                return true;
            }

        } catch (RequestException $e) {} catch (\Throwable $e) {}

        return false;
    }

    function stale_assets($domain) {
        $post_data = ['domain' => $domain, 'license_key' => $this->license_key];

        try {
            $response = self::getClient()->post('cdn/stale-assets', [
                'form_params'   => $post_data
            ]);

            if ($response->getStatusCode() === 200) {
                return true;
            }

        } catch (RequestException $e) {} catch (\Throwable $e) {}

        return false;
    }
}
