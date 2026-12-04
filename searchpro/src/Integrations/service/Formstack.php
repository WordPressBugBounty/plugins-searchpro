<?php
/**
 * Formstack: forms load right away, and their embed script is never deferred.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('js_excludes', ['www.formstack.com', '.formstack.com/forms/js']);
Rules::add('js_no_defer', ['.formstack.com/forms/js']);
