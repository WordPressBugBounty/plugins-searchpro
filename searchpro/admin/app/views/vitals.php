<?php
if (!defined('ABSPATH')) exit;

// BerqWP Premium shows its own Web Vitals page once it's built
if (has_action('berqwp_app_view_vitals')) {
    do_action('berqwp_app_view_vitals', $configs);
    return;
}

berqwp_ui_view_start('vitals', __('Web Vitals', 'searchpro'), 'vitals', __('See how fast your site feels to real visitors. Data is collected in the background and stored in your database.', 'searchpro'));
berqwp_ui_locked(__('Monitor Core Web Vitals', 'searchpro'), __('Collects LCP, INP and CLS from real visitors. Adds a tiny script of about 2 KB.', 'searchpro'));
berqwp_ui_view_end([__('What are Core Web Vitals', 'searchpro') => 'https://web.dev/articles/vitals'], false);
