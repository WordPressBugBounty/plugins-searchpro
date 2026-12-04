<?php
/**
 * CR LeadStar: its script and setup run as they are.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('js_excludes', ['cr_leadstar.js']);
Rules::add('js_leave_alone', ['CRLeadStar.init']);
