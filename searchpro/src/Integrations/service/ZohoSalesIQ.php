<?php
/**
 * Zoho SalesIQ: its chat setup runs as it is.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('js_leave_alone', ['$zoho.salesiq = ']);
