<?php

namespace BerqWP\Optimizer;

if (!defined('ABSPATH')) exit;

use BerqWP\Dependencies\voku\helper\HtmlDomParser;

/**
 * Self-host external assets: stylesheets (e.g. Google Fonts), scripts, and the fonts and
 * images their CSS uses are downloaded once and served from this site, so visitors
 * don't connect to other servers.
 */
class SelfHostAssets
{
    // url() with double quotes, single quotes or none. Quoted URLs may contain ")" (e.g. image(1).jpg),
    // unquoted ones may contain escaped characters. Same pattern as the BerqWP cloud.
    // Unquoted addresses are read in runs ("unrolled"), not one character at a time, which ran out
    // of PCRE's stack on fonts embedded as tens of kilobytes of base64
    const CSS_URL_PATTERN = '/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)\s\\\\]*(?:\\\\.[^)\s\\\\]*)*))\s*\)/i';

    const FILE_TYPES = ['css', 'js', 'woff2', 'woff', 'ttf', 'otf', 'eot', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif'];

    // Downloaded files are refreshed after this long, so updated libraries and fonts are picked up
    const MAX_AGE = WEEK_IN_SECONDS;
    const MAX_SIZE = 5242880; // 5 MB

    // Google Fonts sends WOFF2 only to browsers it recognizes
    const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36';

    static function process($buffer, $user_excludes = [])
    {
        // Services that must load from their own servers, see src/Integrations/service/Services.php
        $excludes = array_merge(\BerqWP\Integration\Rules::get('self_host_skip'), array_filter(array_map('trim', (array) $user_excludes)));
        $dom = HtmlDomParser::str_get_html($buffer);

        foreach ($dom->find('link[href], script[src]') as $element) {
            $attr = $element->tag === 'link' ? 'href' : 'src';
            $type = self::asset_type($element);

            if ($type === null) {
                continue;
            }

            $url = self::absolute_url(html_entity_decode($element->getAttribute($attr), ENT_QUOTES));

            if ($url === null || !self::is_external($url) || self::matches($url, $excludes)) {
                continue;
            }

            $local = self::localize($url, $type, $excludes);

            if ($local === null) {
                continue;
            }

            $element->setAttribute($attr, $local);

            // The CSS was changed, its integrity hash no longer matches. Font preloads keep crossorigin, browsers require it.
            $element->removeAttribute('integrity');
            if ($type === 'css' || $type === 'js') {
                $element->removeAttribute('crossorigin');
            }
        }

        return self::remove_unused_hints((string) $dom);
    }

    /**
     * 'css', 'js', a font or image extension, or null for tags that aren't assets.
     */
    private static function asset_type($element)
    {
        if ($element->tag === 'script') {
            $type = strtolower((string) $element->type);
            return in_array($type, ['', 'text/javascript', 'application/javascript', 'module'], true) ? 'js' : null;
        }

        $rel = strtolower((string) $element->rel);
        $as = strtolower((string) $element->as);

        if (strpos($rel, 'stylesheet') !== false || ($rel === 'preload' && $as === 'style')) {
            return 'css';
        }

        if ($rel === 'preload' && $as === 'script') {
            return 'js';
        }

        if ($rel === 'preload' && ($as === 'font' || $as === 'image')) {
            return self::extension($element->href);
        }

        return null;
    }

    /**
     * Local URL for an external asset, downloading it when needed. Null when it can't be self-hosted.
     */
    private static function localize($url, $type, $excludes, $depth = 0)
    {
        if (!in_array($type, self::FILE_TYPES, true)) {
            return null;
        }

        $name = self::file_name($url, $type);
        $path = self::dir() . $name;
        $public = content_url('cache/berqwp/assets/' . $name);

        if (file_exists($path) && filemtime($path) > time() - self::MAX_AGE && !self::has_site_address($path, $type)) {
            return $public;
        }

        $body = self::download($url);

        if ($body === null) {
            // A copy that's out of date still beats loading from the other server
            return file_exists($path) ? $public : null;
        }

        if ($type === 'css') {
            $body = self::localize_css_urls($body, $url, $excludes, $depth);
        }

        wp_mkdir_p(self::dir());

        // Written to a temporary file first, so a visitor never gets half a file
        $tmp = $path . '.' . wp_generate_password(8, false) . '.tmp';
        if (file_put_contents($tmp, $body) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            return null;
        }

        return $public;
    }

    /**
     * Fonts and images the CSS uses are self-hosted too. Everything else becomes an
     * absolute URL, relative ones would break now that the CSS lives on this site.
     */
    private static function localize_css_urls($css, $css_url, $excludes, $depth)
    {
        $localized = preg_replace_callback(self::CSS_URL_PATTERN, function ($m) use ($css_url, $excludes, $depth) {
            // Only one of the three groups is filled
            $ref = trim(($m[1] ?? '') . ($m[2] ?? '') . preg_replace('/\\\\(.)/', '$1', $m[3] ?? ''));

            if ($ref === '' || preg_match('~^(data:|#|about:|blob:|javascript:)~i', $ref)) {
                return $m[0];
            }

            $absolute = self::resolve_url($ref, $css_url);
            $type = self::extension($absolute);

            // An @import of another stylesheet, followed a couple of levels deep
            if ($type === 'css' && $depth >= 2) {
                $type = null;
            }

            $local = $type !== null && !self::matches($absolute, $excludes) ? self::localize($absolute, $type, $excludes, $depth + 1) : null;

            // Local files sit next to the stylesheet. Only the file name, so it works on every
            // host the site answers on, like a translation plugin's language subdomains.
            return 'url("' . ($local !== null ? basename($local) : $absolute) . '")';
        }, $css);

        // If PCRE still fails, keep the stylesheet as it was instead of saving an empty copy
        return $localized ?? $css;
    }

    /**
     * Stylesheets saved by the 5.0.0 release candidates point at their fonts with the full address of the
     * host that built them, like hy.site.com. They're saved again with file names only.
     */
    private static function has_site_address($path, $type)
    {
        return $type === 'css' && strpos((string) file_get_contents($path), '/cache/berqwp/assets/') !== false;
    }

    private static function download($url)
    {
        $response = wp_remote_get($url, [
            'timeout' => 10,
            'user-agent' => self::USER_AGENT,
            'limit_response_size' => self::MAX_SIZE,
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $body = wp_remote_retrieve_body($response);

        return $body === '' ? null : $body;
    }

    /**
     * preconnect and dns-prefetch hints are dropped for servers the page no longer loads anything from.
     */
    private static function remove_unused_hints($buffer)
    {
        $pattern = '/<link\b[^>]*\brel\s*=\s*["\']?(?:preconnect|dns-prefetch)["\']?[^>]*>\s*/i';
        $without_hints = preg_replace($pattern, '', $buffer);

        return preg_replace_callback($pattern, function ($m) use ($without_hints) {
            if (!preg_match('/\bhref\s*=\s*["\']?([^"\'\s>]+)/i', $m[0], $href)) {
                return $m[0];
            }

            $host = parse_url(self::absolute_url($href[1]) ?? '', PHP_URL_HOST);

            return $host && stripos($without_hints, $host) === false ? '' : $m[0];
        }, $buffer);
    }

    /**
     * A URL found in a CSS file, made absolute against the file's own URL.
     * WP_Http::make_absolute_url() stops early on deep ../ chains, like
     * ../../../../../../../plugins/a.png in a theme's nested stylesheet.
     */
    static function resolve_url($ref, $base)
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $ref)) {
            return $ref;
        }

        $parts = wp_parse_url($base);
        $scheme = $parts['scheme'] ?? 'https';
        if (strpos($ref, '//') === 0) {
            return $scheme . ':' . $ref;
        }

        // The query or fragment stays as it is
        $rest = '';
        if (preg_match('/[?#]/', $ref, $m, PREG_OFFSET_CAPTURE)) {
            $rest = substr($ref, $m[0][1]);
            $ref = substr($ref, 0, $m[0][1]);
        }

        $path = strpos($ref, '/') === 0 ? $ref : preg_replace('#[^/]*$#', '', $parts['path'] ?? '/') . $ref;

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($segments);
            } elseif ($segment !== '.' && $segment !== '') {
                $segments[] = $segment;
            }
        }
        $trailing = $ref !== '' && preg_match('#(^|/)(\.\.?)?$#', $ref) ? '/' : '';

        return $scheme . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . '/' . implode('/', $segments) . ($segments ? $trailing : '') . $rest;
    }

    private static function absolute_url($url)
    {
        $url = trim($url);

        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }

        return preg_match('#^https?://#i', $url) ? $url : null;
    }

    private static function is_external($url)
    {
        $host = parse_url($url, PHP_URL_HOST);

        return $host && strcasecmp($host, parse_url(home_url(), PHP_URL_HOST)) !== 0;
    }

    private static function extension($url)
    {
        $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

        return in_array($ext, self::FILE_TYPES, true) ? $ext : null;
    }

    private static function matches($url, $keywords)
    {
        foreach ($keywords as $keyword) {
            if ($keyword !== '' && stripos($url, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    private static function dir()
    {
        return WP_CONTENT_DIR . '/cache/berqwp/assets/';
    }

    /**
     * The file's own name plus a short hash of its full URL, so two files with the
     * same name (or the same file with another query string) don't overwrite each other.
     *   https://cdn.site.com/img/hero.jpg -> hero-1a2b3c4d.jpg
     */
    static function file_name($url, $type)
    {
        $name = pathinfo(rawurldecode((string) parse_url($url, PHP_URL_PATH)), PATHINFO_FILENAME);
        $name = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $name), '-.');

        return ($name !== '' ? $name . '-' : '') . substr(md5($url), 0, 8) . '.' . $type;
    }
}
