<?php

namespace BerqWP\Cloud;

if (!defined('ABSPATH')) exit;

class Configs {
    public static $endpoint = "https://boost.berqwp.com/optimize/";
    protected $license_key = null;
    protected $cache_directory = null;
    protected $storage_dir = null;
    private static $instance = null;

    function __construct() {
        $this->license_key = berqwp_get_license_key();
        $this->cache_directory = bwp_get_cache_dir();
        $this->storage_dir = optifer_cache;
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

}

Configs::getInstance();
