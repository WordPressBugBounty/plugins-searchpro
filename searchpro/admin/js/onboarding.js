/**
 * BerqWP onboarding: Premium or Basic, then the dashboard.
 */
(function () {
    'use strict';

    const root = document.querySelector('.bwp-onb');
    if (!root) {
        return;
    }

    const i18n = JSON.parse(root.dataset.i18n || '{}');
    const steps = { choose: [33, '1'], free: [66, '2'], premium: [66, '2'], done: [100, ''] };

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
    }

    // While the customer is on berqwp.com in the other tab. Reloads when they're back connected,
    // or with an error, the page then shows the next step or the error.
    function waitForConnection() {
        setTimeout(() => {
            request('berqwp_onb_status')
                .then((data) => (data.finished ? window.location.reload() : waitForConnection()))
                .catch(waitForConnection);
        }, 3000);
    }

    // Basic: the email field only shows, and is only needed, when the customer ticks the box
    const optin = root.querySelector('[data-onb-optin]');
    optin.addEventListener('change', () => {
        root.querySelectorAll('[data-onb-email]').forEach((el) => { el.hidden = !optin.checked; });
        root.querySelector('[data-onb-subscribe] input[name="email"]').required = optin.checked;
    });

    // Ticked, the form goes to berqwp.com, which signs them up and sends them back to the last step.
    // Not ticked, nothing leaves the site.
    root.querySelector('[data-onb-subscribe]').addEventListener('submit', (event) => {
        if (!optin.checked) {
            event.preventDefault();
            show('done');
        }
    });

    root.addEventListener('click', (event) => {
        const go = event.target.closest('[data-onb-go]');
        if (go) {
            show(go.dataset.onbGo);
        }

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
