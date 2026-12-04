<?php
/**
 * Only for the request that updates BerqWP 4 to 5. That request still runs BerqWP 4, whose
 * autoloader looks for its cloud SDK here. After the update, BerqWP 4 tells the cloud about it
 * (berqCache::process_updates), and without this file the update ended in "Class BerqWP\BerqWP
 * not found". The cloud SDK is gone in BerqWP 5, so every call does nothing.
 *
 * BerqWP 5 never loads this file: its own autoloader looks for BerqWP\ classes in src/.
 */

namespace BerqWP;

if (!defined('ABSPATH')) exit;

class BerqWP
{
    function __construct(...$args) {}

    function __call($name, $args)
    {
        return false;
    }
}
