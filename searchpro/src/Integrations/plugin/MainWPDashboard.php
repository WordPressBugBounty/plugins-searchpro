<?php

namespace BerqWP\Integration\Plugin;

if (!defined('ABSPATH')) exit;

/**
 * MainWP, on the Dashboard: a BerqWP page under MainWP › Extensions with every site's cache,
 * queue and license status, buttons and bulk actions, and a BerqWP column in MainWP's Sites
 * table. The managed sites answer through MainWPChild.php. See MAINWP.md.
 *
 * It used to be a plugin of its own, "BerqWP for MainWP". Its hooks only run where MainWP
 * Dashboard is active, so other sites never notice it.
 */
class MainWPDashboard
{
    // Each site's last BerqWP status, by MainWP site id
    const OPTION = 'berqwp_mainwp_sites';
    const NONCE = 'berqwp_mainwp';

    // The commands a site's BerqWP answers, see MainWPChild::ACTIONS
    const ACTIONS = ['status', 'flush', 'warmup', 'retry', 'license_refresh'];

    // BerqWP's main file, which MainWP lists as the extension
    static function file()
    {
        return optifer_PATH . 'berqwp.php';
    }

    function __construct()
    {
        add_filter('mainwp_getextensions', [__CLASS__, 'register']);
        add_action('mainwp_site_synced', [__CLASS__, 'synced'], 10, 2);
        add_action('wp_ajax_berqwp_mainwp_action', [__CLASS__, 'ajax_action']);
        add_filter('mainwp_sitestable_getcolumns', [__CLASS__, 'sites_column']);
        add_filter('mainwp_sitestable_item', [__CLASS__, 'sites_column_item']);
        add_action('mainwp_delete_site', [__CLASS__, 'forget'], 10, 1);
    }

    static function register($extensions)
    {
        $extensions[] = ['plugin' => self::file(), 'callback' => [__CLASS__, 'page']];

        return $extensions;
    }

    // The key MainWP hands extensions, needed for every call to MainWP
    static function key()
    {
        $enabled = apply_filters('mainwp_extension_enabled_check', self::file());

        return is_array($enabled) ? (string) ($enabled['key'] ?? '') : '';
    }

    static function saved()
    {
        $saved = get_option(self::OPTION, []);

        return is_array($saved) ? $saved : [];
    }

    static function save($site_id, $status)
    {
        $saved = self::saved();
        $saved[(int) $site_id] = self::clean($status);
        update_option(self::OPTION, $saved, false);
    }

    /**
     * Only the fields the page shows, cleaned. The status comes from another site.
     */
    static function clean($status)
    {
        $status = (array) $status;

        return [
            'version' => sanitize_text_field((string) ($status['version'] ?? '')),
            'name' => sanitize_text_field((string) ($status['name'] ?? berqwp_plugin_name())),
            'premium' => sanitize_text_field((string) ($status['premium'] ?? '')),
            'license' => sanitize_key((string) ($status['license'] ?? '')),
            'plan' => sanitize_text_field((string) ($status['plan'] ?? '')),
            'expires' => sanitize_text_field((string) ($status['expires'] ?? '')),
            'mode' => sanitize_key((string) ($status['mode'] ?? '')),
            'cached' => (int) ($status['cached'] ?? 0),
            'queued' => (int) ($status['queued'] ?? 0),
            'failed' => (int) ($status['failed'] ?? 0),
            'percent' => max(0, min(100, (int) ($status['percent'] ?? 0))),
            'cloudflare' => !empty($status['cloudflare']),
            'checked' => time(),
        ];
    }

    /**
     * Every MainWP sync brings the site's BerqWP status along. A site without BerqWP 5 sends none.
     */
    static function synced($website, $information)
    {
        if (!is_object($website) || empty($website->id)) {
            return;
        }

        if (is_array($information) && !empty($information['berqwp'])) {
            self::save($website->id, $information['berqwp']);
            return;
        }

        $saved = self::saved();
        if (isset($saved[(int) $website->id])) {
            unset($saved[(int) $website->id]);
            update_option(self::OPTION, $saved, false);
        }
    }

    static function forget($website)
    {
        $saved = self::saved();
        unset($saved[(int) (is_object($website) ? $website->id : $website)]);
        update_option(self::OPTION, $saved, false);
    }

    /**
     * Sends one command to one site. The page sends them one site at a time, so a
     * bulk action over many sites never runs into a timeout.
     */
    static function ajax_action()
    {
        check_ajax_referer(self::NONCE, 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'You are not allowed to do this.'], 403);
        }

        $site_id = absint($_POST['site_id'] ?? 0);
        $action = sanitize_key(wp_unslash($_POST['berqwp_action'] ?? ''));

        if (!$site_id || !in_array($action, self::ACTIONS, true)) {
            wp_send_json_error(['message' => 'Unknown site or command.']);
        }

        $result = self::send($site_id, $action);
        if (isset($result['error'])) {
            wp_send_json_error(['message' => $result['error']]);
        }

        wp_send_json_success(['message' => $result['message'], 'html' => self::status_cells(self::saved()[$site_id] ?? null)]);
    }

    /**
     * @return array ['message' => ...] or ['error' => ...]
     */
    static function send($site_id, $action, $params = [])
    {
        try {
            $answer = apply_filters('mainwp_fetchurlauthed', self::file(), self::key(), $site_id, 'extra_execution', ['berqwp_action' => $action] + $params);
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }

        if (!is_array($answer)) {
            return ['error' => 'The site didn\'t answer. Check that MainWP Child is connected.'];
        }

        if (!empty($answer['error'])) {
            return ['error' => is_string($answer['error']) ? $answer['error'] : 'The site returned an error.'];
        }

        // MainWP Child answers an empty array when no plugin handled the command
        if (empty($answer['berqwp'])) {
            return ['error' => sprintf('%s 5 isn\'t active on this site.', berqwp_plugin_name())];
        }

        self::save($site_id, $answer['berqwp']);

        return ['message' => (string) ($answer['message'] ?? 'Done.')];
    }

    // ------------------------------------------------------------------
    // MainWP's Sites table: a BerqWP column
    // ------------------------------------------------------------------

    static function sites_column($columns)
    {
        $columns['berqwp'] = berqwp_plugin_name();

        return $columns;
    }

    static function sites_column_item($item)
    {
        if (!is_array($item) || !isset($item['id']) || isset($item['berqwp'])) {
            return $item;
        }

        $status = self::saved()[(int) $item['id']] ?? null;
        $item['berqwp'] = $status ? esc_html(self::summary($status)) : '<span style="color:#999">Not installed</span>';

        return $item;
    }

    static function summary($status)
    {
        $tier = $status['premium'] !== '' && in_array($status['license'], ['active', 'expired'], true) ? 'Premium' : 'Basic';

        return sprintf('%s · %d%% cached', $tier, $status['percent']);
    }

    // ------------------------------------------------------------------
    // The extension page
    // ------------------------------------------------------------------

    static function page()
    {
        do_action('mainwp_pageheader_extensions', self::file());

        $sites = apply_filters('mainwp_getsites', self::file(), self::key(), null);
        // Without MainWP the filter gives back the file name
        $sites = is_array($sites) ? $sites : [];
        $saved = self::saved();
        ?>
        <div class="ui segment" id="berqwp-mainwp" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce(self::NONCE)); ?>">
            <h2 class="ui header"><?php echo esc_html(berqwp_plugin_name()); ?><div class="sub header">Cache, queue and license on every site. The status updates with every MainWP sync, or right away with a button.</div></h2>

            <div class="ui form" style="margin:1em 0">
                <div class="inline fields">
                    <div class="field">
                        <select class="ui dropdown" data-bulk-action>
                            <option value="">Bulk actions</option>
                            <option value="status">Update status</option>
                            <option value="flush">Flush cache</option>
                            <option value="warmup">Warmup cache</option>
                            <option value="retry">Retry failed</option>
                            <option value="license_refresh">Refresh license</option>
                        </select>
                    </div>
                    <div class="field"><button type="button" class="ui button" data-bulk-apply>Apply to selected sites</button></div>
                    <div class="field"><span data-bulk-progress></span></div>
                </div>
            </div>

            <table class="ui single line table">
                <thead>
                    <tr>
                        <th class="collapsing"><input type="checkbox" data-select-all aria-label="Select all sites"></th>
                        <th>Site</th>
                        <th>Plugin</th>
                        <th>License</th>
                        <th>Mode</th>
                        <th>Cache</th>
                        <th>Cloudflare</th>
                        <th>Updated</th>
                        <th class="right aligned">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($sites)) { ?>
                    <tr><td colspan="9">No sites in MainWP yet.</td></tr>
                <?php } ?>
                <?php foreach ((array) $sites as $site) {
                    $id = (int) $site['id'];
                    ?>
                    <tr data-site="<?php echo $id; ?>">
                        <td><input type="checkbox" data-select value="<?php echo $id; ?>" aria-label="<?php echo esc_attr('Select ' . $site['name']); ?>"></td>
                        <td><strong><?php echo esc_html($site['name']); ?></strong><br><a href="<?php echo esc_url($site['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html(preg_replace('#^https?://#', '', untrailingslashit($site['url']))); ?></a></td>
                        <?php echo self::status_cells($saved[$id] ?? null); // phpcs:ignore -- escaped in status_cells() ?>
                        <td class="right aligned">
                            <div class="ui mini buttons">
                                <button type="button" class="ui button" data-action="flush">Flush</button>
                                <button type="button" class="ui button" data-action="warmup">Warmup</button>
                                <button type="button" class="ui button" data-action="status" title="Update status">↻</button>
                            </div>
                            <div data-message style="font-size:12px;margin-top:4px"></div>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
        <?php self::script(); ?>
        <?php
        do_action('mainwp_pagefooter_extensions', self::file());
    }

    /**
     * The status columns of one row. Also sent back after a command, so the row updates in place.
     */
    static function status_cells($status)
    {
        if (!$status) {
            return '<td data-status colspan="6" style="color:#999">' . esc_html(sprintf('%s 5 not found. Install it, or sync the site in MainWP.', berqwp_plugin_name())) . '</td>';
        }

        $license = $status['license'] === 'none' ? 'No key' : ucfirst(str_replace('_', ' ', $status['license']));
        if ($status['plan'] !== '') {
            $license .= ' · ' . $status['plan'];
        }

        $cache = sprintf('%d%% · %d cached', $status['percent'], $status['cached']);
        if ($status['queued'] > 0) {
            $cache .= sprintf(' · %d queued', $status['queued']);
        }
        if ($status['failed'] > 0) {
            $cache .= sprintf(' · <span style="color:#b42318">%d failed</span>', $status['failed']);
        }

        $plugin = esc_html($status['name'] . ' ' . $status['version']);
        if ($status['premium'] !== '') {
            $plugin .= '<br><span style="color:#666">Premium ' . esc_html($status['premium']) . '</span>';
        }

        return '<td data-status>' . $plugin . '</td>'
            . '<td data-status>' . esc_html($license) . '</td>'
            . '<td data-status>' . esc_html(ucfirst($status['mode'])) . '</td>'
            . '<td data-status>' . wp_kses($cache, ['span' => ['style' => []]]) . '</td>'
            . '<td data-status>' . ($status['cloudflare'] ? 'Connected' : '·') . '</td>'
            . '<td data-status>' . esc_html(human_time_diff($status['checked']) . ' ago') . '</td>';
    }

    static function script()
    {
        ?>
        <script>
        (function () {
            const root = document.getElementById('berqwp-mainwp');
            if (!root) {
                return;
            }

            function send(row, action) {
                const body = new FormData();
                body.append('action', 'berqwp_mainwp_action');
                body.append('nonce', root.dataset.nonce);
                body.append('site_id', row.dataset.site);
                body.append('berqwp_action', action);

                const message = row.querySelector('[data-message]');
                message.textContent = 'Working…';

                return fetch(root.dataset.ajax, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then((response) => response.json())
                    .then((json) => {
                        if (!json.success) {
                            throw new Error((json.data && json.data.message) || 'Failed.');
                        }
                        row.querySelectorAll('[data-status]').forEach((cell) => cell.remove());
                        row.children[1].insertAdjacentHTML('afterend', json.data.html);
                        message.textContent = json.data.message;
                        message.style.color = '';
                    })
                    .catch((error) => {
                        message.textContent = error.message;
                        message.style.color = '#b42318';
                    });
            }

            root.addEventListener('click', (event) => {
                const button = event.target.closest('[data-action]');
                if (button) {
                    send(button.closest('tr'), button.dataset.action);
                }
            });

            root.querySelector('[data-select-all]').addEventListener('change', (event) => {
                root.querySelectorAll('[data-select]').forEach((box) => { box.checked = event.target.checked; });
            });

            // One site after another, so a big network doesn't time out
            root.querySelector('[data-bulk-apply]').addEventListener('click', async () => {
                const action = root.querySelector('[data-bulk-action]').value;
                const rows = Array.from(root.querySelectorAll('[data-select]:checked')).map((box) => box.closest('tr'));
                const progress = root.querySelector('[data-bulk-progress]');

                if (!action || rows.length === 0) {
                    progress.textContent = 'Pick an action and at least one site.';
                    return;
                }

                for (let i = 0; i < rows.length; i++) {
                    progress.textContent = (i + 1) + ' of ' + rows.length + '…';
                    await send(rows[i], action);
                }
                progress.textContent = 'Done, ' + rows.length + ' site(s).';
            });
        })();
        </script>
        <?php
    }
}

// MainWP's filters and actions only run where MainWP Dashboard is active
new MainWPDashboard();
