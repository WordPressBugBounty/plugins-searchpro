<?php
/**
 * Loads BerqWP's integrations with hosts, plugins and servers.
 * Each file sets itself up when it's required.
 */

if (!defined('ABSPATH')) exit;

// Compatibility rules the optimizers read, filled by the files below
require_once __DIR__ . '/Rules.php';

// Hosting
require_once __DIR__ . '/hosting/Cloudways.php';
require_once __DIR__ . '/hosting/Siteground.php';
require_once __DIR__ . '/hosting/WPEngine.php';
require_once __DIR__ . '/hosting/Pagely.php';
require_once __DIR__ . '/hosting/Pantheon.php';
require_once __DIR__ . '/hosting/Pressable.php';
require_once __DIR__ . '/hosting/StackCDN.php';
require_once __DIR__ . '/hosting/GoDaddy.php';

// Plugin
require_once __DIR__ . '/plugin/CloudflarePageCache.php';
require_once __DIR__ . '/plugin/NginxHelper.php';
require_once __DIR__ . '/plugin/ObjectCachePro.php';
require_once __DIR__ . '/plugin/AdminSiteEnhancements.php';
require_once __DIR__ . '/plugin/HideMyWPGhost.php';
require_once __DIR__ . '/plugin/WooCommerce.php';
require_once __DIR__ . '/plugin/Elementor.php';
require_once __DIR__ . '/plugin/FilterEverything.php';
require_once __DIR__ . '/plugin/EWWW.php';
require_once __DIR__ . '/plugin/TranslatePress.php';
require_once __DIR__ . '/plugin/WPForms.php';
require_once __DIR__ . '/plugin/WPAllImport.php';
require_once __DIR__ . '/plugin/WooJTLConnector.php';
require_once __DIR__ . '/plugin/Polylang.php';
require_once __DIR__ . '/plugin/WPML.php';
require_once __DIR__ . '/plugin/YoastSEO.php';
require_once __DIR__ . '/plugin/MetaBoxAIO.php';
require_once __DIR__ . '/plugin/MainWPChild.php';
require_once __DIR__ . '/plugin/MainWPDashboard.php';
require_once __DIR__ . '/plugin/UiCoreAnimate.php';
require_once __DIR__ . '/plugin/Smush.php';
require_once __DIR__ . '/plugin/JetEngine.php';
require_once __DIR__ . '/plugin/Lordicon.php';
require_once __DIR__ . '/plugin/SimplyGallery.php';
require_once __DIR__ . '/plugin/ShortPixel.php';
require_once __DIR__ . '/plugin/RevolutionSlider.php';
require_once __DIR__ . '/plugin/SmartSlider.php';
require_once __DIR__ . '/plugin/WPBakery.php';
require_once __DIR__ . '/plugin/CookieBanners.php';
require_once __DIR__ . '/plugin/Stackable.php';
require_once __DIR__ . '/plugin/IvorySearch.php';
require_once __DIR__ . '/plugin/ThePlusAddons.php';
require_once __DIR__ . '/plugin/Cytrio.php';
require_once __DIR__ . '/plugin/Cimo.php';
require_once __DIR__ . '/plugin/GravityForms.php';
require_once __DIR__ . '/plugin/MediaGrid.php';
require_once __DIR__ . '/plugin/Rezgo.php';

// Theme
require_once __DIR__ . '/theme/Astra.php';
require_once __DIR__ . '/theme/Avada.php';
require_once __DIR__ . '/theme/BeTheme.php';
require_once __DIR__ . '/theme/Blocksy.php';
require_once __DIR__ . '/theme/Delta.php';
require_once __DIR__ . '/theme/Divi.php';
require_once __DIR__ . '/theme/Salient.php';
require_once __DIR__ . '/theme/Woodmart.php';
require_once __DIR__ . '/theme/Preloaders.php';

// Service
require_once __DIR__ . '/service/Services.php';
require_once __DIR__ . '/service/Cloudflare.php';
require_once __DIR__ . '/service/PageCdn.php';
require_once __DIR__ . '/service/Trustpilot.php';
require_once __DIR__ . '/service/Formstack.php';
require_once __DIR__ . '/service/LeadStar.php';
require_once __DIR__ . '/service/ZohoSalesIQ.php';
require_once __DIR__ . '/service/Facebook.php';
require_once __DIR__ . '/service/GooglePartner.php';
require_once __DIR__ . '/service/ThirdPartyScripts.php';

// Server
require_once __DIR__ . '/server/Nginx.php';
