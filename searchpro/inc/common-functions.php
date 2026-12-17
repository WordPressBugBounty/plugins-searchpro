<?php

function bwp_pass_cookie_requirement() {
    $berqconfigs = \BerqWP\Configs::getInstance();
    $configs = $berqconfigs->get_configs();
    $default = ['berqwpnocache', 'wp-postpass', 'comment_author', 'woocommerce_cart_hash', 'edd_items_in_cart'];
    $excluded_cookies = array_merge($configs['exclude_cookies'], $default);

    if (!empty($excluded_cookies)) {
        foreach ($excluded_cookies as $cookie_id) {

            // Skip if empty
            if (empty($cookie_id)) {
                continue;
            }

            foreach ($_COOKIE as $key => $value) {
                if (strpos($key, $cookie_id) === 0) {
                    return false;
                }
            }
        }
    }

    return true;
}

/**
 * False when the visitor's browser or app matches a user agent the site owner excluded.
 * Case-insensitive and matches any part, so "MyMonitor" also matches "mymonitor/2.1".
 */
function bwp_pass_user_agent_requirement() {
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    if ($user_agent === '') {
        return true;
    }

    $configs = \BerqWP\Configs::getInstance()->get_configs();

    foreach ((array) ($configs['exclude_user_agents'] ?? []) as $keyword) {
        $keyword = trim((string) $keyword);

        if ($keyword !== '' && stripos($user_agent, $keyword) !== false) {
            return false;
        }
    }

    return true;
}

function bwp_request_is_https() {
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    // Reverse proxy / load balancer terminating TLS upstream
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        // may be a comma-separated chain: "https,http" — first hop is the client
        $proto = strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
        if ($proto === 'https') {
            return true;
        }
    }

    if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
        return true;
    }

    if (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower($_SERVER['HTTP_FRONT_END_HTTPS']) === 'on') {
        return true;
    }

    if (!empty($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }

    return false;
}

function bwp_get_request_url() {

    $scheme = 'http://';

    if (bwp_request_is_https()) {
        $scheme = 'https://';
    } elseif (function_exists('wp_parse_url') && function_exists('get_option')) {
        $scheme = (wp_parse_url(get_option('home'), PHP_URL_SCHEME) === 'https') ? 'https://' : 'http://';
    }

    $host = isset($_SERVER['HTTP_HOST']) ? strip_tags(stripslashes($_SERVER['HTTP_HOST'])) : 'localhost';
    $uri = isset($_SERVER['REQUEST_URI']) ? strip_tags(stripslashes($_SERVER['REQUEST_URI'])) : '/';
    $url = $scheme . $host . $uri;
    return strtolower($url);
}

// function bwp_build_cache_path($url) {
//     $parts = parse_url($url);

//     $host = $parts['host'] ?? '';
//     $path = $parts['path'] ?? '/';

//     // normalize
//     $path = '/' . ltrim($path, '/');
//     $path = rtrim($path, '/');

//     if ($path === '') {
//         $path = '/';
//     }

//     // sanitize
//     $host = preg_replace('#[^a-zA-Z0-9\.\-]#', '', $host);
//     $path = preg_replace('#[^a-zA-Z0-9/_-]#', '', $path);

//     return $host . $path;
// }

/**
 * The Cloudflare cache tag of one cached page, its cache folder: "bwp:example.com/about-us".
 * Purging by URL misses copies a zone keeps apart with a custom cache key (device type,
 * headers), purging by tag reaches them. The .htaccess rules send the same tag, see
 * bwp_write_htaccess_rules().
 */
function bwp_page_cache_tag($url) {
    return 'bwp:' . bwp_build_cache_path($url);
}

function bwp_build_cache_path($url) {
    $parts = parse_url($url);
    $host = $parts['host'] ?? '';
    $path = $parts['path'] ?? '/';
    $query = $parts['query'] ?? '';

    // normalize path
    $path = '/' . ltrim($path, '/');
    $path = rtrim($path, '/');
    if ($path === '') {
        $path = '/';
    }

    // sanitize host. The Host header is sent by the visitor, so ".." is removed here too.
    $host = preg_replace('#[^a-zA-Z0-9\.\-]#', '', $host);
    $host = preg_replace('#\.\.+#', '', $host);

    // Normalize percent-encoded chars to raw UTF-8, then strip only chars that
    // are unsafe on filesystems (null bytes, path traversal sequences).
    // ".." goes last: removing "<>" from ".<>." would otherwise leave a new "..".
    $path = urldecode($path);
    $path = str_replace("\0", '', $path);
    $path = preg_replace('#[<>:"\\\\|?*]#', '', $path);
    $path = preg_replace('#\.\.+#', '', $path);

    if ($query === '') {
        return $path === '/' ? $host : $host . $path;
    }

    // normalize query param order so ?b=2&a=1 and ?a=1&b=2 hit the same cache
    parse_str($query, $params);
    ksort($params);
    $normalized_query = http_build_query($params);

    // hash it — query strings can contain anything and be very long
    $query_hash = substr(md5($normalized_query), 0, 12);

    return $host . $path . '/q-' . $query_hash;
}

/**
 * Redirect a mismatched-trailing-slash request to its canonical form, the same
 * way WordPress's redirect_canonical() would — but without needing WordPress
 * to boot first. Used by the advanced-cache.php dropin, which runs before the
 * DB connection is available.
 */
function bwp_redirect_to_canonical_slash($wants_trailing_slash) {
    $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
    $parts = explode('?', $uri, 2);
    $path = $parts[0];
    $query = isset($parts[1]) ? '?' . $parts[1] : '';

    if ($wants_trailing_slash) {
        $path = rtrim($path, '/') . '/';
    } else {
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }
    }

    $scheme = bwp_request_is_https() ? 'https://' : 'http://';
    $host = isset($_SERVER['HTTP_HOST']) ? strip_tags(stripslashes($_SERVER['HTTP_HOST'])) : '';

    header('Location: ' . $scheme . $host . $path . $query, true, 301);
    exit();
}

/**
 * The queue starts a worker by requesting a page and hangs up after a few seconds. Without
 * this, PHP stops the worker when it notices, so it's called as early as possible: in the
 * cache drop-in, and when the plugin loads on sites without it. 'berqwp_queue' is Runner::PARAM.
 */
function bwp_keep_queue_worker_running() {
    if (isset($_GET['berqwp_queue'])) {
        ignore_user_abort(true);
    }
}

function bwp_serve_advanced_cache($serve_from = 'plugin') {

    bwp_keep_queue_worker_running();

    if (isset($_GET['disable_berqwp'])) {
        return;
    }

    if (php_sapi_name() === 'cli' || (defined('WP_CLI') && WP_CLI)) {
        return;
    }

    // Drop-ins written by BerqWP 4.1 and older don't load the autoloader. The site would
    // crash before WordPress loads and could never replace the old drop-in, so it's loaded here.
    if (!defined('BERQWP_AUTOLOADED')) {
        $autoload = dirname(__DIR__) . '/build/vendor/autoload.php';

        if (!file_exists($autoload)) {
            return;
        }

        require_once $autoload;
        define('BERQWP_AUTOLOADED', true);
    }

    if ( strpos( $_SERVER["REQUEST_URI"], "berqwp-ping" ) !== false ) {
        echo "PONG";
        exit();
    }

    $is_crawler = \BerqWP\Crawler\Detector::is_crawler();
    $site_configs = \BerqWP\Configs::getInstance()->get_configs();
    $crawler_ready = !empty($site_configs['crawler_ready']);

    // The network admin turned BerqWP off for this site
    if (!empty($site_configs['disabled'])) {
        return;
    }

    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET' && !bwp_is_user_logged_in() && !bwp_is_ajax() && (!$is_crawler || $crawler_ready) && bwp_pass_cookie_requirement() && bwp_pass_user_agent_requirement()) {

        $berqconfigs = \BerqWP\Configs::getInstance();
        $configs = $berqconfigs->get_configs();
        $url = bwp_get_request_url();
        $url = @dropin_remove_ignore_params($url);
        $cache_key = md5($url);
        $cache_directory = WP_CONTENT_DIR . '/cache/berqwp/html/';
        if (defined('MULTISITE') && MULTISITE) {
            $blog_id = \BerqWP\Configs::detect_blog_id_from_request();
            $cache_directory .= 'site-' . $blog_id . '/';
        }
        $cache_file = $cache_directory . $cache_key . '.html';
        $cache_file_gz = $cache_directory . $cache_key . '.gz';
        $cache_file_gz = $cache_directory . bwp_build_cache_path($url) . '/index.html.gz';
        $cache_file = $cache_file_gz;
        $cache_max_life = file_exists($cache_file) ? @filemtime($cache_file) + $configs['cache_lifespan'] : null;
        $accept_encoding = $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '';
        $supports_gzip = strpos($accept_encoding, 'gzip') !== false;
        $domain = isset($_SERVER['HTTP_HOST']) ? strip_tags(stripslashes($_SERVER['HTTP_HOST'])) : '';

        if (berqwp_dropin_is_page_url_excluded($url)) {
            return;
        }

        $request_path = parse_url($url, PHP_URL_PATH) ?? '/';
        $extension = strtolower(pathinfo($request_path, PATHINFO_EXTENSION));
        $allowed_extension = ['html', 'htm'];

        if (!empty($extension) && !in_array($extension, $allowed_extension)) {
            return;
        }

        if (file_exists($cache_file) && $cache_max_life > time()) {
            if (!isset($_GET['creating_cache']) && file_exists($cache_file)) {

                // "/about" and "/about/" share one cache file, so redirect to the canonical form
                // before serving it. Only done here, when we are about to serve cache. Otherwise
                // WordPress handles the request and decides itself (it never redirects REST routes).
                if ($request_path !== '/' && isset($configs['permalink_trailing_slash']) && $configs['permalink_trailing_slash'] !== null) {
                    $has_trailing_slash = substr($request_path, -1) === '/';
                    if ($configs['permalink_trailing_slash'] !== $has_trailing_slash) {
                        bwp_redirect_to_canonical_slash($configs['permalink_trailing_slash']);
                    }
                }

                // Prepare gzip cache file
                if (file_exists($cache_file_gz)) {
                    $cache_file = $cache_file_gz;
                    // header('Content-Encoding: gzip');
                    header_remove('Content-Encoding');
                }

                $lastModified = filemtime($cache_file);
                $etag = md5_file($cache_file);
                header('ETag: ' . $etag);
                header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
                header('X-File-Size: ' . filesize($cache_file), true);
                header('Content-Type: text/html; charset=utf-8');
                header("X-served: $serve_from");
                header("X-BerqWP-Cache: HIT");
                // header('Vary: Cookie');

                // Check if the client has a cached copy and if it's still valid using Last-Modified
                if ((isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $lastModified) || (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag)) {
                    // The client's cache is still valid based on Last-Modified, respond with a 304 Not Modified
                    header('HTTP/1.1 304 Not Modified');
                    // header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
                    // header("Expires: 0");
                    // header('Cache-Control: no-cache, must-revalidate');
                    header('Cache-Control: public, max-age=600, s-maxage=2592000, stale-while-revalidate=86400', true);
                    header('cdn-cache-control: max-age=2592000');
                    header("Cache-Tag: $domain," . bwp_page_cache_tag($url));
                    exit();

                }

                // Prevent PHP/Apache from re-compressing the already-gzipped cache file
                if (ini_get('zlib.output_compression')) {
                    ini_set('zlib.output_compression', 'Off');
                }
                
                while (ob_get_level()) {
                    ob_end_clean();
                }

                // header('Cache-Control: public, max-age=0, s-maxage=3600, must-revalidate', true);
                // header('Cache-Control: public, max-age=60, s-maxage=3600, stale-while-revalidate=60, must-revalidate', true);
                header('Cache-Control: public, max-age=600, s-maxage=2592000, stale-while-revalidate=86400', true);
                header('cdn-cache-control: max-age=2592000');
                header("Cache-Tag: $domain," . bwp_page_cache_tag($url));
                // header("Content-Security-Policy: script-src 'self' blob: 'unsafe-inline'");
                header('Vary: Accept-Encoding, Cookie');

                // Pages are stored compressed. The rare client that can't read gzip gets them unpacked.
                if (!$supports_gzip) {
                    $html = @gzdecode(file_get_contents($cache_file));
                    if ($html !== false) {
                        if ($is_crawler) {
                            $html = bwp_crawler_ready_html($html);
                            bwp_crawler_ready_headers();
                        }
                        header('Content-Length: ' . strlen($html), true);
                        echo $html;
                        exit();
                    }
                }

                header('Content-Encoding: gzip', true);

                // Crawlers get every image and background right away
                if ($is_crawler) {
                    $html = @gzdecode(file_get_contents($cache_file));
                    if ($html !== false) {
                        $body = gzencode(bwp_crawler_ready_html($html));
                        bwp_crawler_ready_headers();
                        header('Content-Length: ' . strlen($body), true);
                        echo $body;
                        exit();
                    }
                }

                header('Content-Length: ' . filesize($cache_file), true);
                readfile($cache_file);
                exit();
            }

        }

    }
}

/**
 * Undoes BerqWP's lazy loading in a cached page, for search engine crawlers.
 * Images and videos get their real src and srcset back, lazy backgrounds go back in style.
 */
/**
 * The crawler version of a page differs from the visitors' one at the same URL. It's
 * private, so a CDN or browser never stores it and serves it to the wrong one.
 */
function bwp_crawler_ready_headers()
{
    header('X-BerqWP-Crawler: ready');
    header('Cache-Control: private, no-store, max-age=0', true);
    header_remove('cdn-cache-control');
    header_remove('Cache-Tag');
}

function bwp_crawler_ready_html($html)
{
    // Crawlers never scroll or tap, so scripts and styles delayed until interaction would
    // never run in their render. This starts them right after the page loads instead,
    // the delay loader treats berqwpLoadJS like an interaction.
    $start_delayed = '<script data-berqwp-crawler>addEventListener("load",function(){dispatchEvent(new Event("berqwpLoadJS"))});</script>';
    $html = preg_replace('#</body>#i', $start_delayed . '</body>', $html, 1);

    $html = preg_replace_callback('/<(?:img|source|video)\b[^>]*\bdata-berqwp(?:src|-srcset)=[^>]*>/i', function ($m) {
        $tag = $m[0];

        if (preg_match('/\sdata-berqwpsrc=/i', $tag)) {
            $tag = preg_replace('/\ssrc=("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag);
            $tag = preg_replace('/\sdata-berqwpsrc=/i', ' src=', $tag);
        }

        if (preg_match('/\sdata-berqwp-srcset=/i', $tag)) {
            $tag = preg_replace('/\ssrcset=("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag);
            $tag = preg_replace('/\sdata-berqwp-srcset=/i', ' srcset=', $tag);
        }

        return $tag;
    }, $html);

    // Images measured before they load (Premium's Fluid images) start as a placeholder
    $html = preg_replace_callback('/<img\b[^>]*\sdata-berqwp-fluid=("[^"]*"|\'[^\']*\')[^>]*>/i', function ($m) {
        $tag = preg_replace('/\s(?:src|onload)=("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $m[0]);
        return str_replace(' data-berqwp-fluid=' . $m[1], ' src=' . $m[1], $tag);
    }, $html);

    return preg_replace_callback('/<[a-z][a-z0-9-]*\b[^>]*\sdata-berqwpbg=("[^"]*"|\'[^\']*\')[^>]*>/i', function ($m) {
        $url = trim($m[1], '"\'');
        $tag = str_replace(' data-berqwpbg=' . $m[1], '', $m[0]);
        $tag = preg_replace('/(\sclass=["\'][^"\']*)\blazy-berqwpbg\b/i', '$1', $tag);
        $background = 'background-image:url(&quot;' . $url . '&quot;)';

        if (preg_match('/\sstyle=(["\'])(.*?)\1/i', $tag, $style)) {
            $value = rtrim(trim($style[2]), ';');
            return str_replace($style[0], ' style=' . $style[1] . ($value === '' ? '' : $value . ';') . $background . $style[1], $tag);
        }

        return preg_replace('/^<([a-z][a-z0-9-]*)/i', '<$1 style="' . $background . '"', $tag);
    }, $html);
}

/**
 * Whether a URL with a query string can be cached: every parameter must be one
 * of the Dynamic Caching parameters. Each set of values gets its own cached copy.
 */
function bwp_query_is_cacheable($url, $dynamic_params)
{
    $query = parse_url($url, PHP_URL_QUERY);

    if (empty($query)) {
        return true;
    }

    parse_str($query, $params);

    return empty(array_diff(array_keys($params), (array) $dynamic_params));
}
