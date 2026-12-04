<?php
/**
 * Divi: animations and lazy shown images its scripts reveal, the mobile menu icon, the
 * fixed header, parallax and video backgrounds.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('script_compat', [
    'Divi animations' => [
        'when' => 'var et_animation_data',
        'scripts' => ['var et_animation_data'],
    ],
]);

Rules::add('animation_scripts', [
    'divi-animations.js'        => 'var et_animation_data',
    'divi-multi-view-images.js' => 'et_multi_view_hidden_image',
]);

Rules::add('animation_styles', [
    'et_animated'               => '.et_animated{opacity:1!important}',
]);

// The mobile menu icon Divi draws with its script
Rules::add('page_scripts', [
    "var divimenuele = document.querySelector('#et_mobile_nav_menu .mobile_menu_bar.mobile_menu_bar_toggle');
    if (isMobileDevice() && divimenuele) {
        divimenuele.innerHTML = '<div class=\"dipi_hamburger hamburger hamburger--spring\">     <div class=\"hamburger-box\">         <div class=\"hamburger-inner\"></div>     </div> </div>';
    }",
]);

// The fixed header: Divi's script puts it under the top bar and pads the page by both bars' height,
// less 1px up to 980px wide. Without it phones show the header lower, over the top of the page.
// Only the plain fixed header, Divi handles transparent and vertical ones differently.
Rules::add('page_scripts', [
    "(function () {
        var body = document.body, header = document.getElementById('main-header'), page = document.getElementById('page-container');
        if (!header || !page || !body.classList.contains('et_fixed_nav') || body.classList.contains('et_transparent_nav') || body.classList.contains('et_vertical_nav')) return;
        var topBar = document.getElementById('top-header');
        var topHeight = topBar && topBar.getClientRects().length ? topBar.clientHeight : 0;
        if (topBar) header.style.top = topHeight + 'px';
        page.style.paddingTop = (header.clientHeight + topHeight - (document.documentElement.clientWidth <= 980 ? 1 : 0)) + 'px';
    })();",
]);

// Parallax backgrounds: Divi's script sizes and places them, the same calculation done right away,
// so the first screen matches. Divi's own script takes over when it runs. CSS parallax needs nothing.
Rules::add('page_scripts', [
    "document.querySelectorAll('.et_parallax_bg:not(.et_pb_parallax_css)').forEach(function (bg) {
        var section = bg.parentElement.classList.contains('et_parallax_bg_wrap') ? bg.parentElement.parentElement : bg.parentElement;
        var windowHeight = document.documentElement.clientHeight;
        var top = section.getBoundingClientRect().top + window.scrollY;
        bg.style.height = (0.3 * windowHeight + section.clientHeight) + 'px';
        bg.style.transform = 'translate(0, ' + 0.3 * (window.scrollY + windowHeight - top) + 'px)';
    });",
]);

// Remove Unused CSS (Premium): selectors their scripts use, kept in the used CSS
Rules::add('used_css_keep', [
    '/\.et_pb_menu__logo img/',
    '/^\.et_pb_animation/',
    '/^\.et_animated/',
    '/^\.et_mobile_menu/',
]);

// Video backgrounds cover their section, as Divi's script sizes them, until it runs
Rules::add('used_css_fixes', [
    'et_pb_menu__logo'            => '.et_pb_menu__logo img[src*=".svg"]{width:100%}',
    'et_pb_section_video_bg'      => '.et_pb_section_video_bg,.et_pb_preload>div{visibility:visible!important}.et_pb_section_video_bg video{width:100%;height:100%;object-fit:cover}',
    'et_pb_pagebuilder_layout'    => '@media (min-width:999px){body.et_pb_pagebuilder_layout div#et-main-area div#main-content{display:inline-block;width:100%}}',
    'et_mobile_nav_menu'          => 'div#et_mobile_nav_menu span.mobile_menu_bar.mobile_menu_bar_toggle .dipi_hamburger.hamburger.hamburger--spring:nth-child(2){display:none!important}',
]);
