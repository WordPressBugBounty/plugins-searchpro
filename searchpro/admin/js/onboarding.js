/**
 * BerqWP onboarding: the speed test, the results, Basic or Premium, then the dashboard.
 */
(function () {
    'use strict';

    const root = document.querySelector('.bwp-onb');
    if (!root) {
        return;
    }

    const RING = 276.46;
    const i18n = JSON.parse(root.dataset.i18n || '{}');
    const steps = { test: [20, '1'], results: [50, '2'], free: [80, '3'], premium: [80, '3'], done: [100, ''] };
    let results = {};

    function request(action, data) {
        const body = new FormData();
        Object.keys(data || {}).forEach((key) => body.append(key, data[key]));
        body.append('action', action);
        body.append('nonce', root.dataset.nonce);

        return fetch(root.dataset.ajax, { method: 'POST', body, credentials: 'same-origin' })
            .then((response) => response.json())
            .then((json) => {
                if (!json.success) {
                    throw new Error((json.data && json.data.message) || i18n.failed);
                }
                return json.data;
            });
    }

    function show(step) {
        root.querySelectorAll('[data-onb-step]').forEach((el) => { el.hidden = el.dataset.onbStep !== step; });
        window.scrollTo(0, 0);
        root.querySelector('[data-onb-bar]').style.width = steps[step][0] + '%';
        root.querySelector('[data-onb-step-label]').textContent = steps[step][1] ? i18n.step.replace('%s', steps[step][1]) : '';
        if (step === 'test') {
            runTest();
        }
    }

    // Good, needs work and poor, like PageSpeed
    function band(score) {
        return score >= 90 ? 'good' : score >= 50 ? 'average' : 'poor';
    }

    function paint(circle, score) {
        circle.style.strokeDashoffset = (RING * (1 - score / 100)).toFixed(2);
        circle.closest('.bwp-onb-ring').dataset.band = band(score);
    }

    function format(metric, value) {
        if (value === null || value === undefined) {
            return '–';
        }
        if (metric === 'cls') {
            return Number(value).toFixed(2);
        }
        return value >= 1000 ? (value / 1000).toFixed(1) + ' s' : Math.round(value) + ' ms';
    }

    // ---- Step 1 -------------------------------------------------------

    // Mobile PageSpeed straight from Google, with our key. null when the test fails.
    // In the browser, because Cloudflare stops requests to berqwp.com after 100 seconds.
    function pagespeed(url) {
        const api = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?strategy=mobile&category=performance&url='
            + encodeURIComponent(url) + '&key=' + encodeURIComponent(root.dataset.pagespeedKey || '');

        return fetch(api)
            .then((response) => response.json())
            .then((data) => {
                const lighthouse = data.lighthouseResult;
                if (!lighthouse) {
                    return null;
                }
                const metric = (audit) => {
                    const value = (lighthouse.audits[audit] || {}).numericValue;
                    return value === undefined ? null : value;
                };
                return {
                    score: Math.round((lighthouse.categories.performance.score || 0) * 100),
                    lcp: metric('largest-contentful-paint'),
                    tbt: metric('total-blocking-time'),
                    si: metric('speed-index'),
                    cls: metric('cumulative-layout-shift'),
                };
            })
            .catch(() => null);
    }

    /**
     * The Premium score. berqwp.com has the cloud speed test make an optimized copy of the homepage
     * and returns its address, in one request. Then this browser tests the copy on PageSpeed, like
     * the other two. The browser asks berqwp.com directly, because it's behind the Cloudflare
     * browser check, which can stop requests from a web server.
     */
    function premium(home) {
        const body = new FormData();
        body.append('url', home);

        // With the trailing slash: berqwp.com redirects REST addresses without one, and the
        // browser blocks a redirect from another site (CORS)
        return fetch(root.dataset.api + 'onboarding/test/', { method: 'POST', body })
            .then((response) => response.json())
            .then((copy) => (copy.url ? pagespeed(copy.url) : null))
            .catch(() => null);
    }

    let testing = false;

    // All three tests run here in the browser at once, once the homepage is cached
    function runTest() {
        if (testing) {
            return;
        }
        testing = true;

        const order = ['none', 'basic', 'premium'];
        let finished = false;

        function render(warming) {
            order.forEach((key) => {
                const meter = root.querySelector('[data-meter="' + key + '"]');
                const result = results[key];
                const sub = meter.querySelector('.bwp-onb-meter-sub');

                if (result) {
                    meter.className = 'bwp-onb-meter is-done';
                    meter.querySelector('[data-score]').textContent = result.score;
                    paint(meter.querySelector('.bwp-onb-fill'), result.score);
                    sub.textContent = sub.dataset.sub;
                } else if (result === null) {
                    meter.className = 'bwp-onb-meter is-done';
                    meter.querySelector('[data-score]').textContent = '–';
                } else if (!warming) {
                    meter.className = 'bwp-onb-meter is-run';
                    meter.querySelector('[data-score]').textContent = '';
                    sub.textContent = sub.dataset.sub + ' · ' + i18n.testingNow;
                }
            });

            // A failed test is null, so it counts as finished too
            if (!finished && order.every((key) => results[key] !== undefined)) {
                finished = true;
                root.querySelector('[data-onb-pill]').classList.add('is-done');
                root.querySelector('[data-onb-pill-text]').textContent = i18n.testsDone;
                setTimeout(() => {
                    // Not when the customer skipped ahead while the tests were running
                    if (!root.querySelector('[data-onb-step="test"]').hidden) {
                        fillResults();
                        show('results');
                    }
                }, 1200);
            }
        }

        // About 2 minutes to cache the homepage, then the customer can skip the test
        let warmups = 30;
        const workers = {};

        function update(data) {
            if (data.phase === 'warming') {
                render(true);
                // The server couldn't start optimizing the page itself, so this browser does,
                // logged out like a visitor. Once per link, the page is built on that request.
                if (data.worker && !workers[data.worker]) {
                    workers[data.worker] = true;
                    fetch(data.worker, { credentials: 'omit', mode: 'no-cors', cache: 'no-store' }).catch(() => {});
                }
                if (warmups-- <= 0) {
                    fail(data.reason || i18n.notCached);
                    return;
                }
                setTimeout(poll, 4000);
                return;
            }

            // The homepage is cached now, so all three can be tested
            const tests = { none: pagespeed(data.urls.none), basic: pagespeed(data.urls.basic), premium: premium(data.home) };
            Object.keys(tests).forEach((key) => {
                tests[key].then((result) => {
                    results[key] = result;
                    render(false);
                });
            });
            render(false);
        }

        function fail(message) {
            fillResults();
            root.querySelector('[data-onb-error]').hidden = false;
            root.querySelector('[data-onb-error-text]').textContent = message;
            root.querySelector('[data-onb-pill]').hidden = true;
        }

        function poll() {
            request('berqwp_onb_test').then(update).catch((error) => fail(error.message));
        }

        poll();
    }

    // ---- Step 2 -------------------------------------------------------

    function fillResults() {
        ['none', 'basic', 'premium'].forEach((key) => {
            const result = results[key];
            if (!result) {
                return;
            }
            root.querySelector('[data-result-score="' + key + '"]').textContent = result.score;
            paint(root.querySelector('[data-ring="' + key + '"]'), result.score);
            ['lcp', 'tbt', 'si', 'cls'].forEach((metric) => {
                const cell = root.querySelector('[data-metric="' + key + '-' + metric + '"]');
                cell.textContent = format(metric, result[metric]);
            });
        });

        if (results.none && results.premium) {
            const headline = root.querySelector('[data-onb-headline]');
            headline.textContent = headline.dataset.text.replace('%1$s', results.none.score).replace('%2$s', results.premium.score);
        }
    }

    // ---- Steps 3 and 4 ------------------------------------------------

    // While the customer is on berqwp.com in the other tab. Reloads when they're back connected,
    // or with an error, the page then shows the next step or the error.
    function waitForConnection() {
        setTimeout(() => {
            request('berqwp_onb_status')
                .then((data) => (data.finished ? window.location.reload() : waitForConnection()))
                .catch(waitForConnection);
        }, 3000);
    }

    root.addEventListener('click', (event) => {
        const go = event.target.closest('[data-onb-go]');
        if (go) {
            if (go.dataset.onbGo === 'results') {
                fillResults();
            }
            show(go.dataset.onbGo);
        }

        // A real visit to berqwp.com in this tab, the customer comes back connected
        // berqwp.com in a new tab: sign in, choose a plan, connect. This tab waits and moves on
        // once the site is connected. The tab is opened right on the click, a tab opened after
        // waiting for the server counts as a popup and gets blocked.
        const connect = event.target.closest('[data-onb-connect]');
        if (connect) {
            const tab = window.open('', '_blank');
            request('berqwp_onb_connect').then((data) => {
                if (!tab) {
                    // New tabs blocked, so this tab goes instead
                    window.location.href = data.url;
                    return;
                }
                tab.location.href = data.url;
                connect.disabled = true;
                root.querySelector('[data-onb-waiting]').hidden = false;
                waitForConnection();
            }).catch((error) => {
                if (tab) {
                    tab.close();
                }
                window.alert(error.message);
            });
        }

        const finish = event.target.closest('[data-onb-finish]');
        if (finish) {
            event.preventDefault();
            request('berqwp_onb_finish').then(() => { window.location.href = finish.href; });
        }
    });

    show(root.dataset.start);
})();
