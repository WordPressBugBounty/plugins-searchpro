<?php

namespace BerqWP\Cloud;

if (!defined('ABSPATH')) exit;

use BerqWP\Cloud\Configs;
use BerqWP\Dependencies\GuzzleHttp\Client as GClient;

class Base extends Configs {

    private static $client = null;
    private static $instance = null;

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    public static function getClient() {

        if (self::$client === null) {

            self::$client = new GClient([
                'base_uri' => self::$endpoint,
                'http_errors' => false,
                'verify' => false,
                'timeout'  => 30,
                'headers'  => [
                    'User-Agent' => 'BerqWP/1.0 (https://berqwp.com)'
                ]
            ]);
        }

        return self::$client;
    }

}
