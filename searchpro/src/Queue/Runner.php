<?php

namespace BerqWP\Queue;

if (!defined('ABSPATH')) exit;

/**
 * Runs queued tasks one run at a time, as a chain.
 *
 * The runner claims a task and starts a request with a one time token. For a page
 * that request is the page itself: it optimizes itself. Other task types, like
 * images, run in a request to the home page that does the work and stops there.
 * Each worker starts the request for the next run when it's done. A WP Cron check
 * restarts the chain if a request ever dies.
 */
class Runner
{
    // Also checked by name in bwp_serve_advanced_cache(), keep them in sync
    const PARAM = 'berqwp_queue';
    const LOCK = 'berqwp_queue_lock';
    const CRON_HOOK = 'berqwp_queue_watchdog';

    // A page taking longer than this is treated as crashed
    const LOCK_TIMEOUT = 300;
    // A worker that hasn't started after this never arrived, see release_lost_start()
    const START_TIMEOUT = 30;
    // Seconds to wait for the worker when nobody is waiting on this request, see start_wait()
    const START_WAIT = 5;
    // When normal traffic last ran the watchdog, see maybe_watchdog()
    const CHECKED = 'berqwp_queue_checked';
    // The lock's token once its worker started, so the link can't start it again
    const RUNNING = 'running';
    // When Cloudflare last stopped the server's own request for a page, for the admin notice
    const CLOUDFLARE_BLOCKED = 'berqwp_cloudflare_blocked';
    // This server's IP address, after Cloudflare blocked a request. Requests then go straight
    // to it, past Cloudflare, like a hosts file entry. "failed" when that didn't work either.
    const DIRECT = 'berqwp_queue_direct';
    // Until when the queue waits, after a redirect dropped the worker's token
    const PAUSED = 'berqwp_queue_paused';
    const PAUSE = 15 * 60;
    const MIN_FREE_MEMORY = 67108864; // 64 MB
    const MIN_EXECUTION_TIME = 60;
    const MAX_LOAD_PER_CORE = 1.5;

    private static $instance = null;

    // Task types other than pages: [type => [callback, how many run together]]
    private static $handlers = [];

    // The queued page this request is optimizing, when it's a worker
    private $item = null;
    private $stored = false;
    // When this worker started, for the log
    private $started = 0;
    private $dispatch_scheduled = false;

    static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    function __construct()
    {
        add_action('init', [Queue::class, 'install'], 1);
        add_filter('cron_schedules', [$this, 'cron_schedules']);
        add_action('init', [$this, 'schedule_watchdog']);
        add_action(self::CRON_HOOK, [$this, 'watchdog']);
        // Some sites never run WP Cron, so normal traffic runs the watchdog too
        add_action('shutdown', [$this, 'maybe_watchdog'], 30);
        add_action('berqwp_deactivate_plugin', [$this, 'unschedule_watchdog']);

        if (isset($_GET[self::PARAM])) {
            add_action('init', [$this, 'start_worker']);
            add_action('init', [$this, 'redirect_old_token'], 11);
            // Before plugins open their buffers on init, see PageOptimizer::open_outer_buffer()
            add_action('plugins_loaded', [\BerqWP\Optimizer\PageOptimizer::class, 'open_outer_buffer'], PHP_INT_MIN);
        }
    }

    /**
     * Queue a page and make sure the chain is running.
     * $visit: a visitor asked for the page, which moves it up the queue.
     */
    function add($url, $priority = 10, $visit = false)
    {
        // The network admin turned BerqWP off for this site
        if (!empty(\BerqWP\Configs::getInstance()->get_configs()['disabled'])) {
            return;
        }

        Queue::add($url, $priority, $visit);

        // Started at shutdown so the visitor who triggered it isn't slowed down
        if (!$this->dispatch_scheduled) {
            $this->dispatch_scheduled = true;
            add_action('shutdown', [self::class, 'dispatch']);
        }
    }

    /**
     * Lets a task type run through the queue. $callback gets the claimed tasks and
     * returns [task id => true when done], tasks left out are tried again.
     */
    static function register($type, $callback, $batch = 1)
    {
        self::$handlers[$type] = [$callback, max(1, (int) $batch)];
    }

    /**
     * Queue a task of another type and make sure the chain is running.
     */
    function add_task($type, $key, $priority, $data = [])
    {
        if (!empty(\BerqWP\Configs::getInstance()->get_configs()['disabled'])) {
            return;
        }

        Queue::add_task($type, $key, $priority, $data);

        if (!$this->dispatch_scheduled) {
            $this->dispatch_scheduled = true;
            add_action('shutdown', [self::class, 'dispatch']);
        }
    }

    /**
     * Start the next run, unless one is already running.
     */
    static function dispatch()
    {
        if (self::paused()) {
            return;
        }

        self::release_lost_start();

        $token = wp_generate_password(32, false);

        if (!self::lock($token, 0)) {
            // Busy is normal. Busy for long is how a stuck queue shows, so that's logged.
            $lock = self::read_lock();
            if (!empty($lock) && $lock['time'] <= time() - self::START_TIMEOUT) {
                $state = $lock['token'] === self::RUNNING ? 'running' : 'waiting for its worker to start';
                self::log(sprintf('busy with task %s for %d s, %s', implode(',', $lock['ids']), time() - $lock['time'], $state));
            }
            return;
        }

        $batch = array_map(function ($handler) {
            return $handler[1];
        }, self::$handlers);
        $claimed = Queue::claim($batch);

        if (empty($claimed)) {
            self::unlock();
            return;
        }

        // A single task, or a list of tasks of the same type
        $items = isset($claimed['id']) ? [$claimed] : $claimed;
        $first = $items[0];

        self::lock($token, implode(',', array_column($items, 'id')), true);

        // A page is optimized by requesting it, other tasks run on a request to the home page
        $url = $first['type'] === 'page' ? $first['url'] : home_url('/');

        // At the end of a request the visitor gets their page first, then the worker is started
        $detached = doing_action('shutdown') && self::finish_request();

        $wait = self::start_wait($detached);
        self::log(sprintf('starting %s %s (task %s, attempt %d), waiting up to %d s', $first['type'], $first['url'], implode(',', array_column($items, 'id')), (int) $first['attempts'] + 1, $wait));

        // A second is enough to connect and send it. 10 ms, like WP Cron uses, can be too short
        // for HTTPS on a slow server, and the page then waited in processing until the watchdog.
        $direct = self::direct_resolve($url);
        $resolve = function ($handle) use ($direct) {
            curl_setopt($handle, CURLOPT_RESOLVE, [$direct]);
        };
        if ($direct !== '') {
            add_action('http_api_curl', $resolve);
        }

        $sent = microtime(true);
        $response = wp_remote_get(add_query_arg(self::PARAM, $token, $url), [
            'timeout' => $wait,
            'sslverify' => false,
            'user-agent' => 'BerqWP Queue',
        ]);
        $answer = is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($response);
        $took = microtime(true) - $sent;
        remove_action('http_api_curl', $resolve);

        if (!self::reached($response)) {
            self::log("could not start {$first['url']}: $answer");
            self::direct_failed($direct);

            // Not the page's fault, so the attempt doesn't count
            foreach ($items as $item) {
                Queue::release($item['id'], false);
            }
            self::unlock();
            return;
        }

        if (is_wp_error($response)) {
            self::log(sprintf('worker request for %s still running after %.1f s, it carries on by itself', $first['url'], $took));
            return;
        }

        // The request was answered, so the worker is done. When the lock still has this run's
        // token, the worker never started: something answered before WordPress got to it, like
        // a cache, a redirect that dropped the token, a security rule, or a plugin that sends a
        // file early. Each time counts as an attempt, or a page that always answers this way
        // would be picked again and again and hold up the whole queue.
        $lock = self::read_lock();
        if (!empty($lock) && $lock['token'] === $token) {
            $type = (string) wp_remote_retrieve_header($response, 'content-type');

            $landed = self::lost_token($response, $token);

            foreach ($items as $item) {
                if ($type !== '' && stripos($type, 'text/html') === false) {
                    // A file, not a page. Trying again gives the same file.
                    Queue::complete($item['id']);
                } elseif ($landed !== '') {
                    // A redirect that drops the token isn't the page's fault
                    Queue::release($item['id'], false);
                } else {
                    self::release_task($item['id'], sprintf('the worker request answered %s, but the worker never started. A cache, redirect or security rule may answer it', $answer));
                }
            }
            self::unlock();

            if ($landed !== '') {
                // It happened before WordPress loaded, so every page goes the same way. Each try
                // also loaded the page it landed on, and that page load started the next try, a
                // request every second or two until the whole queue had failed.
                update_option(self::PAUSED, time() + self::PAUSE, false);
                self::log(sprintf('worker request for %s was redirected to %s, which drops ?%s, so the worker can\'t start. The queue pauses %d minutes. A redirect rule on the server or a plugin that removes query strings sends it', $first['url'], $landed, self::PARAM, self::PAUSE / MINUTE_IN_SECONDS), 'warning');
            } elseif ($type !== '' && stripos($type, 'text/html') === false) {
                self::log(sprintf('skipped %s, it answered with a file (%s), not a web page', $first['url'], $type));
            } elseif (self::blocked_by_cloudflare($response)) {
                update_option(self::CLOUDFLARE_BLOCKED, time(), false);
                self::log(sprintf('worker request for %s was stopped by Cloudflare (%s). Allow the user agent "BerqWP Queue" from this server in Cloudflare', $first['url'], $answer), 'warning');
                self::try_direct();
            } else {
                self::log(sprintf('worker request for %s answered %s in %.1f s, but the worker never started. A cache, redirect or security rule may answer it', $first['url'], $answer, $took), 'warning');
            }
            return;
        }

        self::log(sprintf('worker request for %s answered %s in %.1f s', $first['url'], $answer, $took));
    }

    /**
     * Puts a task back to wait, using an attempt. After its last attempt it's failed, and the
     * log says which task and why. A failed page also shows in Recently Optimized.
     */
    static function release_task($id, $reason)
    {
        Queue::release($id);

        $item = Queue::get($id);
        if (empty($item) || $item['status'] !== 'failed') {
            return;
        }

        self::log(sprintf('gave up on %s %s after %d attempts: %s. Retry starts it again', $item['type'], $item['url'], Queue::MAX_ATTEMPTS, $reason), 'warning');

        if ($item['type'] === 'page') {
            bwp_log_recently_optimized_page($item['url'], 'failed', $reason);
        }
    }

    /**
     * Writes a queue line to the BerqWP log.
     */
    private static function log($message, $level = 'info')
    {
        global $berq_log;

        if ($berq_log) {
            $berq_log->$level('Queue ' . $message);
        }
    }

    /**
     * A started worker marks the lock as running right away. When it still isn't after
     * START_TIMEOUT, the worker request never arrived or the server stopped it while
     * WordPress loaded. Its pages go back to waiting, so the queue moves on in seconds instead
     * of waiting for the lock to time out. It counts as an attempt: a page whose worker never
     * starts would otherwise be picked again forever and hold up every page behind it.
     */
    static function release_lost_start()
    {
        $lock = self::read_lock();

        if (empty($lock) || empty($lock['ids']) || $lock['token'] === self::RUNNING || $lock['time'] > time() - self::START_TIMEOUT) {
            return false;
        }

        $waited = time() - $lock['time'];
        self::log(sprintf('worker for task %s never started in %d s, trying again', implode(',', $lock['ids']), $waited), 'warning');

        foreach ($lock['ids'] as $id) {
            self::release_task($id, sprintf('the worker never started in %d s. The server may have stopped the request', $waited));
        }
        self::unlock();

        return true;
    }

    /**
     * Sends the visitor their page and closes the connection, so the work after it doesn't
     * keep them waiting. PHP-FPM and LiteSpeed can, other servers keep the visitor waiting.
     */
    static function finish_request()
    {
        if (function_exists('fastcgi_finish_request')) {
            return fastcgi_finish_request();
        }

        if (function_exists('litespeed_finish_request')) {
            return litespeed_finish_request();
        }

        return false;
    }

    /**
     * Seconds to wait for the worker request before hanging up. Some servers, like LiteSpeed,
     * stop PHP when the sender hangs up, and a slow site can take seconds to load WordPress.
     * When nobody waits on this request (a worker, or a visitor who already got their page)
     * it waits longer, so the worker gets far enough to keep running on its own.
     */
    static function start_wait($detached)
    {
        return ($detached || isset($_GET[self::PARAM])) ? self::START_WAIT : 1;
    }

    /**
     * The worker request got through. It keeps running after this request stops waiting, so
     * a timeout means it arrived. Anything else, like a refused connection, means it didn't.
     */
    /**
     * Cloudflare answered instead of the site. Challenges (Browser Integrity Check, I'm Under
     * Attack mode, bot protection) carry cf-mitigated: challenge. Blocks, like a WAF rule, are
     * Cloudflare's own error page. Every answer through Cloudflare says "server: cloudflare",
     * even the site's own 403s, so that alone doesn't count.
     */
    /**
     * Where a worker request ended up when a redirect dropped its token, empty when it didn't.
     */
    static function lost_token($response, $token)
    {
        $http = is_array($response) ? ($response['http_response'] ?? null) : null;
        $final = is_object($http) && method_exists($http, 'get_response_object') ? (string) $http->get_response_object()->url : '';

        return $final !== '' && strpos($final, $token) === false ? $final : '';
    }

    // The queue waits while a redirect drops its token, see dispatch(). Another request (the
    // worker) sets it, so this request's memory of it not existing is cleared first.
    static function paused()
    {
        wp_cache_delete('notoptions', 'options');

        return (int) get_option(self::PAUSED, 0) > time();
    }

    static function blocked_by_cloudflare($response)
    {
        if (is_wp_error($response)) {
            return false;
        }

        if (stripos((string) wp_remote_retrieve_header($response, 'cf-mitigated'), 'challenge') !== false) {
            return true;
        }

        return (int) wp_remote_retrieve_response_code($response) === 403
            && strpos((string) wp_remote_retrieve_body($response), 'cf-error-details') !== false;
    }

    /**
     * Cloudflare stopped the server's request to its own site. Where the site's owner can't
     * add a rule for it, like Cloudflare from the host on Cloudways, the next requests go
     * straight to this server's IP address instead. Tried once.
     */
    static function try_direct()
    {
        $ip = $_SERVER['SERVER_ADDR'] ?? '';

        if (get_option(self::DIRECT, '') !== '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return;
        }

        update_option(self::DIRECT, $ip, false);
        self::log(sprintf('next requests go straight to this server (%s), past Cloudflare', $ip));
    }

    // This server didn't answer at that address, so requests go through Cloudflare again
    static function direct_failed($direct)
    {
        if ($direct === '') {
            return;
        }

        update_option(self::DIRECT, 'failed', false);
        self::log(sprintf('this server didn\'t answer at %s, requests go through Cloudflare again', $direct), 'warning');
    }

    /**
     * The "host:port:ip" entry for cURL that sends a request for $url to this server.
     * Empty when requests go the usual way.
     */
    static function direct_resolve($url)
    {
        $ip = (string) get_option(self::DIRECT, '');
        $parts = wp_parse_url($url);

        if (!filter_var($ip, FILTER_VALIDATE_IP) || empty($parts['host'])) {
            return '';
        }

        $port = $parts['port'] ?? (($parts['scheme'] ?? 'http') === 'https' ? 443 : 80);

        return $parts['host'] . ':' . $port . ':' . (strpos($ip, ':') !== false ? '[' . $ip . ']' : $ip);
    }

    static function reached($response)
    {
        if (!is_wp_error($response)) {
            return true;
        }

        return (bool) preg_match('/timed out|cURL error 28/i', $response->get_error_message());
    }

    /**
     * The link of a run this server started but that never began, for the onboarding page to
     * open in the browser. Some servers can't reach their own site, or drop the quick request
     * dispatch() sends, and then nothing gets cached. Null while a run is starting or running.
     */
    static function stalled_worker_url()
    {
        $lock = self::read_lock();

        if (empty($lock) || empty($lock['ids']) || $lock['token'] === self::RUNNING || $lock['time'] > time() - 10) {
            return null;
        }

        $item = Queue::get($lock['ids'][0]);

        if (empty($item)) {
            return null;
        }

        // A page is optimized by requesting it, other tasks run on a request to the home page
        $url = $item['type'] === 'page' ? $item['url'] : home_url('/');

        return add_query_arg(self::PARAM, $lock['token'], $url);
    }

    /**
     * Runs on the requested page. Checks the token and the server's resources
     * before the page is rendered and optimized.
     */
    function start_worker()
    {
        $lock = self::read_lock();
        $token = sanitize_text_field(wp_unslash($_GET[self::PARAM]));

        // A started run's token is the public word "running", it never starts a worker
        if (empty($lock) || empty($lock['ids']) || $lock['token'] === self::RUNNING || !hash_equals($lock['token'], $token)) {
            // Usually a run that was given up on, arriving late
            self::log('worker request with an old token ignored, ' . (empty($lock) ? 'nothing running' : 'task ' . implode(',', $lock['ids']) . ' holds the queue'));
            return;
        }

        $item = Queue::get($lock['ids'][0]);

        // A page's worker is the page itself. Any other page would be stored as its cache.
        if (!empty($item) && $item['type'] === 'page' && !self::same_page($_SERVER['REQUEST_URI'] ?? '/', $item['url'])) {
            self::log(sprintf('worker request for another page ignored, task %s is %s', implode(',', $lock['ids']), $item['url']), 'warning');
            return;
        }

        // The request that started this worker disconnects right away. Without this, PHP stops
        // the script when the page is flushed at shutdown, before the next page is started.
        ignore_user_abort(true);

        // Started, so the link can't start this run a second time (see stalled_worker_url)
        self::lock(self::RUNNING, implode(',', $lock['ids']), true);

        // The server's own request got through, Cloudflare isn't stopping it anymore. A run
        // opened from the browser doesn't count, a browser passes Cloudflare's checks.
        if (($_SERVER['HTTP_USER_AGENT'] ?? '') === 'BerqWP Queue' && get_option(self::CLOUDFLARE_BLOCKED)) {
            delete_option(self::CLOUDFLARE_BLOCKED);
        }
        $this->started = microtime(true);
        self::log(sprintf('worker started for task %s, %d s after it was requested', implode(',', $lock['ids']), time() - $lock['time']));

        if (empty($item)) {
            self::unlock();
            return;
        }

        $shortage = self::resource_shortage();

        // Not enough room to optimize safely, the watchdog tries again later
        if ($shortage !== '') {
            self::log("paused, not enough $shortage to run {$item['type']} {$item['url']}", 'warning');
            foreach ($lock['ids'] as $id) {
                Queue::release($id, false);
            }
            self::unlock();
            return;
        }

        if ($item['type'] !== 'page') {
            $this->run_tasks($item['type'], $lock['ids']);
            exit;
        }

        $this->item = $item;
        add_action('berqwp_stored_page_cache', [$this, 'page_stored']);

        // Right after WordPress flushes the output buffers at shutdown priority 1, where the page
        // is stored. Added later, so it runs after the flush, before other plugins' shutdown work.
        add_action('shutdown', [$this, 'finish_worker'], 1);
    }

    /**
     * The token in the address didn't start a worker, so a visitor or a search engine opened an
     * old one. WordPress copies the address's query into its page 2, 3 and next links, so Google
     * found more and more token addresses (titanpestpro.com). They go to the page's own address.
     * The queue's own requests stay, a redirect that drops the token pauses the queue.
     */
    function redirect_old_token()
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($this->started || !in_array($method, ['GET', 'HEAD'], true) || ($_SERVER['HTTP_USER_AGENT'] ?? '') === 'BerqWP Queue') {
            return;
        }

        // One slash at the start, "//other.site/" would be another site's address
        $address = '/' . ltrim(remove_query_arg(self::PARAM, $_SERVER['REQUEST_URI'] ?? '/'), '/\\');

        // A cache that ignores query strings would keep the redirect for the page itself, a loop
        nocache_headers();
        wp_safe_redirect($address, 301);
        exit;
    }

    /**
     * Is the requested address ($request_uri, like "/about/?berqwp_queue=...") the page at $url?
     * Only the path counts, a trailing slash or letter case aside.
     */
    static function same_page($request_uri, $url)
    {
        $path = function ($address) {
            return strtolower(untrailingslashit(rawurldecode((string) wp_parse_url($address, PHP_URL_PATH))));
        };

        return $path($request_uri) === $path($url);
    }

    /**
     * The page this request should optimize, or null when it isn't a worker.
     */
    function worker_url()
    {
        return $this->item['url'] ?? null;
    }

    /**
     * Runs a batch of tasks of one type with its handler, then starts the next run.
     */
    private function run_tasks($type, $ids)
    {
        global $berq_log;
        $tasks = array_values(array_filter(array_map([Queue::class, 'get'], $ids)));
        $done = [];
        $started = microtime(true);
        // The handler logs its own reason for each task, the lines before this one
        $reason = 'see the lines above for why';

        if (isset(self::$handlers[$type])) {
            try {
                $done = (array) call_user_func(self::$handlers[$type][0], $tasks);
            } catch (\Throwable $e) {
                $berq_log->error("Queue $type tasks failed: {$e->getMessage()}");
                $reason = $e->getMessage();
            }
        }

        $finished = [];
        foreach ($tasks as $task) {
            if (!empty($done[$task['id']])) {
                Queue::complete($task['id']);
                $finished[] = $task;
            } else {
                self::release_task($task['id'], $reason);
            }
        }

        self::log(sprintf('ran %d %s task(s) in %.1f s, %d done', count($tasks), $type, microtime(true) - $started, count($finished)));

        // After the queue is updated, so whatever listens sees these tasks gone
        do_action('berqwp_queue_tasks_done', $type, $finished, $tasks);

        self::unlock();
        self::dispatch();
    }

    /**
     * The page is stored, so its task is done right away. This runs before the page is sent,
     * so another plugin that ends the request at shutdown can't leave it stuck in processing
     * until the watchdog gives up on it. Only database work here, it runs inside the output
     * buffer, where starting the next page isn't safe. finish_worker() starts it.
     */
    function page_stored()
    {
        if ($this->stored) {
            return;
        }
        $this->stored = true;

        Queue::complete($this->item['id']);
        self::log(sprintf('optimized %s in %.1f s, %d MB memory', $this->item['url'], microtime(true) - $this->started, round(memory_get_peak_usage(true) / 1048576)));
        self::unlock();
    }

    function finish_worker()
    {
        // Already done in page_stored(). The lock may be a newer run's by now, so it's left alone.
        if ($this->stored) {
            self::dispatch();
            return;
        }

        $took = microtime(true) - $this->started;
        $memory = round(memory_get_peak_usage(true) / 1048576);

        $status = (int) http_response_code();

        if (strpos(\BerqWP\Optimizer\PageOptimizer::$buffer_state, 'not html') === 0) {
            // A file, not a page. Trying again gives the same file.
            Queue::complete($this->item['id']);
            self::log(sprintf('skipped %s, it answered with a file (%s), not a web page', $this->item['url'], substr(\BerqWP\Optimizer\PageOptimizer::$buffer_state, 10)));
        } elseif (self::lost_token_to_same_page(self::location(), $this->item['url'])) {
            // Redirected to its own address without ?berqwp_queue: something on the site removes
            // query strings. Marking it done looped: the visit the queue's request landed on
            // added the page again, a build a second, all day. The queue waits instead.
            Queue::release($this->item['id'], false);
            update_option(self::PAUSED, time() + self::PAUSE, false);
            self::log(sprintf('%s redirected to itself without ?%s, something on the site removes query strings, so it can\'t be optimized. The queue pauses %d minutes. Allow %s in the plugin or rule that removes them', $this->item['url'], self::PARAM, self::PAUSE / MINUTE_IN_SECONDS, self::PARAM), 'warning');
        } elseif (self::nothing_to_cache($status)) {
            // Trying again gives the same answer, so the task is done, not failed
            Queue::complete($this->item['id']);
            self::log(sprintf('skipped %s, the page answered HTTP %d%s, nothing to cache', $this->item['url'], $status, self::redirect_target()));
        } else {
            $reason = self::failure_reason();
            self::log(sprintf('could not optimize %s: %s, after %.1f s, %d MB memory', $this->item['url'], $reason, $took, $memory), 'warning');
            self::release_task($this->item['id'], $reason);
        }

        self::unlock();
        self::dispatch();
    }

    /**
     * Redirects and pages that don't exist are never cached. Retrying them only uses up
     * PHP processes, and marking them failed would show an error where nothing is wrong.
     */
    static function nothing_to_cache($status)
    {
        return in_array((int) $status, [301, 302, 303, 307, 308, 404, 410], true);
    }

    // The Location header this request is sending, empty without one
    private static function location()
    {
        foreach (headers_list() as $header) {
            if (stripos($header, 'Location:') === 0) {
                return trim(substr($header, 9));
            }
        }

        return '';
    }

    /**
     * Does a redirect go to the same page without ?berqwp_queue? $location can be relative,
     * like "/". One that keeps the token, like http to https, is fine.
     */
    static function lost_token_to_same_page($location, $page_url)
    {
        if ($location === '' || strpos($location, self::PARAM . '=') !== false) {
            return false;
        }

        $page = wp_parse_url($page_url);
        $target = strpos($location, '/') === 0 && strpos($location, '//') !== 0
            ? ($page['scheme'] ?? 'https') . '://' . ($page['host'] ?? '') . $location
            : $location;
        $path = function ($url) {
            $parts = wp_parse_url($url);
            return strtolower(($parts['host'] ?? '') . untrailingslashit($parts['path'] ?? '/'));
        };

        return $path($target) === $path($page_url);
    }

    // ", to <address>" for a redirect, for the log
    private static function redirect_target()
    {
        foreach (headers_list() as $header) {
            if (stripos($header, 'Location:') === 0) {
                return ', to ' . trim(substr($header, 9));
            }
        }

        return '';
    }

    /**
     * Why a worker didn't store its page: the page's HTTP status, and the PHP error that
     * stopped it, if any.
     */
    static function failure_reason()
    {
        $reason = 'page answered HTTP ' . (http_response_code() ?: 'unknown');
        $error = error_get_last();

        if (!empty($error) && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            return $reason . ', PHP error: ' . $error['message'] . ' in ' . basename($error['file']) . ':' . $error['line'];
        }

        $skipped = \BerqWP\Cache\PageCache::not_cached_reason();
        if ($skipped !== '') {
            return "$reason, not cached because $skipped";
        }

        return $reason . ', ' . self::buffer_story(\BerqWP\Optimizer\PageOptimizer::$buffer_state);
    }

    /**
     * What happened to the page's HTML, from PageOptimizer::$buffer_state.
     */
    static function buffer_story($state)
    {
        switch ($state) {
            case '':
                return 'BerqWP never got the page. Something printed it and stopped before WordPress\'s template_redirect step, like a plugin that outputs its own pages';
            case 'started':
                return 'another plugin closed BerqWP\'s output buffer, so the page never reached it';
            case 'empty':
                return 'the page was empty';
            default:
                return 'the page was optimized but not saved, check that wp-content/cache/berqwp/ is writable';
        }
    }

    /**
     * Restarts the chain when a request died or the queue was paused.
     */
    function watchdog()
    {
        $stuck = Queue::stuck(self::LOCK_TIMEOUT);
        if (!empty($stuck)) {
            self::log('check found ' . count($stuck) . ' task(s) stuck in processing over ' . self::LOCK_TIMEOUT . ' s, sent back', 'warning');
        }
        foreach ($stuck as $id) {
            self::release_task($id, sprintf('it was still processing after %d s. The server may have stopped PHP for its time or memory limit', self::LOCK_TIMEOUT));
        }

        // The queue's state each check while there's work, so a stall shows when it began
        $waiting = Queue::count('pending');
        $processing = Queue::count('processing');
        if ($waiting + $processing > 0) {
            $lock = self::read_lock();
            $state = empty($lock) ? 'free' : sprintf('task %s, %s, %d s old', implode(',', $lock['ids']), $lock['token'] === self::RUNNING ? 'running' : 'not started', time() - $lock['time']);
            self::log("check: $waiting waiting, $processing processing, lock $state");
        }

        self::dispatch();
    }

    /**
     * The watchdog from normal traffic, at most once a minute. Without it, a site whose WP Cron
     * doesn't run keeps a stuck page in processing for good.
     */
    function maybe_watchdog()
    {
        if (isset($_GET[self::PARAM]) || time() - (int) get_option(self::CHECKED, 0) < MINUTE_IN_SECONDS) {
            return;
        }

        update_option(self::CHECKED, time(), false);
        $this->watchdog();
    }

    function cron_schedules($schedules)
    {
        $schedules['berqwp_five_minutes'] = [
            'interval' => 5 * MINUTE_IN_SECONDS,
            'display' => 'Every 5 minutes',
        ];

        return $schedules;
    }

    function schedule_watchdog()
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, 'berqwp_five_minutes', self::CRON_HOOK);
        }
    }

    function unschedule_watchdog()
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    /**
     * Returns what's missing (memory, execution time, CPU) or an empty string.
     */
    static function resource_shortage()
    {
        wp_raise_memory_limit('berqwp');
        $memory_limit = wp_convert_hr_to_bytes(ini_get('memory_limit'));

        if ($memory_limit > 0 && $memory_limit - memory_get_usage(true) < self::MIN_FREE_MEMORY) {
            return 'memory';
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(self::LOCK_TIMEOUT);
        }

        $max_execution_time = (int) ini_get('max_execution_time');

        if ($max_execution_time > 0 && $max_execution_time < self::MIN_EXECUTION_TIME) {
            return 'execution time';
        }

        $cores = self::cpu_cores();

        if ($cores > 0 && function_exists('sys_getloadavg')) {
            $load = @sys_getloadavg();

            if (!empty($load) && $load[0] / $cores > self::MAX_LOAD_PER_CORE) {
                return 'CPU';
            }
        }

        return '';
    }

    /**
     * Only readable on Linux hosts that allow it, elsewhere the CPU check is skipped.
     */
    static function cpu_cores()
    {
        $cpuinfo = @is_readable('/proc/cpuinfo') ? @file_get_contents('/proc/cpuinfo') : '';

        return $cpuinfo ? preg_match_all('/^processor\s*:/m', $cpuinfo) : 0;
    }

    /**
     * The lock is a row in the options table, written with plain SQL so it's
     * atomic and never served from a stale object cache.
     */
    private static function lock($token, $id, $update = false)
    {
        global $wpdb;
        $value = $token . '|' . $id . '|' . time();

        if ($update) {
            return (bool) $wpdb->update($wpdb->options, ['option_value' => $value], ['option_name' => self::LOCK]);
        }

        $lock = self::read_lock();

        if (!empty($lock) && $lock['time'] > time() - self::LOCK_TIMEOUT) {
            return false;
        }

        // Clear a lock left behind by a request that died
        if (!empty($lock)) {
            self::unlock();
        }

        return (bool) $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            self::LOCK, $value
        ));
    }

    private static function read_lock()
    {
        global $wpdb;
        $value = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::LOCK));

        if (empty($value)) {
            return null;
        }

        list($token, $ids, $time) = array_pad(explode('|', $value), 3, 0);
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $ids))));

        return ['token' => $token, 'id' => $ids[0] ?? 0, 'ids' => $ids, 'time' => (int) $time];
    }

    private static function unlock()
    {
        global $wpdb;
        $wpdb->delete($wpdb->options, ['option_name' => self::LOCK]);
    }
}
