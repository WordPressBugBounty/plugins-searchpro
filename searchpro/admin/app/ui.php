<?php
/**
 * Building blocks for the settings app. BerqWP Premium uses the same ones,
 * so its settings look like every other row.
 */

if (!defined('ABSPATH')) exit;

// BerqWP Premium is installed and has a license on this site, active or expired
function berqwp_is_premium()
{
    return defined('BERQWP_PREMIUM_VERSION') && \BerqWP\License::is_valid();
}

function berqwp_ui_icon_url($name)
{
    return optifer_URL . 'admin/img/icons/' . $name . '.svg';
}

function berqwp_ui_icon($name, $class = 'bwp-ic')
{
    printf('<span class="%s" aria-hidden="true" style="--bwp-ic:url(%s)"></span>', esc_attr($class), esc_url(berqwp_ui_icon_url($name)));
}

/**
 * Text for a list's size, like "3 URLs excluded" or "None".
 */
function berqwp_ui_count_text($count, $one, $many, $none)
{
    if ($count < 1) {
        return $none;
    }

    return sprintf($count === 1 ? $one : $many, number_format_i18n($count));
}

/**
 * Start of a page. Close it with berqwp_ui_view_end().
 */
function berqwp_ui_view_start($view, $title, $icon, $intro = '')
{
    ?>
    <section class="bwp-view" data-view="<?php echo esc_attr($view); ?>" data-title="<?php echo esc_attr($title); ?>" hidden>
    <div class="bwp-main">
    <h1 class="bwp-h1"><?php berqwp_ui_icon($icon); ?><?php echo esc_html($title); ?></h1>
    <?php if ($intro !== '') { ?><p class="bwp-intro"><?php echo wp_kses_post($intro); ?></p><?php } ?>
    <?php
}

/**
 * End of a page, with its Save button and documentation links.
 *
 * @param array $docs [label => url]
 */
function berqwp_ui_view_end($docs = [], $save = true)
{
    if ($save) {
        ?><button type="submit" class="bwp-btn bwp-btn-primary bwp-save"><?php esc_html_e('Save changes', 'searchpro'); ?></button><?php
    }
    ?>
    </div>
    <?php if (!empty($docs) && bwp_show_docs()) { ?>
    <aside class="bwp-aside">
        <span class="bwp-aside-title"><?php esc_html_e('Documentation', 'searchpro'); ?></span>
        <?php foreach ($docs as $label => $url) { ?>
            <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener"><?php echo esc_html($label); ?> ↗</a>
        <?php } ?>
    </aside>
    <?php } ?>
    </section>
    <?php
}

function berqwp_ui_group($name)
{
    printf('<h2 class="bwp-group">%s</h2>', esc_html($name));
}

function berqwp_ui_row_text($title, $desc, $after = '')
{
    ?>
    <div class="bwp-row-text">
        <span class="bwp-row-title"><?php echo esc_html($title); ?></span>
        <?php if ($desc !== '') { ?><span class="bwp-row-desc"><?php echo wp_kses_post($desc); ?></span><?php } ?>
        <?php echo $after; // Built by the helpers below, already escaped ?>
    </div>
    <?php
}

/**
 * A "Configure · summary ›" link to a sub page, for under a row's description.
 */
function berqwp_ui_configure($view, $summary = '', $count_attrs = '')
{
    return sprintf(
        '<a href="#" class="bwp-configure" data-go="%s"><span class="bwp-configure-label">%s</span><span class="bwp-configure-summary"%s>%s</span><span aria-hidden="true">›</span></a>',
        esc_attr($view),
        esc_html__('Configure', 'searchpro'),
        $count_attrs,
        $summary !== '' ? ' · ' . esc_html($summary) : ''
    );
}

function berqwp_ui_switch($name, $title, $desc, $on, $after = '')
{
    ?>
    <div class="bwp-row">
        <?php berqwp_ui_row_text($title, $desc, $after); ?>
        <label class="bwp-switch">
            <input type="checkbox" role="switch" name="<?php echo esc_attr($name); ?>" value="1" <?php checked((bool) $on); ?> aria-label="<?php echo esc_attr($title); ?>">
            <span class="bwp-switch-track" aria-hidden="true"></span>
        </label>
    </div>
    <?php
}

/**
 * @param array $options [value => label]
 */
function berqwp_ui_select($name, $title, $desc, $options, $current, $after = '')
{
    ?>
    <div class="bwp-row">
        <?php berqwp_ui_row_text($title, $desc, $after); ?>
        <label class="bwp-select">
            <span class="screen-reader-text"><?php echo esc_html($title); ?></span>
            <select name="<?php echo esc_attr($name); ?>">
                <?php foreach ($options as $value => $label) { ?>
                    <option value="<?php echo esc_attr($value); ?>" <?php selected((string) $current, (string) $value); ?>><?php echo esc_html($label); ?></option>
                <?php } ?>
            </select>
        </label>
    </div>
    <?php
}

/**
 * A row that opens a sub page with a list, showing how many entries it has.
 * The count updates as the list on the sub page changes.
 */
function berqwp_ui_manage($view, $title, $desc, $field, $count, $one, $many, $none)
{
    ?>
    <div class="bwp-row">
        <div class="bwp-row-text">
            <span class="bwp-row-title"><?php echo esc_html($title); ?></span>
            <span class="bwp-row-desc"><?php echo esc_html($desc); ?></span>
            <span class="bwp-row-count" data-count="<?php echo esc_attr($field); ?>" data-one="<?php echo esc_attr($one); ?>" data-many="<?php echo esc_attr($many); ?>" data-none="<?php echo esc_attr($none); ?>"><?php echo esc_html(berqwp_ui_count_text($count, $one, $many, $none)); ?></span>
        </div>
        <a href="#" class="bwp-btn bwp-btn-ghost bwp-btn-sm" data-go="<?php echo esc_attr($view); ?>"><?php esc_html_e('Manage', 'searchpro'); ?></a>
    </div>
    <?php
}

/**
 * A Premium setting shown to Basic users. Clicking the lock shows the upgrade note.
 */
function berqwp_ui_locked($title, $desc)
{
    ?>
    <div class="bwp-row bwp-row-locked">
        <div class="bwp-row-text">
            <span class="bwp-row-title"><?php echo esc_html($title); ?><span class="bwp-badge"><?php esc_html_e('Premium', 'searchpro'); ?></span></span>
            <span class="bwp-row-desc"><?php echo esc_html($desc); ?></span>
            <div class="bwp-upgrade-note" hidden>
                <span><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('Available with %s.', 'searchpro'), berqwp_premium_name())); ?></span>
                <a href="#" data-go="license"><?php esc_html_e('Upgrade', 'searchpro'); ?> ›</a>
            </div>
        </div>
        <button type="button" class="bwp-lock" aria-label="<?php echo esc_attr(sprintf(__('%s is a Premium feature', 'searchpro'), $title)); ?>">
            <span class="bwp-switch-track" aria-hidden="true"></span>
        </button>
    </div>
    <?php
}

/**
 * Start of a sub page, opened from a row on $parent. Close it with berqwp_ui_sub_end().
 */
function berqwp_ui_sub_start($view, $parent, $parent_title, $title, $desc)
{
    ?>
    <section class="bwp-view bwp-sub" data-view="<?php echo esc_attr($view); ?>" data-parent="<?php echo esc_attr($parent); ?>" data-title="<?php echo esc_attr($title); ?>" hidden>
    <div class="bwp-main">
    <a href="#" class="bwp-back" data-go="<?php echo esc_attr($parent); ?>"><span aria-hidden="true">‹</span><?php echo esc_html($parent_title); ?></a>
    <div class="bwp-sub-head">
        <h1 class="bwp-h1-sub"><?php echo esc_html($title); ?></h1>
        <span class="bwp-row-desc"><?php echo esc_html($desc); ?></span>
    </div>
    <?php
}

function berqwp_ui_sub_end()
{
    ?>
    <div class="bwp-sub-actions">
        <button type="submit" class="bwp-btn bwp-btn-primary bwp-save"><?php esc_html_e('Save changes', 'searchpro'); ?></button>
        <button type="button" class="bwp-btn bwp-btn-text bwp-cancel"><?php esc_html_e('Cancel', 'searchpro'); ?></button>
    </div>
    </div>
    </section>
    <?php
}

/**
 * A list field on a sub page, one entry per line.
 */
function berqwp_ui_lines($name, $label, $hint, $lines, $rows = 6, $placeholder = '')
{
    $id = 'bwp-' . sanitize_html_class($name);
    ?>
    <div class="bwp-field">
        <label class="bwp-field-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
        <?php if ($hint !== '') { ?><span class="bwp-field-hint"><?php echo esc_html($hint); ?></span><?php } ?>
        <textarea id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" rows="<?php echo (int) $rows; ?>" spellcheck="false" placeholder="<?php echo esc_attr($placeholder); ?>"><?php echo esc_textarea(implode("\n", array_filter((array) $lines))); ?></textarea>
    </div>
    <?php
}

/**
 * The site's active plugins and theme plus common services, as path keywords
 * an exclusion list can match. [keyword => [name, group]]
 */
function berqwp_app_sources()
{
    $sources = [];

    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $active = (array) get_option('active_plugins', []);
    if (is_multisite()) {
        $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
    }

    $plugins = get_plugins();
    foreach ($active as $file) {
        $folder = dirname($file);
        // BerqWP itself and single file plugins have nothing to match
        if ($folder === '.' || in_array($folder, ['searchpro', 'berqwp-premium'], true) || empty($plugins[$file])) {
            continue;
        }
        $sources["/plugins/$folder/"] = [$plugins[$file]['Name'], 'plugin'];
    }

    $theme = wp_get_theme();
    $sources['/themes/' . $theme->get_stylesheet() . '/'] = [$theme->get('Name'), 'theme'];
    if ($theme->parent()) {
        $sources['/themes/' . $theme->get_template() . '/'] = [$theme->parent()->get('Name'), 'theme'];
    }

    // Known services, see src/Integrations/service/Services.php
    $services = \BerqWP\Integration\Rules::get('exclude_services');
    foreach ($services as $keyword => $name) {
        $sources[$keyword] = [$name, 'service'];
    }

    return $sources;
}

/**
 * Switches to exclude a whole plugin, theme or service at once.
 * Saves the picked keywords to $name (an array option).
 */
function berqwp_ui_sources($name, $selected, $label)
{
    $selected = (array) $selected;
    $sources = berqwp_app_sources();
    $groups = ['plugin' => __('Plugin', 'searchpro'), 'theme' => __('Theme', 'searchpro'), 'service' => __('Service', 'searchpro')];
    ?>
    <div class="bwp-sources" data-sources>
        <input type="hidden" name="<?php echo esc_attr($name); ?>_field" value="1">
        <div class="bwp-sources-bar">
            <label class="bwp-search">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
                <span class="screen-reader-text"><?php esc_html_e('Search plugins, theme and services', 'searchpro'); ?></span>
                <input type="search" data-sources-search placeholder="<?php esc_attr_e('Search plugins, theme and services', 'searchpro'); ?>">
            </label>
            <div class="bwp-chips" role="group" aria-label="<?php esc_attr_e('Filter', 'searchpro'); ?>">
                <button type="button" class="bwp-chip" aria-pressed="true" data-sources-filter=""><?php esc_html_e('All', 'searchpro'); ?></button>
                <button type="button" class="bwp-chip" aria-pressed="false" data-sources-filter="plugin"><?php esc_html_e('Plugins', 'searchpro'); ?></button>
                <button type="button" class="bwp-chip" aria-pressed="false" data-sources-filter="theme"><?php esc_html_e('Theme', 'searchpro'); ?></button>
                <button type="button" class="bwp-chip" aria-pressed="false" data-sources-filter="service"><?php esc_html_e('Services', 'searchpro'); ?></button>
            </div>
        </div>
        <div class="bwp-sources-head"><span><?php echo esc_html($label); ?></span><span><?php esc_html_e('Exclude', 'searchpro'); ?></span></div>
        <?php foreach ($sources as $keyword => [$source_name, $group]) { ?>
            <div class="bwp-source" data-group="<?php echo esc_attr($group); ?>" data-name="<?php echo esc_attr(strtolower($source_name)); ?>">
                <span class="bwp-source-name"><span class="bwp-source-initial" aria-hidden="true"><?php echo esc_html(mb_strtoupper(mb_substr($source_name, 0, 1))); ?></span><?php echo esc_html($source_name); ?><span class="bwp-source-tag"><?php echo esc_html($groups[$group]); ?></span></span>
                <label class="bwp-switch">
                    <input type="checkbox" role="switch" name="<?php echo esc_attr($name); ?>[]" value="<?php echo esc_attr($keyword); ?>" <?php checked(in_array($keyword, $selected, true)); ?> aria-label="<?php echo esc_attr(sprintf(__('Exclude %s', 'searchpro'), $source_name)); ?>">
                    <span class="bwp-switch-track" aria-hidden="true"></span>
                </label>
            </div>
        <?php } ?>
        <div class="bwp-sources-empty" hidden><?php esc_html_e('Nothing matches. Add it as a custom keyword below.', 'searchpro'); ?></div>
        <div class="bwp-sources-summary" data-sources-summary data-text="<?php /* translators: 1: sources optimized, 2: sources excluded */ esc_attr_e('%1$s optimized · %2$s excluded', 'searchpro'); ?>"></div>
    </div>
    <?php
}

/**
 * Saves a source picker's keywords. Only keywords the picker offers are kept.
 */
function berqwp_save_sources($name)
{
    if (!isset($_POST[$name . '_field'])) {
        return;
    }

    $picked = array_map('sanitize_text_field', wp_unslash((array) ($_POST[$name] ?? [])));
    $picked = array_values(array_intersect($picked, array_keys(berqwp_app_sources())));

    if ($picked !== (array) get_option($name, [])) {
        update_option($name, $picked);
        update_option('bwp_require_flush_cache', 1);
    }
}
