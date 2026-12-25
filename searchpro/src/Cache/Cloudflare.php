<?php

namespace BerqWP\Cache;

if (!defined('ABSPATH'))
    exit;

class Cloudflare
{
    // The rule's name in the zone. 4.x used it too, so never change it.
    const RULE = 'BerqWP cache rules';
    // Raise it whenever rule() changes. 4.x had version 1.
    // 3: the REST API (/wp-json/) is left out by name
    // 4: pages only, and browsers keep BerqWP's own cache time
    // 5: visitors with a cart, a comment or a page password go to the server
    const RULE_VERSION = 5;
    // The version this site last wrote to Cloudflare
    const VERSION_OPTION = 'berqwp_cf_rule_version';
    const SYNC_HOOK = 'berqwp_cf_sync';

    // Page purges waiting for the end of the request, as keys so each is sent once
    private static $queued_urls = [];
    private static $queued_tags = [];

    private $api_url = 'https://api.cloudflare.com/client/v4/';
    private $api_email;
    private $api_key;
    private $zone_id;

    public function __construct($api_email, $api_key, $zone_id)
    {
        $this->api_email = $api_email;
        $this->api_key = $api_key;
        $this->zone_id = $zone_id;
    }

    static function init()
    {
        add_action(self::SYNC_HOOK, [__CLASS__, 'sync']);
        add_action('init', [__CLASS__, 'schedule']);
        add_action('berqwp_deactivate_plugin', function () {
            wp_clear_scheduled_hook(self::SYNC_HOOK);
        });
    }

    static function rule_is_outdated()
    {
        return (int) get_option(self::VERSION_OPTION, 1) < self::RULE_VERSION;
    }

    /**
     * When the rule in the zone is an older version, the sync runs once in the background,
     * so no visitor or admin waits for Cloudflare. Sites from 4.x have version 1.
     */
    static function schedule()
    {
        if (self::rule_is_outdated() && self::connected() !== null && !wp_next_scheduled(self::SYNC_HOOK)) {
            wp_schedule_single_event(time(), self::SYNC_HOOK);
        }
    }

    // The saved connection, a 4.x one (email and Global API key) or a v5 one (token). Null when there's none.
    /**
     * Saving one post purges the post, its categories, author page and translations, and the
     * block editor saves twice. One by one that was many slow requests while the editor waited,
     * and more tag purges than the Free plan's 5 a minute. So they're collected and sent at the
     * end of the request: once each, after the response has gone out.
     */
    static function queue_page_purge($url, $by_tag = true)
    {
        if (!self::$queued_urls && !self::$queued_tags) {
            register_shutdown_function([self::class, 'send_queued_purges']);
        }

        self::$queued_urls[$url] = true;

        if ($by_tag) {
            self::$queued_tags[bwp_page_cache_tag($url)] = true;
        }
    }

    static function send_queued_purges()
    {
        $urls = array_keys(self::$queued_urls);
        $tags = array_keys(self::$queued_tags);
        self::$queued_urls = self::$queued_tags = [];

        $cloudflare = self::connected();
        if (!$cloudflare || (!$urls && !$tags)) {
            return;
        }

        // The visitor or editor gets the response now, the purges don't hold it up
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        // Cloudflare's limits per request: 30 URLs, 100 tags
        foreach (array_chunk($urls, 30) as $chunk) {
            bwp_cf_log_failure($cloudflare->flush_url($chunk), implode(', ', $chunk));
        }

        foreach (array_chunk($tags, 100) as $chunk) {
            bwp_cf_log_failure($cloudflare->purge_tags($chunk), 'tags ' . implode(', ', $chunk));
        }
    }

    static function connected()
    {
        $saved = get_option('berqwp_cf_creden');

        if (empty($saved['apitoken']) || empty($saved['zoneid'])) {
            return null;
        }

        return new self($saved['email'] ?? '', $saved['apitoken'], $saved['zoneid']);
    }

    /**
     * Writes the current rule when the zone has an older version. So when an update
     * raises RULE_VERSION, every connected site gets the new rule, with nothing to click.
     * A failure (a token without rule access) tries again in an hour, the old rule keeps working.
     *
     * @return string unchanged, updated or failed
     */
    static function sync()
    {
        $cloudflare = self::connected();
        if (!$cloudflare || !self::rule_is_outdated()) {
            return 'unchanged';
        }

        if (empty($cloudflare->update_cache_rules()['success'])) {
            wp_schedule_single_event(time() + HOUR_IN_SECONDS, self::SYNC_HOOK);
            return 'failed';
        }

        return 'updated';
    }

    /**
     * The rule BerqWP keeps in the zone. When you change it, raise RULE_VERSION.
     */
    static function rule()
    {
        return [
            // Pages only: addresses without a file extension, or .html, .htm and .php. Static
            // files keep the zone's own rules, like a long edge cache for images.
            // The cookies are the ones the server's cache skips too, see bwp_write_htaccess_rules().
            'expression' => '(http.request.uri.path.extension eq "" or http.request.uri.path.extension in {"html" "htm" "php"}) and not (http.request.method ne "GET" or http.cookie contains "wordpress_logged_in_" or http.cookie contains "woocommerce_cart_hash" or http.cookie contains "edd_items_in_cart" or http.cookie contains "comment_author" or http.cookie contains "wp-postpass" or http.request.uri.path contains "/wp-admin" or http.request.uri.path contains "/wp-json/" or http.request.uri.path contains ".xml" or http.request.uri.path contains ".txt" or http.request.uri.path contains ".gz" or http.request.uri.path contains "sitemap" or http.request.uri.query ne "")',
            'action' => 'set_cache_settings',
            'action_parameters' => [
                'cache' => true,
                // Only responses with cache headers are cached: the pages BerqWP serves from
                // its cache. The REST API is also left out by name above, some hosts add cache
                // headers to every response.
                'edge_ttl' => ['mode' => 'bypass_by_default'],
                // Cloudflare raises a page's max-age to the zone's Browser Cache TTL, 4 hours by
                // default. Browsers then kept showing a purged page for hours. BerqWP's own is 10 minutes.
                'browser_ttl' => ['mode' => 'respect_origin'],
            ],
            'description' => self::RULE,
        ];
    }

    /**
     * The zones an API token can read. [id => [name, account]]
     */
    public static function zones($token)
    {
        $response = (new self('', $token, ''))->make_request('zones?per_page=50&status=active', 'GET');

        if (empty($response['success'])) {
            return false;
        }

        $zones = [];
        foreach ((array) $response['result'] as $zone) {
            $zones[$zone['id']] = [$zone['name'], $zone['account']['name'] ?? ''];
        }

        return $zones;
    }

    public function verify_credentials()
    {
        $endpoint = "zones/{$this->zone_id}";
        $response = $this->make_request($endpoint, 'GET');

        return isset($response['success']) && $response['success'];
    }

    public function add_rule()
    {
        $rules_rep = $this->get_cache_ruleset();
        $rules = !empty($rules_rep['result']['rules']) ? $rules_rep['result']['rules'] : false;
        $rule_found = false;

        if (!empty($rules)) {
            foreach ($rules as $rule) {
                // Cloudflare stores description and enabled on the rule object,
                // not inside action_parameters.
                if (isset($rule['description']) && $rule['description'] === 'BerqWP cache rules') {
                    $rule_found = true;
                    break;
                }
            }
        }

        if (!$rule_found) {
            $this->update_cache_rules();
        }
    }

    public function get_cache_ruleset()
    {
        $endpoint = "zones/{$this->zone_id}/rulesets/phases/http_request_cache_settings/entrypoint";
        return $this->make_request($endpoint, 'GET');
    }

    public function delete_rule_by_description($description) {
        // Step 1: Get the ruleset from Cloudflare
        $response = $this->get_cache_ruleset();
    
        // Handle API errors
        if (!isset($response['success']) || !$response['success']) {
            return [
                'success' => false,
                'message' => 'Failed to fetch ruleset: ' . ($response['errors'][0]['message'] ?? 'Unknown error'),
            ];
        }
    
        // Extract the ruleset and its rules
        $ruleset = $response['result'] ?? [];
        $rules = $ruleset['rules'] ?? [];
    
        // Step 2: Find and remove the rule by description
        $updatedRules = [];
        $found = false;
    
        foreach ($rules as $rule) {
            if (isset($rule['description']) && $rule['description'] === $description) {
                $found = true;
            } else {
                $updatedRules[] = $rule; // Keep rules that don't match
            }
        }
    
        if (!$found) {
            return [
                'success' => false,
                'message' => "No rule found with description: {$description}",
            ];
        }
    
        // Step 3: Send only the rules array back to Cloudflare.
        // Sending read-only fields (id, version, kind, phase) is non-idiomatic and fragile.
        $update_endpoint = "zones/{$this->zone_id}/rulesets/{$ruleset['id']}";
        $update_response = $this->make_request($update_endpoint, 'PUT', ['rules' => $updatedRules]);
    
        // Step 5: Return result
        if (isset($update_response['success']) && $update_response['success']) {
            return [
                'success' => true,
                'message' => 'Rule deleted successfully.',
            ];
        } else {
            return [
                'success' => false,
                'message' => 'Failed to update ruleset: ' . 
                    implode(' ', array_column($update_response['errors'] ?? [], 'message')),
            ];
        }
    }
    
    public function purge_all_cache() {
        $endpoint = "zones/{$this->zone_id}/purge_cache";
        $response = $this->make_request($endpoint, 'POST', [
            'purge_everything' => true
        ]);
        
        if (is_array($response) && isset($response['success']) && $response['success']) {
            return [
                'success' => true,
                'message' => 'All cache purged successfully.',
            ];
        }

        $errors = is_array($response) && isset($response['errors'])
            ? implode(' ', array_column($response['errors'], 'message'))
            : 'Unknown error';

        return [
            'success' => false,
            'message' => 'Failed to purge cache: ' . $errors,
        ];
    }

    /**
     * Purges what Cloudflare cached with these cache tags, whatever its cache key. Up to 100 tags.
     */
    public function purge_tags($tags) {
        $response = $this->make_request("zones/{$this->zone_id}/purge_cache", 'POST', ['tags' => array_values($tags)]);

        if (!empty($response['success'])) {
            return ['success' => true];
        }

        $errors = is_array($response) && isset($response['errors'])
            ? implode(' ', array_column($response['errors'], 'message'))
            : 'Unknown error';

        return ['success' => false, 'message' => 'Failed to purge tags: ' . $errors];
    }

    // Purges one URL or a list of up to 30
    public function flush_url($urls) {
        $endpoint = "zones/{$this->zone_id}/purge_cache";
        $response = $this->make_request($endpoint, 'POST', [
            'files' => array_values((array) $urls)
        ]);

        if (is_array($response) && isset($response['success']) && $response['success']) {
            return ['success' => true];
        }

        $errors = is_array($response) && isset($response['errors'])
            ? implode(' ', array_column($response['errors'], 'message'))
            : 'Unknown error';

        return [
            'success' => false,
            'message' => 'Failed to purge URL: ' . $errors,
        ];
    }

    public function update_cache_rules()
    {
        $endpoint = "zones/{$this->zone_id}/rulesets/phases/http_request_cache_settings/entrypoint";

        // GET existing rules so we don't wipe other CF cache rules in the zone.
        $existing = $this->get_cache_ruleset();
        $existing_rules = !empty($existing['result']['rules']) ? $existing['result']['rules'] : [];

        // Remove any old BerqWP rule, keep everything else.
        $merged = [];
        foreach ($existing_rules as $rule) {
            if (!isset($rule['description']) || $rule['description'] !== self::RULE) {
                $merged[] = $rule;
            }
        }

        $merged[] = self::rule();

        $response = $this->make_request($endpoint, 'PUT', ['rules' => $merged]);

        if (is_array($response) && isset($response['success']) && $response['success']) {
            // Connecting, reactivating and the sync all write the rule here
            update_option(self::VERSION_OPTION, self::RULE_VERSION, false);

            return [
                'success' => true,
                'message' => 'Cache rules updated successfully'
            ];
        }

        return [
            'success' => false,
            'message' => is_array($response) && isset($response['errors']) ? json_encode($response['errors']) : 'Unknown error occurred'
        ];
    }

    private function make_request($endpoint, $method = 'GET', $data = null)
    {
        $url = $this->api_url . $endpoint;

        $args = [
            'method' => $method,
            // An API token, or the older global API key with the account email
            'headers' => empty($this->api_email) ? [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $this->api_key,
            ] : [
                'Content-Type' => 'application/json',
                'X-Auth-Email' => $this->api_email,
                'X-Auth-Key' => $this->api_key
            ],
            'timeout' => 30
        ];

        if ($data !== null) {
            $args['body'] = json_encode($data);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'errors' => [['message' => $response->get_error_message()]]
            ];
        }

        $body = wp_remote_retrieve_body($response);
        return json_decode($body, true);
    }
}
