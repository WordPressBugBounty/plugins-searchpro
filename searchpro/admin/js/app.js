/**
 * BerqWP settings app. Switches pages without a reload, saves over AJAX and
 * keeps the dashboard numbers live while the queue runs.
 */
(function () {
    'use strict';

    const app = document.querySelector('.bwp-app');
    if (!app) {
        return;
    }

    const i18n = window.berqwpApp || {};
    const form = app.querySelector('.bwp-views');
    const views = {};
    app.querySelectorAll('.bwp-view').forEach((view) => { views[view.dataset.view] = view; });

    let current = null;
    // The first page: Dashboard on a site, Network in the network admin
    const home = Object.keys(views)[0];

    // ---------------------------------------------------------------
    // Server requests
    // ---------------------------------------------------------------

    function request(action, data) {
        const body = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData) && data) {
            Object.keys(data).forEach((key) => {
                [].concat(data[key]).forEach((value) => body.append(Array.isArray(data[key]) ? key + '[]' : key, value));
            });
        }
        body.append('action', action);
        body.append('nonce', app.dataset.nonce);

        return fetch(app.dataset.ajax, { method: 'POST', body, credentials: 'same-origin' })
            .then((response) => response.json())
            .then((json) => {
                if (!json || !json.success) {
                    throw new Error((json && json.data && json.data.message) || i18n.failed);
                }
                return json.data;
            });
    }

    // ---------------------------------------------------------------
    // Toast
    // ---------------------------------------------------------------

    const toast = app.querySelector('.bwp-toast');
    let toastTimer;

    function notify(message, isError, button) {
        toast.textContent = message;
        toast.classList.toggle('is-error', !!isError);

        if (button) {
            const action = document.createElement('button');
            action.type = 'button';
            action.textContent = button.label;
            action.addEventListener('click', button.onClick);
            toast.appendChild(action);
        }

        toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { toast.hidden = true; }, button ? 8000 : 4000);
    }

    // ---------------------------------------------------------------
    // Pages
    // ---------------------------------------------------------------

    function go(name, push) {
        const view = views[name] || views[home];
        name = view.dataset.view;

        Object.values(views).forEach((v) => { v.hidden = v !== view; });

        // A sub page keeps its parent highlighted in the nav
        const section = view.dataset.parent || name;
        app.querySelectorAll('.bwp-nav [data-go]').forEach((link) => {
            if (link.dataset.go === section) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });

        if (push !== false && current !== name) {
            const url = new URL(window.location.href);
            url.searchParams.set('view', name);
            history.pushState({ view: name }, '', url);
        }

        if (current !== null) {
            window.scrollTo({ top: 0 });
        }

        current = name;
        app.dispatchEvent(new CustomEvent('bwp:view', { detail: name }));
    }

    app.addEventListener('click', (event) => {
        const link = event.target.closest('[data-go]');
        if (!link || !app.contains(link)) {
            return;
        }
        event.preventDefault();
        go(link.dataset.go);
    });

    window.addEventListener('popstate', () => {
        go(new URL(window.location.href).searchParams.get('view') || home, false);
    });

    // ---------------------------------------------------------------
    // Saving
    // ---------------------------------------------------------------

    // What's saved, so Cancel can put a sub page back
    function remember(scope) {
        scope.querySelectorAll('input, select, textarea').forEach((field) => {
            if (field.type === 'checkbox' || field.type === 'radio') {
                field.defaultChecked = field.checked;
            } else if (field.tagName === 'SELECT') {
                Array.from(field.options).forEach((option) => { option.defaultSelected = option.selected; });
            } else {
                field.defaultValue = field.value;
            }
        });
    }

    function restore(scope) {
        scope.querySelectorAll('input, select, textarea').forEach((field) => {
            if (field.type === 'checkbox' || field.type === 'radio') {
                field.checked = field.defaultChecked;
            } else if (field.tagName === 'SELECT') {
                Array.from(field.options).forEach((option) => { option.selected = option.defaultSelected; });
            } else if (field.type !== 'search') {
                field.value = field.defaultValue;
            }
        });
        updateCounts();
    }

    // The sandbox preview link shows once sandbox is saved on. Before that ?berqwp shows nothing new.
    function updateSandboxPreview() {
        const link = app.querySelector('[data-sandbox-preview]');
        const sandbox = form.querySelector('[name="berqwp_enable_sandbox"]');
        if (link && sandbox) {
            link.hidden = !sandbox.checked;
        }
    }

    function setBusy(busy) {
        form.querySelectorAll('.bwp-save').forEach((button) => {
            button.disabled = busy;
            button.textContent = busy ? i18n.saving : i18n.save;
        });
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        setBusy(true);

        request('berqwp_save_settings', new FormData(form))
            .then((data) => {
                remember(form);
                updateCounts();
                updateSandboxPreview();

                if (data.flush) {
                    notify(i18n.savedFlush, false, { label: i18n.flush, onClick: () => runAction('flush') });
                } else {
                    notify(data.message);
                }

                if (data.stats) {
                    renderStats(data.stats);
                    poll();
                }

                const view = views[current];
                if (view && view.dataset.parent && current !== 'recent') {
                    go(view.dataset.parent);
                }
            })
            .catch((error) => notify(error.message, true))
            .finally(() => setBusy(false));
    });

    app.addEventListener('click', (event) => {
        if (!event.target.closest('.bwp-cancel')) {
            return;
        }
        const view = views[current];
        restore(view);
        go(view.dataset.parent);
    });

    // ---------------------------------------------------------------
    // List counts like "3 URLs excluded"
    // ---------------------------------------------------------------

    function lineCount(textarea) {
        return textarea ? textarea.value.split(/\r?\n/).filter((line) => line.trim() !== '').length : 0;
    }

    function format(text, ...values) {
        let i = 0;
        return text.replace(/%(\d)\$s|%s/g, (match, n) => values[n ? n - 1 : i++]);
    }

    function updateCounts() {
        app.querySelectorAll('[data-count]').forEach((counter) => {
            const name = counter.dataset.count;
            let count;

            // A sub page counts every list on it, a field name counts that list
            if (views[name]) {
                count = 0;
                views[name].querySelectorAll('textarea').forEach((textarea) => { count += lineCount(textarea); });
                count += views[name].querySelectorAll('[data-sources] input[type="checkbox"]:checked').length;
            } else {
                count = lineCount(form.querySelector('textarea[name="' + name + '"]'));
            }

            let text = counter.dataset.none;
            if (count > 0) {
                text = format(count === 1 ? counter.dataset.one : counter.dataset.many, count.toLocaleString());
            }
            // A Configure link keeps its " · " separator
            counter.textContent = counter.classList.contains('bwp-configure-summary') ? ' · ' + text : text;
        });

        app.querySelectorAll('[data-count-checks]').forEach((counter) => {
            const boxes = app.querySelectorAll('[data-checks="' + counter.dataset.countChecks + '"] input[type="checkbox"]');
            const checked = Array.from(boxes).filter((box) => box.checked).length;
            counter.textContent = format(counter.dataset.text, checked.toLocaleString(), boxes.length.toLocaleString());
        });

        app.querySelectorAll('[data-sources]').forEach(updateSources);
    }

    form.addEventListener('input', updateCounts);

    // A slider shows its number next to it
    form.addEventListener('input', (event) => {
        if (event.target.matches('[data-range-value]')) {
            event.target.parentElement.querySelector('output').textContent = event.target.value;
        }
    });
    form.addEventListener('change', updateCounts);

    // ---------------------------------------------------------------
    // Optimization mode, its description and the settings it sets
    // ---------------------------------------------------------------

    form.addEventListener('change', (event) => {
        const radio = event.target;
        if (radio.name !== 'berq_opt_mode') {
            return;
        }

        const text = app.querySelector('[data-mode-text]');
        if (text) {
            text.textContent = radio.dataset.modeDesc;
        }

        const defaults = JSON.parse(radio.dataset.modeDefaults || '{}');
        Object.keys(defaults).forEach((name) => {
            const field = form.querySelector('input[type="checkbox"][name="' + name + '"]');
            if (field) {
                field.checked = !!defaults[name];
            }
        });
    });

    // ---------------------------------------------------------------
    // Locked Premium settings
    // ---------------------------------------------------------------

    app.addEventListener('click', (event) => {
        const lock = event.target.closest('.bwp-lock, .bwp-lock-trigger');
        if (!lock) {
            return;
        }
        const scope = lock.closest('.bwp-row, .bwp-dash-block');
        const note = scope && scope.querySelector('.bwp-upgrade-note');
        if (note) {
            note.hidden = !note.hidden;
        }
    });

    // ---------------------------------------------------------------
    // Plugin, theme and service picker
    // ---------------------------------------------------------------

    function updateSources(box) {
        const search = box.querySelector('[data-sources-search]').value.trim().toLowerCase();
        const pressed = box.querySelector('[data-sources-filter][aria-pressed="true"]');
        const group = pressed ? pressed.dataset.sourcesFilter : '';
        let shown = 0;

        box.querySelectorAll('.bwp-source').forEach((row) => {
            const match = (!group || row.dataset.group === group) && (!search || row.dataset.name.indexOf(search) !== -1);
            row.hidden = !match;
            shown += match ? 1 : 0;
        });

        box.querySelector('.bwp-sources-empty').hidden = shown > 0;

        const boxes = box.querySelectorAll('.bwp-source input');
        const excluded = Array.from(boxes).filter((input) => input.checked).length;
        const summary = box.querySelector('[data-sources-summary]');
        summary.textContent = format(summary.dataset.text, (boxes.length - excluded).toLocaleString(), excluded.toLocaleString());
    }

    app.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-sources-filter]');
        if (!chip) {
            return;
        }
        chip.parentElement.querySelectorAll('[data-sources-filter]').forEach((c) => c.setAttribute('aria-pressed', String(c === chip)));
        updateSources(chip.closest('[data-sources]'));
    });

    // The search box isn't a setting, Enter must not save
    app.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.type === 'search') {
            event.preventDefault();
        }
    });

    // ---------------------------------------------------------------
    // Cache actions and the dashboard
    // ---------------------------------------------------------------

    const statsBox = app.querySelector('[data-stats]');
    let stats = null;
    let pollTimer;

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function tableRows(container, rows, current) {
        container.textContent = '';

        if (current) {
            rows = [{ path: current, status: 'running', when: i18n.now }].concat(rows.filter((row) => row.path !== current)).slice(0, rows.length || 1);
        }

        if (!rows.length) {
            container.appendChild(el('div', 'bwp-table-empty', i18n.noPages));
            return;
        }

        rows.forEach((row) => {
            const line = el('div', 'bwp-table-row');
            line.setAttribute('role', 'row');

            const path = el('span', 'bwp-path', row.path);
            path.title = row.path;
            path.setAttribute('role', 'cell');

            const state = el('span', 'bwp-state');
            state.setAttribute('role', 'cell');
            const kind = row.status === 'failed' ? 'fail' : row.status === 'running' ? 'run' : 'done';
            state.appendChild(el('span', 'bwp-dot is-' + kind));
            state.appendChild(document.createTextNode(i18n.status[row.status]));
            if (row.reason) {
                state.title = row.reason;
            }

            const when = el('span', '', row.when);
            when.setAttribute('role', 'cell');

            line.append(path, state, when);
            container.appendChild(line);
        });
    }

    function renderStats(data) {
        stats = data;
        if (!statsBox) {
            return;
        }

        const set = (name, value) => { statsBox.querySelector('[data-stat="' + name + '"]').textContent = value; };
        const status = statsBox.querySelector('[data-stat="status"]');
        const done = !data.running;

        status.textContent = '';
        status.classList.toggle('is-done', done);
        status.appendChild(el('span', 'bwp-dot' + (done ? ' is-done' : '')));
        let statusText = i18n.caughtUp;
        if (!done && data.queued === 0 && data.images > 0) {
            statusText = format(i18n.convertingImages, data.images.toLocaleString());
        } else if (!done) {
            statusText = data.per_minute > 0 ? format(i18n.optimizingRate, data.per_minute.toLocaleString()) : i18n.optimizing;
            if (data.images > 0) {
                statusText += ' · ' + format(i18n.imagesLeft, data.images.toLocaleString());
            }
        }
        status.appendChild(document.createTextNode(statusText));

        set('progress', done
            ? (data.optimized > 0 ? format(i18n.allDone, data.optimized.toLocaleString(), data.last) : i18n.nothingYet)
            : format(i18n.progress, data.optimized.toLocaleString(), data.total.toLocaleString()));
        set('percent', data.percent + '%');
        set('optimized', data.optimized.toLocaleString());
        set('queued', data.queued.toLocaleString());
        set('failed', data.failed.toLocaleString());

        const bar = statsBox.querySelector('[data-stat="bar"]');
        bar.style.width = data.percent + '%';
        bar.classList.toggle('is-done', done);
        bar.classList.toggle('is-running', !done);

        statsBox.querySelector('[data-stat="queued"]').classList.toggle('is-zero', data.queued === 0);
        statsBox.querySelector('[data-stat="failed"]').classList.toggle('is-zero', data.failed === 0);
        statsBox.querySelector('[data-stat="failed"]').classList.toggle('is-bad', data.failed > 0);
        statsBox.querySelector('[data-action="retry"]').hidden = data.failed === 0;

        tableRows(app.querySelector('[data-stat="recent"]'), data.recent, data.current);
    }

    function poll() {
        clearTimeout(pollTimer);

        // Only while someone looks at the dashboard and the queue is busy
        if (current !== 'dashboard' || document.hidden || !stats || !stats.running) {
            return;
        }

        pollTimer = setTimeout(() => {
            request('berqwp_app_stats').then(renderStats).catch(() => {}).finally(poll);
        }, 5000);
    }

    function runAction(name, button) {
        const actions = { flush: 'berqwp_app_flush', warmup: 'berqwp_app_warmup', retry: 'berqwp_app_retry' };
        if (button) {
            button.classList.add('is-busy');
        }

        return request(actions[name])
            .then((data) => {
                notify(data.message);
                if (data.stats) {
                    renderStats(data.stats);
                    poll();
                }
            })
            .catch((error) => notify(error.message, true))
            .finally(() => { if (button) { button.classList.remove('is-busy'); } });
    }

    app.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action="flush"], [data-action="warmup"], [data-action="retry"]');
        if (!button || button.classList.contains('is-busy')) {
            return;
        }
        if (button.dataset.action === 'flush' && !window.confirm(i18n.confirmFlush)) {
            return;
        }
        runAction(button.dataset.action, button);
    });

    if (statsBox) {
        renderStats(JSON.parse(statsBox.querySelector('.bwp-initial-stats').textContent));
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && current === 'dashboard') {
            request('berqwp_app_stats').then(renderStats).then(poll).catch(() => {});
        }
    });

    // ---------------------------------------------------------------
    // Recently optimized, every page
    // ---------------------------------------------------------------

    const recent = { page: 1, search: '', timer: null };

    function loadRecent() {
        const view = views.recent;
        if (!view) {
            return;
        }

        request('berqwp_app_recent', { page: recent.page, search: recent.search }).then((data) => {
            tableRows(view.querySelector('[data-recent-rows]'), data.rows);
            if (!data.rows.length && recent.search) {
                view.querySelector('.bwp-table-empty').textContent = format(i18n.noMatch, recent.search);
            }

            const first = (data.page - 1) * data.per_page + 1;
            view.querySelector('[data-recent-range]').textContent = data.total
                ? format(i18n.range, first.toLocaleString(), (first + data.rows.length - 1).toLocaleString(), data.total.toLocaleString())
                : '';

            const pages = Math.max(1, Math.ceil(data.total / data.per_page));
            const buttons = view.querySelector('[data-recent-pages]');
            buttons.textContent = '';

            const add = (label, page, attrs) => {
                const button = el('button', '', label);
                button.type = 'button';
                button.disabled = !!attrs.disabled;
                if (attrs.current) {
                    button.setAttribute('aria-current', 'page');
                }
                if (attrs.label) {
                    button.setAttribute('aria-label', attrs.label);
                }
                button.addEventListener('click', () => { recent.page = page; loadRecent(); });
                buttons.appendChild(button);
            };

            let numbers = [];
            if (pages <= 5) {
                for (let p = 1; p <= pages; p++) { numbers.push(p); }
            } else if (data.page <= 3) {
                numbers = [1, 2, 3, 4, 0, pages];
            } else if (data.page >= pages - 2) {
                numbers = [1, 0, pages - 3, pages - 2, pages - 1, pages];
            } else {
                numbers = [1, 0, data.page - 1, data.page, data.page + 1, 0, pages];
            }

            add('‹', data.page - 1, { disabled: data.page === 1, label: i18n.previous });
            numbers.forEach((p) => {
                if (p === 0) {
                    buttons.appendChild(el('span', 'bwp-gap', '…'));
                } else {
                    add(String(p), p, { current: p === data.page });
                }
            });
            add('›', data.page + 1, { disabled: data.page === pages, label: i18n.next });
        }).catch((error) => notify(error.message, true));
    }

    if (views.recent) {
        views.recent.querySelector('[data-recent-search]').addEventListener('input', (event) => {
            clearTimeout(recent.timer);
            recent.timer = setTimeout(() => {
                recent.search = event.target.value.trim();
                recent.page = 1;
                loadRecent();
            }, 250);
        });
    }

    // ---------------------------------------------------------------
    // Database
    // ---------------------------------------------------------------

    const db = app.querySelector('[data-db]');

    function dbData() {
        return {
            limit: form.querySelector('[name="berqwp_db_revision_limit"]').value,
            tasks: Array.from(db.querySelectorAll('[name="berqwp_db_scheduled_tasks[]"]:checked')).map((box) => box.value)
        };
    }

    function renderDb(counts) {
        let items = 0;
        db.querySelectorAll('[data-db-count]').forEach((cell) => {
            const task = cell.dataset.dbCount;
            const count = counts[task] || 0;
            cell.textContent = task === 'optimize_tables' ? format(cell.dataset.tables, count.toLocaleString()) : count.toLocaleString();
            cell.classList.toggle('is-zero', task === 'optimize_tables' || count === 0);

            const box = db.querySelector('[value="' + task + '"]');
            if (task !== 'optimize_tables' && box && box.checked) {
                items += count;
            }
        });

        const summary = db.querySelector('[data-db-summary]');
        summary.textContent = (items > 0 ? format(summary.dataset.items, items.toLocaleString()) : summary.dataset.clean) + ' · ' + summary.dataset.last;
        db.counts = counts;
    }

    function loadDb() {
        request('berqwp_app_db_counts', { limit: dbData().limit }).then((data) => renderDb(data.counts)).catch(() => {});
    }

    if (db) {
        db.addEventListener('change', (event) => {
            if (event.target.name === 'berqwp_db_revision_limit') {
                loadDb();
            } else if (db.counts) {
                renderDb(db.counts);
            }
        });

        app.addEventListener('click', (event) => {
            const button = event.target.closest('[data-action="db-clean"]');
            if (!button || button.classList.contains('is-busy')) {
                return;
            }
            const data = dbData();
            if (!data.tasks.length) {
                notify(i18n.pickSomething, true);
                return;
            }
            button.classList.add('is-busy');
            button.textContent = i18n.cleaning;

            request('berqwp_app_db_clean', data).then((result) => {
                db.querySelector('[data-db-summary]').dataset.last = i18n.lastRunNow;
                renderDb(result.counts);
                notify(result.message);
            }).catch((error) => notify(error.message, true)).finally(() => {
                button.classList.remove('is-busy');
                button.textContent = i18n.cleanNow;
            });
        });
    }

    // ---------------------------------------------------------------
    // Cloudflare and License buttons
    // ---------------------------------------------------------------

    // Sends the action, shows its message, reloads the page when the answer asks for it
    function act(action, data, button) {
        if (button) {
            button.classList.add('is-busy');
        }

        return request(action, data)
            .then((result) => {
                notify(result.message);
                if (result.reload) {
                    window.location.reload();
                }
            })
            .catch((error) => notify(error.message, true))
            .finally(() => { if (button) { button.classList.remove('is-busy'); } });
    }

    app.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action^="cf-"]');
        if (!button || button.classList.contains('is-busy')) {
            return;
        }

        if (button.dataset.action === 'cf-connect') {
            const token = app.querySelector('[data-cf-token]').value.trim();
            if (!token) {
                notify(i18n.cfToken, true);
                return;
            }
            act('berqwp_app_cf_connect', { token }, button);
        }
        if (button.dataset.action === 'cf-purge') {
            act('berqwp_app_cf_purge', {}, button);
        }
        if (button.dataset.action === 'cf-disconnect' && window.confirm(i18n.cfDisconnect)) {
            act('berqwp_app_cf_disconnect', {}, button);
        }
    });

    // License: activate a key or free this site's slot, the page reloads after
    app.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action^="license-"]');
        if (!button || button.classList.contains('is-busy')) {
            return;
        }

        if (button.dataset.action === 'license-activate') {
            const key = app.querySelector('[data-license-key]').value.trim();
            if (!key) {
                notify(i18n.licenseKey, true);
                return;
            }
            act('berqwp_app_license_activate', { key }, button);
        }
        if (button.dataset.action === 'license-deactivate' && window.confirm(button.dataset.confirm)) {
            act('berqwp_app_license_deactivate', {}, button);
        }
        if (button.dataset.action === 'license-refresh') {
            act('berqwp_app_license_refresh', {}, button);
        }
        if (button.dataset.action === 'license-page-cdn-disconnect' && window.confirm(button.dataset.confirm)) {
            act('berqwp_app_page_cdn_disconnect', {}, button);
        }

        // The customer goes to berqwp.com in this tab and comes back connected. A real
        // visit, so the Cloudflare browser check on berqwp.com lets them through.
        if (button.dataset.action === 'license-connect') {
            request('berqwp_onb_connect', { view: 'license' })
                .then((data) => { window.location.href = data.url; })
                .catch((error) => notify(error.message, true));
        }
    });

    app.addEventListener('change', (event) => {
        if (event.target.matches('[data-cf-zone]')) {
            act('berqwp_app_cf_connect', { zone: event.target.value });
        }
    });

    // ---------------------------------------------------------------
    // Network admin
    // ---------------------------------------------------------------

    app.addEventListener('change', (event) => {
        const field = event.target;

        if (field.name === 'berqwp_network_mode') {
            request('berqwp_network_mode', { mode: field.value })
                .then((result) => {
                    notify(result.message);
                    app.querySelectorAll('[name="berqwp_network_mode"]').forEach((radio) => { radio.defaultChecked = radio.checked; });
                    app.querySelector('.bwp-edit-network').hidden = field.value !== 'shared';
                })
                .catch((error) => {
                    notify(error.message, true);
                    restore(field.closest('.bwp-choices'));
                });
        }

        if (field.dataset.site) {
            field.disabled = true;
            request('berqwp_network_site', { site: field.dataset.site, enabled: field.checked ? 1 : '' })
                .then((result) => {
                    notify(result.message);
                    field.defaultChecked = field.checked;
                    const count = app.querySelector('[data-active-count]');
                    const active = app.querySelectorAll('[data-site]:checked').length;
                    count.textContent = format(count.dataset.text, active.toLocaleString());
                })
                .catch((error) => {
                    notify(error.message, true);
                    field.checked = !field.checked;
                })
                .finally(() => { field.disabled = false; });
        }
    });

    app.addEventListener('input', (event) => {
        if (!event.target.matches('[data-sites-search]')) {
            return;
        }
        const search = event.target.value.trim().toLowerCase();
        let shown = 0;
        app.querySelectorAll('[data-site-row]').forEach((row) => {
            row.hidden = search !== '' && row.dataset.name.indexOf(search) === -1;
            shown += row.hidden ? 0 : 1;
        });
        app.querySelector('[data-sites-empty]').hidden = shown > 0;
    });

    app.addEventListener('click', (event) => {
        const button = event.target.closest('[data-action="network-flush"]');
        if (!button || button.classList.contains('is-busy') || !window.confirm(i18n.confirmFlushAll)) {
            return;
        }
        button.classList.add('is-busy');
        request('berqwp_network_flush')
            .then((result) => notify(result.message))
            .catch((error) => notify(error.message, true))
            .finally(() => button.classList.remove('is-busy'));
    });

    // ---------------------------------------------------------------
    // Start
    // ---------------------------------------------------------------

    app.addEventListener('bwp:view', (event) => {
        if (event.detail === 'dashboard') {
            request('berqwp_app_stats').then(renderStats).then(poll).catch(() => {});
        }
        if (event.detail === 'recent') {
            loadRecent();
        }
        if (event.detail === 'database' && db) {
            loadDb();
        }
    });

    window.addEventListener('beforeunload', (event) => {
        const changed = Array.from(form.querySelectorAll('input, select, textarea')).some((field) => {
            if (field.type === 'search' || field.type === 'hidden' || field.closest('[data-not-saved]')) {
                return false;
            }
            if (field.type === 'checkbox' || field.type === 'radio') {
                return field.checked !== field.defaultChecked;
            }
            if (field.tagName === 'SELECT') {
                return Array.from(field.options).some((option) => option.selected !== option.defaultSelected);
            }
            return field.value !== field.defaultValue;
        });

        if (changed) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    // For BerqWP Premium's own page scripts
    window.berqwpApp = Object.assign(i18n, { request, notify, format, app });

    updateCounts();
    go(new URL(window.location.href).searchParams.get('view') || home, false);
    history.replaceState({ view: current }, '', window.location.href);
})();
