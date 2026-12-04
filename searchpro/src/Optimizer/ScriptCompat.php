<?php

namespace BerqWP\Optimizer;

if (!defined('ABSPATH')) exit;

/**
 * Plugins and themes whose scripts break when BerqWP holds them back.
 * Matching scripts are excluded from JavaScript optimization, so they run normally.
 * The rules live with each plugin, theme or service in src/Integrations.
 */
class ScriptCompat
{
    /**
     * The rules, from the integrations in src/Integrations, by name:
     * 'when':    the rule only applies if the page contains this text, or all of these
     *            texts when it's a list ('' means always)
     * 'scripts': scripts whose tag or code contains one of these are excluded
     */
    static function rules()
    {
        return \BerqWP\Integration\Rules::get('script_compat');
    }

    /**
     * Keywords of scripts to exclude on this page.
     */
    static function excludes($buffer)
    {
        $excludes = [];

        foreach (self::rules() as $rule) {
            $when = (array) $rule['when'];
            $applies = true;
            foreach ($when as $text) {
                if ($text !== '' && strpos($buffer, $text) === false) {
                    $applies = false;
                    break;
                }
            }
            if ($applies) {
                $excludes = array_merge($excludes, $rule['scripts']);
            }
        }

        return $excludes;
    }
}
