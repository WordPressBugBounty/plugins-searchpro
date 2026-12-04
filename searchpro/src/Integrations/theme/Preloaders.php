<?php
/**
 * Themes and plugins that hide the page, a header or a preloader until their script runs: the AOS
 * library, Newspaper, VamTam, ThemeREX, Liquid, Apus, Bloghash, Martfury, Enfold, LoftLoader, Divi Pixel
 * and others. BerqWP holds their scripts back, so this CSS shows the first screen right away.
 */

if (!defined('ABSPATH')) exit;

use BerqWP\Integration\Rules;

Rules::add('animation_styles', [
    'data-aos='                 => '[data-aos^=fade][data-aos^=fade]{opacity:1!important}',
    'td-animation-stack-type0'  => '.td-animation-stack-type0-2:not(.woocommerce-product-gallery img){opacity:1!important}',
    'haru-header--loading'      => '.haru-header--loading{opacity:1!important;visibility:visible!important}',
    'dsh-page-overflow'         => '.dsh-page-overflow{opacity:1!important}',
    'vamtam-sticky-header'      => 'body:not(.elementor-editor-active) .vamtam-sticky-header>.elementor-container{opacity:1!important}',
    'main-menu-wrapper'         => '#elementor-header.main-menu-wrapper{opacity:1}',
    'sc_layouts_menu'           => '.sc_layouts_menu{visibility:visible}',
    'lqd-preloader-wrap'        => '.lqd-preloader-wrap{display:none!important}',
    'apus-page-loading'         => '.apus-page-loading{display:none!important}',
    'bloghash-preloader'        => '#bloghash-preloader{display:none!important}',
    'martfury-preloader'        => '#martfury-preloader{display:none!important}',
    'xt-loader-wrapper'         => '.xt-loader-wrapper{display:none!important}',
    'preloader-area'            => '.preloader-area{display:none!important}',
    'pxp-preloader'             => '.pxp-preloader{display:none!important}',
    'tp-loader-wrapper'         => '#tp-loader-wrapper{display:none!important}',
    'overlay-loader'            => '.overlay-loader{display:none!important}',
    'av-siteloader-wrap'        => '.av-siteloader-wrap{display:none!important}',
    'loftloader-wrapper'        => '#loftloader-wrapper{display:none!important}',
    'dipi_preloader_wrapper'    => '.dipi_preloader_wrapper_outer{display:none!important}',
]);

// Remove Unused CSS (Premium): selectors their scripts use, kept in the used CSS
Rules::add('used_css_keep', [
    '/^\.td-js-loaded/',
    '/^\.lte-navwrapper-mobile/',
    '/^\.lte-navbar-items.navbar-mobile/',
    '/^\.navbar-mobile/',
    '/^\.theme-menu-mode-responsive/',
    '/^\.theme-menu-responsive-button/',
    '/\.dtb-hamburger/',
]);
