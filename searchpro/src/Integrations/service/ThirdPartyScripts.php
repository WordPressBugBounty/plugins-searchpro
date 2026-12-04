<?php
/**
 * Analytics, ads and chat services Delay Third-Party Scripts (BerqWP Premium) knows:
id => [name, category, identifiers]. A script belongs to a service when its tag, src or inline
code contains one of the identifiers.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('third_party_scripts', [
    'google-analytics' => ['Google Analytics', 'analytics', ['googletagmanager.com/gtag/js', 'google-analytics.com/analytics.js', 'gtag(']],
    'google-tag-manager' => ['Google Tag Manager', 'analytics', ['googletagmanager.com/gtm.js', "'gtm.start'", '"gtm.start"']],
    'clarity' => ['Microsoft Clarity', 'analytics', ['clarity.ms']],
    'hotjar' => ['Hotjar', 'analytics', ['static.hotjar.com', 'hotjar.com/c/hotjar']],
    'plausible' => ['Plausible', 'analytics', ['plausible.io/js']],
    'yandex-metrica' => ['Yandex Metrica', 'analytics', ['mc.yandex.ru']],
    'segment' => ['Segment', 'analytics', ['cdn.segment.com']],
    'mixpanel' => ['Mixpanel', 'analytics', ['cdn.mxpnl.com']],
    'clicky' => ['Clicky', 'analytics', ['static.getclicky.com']],

    'meta-pixel' => ['Meta Pixel', 'ads', ['connect.facebook.net', 'fbq(']],
    'google-ads' => ['Google Ads', 'ads', ['googleadservices.com/pagead/conversion', 'googleads.g.doubleclick.net']],
    'tiktok-pixel' => ['TikTok Pixel', 'ads', ['analytics.tiktok.com', 'ttq.load(']],
    'linkedin-insight' => ['LinkedIn Insight', 'ads', ['snap.licdn.com', '_linkedin_partner_id']],
    'pinterest-tag' => ['Pinterest Tag', 'ads', ['s.pinimg.com/ct/', 'pintrk(']],
    'x-pixel' => ['X Pixel', 'ads', ['static.ads-twitter.com', 'twq(']],
    'microsoft-ads' => ['Microsoft Ads', 'ads', ['bat.bing.com', 'uetq']],
    'snap-pixel' => ['Snap Pixel', 'ads', ['sc-static.net/scevent', 'snaptr(']],

    'intercom' => ['Intercom', 'chat', ['widget.intercom.io', 'intercomSettings']],
    'tawk' => ['Tawk.to', 'chat', ['embed.tawk.to', 'Tawk_API']],
    'crisp' => ['Crisp', 'chat', ['client.crisp.chat', '$crisp']],
    'hubspot' => ['HubSpot', 'chat', ['js.hs-scripts.com', 'js.hs-analytics.net']],
    'zendesk' => ['Zendesk', 'chat', ['static.zdassets.com']],
    'drift' => ['Drift', 'chat', ['js.driftt.com']],
    'tidio' => ['Tidio', 'chat', ['code.tidio.co']],
    'livechat' => ['LiveChat', 'chat', ['cdn.livechatinc.com']],

]);
