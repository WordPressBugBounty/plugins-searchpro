<?php
if (!defined('ABSPATH')) exit;
?>
<section class="bwp-view bwp-sub" data-view="recent" data-parent="dashboard" data-title="<?php esc_attr_e('Recently Optimized', 'searchpro'); ?>" hidden>
<div class="bwp-main bwp-main-wide">
    <a href="#" class="bwp-back" data-go="dashboard"><span aria-hidden="true">‹</span><?php esc_html_e('Dashboard', 'searchpro'); ?></a>
    <div class="bwp-sub-head">
        <h1 class="bwp-h1-sub"><?php esc_html_e('Recently Optimized', 'searchpro'); ?></h1>
        <span class="bwp-row-desc"><?php echo esc_html(sprintf(/* translators: %s: plugin name */ __('The last 200 pages %s processed, newest first.', 'searchpro'), berqwp_plugin_name())); ?></span>
    </div>
    <label class="bwp-search">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
        <span class="screen-reader-text"><?php esc_html_e('Search pages', 'searchpro'); ?></span>
        <input type="search" data-recent-search placeholder="<?php esc_attr_e('Search by URL', 'searchpro'); ?>">
    </label>
    <div class="bwp-table" role="table" aria-label="<?php esc_attr_e('Recently optimized pages', 'searchpro'); ?>">
        <div class="bwp-table-head" role="row"><span role="columnheader"><?php esc_html_e('Page', 'searchpro'); ?></span><span role="columnheader"><?php esc_html_e('Status', 'searchpro'); ?></span><span role="columnheader"><?php esc_html_e('When', 'searchpro'); ?></span></div>
        <div data-recent-rows></div>
    </div>
    <div class="bwp-pager">
        <span class="bwp-num" data-recent-range></span>
        <div class="bwp-pager-buttons" data-recent-pages></div>
    </div>
</div>
</section>
