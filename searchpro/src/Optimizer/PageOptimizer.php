<?php

namespace BerqWP\Optimizer;

if (!defined('ABSPATH')) exit;

use BerqWP\Dependencies\voku\helper\HtmlDomParser;
use BerqWP\Integration\Rules;

class PageOptimizer {
    // Plugin, theme and service specific rules come from src/Integrations, see Rules.php

    public $page_slug = null;
    public $page_url = null;
    public $settings = null;
    public $early_head_html = '';

    // Marks the lazy iframe wrappers this optimizer made. The script only restores wrappers with
    // this key, so a berqwp-lazy-youtube div typed into a post can't put its own HTML in the page.
    public $iframe_key = '';

    // How far this request's page got, for the queue log: '' (never started), 'started',
    // 'empty' (the buffer was empty) or 'done' (it was optimized)
    public static $buffer_state = '';

    // Is the buffer from open_outer_buffer() open, and the optimizer it hands the page to
    private static $outer = false;
    private static $current = null;

    /**
     * @param array|null $settings The optimization settings. Loaded from WordPress when not given,
     *                             tests pass their own.
     */
    function __construct($settings = null) {

        $this->settings = $settings ?? berqwp_get_page_params(home_url());
        $this->iframe_key = 'k' . bin2hex(random_bytes(8));

        add_filter('berqwp_photon_before_closing_body', [$this, 'img_lazy_load_js']);
        add_filter('berqwp_photon_before_closing_body', [$this, 'video_lazy_load_js']);
        add_filter('berqwp_photon_before_closing_body', [$this, 'iframe_lazy_load_js']);
        add_filter('berqwp_photon_before_closing_body', [$this, 'dynamic_js_loading_script']);
        add_filter('berqwp_photon_before_closing_body', [$this, 'prerender_viewport_check']);

    }

    function start_cache() {
        add_action('template_redirect', [$this, 'buffer_start'], 2);
    }

    function set_slug($slug) {
        $this->page_slug = $slug;
    }

    function set_page($page_url) {
        $this->page_url = $page_url;
    }


    /**
     * The response's Content-Type so far, '' when none was set (PHP then sends text/html).
     */
    static function content_type() {
        foreach (headers_list() as $header) {
            if (stripos($header, 'Content-Type:') === 0) {
                return trim(substr($header, 13));
            }
        }

        return '';
    }

    /**
     * On the queue's requests the buffer opens at plugins_loaded, before other plugins open theirs.
     * Buffers end innermost first, so BerqWP gets the page last, after plugins that change the whole
     * page in their own buffer. Opened later, it cached TranslatePress pages before they were
     * translated, in the source language and with its #!trpst# markers in titles.
     * It passes the page through untouched unless buffer_start() picks this page to optimize.
     */
    static function open_outer_buffer() {
        self::$outer = true;
        ob_start(function ($buffer) {
            return self::$current ? self::$current->finish_buffer($buffer) : $buffer;
        });
    }

    function buffer_start() {
        self::$buffer_state = 'started';

        if (self::$outer) {
            self::$current = $this;
            return;
        }

        ob_start([$this, 'finish_buffer']);
    }

    function finish_buffer($buffer) {
        // The queue's request has to stay open until the worker's work after the page is done.
        // With a Content-Length the caller hangs up as soon as it has the bytes, and servers
        // like LiteSpeed then stop PHP before the queue is updated.
        if (isset($_GET[\BerqWP\Queue\Runner::PARAM]) && !headers_sent()) {
            header_remove('Content-Length');
        }

        // Files a plugin sends instead of a page, like a vCard or a PDF, are left as they are
        $type = self::content_type();
        if ($type !== '' && stripos($type, 'text/html') === false) {
            self::$buffer_state = 'not html: ' . $type;
            return $buffer;
        }

        self::$buffer_state = $buffer === '' ? 'empty' : 'done';

        // An error inside an output buffer is fatal and would also stop the queue's shutdown work,
        // so a failed optimization serves the original page instead
        try {
            return $this->buffer_end($buffer);
        } catch (\Throwable $e) {
            global $berq_log;
            $berq_log->error("Optimization failed for {$this->page_url}: {$e->getMessage()}");
            return $buffer;
        }
    }

    /**
     * Chrome DevTools' device mode isn't applied to pages prerendered before switching to it.
     * Hover a link, switch to mobile view and click, and the page opens laid out for desktop.
     * When the width changes, the speculation rules are removed, which makes Chrome drop
     * those prerenders, and added back a moment later. The next hover prerenders at the new size.
     */
    function prerender_viewport_check($script) {

        if (!empty($this->settings['prerender_link'])) {
            $script .= "
            <script id='berqwp-prerender-check'>
            (function () {
                var width = innerWidth;
                var rules = [];
                var timer;

                addEventListener('resize', function () {
                    if (innerWidth === width) {
                        return;
                    }
                    width = innerWidth;

                    // Removing them is what drops the prerenders, added right back they'd be kept
                    document.querySelectorAll('script[type=speculationrules]').forEach(function (script) {
                        rules.push(script.textContent);
                        script.remove();
                    });

                    clearTimeout(timer);
                    timer = setTimeout(function () {
                        rules.forEach(function (text) {
                            var script = document.createElement('script');
                            script.type = 'speculationrules';
                            script.textContent = text;
                            document.head.appendChild(script);
                        });
                        rules = [];
                    }, 300);
                });
            })();
            </script>";
        }

        return $script;
    }

    function video_lazy_load_js($script) {

        if ($this->settings['lazy_load_videos']) {

            $script .= "
            <script async>
            (function(){
                // window.addEventListener('load', function() {
                window.addEventListener('DOMContentLoaded', function() {
                    // Function to load video and its sources
                    function loadLazyVideo(video) {
                        // Set video src from data attribute if exists
                        const videoSrc = video.getAttribute('data-berqwpsrc');
                        if (videoSrc) {
                            video.setAttribute('src', videoSrc);
                        }

                        // Find all <source> tags inside the video and apply their data-berqwpsrc as src
                        const sources = video.querySelectorAll('source');
                        sources.forEach(source => {
                            const sourceSrc = source.getAttribute('data-berqwpsrc');
                            if (sourceSrc) {
                                source.setAttribute('src', sourceSrc);
                            }
                        });

                        // Load the video once the sources have been set
                        video.load();
                    }

                    // Use IntersectionObserver to detect when the video is about to enter the viewport
                    let lazyVideos = [].slice.call(document.querySelectorAll('video.berqwp-lazy-video'));

                    if ('IntersectionObserver' in window) {
                        let lazyVideoObserver = new IntersectionObserver(function(entries, observer) {
                            entries.forEach(function(entry) {
                                if (entry.isIntersecting) {
                                    let video = entry.target;
                                    loadLazyVideo(video);
                                    // Unobserve the video once it's loaded
                                    lazyVideoObserver.unobserve(video);
                                }
                            });
                        });

                        // Observe each lazy video
                        lazyVideos.forEach(function(video) {
                            lazyVideoObserver.observe(video);
                        });
                    } else {
                        // Fallback for browsers that don't support IntersectionObserver
                        lazyVideos.forEach(function(video) {
                            loadLazyVideo(video);
                        });
                    }
                });

            })()
            </script>
            ";
        }

        return $script;
    }

    function iframe_lazy_load_js($script) {

        if ($this->settings['youtube_lazyloading']) {

            $script .= "
            <script defer>
                // document.addEventListener('DOMContentLoaded', function () {

                (function(){

                    // The placeholder has no height, Chrome never counts it as 10% visible.
                    // Threshold 0 fires once it's in view, 200px early so the iframe is ready.
                    var options = {
                        root: null,
                        rootMargin: '200px 0px',
                        threshold: 0
                    };

                    var bwp_iframe_observer = new IntersectionObserver(function (entries, observer) {
                        entries.forEach(function (entry) {
                        if (entry.isIntersecting) {
                            let item = entry.target;
                            let iframe = item.getAttribute('data-embed');

                            let wrapper = document.createElement('div');
                            wrapper.innerHTML = iframe;
                            let iframeElement = wrapper.firstChild;

                            // Insert the iframe next to the item
                            item.insertAdjacentElement('afterend', iframeElement);

                            // Remove the original item
                            item.remove();

                            bwp_iframe_observer.unobserve(item);
                        }
                    });
                }, options);

                    let yt_em = document.querySelectorAll('.berqwp-lazy-youtube[data-berqwp-key={$this->iframe_key}]');
                    yt_em.forEach(function (item) {
                        bwp_iframe_observer.observe(item);
                    });

                })()
                // });
            </script>
            ";
        }

        return $script;
    }

    static function url_to_path($url)
    {

        if (strpos($url, '?') !== false) {
            $url = explode('?', $url)[0];
        }

        if (strpos($url, '#') !== false) {
            $url = explode('#', $url)[0];
        }

        // Handle relative URLs
        if (strpos($url, '//') === 0) {
            return realpath(ABSPATH . ltrim($url, '/'));
        }

        $content_url = content_url();
        $content_dir = WP_CONTENT_DIR;

        if (strpos($url, $content_url) === 0) {
            //  var_dump(realpath(
            //     str_replace($content_url, $content_dir, $url)
            // ));
            return str_replace($content_url, $content_dir, $url);
        }

        // Fallback for site root files
        $site_url = get_site_url('/');

        if (strpos($url, $site_url) === 0) {
            return realpath(
                str_replace($site_url, ABSPATH, $url)
            );
        }

        return false;
    }

    function img_lazy_load_js($script) {

        if ($this->settings['img_lazyloading']) {

            $script .= "
            <script async>
            (function(){

            document.addEventListener('DOMContentLoaded', function () {
                var berq_img_lazy_options = {
                    root: null, // null means the viewport
                    rootMargin: '200px',
                    threshold: 0
                };

                var img_observer = new IntersectionObserver(function (entries, observer) {
                    entries.forEach(function (entry) {
                        if (entry.isIntersecting) {
                            let img = entry.target;
                            let imgSrc = img.getAttribute('data-berqwpsrc');
                            let imgSrcset = img.getAttribute('data-berqwp-srcset');

                            // Set the actual image source from data-berqwpsrc
                            if (imgSrc !== null) {
                                img.src = imgSrc;
                            }

                            if (imgSrcset !== null) {
                                img.srcset = imgSrcset;
                            }

                            if (img.getAttribute('data-srcset') !== null) {
                                img.srcset = img.getAttribute('data-srcset');
                            }

                            // You might want to remove the data-src attribute after loading
                            img.removeAttribute('data-berqwpsrc');
                            img.removeAttribute('data-berqwp-srcset');

                            img_observer.unobserve(img);
                        }
                    });
                }, berq_img_lazy_options);

                function berqwp_lazyload_images() {
                    let lazyImages = document.querySelectorAll('img[data-berqwpsrc]');
                    lazy_img_int = 1000;

                    lazyImages.forEach(function (img) {
                        img_observer.observe(img);
                    });
                }

                function berqwp_lazyload_source() {
                    let lazyImages = document.querySelectorAll('source[data-berqwp-srcset]');
                    lazy_img_int = 1000;

                    lazyImages.forEach(function (img) {
                        img_observer.observe(img);
                    });
                }

                berqwp_lazyload_images();
                setInterval(berqwp_lazyload_images, 1000);
                setInterval(berqwp_lazyload_source, 1000);

                // Background images from style attributes, see lazy_load_backgrounds()
                var bg_observer = new IntersectionObserver(function (entries) {
                    entries.forEach(function (entry) {
                        if (!entry.isIntersecting) {
                            return;
                        }
                        var element = entry.target;
                        element.style.backgroundImage = 'url(\"' + element.getAttribute('data-berqwpbg') + '\")';
                        element.removeAttribute('data-berqwpbg');
                        element.classList.remove('lazy-berqwpbg');
                        bg_observer.unobserve(element);
                    });
                }, berq_img_lazy_options);

                function berqwp_lazyload_backgrounds() {
                    document.querySelectorAll('[data-berqwpbg]').forEach(function (element) {
                        bg_observer.observe(element);
                    });
                }

                berqwp_lazyload_backgrounds();
                setInterval(berqwp_lazyload_backgrounds, 1000);

            });

            })()
            </script>
            ";
        }

        return $script;
    }

    function dynamic_js_loading_script($script) {

        if ($this->settings['js_optimization'] == 'asynchronous' || $this->settings['js_optimization'] == 'delay') {

            $script .= "
            <script id='berqwp-preloader' defer>
            class berqwpPreloader {
                jobId = 0;
                pending = new Map();

                _preloadAssets(assets, asType) {
                    const seen = new Set();
                    const unique = assets.filter(({ url }) => {
                        if (seen.has(url)) return false;
                        seen.add(url);
                        return true;
                    });

                    const id = ++this.jobId;

                    return new Promise((resolve) => {
                        if (unique.length === 0) {
                            console.log('[berqwp] empty — resolving immediately');  // Is it bailing here?
                            resolve({ status: 'done', failed: [] });
                            return;
                        }

                        this.pending.set(id, resolve);

                        let completed = 0;
                        const failed = [];

                        const onSettle = () => {
                            completed++;
                            if (completed === unique.length) {
                                this.pending.delete(id);
                                resolve({ status: 'done', failed });
                            }
                        };

                        unique.forEach(({ url, crossOrigin }) => {
                            const alreadyPreloaded = document.querySelector(`link[rel=\"preload\"][as=\"\${asType}\"][href=\"\${url}\"]`);
                            const alreadyScript    = asType === 'script' && document.querySelector(`script[src=\"\${url}\"]:not([type=\"text/bwp-script\"])`);
                            const alreadyStyle     = asType === 'style'  && document.querySelector(`link[rel=\"stylesheet\"][href=\"\${url}\"]`);

                            if (alreadyPreloaded || alreadyScript || alreadyStyle) {
                                return onSettle();
                            }

                            const link = document.createElement('link');
                            link.rel  = 'preload';
                            link.as   = asType;
                            link.href = url;

                            if (crossOrigin) {
                                link.crossOrigin = crossOrigin;
                            }

                            link.onload  = () => {
                                console.log('[berqwp] preloaded:', url);  // Is onload firing?
                                onSettle();
                            };
                            link.onerror = () => {
                                console.warn('[berqwp] failed:', url);    // Or is it erroring?
                                failed.push(url);
                                onSettle();
                            };

                            document.head.appendChild(link);
                        });
                    });
                }

                preload(assets) {
                    const normalized = assets.map(a =>
                        typeof a === 'string' ? { url: a, crossOrigin: null } : a
                    );
                    return this._preloadAssets(normalized, 'script');
                }

                preloadScripts() {
                    const elements = [...document.querySelectorAll('script[type=\"text/bwp-script\"]')];
                    const assets = elements
                        .filter(el => el.getAttribute('src'))
                        .map(el => ({
                            url: el.getAttribute('src'),
                            crossOrigin: el.getAttribute('crossorigin') || null
                        }));

                    return this._preloadAssets(assets, 'script');
                }

                preloadStyles() {
                    const elements = [...document.querySelectorAll('link[data-berqwp-style-href]')];
                    const assets = elements
                        .filter(el => el.getAttribute('data-berqwp-style-href'))
                        .map(el => ({
                            url: el.getAttribute('data-berqwp-style-href'),
                            crossOrigin: el.getAttribute('crossorigin') || null
                        }));

                    return this._preloadAssets(assets, 'style');
                }

            }

            (function() {
                window.bwpPreloader = new berqwpPreloader();
            })()
            </script>
            <script defer>
            (function(){
                // Select all inline script tags with type=\"text/bwp-script\"
                const inlineScripts = document.querySelectorAll('script[type=\"text/bwp-script\"]');

                inlineScripts.forEach((script) => {
                    // Get the content of the inline script
                    const scriptContent = script.innerHTML;

                    if (!scriptContent) {
                        return;
                    }

                    if (script.getAttribute('data-type') == 'module') {
                        return;
                    }

                    // Create a Blob from the script content
                    const blob = new Blob([scriptContent], { type: 'application/javascript' });

                    // Create a URL for the Blob
                    const scriptURL = URL.createObjectURL(blob);

                    // Create a new external script tag
                    const newScript = document.createElement('script');
                    newScript.src = scriptURL;
                    newScript.type = 'text/bwp-script';  // Or 'text/bwp-script', but 'application/javascript' is more typical for JS
                    newScript.setAttribute('data-type', script.getAttribute('data-type'));

                    // Copy other attributes if necessary
                    Array.from(script.attributes).forEach(function(attr) {
                        if (attr.name !== 'type' && attr.name !== 'src') {
                            newScript.setAttribute(attr.name, attr.value);
                        }
                    });

                    // Replace the original inline script with the new external script tag
                    script.parentNode.replaceChild(newScript, script);
                });

            })();

            </script>
            ";

            $script .= <<<HTML
            <script data-mode='5'>
                function berqwpLoadJs() {

                    (function () {
                        'use strict';
                        const VERSION = '3.0';
                        let activated = false;
                        const pendingScripts = new Map();
                        let completedCount = 0;
                        let scriptQueue = [];
                        let currentlyLoading = null;

                        // Custom Event System
                        const createTrackerEvent = (name, detail = {}) =>
                            new CustomEvent(`bwp:\${name}`, {
                                detail: {
                                    version: VERSION,
                                    timestamp: performance.now(),
                                    ...detail
                                }
                            });

                        // Lifecycle listener capture:
                        // While a script is loading (_capturing=true), any addEventListener call
                        // for readystatechange/DOMContentLoaded/load is queued instead of registered
                        // natively. After all scripts finish, those listeners are replayed directly
                        // (listener.call(target, event)) so they fire exactly once in the right order.
                        const _captureEvents = ['readystatechange', 'DOMContentLoaded', 'load'];
                        const _captured = { readystatechange: [], DOMContentLoaded: [], load: [] };
                        let _capturing = false;
                        let _jqHeld = false;
                        const _origAddEventListener = EventTarget.prototype.addEventListener;
                        EventTarget.prototype.addEventListener = function(type, listener, options) {
                            if (_capturing && _captureEvents.includes(type) && typeof listener === 'function') {
                                _captured[type].push({ target: this, listener, options });
                                return;
                            }
                            _origAddEventListener.call(this, type, listener, options);
                        };

                        // Expose replay so the outer berqwp_after_delay_js_loaded handler can call it.
                        window._bwpReplayLifecycle = function() {
                            if (typeof jQuery !== 'undefined' && _jqHeld && typeof jQuery.holdReady !== 'undefined') {
                                jQuery.holdReady(false);
                            }
                            _captureEvents.forEach(function(eventName) {
                                _captured[eventName].forEach(function(entry) {
                                    try {
                                        entry.listener.call(entry.target, new Event(eventName, { bubbles: true, cancelable: true }));
                                    } catch(e) {}
                                });
                                _captured[eventName].length = 0;
                            });

                            setTimeout(function() {
                                document.querySelectorAll(':not(script)[src]').forEach(function(el) {
                                    el.dispatchEvent(new Event('load', { bubbles: false }));
                                });
                            }, 0);
                        };

                        // Activation System
                        function activate() {
                            if (activated) return;
                            activated = true;
                            document.dispatchEvent(createTrackerEvent('activation'));

                            // Remove listeners
                            ['mousemove', 'click', 'scroll', 'keydown'].forEach(evt => {
                                window.removeEventListener(evt, activate, true);
                            });

                            processScripts();
                            setupObserver();
                        }

                        function processScripts() {
                            const scripts = Array.from(document.querySelectorAll('script[type="text/bwp-script"]:not([data-earlyberqwp])'));
                            scriptQueue = scripts.map(script => ({ script, processed: false }));
                            loadNextScript();
                        }

                        function loadNextScript() {
                            if (currentlyLoading) return;
                            const nextItem = scriptQueue.find(item => !item.processed);
                            if (!nextItem) return;
                            currentlyLoading = nextItem.script;
                            convertScript(nextItem.script);
                        }

                        function setupObserver() {
                            new MutationObserver(mutations => {
                                mutations.forEach(mutation => {
                                    mutation.addedNodes.forEach(node => {
                                        if (node.tagName === 'SCRIPT' && node.type === 'text/bwp-script') {
                                            scriptQueue.push({ script: node, processed: false });
                                            if (!currentlyLoading) loadNextScript();
                                        }
                                    });
                                });
                            }).observe(document, { childList: true, subtree: true });
                        }

                        // Script Conversion
                        function convertScript(original) {
                            if (original.dataset.processed) return;
                            original.dataset.processed = 'true';

                            const script = document.createElement('script');
                            const attrs = Array.from(original.attributes).filter(a => a.name !== 'type');
                            const id = `script-\${performance.now()}-\${Math.random().toString(36).slice(2)}`;

                            script.type = original.getAttribute('data-type');
                            try {
                                attrs.forEach(attr => script.setAttribute(attr.name, attr.value));
                            } catch (e) {
                            }
                            if (original.textContent) script.textContent = original.textContent;

                            pendingScripts.set(id, {
                                element: script,
                                src: script.src,
                                isExternal: !!script.src
                            });

                            document.dispatchEvent(createTrackerEvent('script-loading', {
                                scriptId: id,
                                element: script
                            }));

                            const onScriptComplete = (success) => {
                                _capturing = false;
                                if (!_jqHeld && typeof jQuery !== 'undefined' && typeof jQuery.holdReady !== 'undefined') {
                                    jQuery.holdReady(true);
                                    _jqHeld = true;
                                }
                                const queueItem = scriptQueue.find(item => item.script === original);
                                if (queueItem) queueItem.processed = true;
                                handleCompletion(id, success);
                                currentlyLoading = null;
                                // if (typeof window._bwpReplayLifecycle === 'function') window._bwpReplayLifecycle();
                                setTimeout(loadNextScript, 0);
                            };

                            _origAddEventListener.call(script, 'load', () => onScriptComplete(true));
                            _origAddEventListener.call(script, 'error', () => onScriptComplete(false));

                            if (script.src) {
                                const observer = new MutationObserver(() => {
                                    if (!document.contains(script)) {
                                        observer.disconnect();
                                        console.log('Script not found. Skipping ', script.src)
                                        onScriptComplete(true);
                                    }
                                });
                                observer.observe(document, { childList: true, subtree: true });

                            }

                            _capturing = true;
                            original.replaceWith(script);

                            if (!script.src && script.textContent) {
                                setTimeout(() => onScriptComplete(true), 0);
                            }

                            if (!script.textContent && !script.src) {
                                setTimeout(() => onScriptComplete(true), 0);
                            }
                        }

                        function handleCompletion(id, success) {
                            const record = pendingScripts.get(id);
                            if (!record) return;

                            pendingScripts.delete(id);
                            completedCount++;

                            document.dispatchEvent(createTrackerEvent('script-complete', {
                                scriptId: id,
                                success,
                                duration: performance.now() - record.element.startTime
                            }));

                            const allQueued = scriptQueue.every(item => item.processed);
                            if (pendingScripts.size === 0 && allQueued) {
                                document.dispatchEvent(createTrackerEvent('scripts-loaded', {
                                    total: completedCount,
                                    failed: 0
                                }));
                            }
                        }

                        document.addEventListener('bwp:scripts-loaded', (e) => {
                            console.log('all scripts loaded')
                            window.dispatchEvent(new Event('berqwp_after_delay_js_loaded'));
                        });

                        // Initialization
                        activate();
                    })();
                }
            </script>
HTML;


            // Starts the JS loader. Asynchronous mode starts right away, BerqWP Premium starts it on user interaction.
            $script .= "
            <script defer>
            var bwp_js_load_method = '" . esc_js($this->settings['js_optimization']) . "';
            var bwp_js_initialized = false;

            function bwp_js_init() {
                if (bwp_js_initialized) {
                    return;
                }
                bwp_js_initialized = true;

                window.bwpPreloader.preloadScripts()
                .then(() => berqwpLoadJs())
                .catch(error => console.error('bwp_js_init failed during preloadJS:', error));
            }

            window.addEventListener('berqwp_after_delay_js_loaded', function () {
                // Replay the load events that scripts registered while they were held back
                if (typeof window._bwpReplayLifecycle === 'function') window._bwpReplayLifecycle();
                window.dispatchEvent(new Event('resize'));
            }, { once: true });

            if (bwp_js_load_method == 'asynchronous') {
                bwp_js_init();
            }
            </script>
            ";
        }

        return $script;
    }

    /**
     * Browsers ignore defer on inline scripts, they would run before the deferred scripts
     * they depend on (e.g. jQuery). Inline code becomes a data: URL so it's deferred too
     * and runs in its original order.
     */
    // The ids WordPress gives a script and its inline parts: wc-cart-js, wc-cart-js-extra (its settings),
    // wc-cart-js-before, wc-cart-js-after and wc-cart-js-translations
    const SCRIPT_ID = '/^(.+)-js(?:-(?:extra|before|after|translations))?$/';
    // The inline CSS WordPress adds to a stylesheet: wc-blocks-inline-css belongs to wc-blocks
    const INLINE_STYLE_ID = '/^(.+)-inline-css$/';

    /**
     * The handle in a script or style id, or null.
     */
    /**
     * Adds the scripts that go with an excluded plugin but can't be told apart from others, like
     * WPForms' settings script, which has no id and no plugin path (js_exclude_with in src/Integrations).
     * An exclude keyword and a plugin's folder match when either contains the other, so both
     * "/plugins/wpforms-lite/" and "wpforms-lite" count.
     */
    static function with_companions($excludes)
    {
        foreach (Rules::get('js_exclude_with') as $folder => $companions) {
            foreach ($excludes as $keyword) {
                if ($keyword !== '' && (strpos($folder, $keyword) !== false || strpos($keyword, $folder) !== false)) {
                    $excludes = array_merge($excludes, $companions);
                    break;
                }
            }
        }

        return array_values(array_unique($excludes));
    }

    static function handle_of($id, $pattern)
    {
        return preg_match($pattern, $id, $m) ? $m[1] : null;
    }

    /**
     * The WordPress handles whose file matches an exclude keyword, from its script or style
     * registry. With $with_deps, also everything they depend on, like jQuery: an excluded
     * script would otherwise run before a dependency that's still delayed.
     *
     * @return array [handle => true]
     */
    static function excluded_handles($registry, $keywords, $with_deps = false)
    {
        $handles = [];

        if (!is_object($registry) || empty($registry->registered)) {
            return $handles;
        }

        foreach ($registry->registered as $handle => $item) {
            $src = (string) ($item->src ?? '');
            if ($src === '') {
                continue;
            }
            foreach ($keywords as $keyword) {
                if ($keyword !== '' && strpos($src, $keyword) !== false) {
                    self::add_handle($registry, $handle, $handles, $with_deps);
                    break;
                }
            }
        }

        return $handles;
    }

    private static function add_handle($registry, $handle, &$handles, $with_deps)
    {
        if (isset($handles[$handle])) {
            return;
        }
        $handles[$handle] = true;

        if ($with_deps) {
            foreach ((array) ($registry->registered[$handle]->deps ?? []) as $dep) {
                if (isset($registry->registered[$dep])) {
                    self::add_handle($registry, $dep, $handles, true);
                }
            }
        }
    }

    private function defer_script($element) {
        // Module scripts are deferred by the browser already
        if (!$element->hasAttribute('src') && $element->type !== 'module') {
            $code = $element->innertext;

            if (trim($code) === '') {
                return;
            }

            $element->setAttribute('src', 'data:text/javascript;charset=' . get_bloginfo('charset') . ';base64,' . base64_encode($code));
            $element->innertext = '';
        }

        $element->setAttribute('defer', 'defer');
    }

    function optimize_js($buffer) {
        // Integrations can clean the page first, like removing Cloudflare Rocket Loader
        foreach (Rules::get('js_buffer') as $callback) {
            $buffer = call_user_func($callback, $buffer);
        }
        $dom = HtmlDomParser::str_get_html($buffer);
        $js_excludes = array_map(function ($kw) {
            return sanitize_text_field(trim($kw));
        }, (array) $this->settings['exclude_js']);
        $js_excludes = array_merge(array_filter($js_excludes), Rules::get('js_excludes'), ScriptCompat::excludes($buffer));
        $js_excludes = self::with_companions($js_excludes);

        // BerqWP Premium adds scripts here, e.g. cookie banners when "Preload Cookie Banner" is on
        $js_excludes = apply_filters('berqwp_js_excludes', $js_excludes, $buffer, $this);

        // The WordPress handles those keywords cover, with what they depend on. Their inline
        // settings and code carry the handle in their id, not the plugin's path.
        global $wp_scripts;
        $excluded_handles = self::excluded_handles($wp_scripts, $js_excludes, true);

        foreach ($dom->find('script') as $element) {
            $script_src = $element->src;
            $outerhtml = $element->outertext;

            if (strpos($outerhtml, 'document.write(') !== false) {
                continue;
            }

            // Scripts integrations need left exactly as they are, like Zoho SalesIQ's setup
            foreach (Rules::get('js_leave_alone') as $keyword) {
                if (strpos($outerhtml, $keyword) !== false) {
                    continue 2;
                }
            }

            if (!empty($element->type) && $element->type !== 'text/javascript' && $element->type !== 'application/javascript' && $element->type !== 'module') {
                continue;
            }

            if ($element->hasAttribute('data-berqwp-exclude')) {
                continue;
            }

            // Excluded: a keyword in the tag, or a handle that belongs to an excluded file
            $handle = self::handle_of((string) $element->id, self::SCRIPT_ID);
            $excluded = $handle !== null && isset($excluded_handles[$handle]);
            foreach ($js_excludes as $exclude_kw) {
                if ($excluded || strpos($outerhtml, $exclude_kw) !== false) {
                    $excluded = true;
                    break;
                }
            }

            if ($excluded) {
                $can_defer = true;
                foreach (Rules::get('js_no_defer') as $no_defer_kw) {
                    if (strpos($outerhtml, $no_defer_kw) !== false) {
                        $can_defer = false;
                    }
                }

                // Inline scripts ignore the defer attribute, defer_script() makes them run in
                // order with the deferred files: settings, then the file, then its "after" code
                if ($can_defer && $this->settings['defer_excluded_js'] && !$element->hasAttribute('async')) {
                    $this->defer_script($element);
                }

                continue;
            }

            if ($this->settings['js_optimization'] == 'defer') {

                if (!$element->hasAttribute('async')) {
                    $this->defer_script($element);
                }

                continue;
            }

            // The loader recreates the script, an integrity hash would then block it
            $element->removeAttribute('integrity');

            if (empty($element->type) || $element->type == 'text/javascript') {
                $element->setAttribute('data-type', 'text/javascript');
                $element->type = 'text/bwp-script';
            } else {
                $element->setAttribute('data-type', esc_attr($element->type));
                $element->type = 'text/bwp-script';
            }

        }

        return (string) $dom;
    }

    // background-image in a style attribute. The URL may be quoted, and quoted URLs may contain ")" (image(1).jpg)
    const INLINE_BACKGROUND_PATTERN = '/(?<!-)\bbackground-image\s*:\s*url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)\s]*))\s*\)\s*(?:!important)?\s*;?/i';

    /**
     * Inline background images (style="background-image: url(...)") load when their element
     * comes into view, like images. Same as the BerqWP cloud. Backgrounds needed for the
     * first screen load right away: the ones being preloaded, and elements marked
     * data-berqwp-eager (both done by BerqWP Premium's above the fold detection).
     */
    function lazy_load_backgrounds($buffer) {
        $excludes = array_filter(array_map(function ($kw) {
            return sanitize_text_field(trim($kw));
        }, (array) $this->settings['exclude_img_lazy_load']));

        // Preload tags can be in the page already or still waiting to be added to its head
        preg_match_all('/<link\b[^>]*\brel\s*=\s*["\']?preload\b[^>]*>/i', $buffer . $this->early_head_html, $preload_tags);
        $preloaded = html_entity_decode(implode(' ', $preload_tags[0]), ENT_QUOTES | ENT_HTML5);

        $dom = HtmlDomParser::str_get_html($buffer);

        foreach ($dom->find('[style]') as $element) {
            $style = html_entity_decode($element->getAttribute('style'), ENT_QUOTES | ENT_HTML5);

            if (!preg_match(self::INLINE_BACKGROUND_PATTERN, $style, $m)) {
                continue;
            }

            $url = trim(($m[1] ?? '') . ($m[2] ?? '') . ($m[3] ?? ''));

            if ($url === '' || strpos($url, 'data:') === 0 || $element->hasAttribute('data-berqwp-eager')) {
                continue;
            }

            if (strpos($preloaded, $url) !== false) {
                continue;
            }

            foreach ($excludes as $keyword) {
                if (strpos($element->outertext, $keyword) !== false) {
                    continue 2;
                }
            }

            // The style was decoded to find the URL. The parser writes values as they are,
            // so they're escaped again, or a decoded quote would end the attribute.
            $element->setAttribute('style', esc_attr(trim(str_replace($m[0], '', $style))));
            $element->setAttribute('data-berqwpbg', esc_attr($url));
            $element->setAttribute('class', trim($element->getAttribute('class') . ' lazy-berqwpbg'));
        }

        return (string) $dom;
    }

    function lazy_load_videos($buffer) {
        $dom = HtmlDomParser::str_get_html($buffer);

        foreach ($dom->find('video') as $element) {
            $outerhtml = $element->outertext;
            $parent = $element->parent();

            if (strpos($outerhtml, 'video-js') !== false) {
                continue;
            }

            if (strpos($outerhtml, 'mg_self-hosted-video') !== false) {
                continue;
            }

            if (!empty($element->src)) {
                $original_src = $element->src;
                // $video->attr['data-berqwpsrc'] = $original_src;
                $element->setAttribute('data-berqwpsrc', $original_src);
                $element->removeAttribute('src');
            }

            // Handle each <source> element within the video tag
            foreach ($element->find('source') as $source) {
                if (!empty($source->src)) {
                    $original_src = $source->src;
                    // $source->attr['data-berqwpsrc'] = $original_src;
                    $source->setAttribute('data-berqwpsrc', $original_src);
                    $source->removeAttribute('src');
                }
                unset($source);
            }

            $class = $element->getAttribute('class');
            $class .= ' berqwp-lazy-video';
            $element->setAttribute('class', $class);
            $element->setAttribute('preload', 'none');
            // $element->attr[' preload'] = 'none';
        }

        return (string) $dom;
    }

    /**
     * True when another script loads this image: a theme's or plugin's own lazy loader, a retina
     * swap, or WordPress's Interactivity API (data-wp-bind--src, like the image lightbox). Its src
     * is often only a placeholder, so BerqWP leaves the tag alone. Generic markers here, those of
     * specific plugins and themes come from src/Integrations (Slider Revolution, Smush, Salient...).
     * Premium's image optimization skips the same images.
     */
    static function other_lazy_loader($tag) {
        foreach (array_merge(['data-dbsrc=', 'class="lazyload"', ' data-src=', 'data-retina', 'data-wp-bind--src'], Rules::get('lazyload_skip')) as $keyword) {
            if (strpos($tag, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    function lazy_load_images($buffer) {
        $dom = HtmlDomParser::str_get_html($buffer);
        $image_excludes = $this->settings['exclude_img_lazy_load'];
        $image_excludes = array_map(function ($kw) {
            return sanitize_text_field(trim($kw));
        }, $image_excludes);

        foreach ($dom->find('img') as $element) {

            if (!$element->hasAttribute('src') || empty($element->src)) {
                continue;
            }

            $img_src = $element->src;
            $outerhtml = $element->outertext;
            $img_path = self::url_to_path($img_src);

            // exclude lazy load
            if (!empty($image_excludes)) {
                foreach ($image_excludes as $exclude_kw) {
                    if (strpos($outerhtml, $exclude_kw) !== false) {
                        continue 2;
                    }
                }
            }

            if (strpos($img_src, 'data:') === 0) {
                continue;
            }

            if (strpos($img_src, ';base64,') !== false) {
                continue;
            }

            if (strpos($img_src, '${') !== false) {
                continue;
            }

            if (self::other_lazy_loader($outerhtml)) {
                continue;
            }

            // Marked as needed for the first screen, by WordPress core or BerqWP Premium
            if ($element->loading === 'eager' || $element->fetchpriority === 'high') {
                continue;
            }

            $width = $element->width;
            $height = $element->height;

            if (!empty($img_path) && file_exists($img_path) && !$element->hasAttribute('width') && !$element->hasAttribute('height')) {
                list($width, $height) = getimagesize($img_path);
            }

            $element->removeAttribute('src');
            $element->setAttribute('data-berqwpsrc', $img_src);

            if ($element->hasAttribute('srcset')) {
                $srcset = $element->srcset;
                $element->removeAttribute('srcset');
                $element->setAttribute('data-berqwp-srcset', $srcset);
            }

            if (!empty($width) && !empty($height)) {
                $svg = '<svg width="' . $width . '" height="' . $height . '" xmlns="http://www.w3.org/2000/svg" version="1.1">';
                $svg .= '<rect width="100%" height="100%" fill="none" />';
                $svg .= '</svg>';

                $base64Svg = base64_encode($svg);

                // Create data URI
                $ph_webp_url = 'data:image/svg+xml;base64,' . $base64Svg;
            } else {
                $ph_webp_url = 'data:image/gif;placeholder=MjQxOjM1NQ==-1;base64,R0lGODlhAQABAIABAAAAAP///yH5BAEAAAEALAAAAAABAAEAAAICTAEAOw==';
            }

            $element->setAttribute('src', $ph_webp_url);
            $element->setAttribute('decoding', 'async');

        }

        return (string) $dom;
    }

    /**
     * The HTML parser deletes "</html>" when it appears inside a script, e.g. in a JS string.
     * In JavaScript and JSON "<\/html>" means the same and the parser keeps it.
     */
    private function escape_html_end_in_scripts( $buffer ) {
        return preg_replace_callback( '/(<script\b([^>]*)>)(.*?)(<\/script>)/is', function ( $m ) {
            if ( stripos( $m[3], '</html' ) === false ) {
                return $m[0];
            }

            // Only where "<\/" is equivalent, other types (e.g. HTML templates) are left alone
            if ( preg_match( '/\btype\s*=\s*["\']?([^"\'\s>]+)/i', $m[2], $type )
                && ! preg_match( '#^(text/javascript|application/javascript|module|application/(ld\+)?json)$#i', $type[1] ) ) {
                return $m[0];
            }

            return $m[1] . preg_replace( '#</html#i', '<\/html', $m[3] ) . $m[4];
        }, $buffer );
    }

    private function extract_template_scripts( $buffer ) {
        $placeholders = [];

        $pattern = '/<script(?=[^>]*\btype=["\'](?:text\/template|text\/x-template|text\/x-handlebars-template|text\/x-handlebars|text\/ng-template)["\'])[^>]*>.*?<\/script>/is';

        $result = preg_match_all( $pattern, $buffer, $matches );

        if ( $result === false || $result === 0 ) {
            return [ $buffer, $placeholders ];
        }

        foreach ( $matches[0] as $index => $script_block ) {
            $placeholder                  = '<!--BERQWP_TEMPLATE_' . $index . '-->';
            $placeholders[ $placeholder ] = $script_block;
            $buffer                       = str_replace( $script_block, $placeholder, $buffer );
        }

        return [ $buffer, $placeholders ];
    }

    private function restore_template_scripts( $buffer, $placeholders ) {
        if ( empty( $placeholders ) ) {
            return $buffer;
        }

        foreach ( $placeholders as $placeholder => $original_block ) {
            $buffer = str_replace( $placeholder, $original_block, $buffer );
        }

        return $buffer;
    }

    /**
     * Iframes load when they come into view, like BerqWP Photon did. Each one is swapped for a
     * <div class="berqwp-lazy-youtube"> holding the iframe, and iframe_lazy_load_js() puts it
     * back. With YouTube Embed Posters on, a YouTube iframe shows its thumbnail instead and
     * loads the player on click. Iframes a plugin controls itself (iframe_lazyload_skip) and
     * ones marked data-berqWPexclude are left alone.
     */
    function lazy_load_iframes($buffer) {
        $skip = Rules::get('iframe_lazyload_skip');
        $dom = HtmlDomParser::str_get_html($buffer);

        foreach ($dom->find('iframe') as $element) {
            $tag = $element->outertext;

            if ($element->hasAttribute('data-berqwpexclude') || self::has_any($tag, $skip)) {
                continue;
            }

            // No address of its own, like Gravity Forms' about:blank frame: a script fills it or
            // a form posts into it, so it has to stay in the page
            $src = trim((string) ($element->getAttribute('data-src') ?: $element->getAttribute('src')));
            if ($src === '' || preg_match('/^(about|javascript):/i', $src)) {
                continue;
            }

            if (strpos($tag, 'youtube.com') !== false && !$element->hasAttribute('referrerpolicy')) {
                $element->setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
            }

            if ($this->settings['preload_yt_poster'] && preg_match('/youtube\.com\/embed\/([a-zA-Z0-9_-]+)/', (string) $element->src, $matches)) {
                $videoId = $matches[1];
                $thumbnailUrl = "https://img.youtube.com/vi/{$videoId}/hqdefault.jpg";
                $highresthumbnailUrl = "https://img.youtube.com/vi/{$videoId}/maxresdefault.jpg";

                if (strpos($element->src, 'autoplay=1') !== false && strpos($element->src, 'mute=') === false) {
                    $element->setAttribute('src', $element->src . "&mute=1");
                }

                    // Escaped twice: for the link's href, and because srcdoc is itself an attribute the
                    // browser decodes first. Once would let a quote in the address add attributes.
                    $link = html_entity_decode($element->src, ENT_QUOTES | ENT_HTML5);
                    $link = htmlspecialchars(htmlspecialchars($link, ENT_QUOTES), ENT_QUOTES);

                    // Generate lazy-load HTML content for srcdoc
                    $srcdocContent = <<<HTML
            <style>
                *{padding:0;margin:0;overflow:hidden}
                .play-button {
                    width: 70px;
                    position: absolute;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -50%);
                    cursor: pointer;
                }
            </style>
            <a href='{$link}' style='position: absolute; width: 100%; height: 100%; background: url({$thumbnailUrl}) no-repeat center center; background-size: cover;'>
                <picture>
                    <source srcset='{$highresthumbnailUrl}' media='(min-width: 999px)'>
                    <img src='{$thumbnailUrl}' style='position: absolute; width: 100%; height: 100%;object-fit: cover;'>
                </picture>
                <div class='play-button'>
                <svg height='100%' version='1.1' viewBox='0 0 68 48' width='100%'><path class='ytp-large-play-button-bg' d='M66.52,7.74c-0.78-2.93-2.49-5.41-5.42-6.19C55.79,.13,34,0,34,0S12.21,.13,6.9,1.55 C3.97,2.33,2.27,4.81,1.48,7.74C0.06,13.05,0,24,0,24s0.06,10.95,1.48,16.26c0.78,2.93,2.49,5.41,5.42,6.19 C12.21,47.87,34,48,34,48s21.79-0.13,27.1-1.55c2.93-0.78,4.64-3.26,5.42-6.19C67.94,34.95,68,24,68,24S67.94,13.05,66.52,7.74z' fill='#f00'></path><path d='M 45,24 27,14 27,34' fill='#fff'></path></svg>
                </div>
            </a>
            HTML;

                // The thumbnail is light, so this iframe stays in the page
                $element->setAttribute('srcdoc', $srcdocContent);
                continue;
            }

            // Another lazy loader's marker, BerqWP takes over
            $class = trim(implode(' ', array_diff(explode(' ', (string) $element->getAttribute('class')), ['lazyload'])));
            if ($class === '') {
                $element->removeAttribute('class');
            } else {
                $element->setAttribute('class', $class);
            }

            // Lazy loaders keep the real address in data-src
            if ($element->hasAttribute('data-src')) {
                $element->setAttribute('rm-src', (string) $element->getAttribute('src'));
                $element->setAttribute('src', $element->getAttribute('data-src'));
                $element->removeAttribute('data-src');
            }

            // Not esc_attr(): it leaves an existing &quot; as it is, so a quote inside the iframe's title
            // would come back as a real one and could add an onload (Patchstack report, stored XSS)
            $element->outertext = '<div class="berqwp-lazy-youtube" data-embed="' . htmlspecialchars($element->outertext, ENT_QUOTES, 'UTF-8') . '" data-berqwp-key="' . $this->iframe_key . '"></div>';
        }

        return (string) $dom;
    }

    private static function has_any($text, $needles) {
        foreach ($needles as $needle) {
            if ($needle !== '' && strpos($text, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    function store_cache($buffer) {
        // Define the cache directory
        $cache_directory = bwp_get_cache_dir();
        $url = bwp_canonicalize_page_url($this->page_url);

        // Create the cache directory if it doesn't exist
        if (!file_exists($cache_directory)) {
            mkdir($cache_directory, 0755, true);
        }

        // Gzipped, where the cache drop-in serves it from
        $cache_path = $cache_directory . bwp_build_cache_path($url);
        if (!is_dir($cache_path)) {
            wp_mkdir_p($cache_path);
        }
        // An older copy may still be cached in front of the site, a first one can't be
        $replaced = file_exists($cache_path . '/index.html.gz');
        file_put_contents($cache_path . '/index.html.gz', gzencode($buffer, 9));


        \BerqWP\Cache\PageCache::do_page_action($url, 'berqwp_stored_page_cache', $this->page_slug, $replaced);

        global $berq_log;
        $berq_log->info("Stored cache for $url from PageOptimizer class");
    }

    function preload_stylesheet($buffer) {
        $dom = HtmlDomParser::str_get_html($buffer);

        foreach ($dom->find('link') as $element) {

            if ($element->rel == 'stylesheet'){
                $element->setAttribute('rel', 'preload');
                $element->setAttribute('as', 'style');
                $element->removeAttribute('media');
                // $element->setAttribute('media', 'print');
                // $element->setAttribute('onload', "this.media='all'");
                $element->setAttribute('onload', "this.rel='stylesheet'");
            }

        }

        return (string) $dom;

    }

    /**
     * Text a site prints by mistake inside <head>, like a pasted add_filter() line, makes the HTML
     * parser close <head> and open its own <body> there. It then drops the page's real <body>
     * tag with its classes, and themes like Divi lose their layout. Browsers copy those
     * attributes over. This parses such a page once and does the same, so every later step sees
     * the real <body>. Body tags in <head> do the same, like a tracking <img> pixel pasted into
     * the header (ard-cosmetics.com lost its WooCommerce classes). Clean pages are left as they are.
     */
    static function fix_stray_head_text($html) {
        $start = stripos($html, '<head');
        $end = stripos($html, '</head>');

        if ($start === false || $end === false || !preg_match('/<body\s[^>]*>/i', substr($html, $end), $tag)) {
            return $html;
        }

        // What's left of <head> without the tags that belong there and the elements that hold text, like <title>
        $head = substr($html, $start, $end - $start);
        $head = preg_replace('#<(script|style|title|noscript|template|textarea)\b.*?</\1\s*>|<!--.*?-->#is', '', $head);
        $head = preg_replace('#<(head|meta|link|base)\b[^>]*>#i', '', $head);

        if (trim(html_entity_decode($head)) === '') {
            return $html;
        }

        $parsed = (string) HtmlDomParser::str_get_html($html);

        $bare = stripos($parsed, '<body>');

        return $bare === false ? $parsed : substr_replace($parsed, $tag[0], $bare, strlen('<body>'));
    }

    /**
     * The queue renders each page at its address with ?berqwp_queue=<token>. Plugins that print
     * the current address, like TranslatePress's language switcher, copy the token into links,
     * and those would be cached (ard-cosmetics.com). This takes it out of the page again.
     */
    static function strip_queue_token($html) {
        if (stripos($html, 'berqwp_queue') === false) {
            return $html;
        }

        // "?berqwp_queue=x&a=1" becomes "?a=1". Scripts can write "&" as "\u0026".
        $html = preg_replace('#(\?|%3F)berqwp_queue(?:=|%3D)[A-Za-z0-9]+(?:&amp;|&\#0?38;|&|%26|\\\\u0026)#i', '$1', $html);

        // What's left, "?berqwp_queue=x" and "&berqwp_queue=x", is removed
        return preg_replace('#(?:\?|&amp;|&\#0?38;|&|%3F|%26|\\\\u0026)berqwp_queue(?:=|%3D)[A-Za-z0-9]+#i', '', $html);
    }

    function buffer_end($buffer) {

        // $buffer = file_get_contents('/Users/hamzamairaj/Local Sites/plugin-berqwp/app/public/wp-content/plugins/searchpro/inc/photon/page.html');

        if (empty($buffer)) {
            return $buffer;
        }

        // Plugins that finish the page in their own output buffer, which closes after this one,
        // finish it here first, like Smart Slider adding its scripts
        $buffer = apply_filters('berqwp_page_buffer', $buffer);
        $buffer = self::strip_queue_token( $buffer );

        // Small scripts integrations add at the end of the page, like Astra's mobile header class
        $script = "<script defer>function isMobileDevice() { return /Mobi|Android|iPhone|iPad|iPod|Opera Mini|IEMobile|WPDesktop/i.test(navigator.userAgent); }\n"
            . implode("\n", Rules::get('page_scripts'))
            . "\nwindow.dispatchEvent(new Event('berqwp_js_initialized'));</script>";

        [ $buffer, $template_placeholders ] = $this->extract_template_scripts( $buffer );
        $buffer = $this->escape_html_end_in_scripts( $buffer );
        $buffer = self::fix_stray_head_text( $buffer );

        if ( ! empty( $this->settings['self_host_assets'] ) ) {
            $buffer = SelfHostAssets::process( $buffer, $this->settings['self_host_exclude'] );
        }

        // Runs before lazy loading, so images marked eager here stay eager
        $buffer = apply_filters('berqwp_before_optimize_buffer', $buffer, $this);
        // $buffer = $this->preload_stylesheet($buffer);

        if ($this->settings['img_lazyloading']) {
            $buffer = $this->lazy_load_images($buffer);
            $buffer = $this->lazy_load_backgrounds($buffer);
        }

        if ($this->settings['js_optimization'] == 'auto') {
            // Standard leaves scripts alone, Smart and Blaze defer them, Turbo delays them
            if ($this->settings['opt_mode'] == 'basic') {
                $this->settings['js_optimization'] = 'disable';
            }

            if ($this->settings['opt_mode'] == 'medium') {
                $this->settings['js_optimization'] = 'defer';
            }

            if ($this->settings['opt_mode'] == 'blaze') {
                $this->settings['js_optimization'] = 'defer';
            }

            if ($this->settings['opt_mode'] == 'aggressive') {
                $this->settings['js_optimization'] = 'delay';
            }
        }

        // Loading scripts after user interaction comes with BerqWP Premium
        if ($this->settings['js_optimization'] == 'delay' && !(defined('BERQWP_PREMIUM_VERSION') && \BerqWP\License::is_valid())) {
            $this->settings['js_optimization'] = 'asynchronous';
        }

        if ($this->settings['js_optimization'] !== 'disable') {
            // Checked before optimize_js changes the script tags these look for
            $this->early_head_html .= AnimationCompat::styles($buffer);
            $script .= AnimationCompat::scripts($buffer);

            $buffer = $this->optimize_js($buffer);
        }

        if ($this->settings['lazy_load_videos']) {
            $buffer = $this->lazy_load_videos($buffer);
        }

        if ($this->settings['youtube_lazyloading']) {
            $buffer = $this->lazy_load_iframes($buffer);
        }

        $buffer = apply_filters('berqwp_optimize_buffer', $buffer, $this);

        $buffer = berqwp_earlyHeadHtml($buffer, $this->early_head_html);

        $buffer = $this->restore_template_scripts( $buffer, $template_placeholders );

        $script = apply_filters('berqwp_photon_before_closing_body', $script, $this);
        $buffer = berqwp_appendHtmlToBody($buffer, $script);

        // Right after the last </html>, earlier ones can sit inside scripts or iframes
        // Visitors can see it in the page source, so it uses the white label name. "--" would end the comment early.
        $comment = "\n<!-- This website is optimized using the " . str_replace('--', '', esc_html(berqwp_plugin_name())) . " plugin. @" . time() . " -->";
        $html_end = strripos($buffer, '</html>');
        $buffer = $html_end === false ? rtrim($buffer) . $comment : substr_replace($buffer, $comment, $html_end + strlen('</html>'), 0);

        $buffer = apply_filters( 'berqwp_cache_buffer', $buffer, $this );
        $this->store_cache($buffer);

        return $buffer;
    }
}
