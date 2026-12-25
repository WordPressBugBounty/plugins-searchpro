<?php

namespace BerqWP\Integration\Plugin;

if (!defined('ABSPATH')) exit;

class berqWPML {
    function __construct() {
        add_filter('berqwp_page_translation_urls', [$this, 'get_page_translations'], 10, 3);
    }

    /**
     * The homepage in every language, or a post's published translations. $post_id is 0 for
     * other pages, like category and author pages.
     */
    function get_page_translations($translated_urls, $page_url, $post_id = 0) {
        global $sitepress;

        // Polylang has some of WPML's functions too, only WPML has this object
        if (!is_object($sitepress) || !method_exists($sitepress, 'language_url')) {
            return $translated_urls;
        }

        if (untrailingslashit($page_url) === untrailingslashit(home_url('/'))) {
            // The wpml_active_languages filter only works after the "wp" action, a flush runs before it
            foreach ($sitepress->get_active_languages() as $language) {
                $translated_urls[] = $sitepress->language_url($language['code']);
            }

            return $translated_urls;
        }

        if (!$post_id) {
            return $translated_urls;
        }

        // WPML keeps a post and its translations in one group, the trid
        $type = 'post_' . get_post_type($post_id);
        $trid = apply_filters('wpml_element_trid', null, $post_id, $type);

        if (!$trid) {
            return $translated_urls;
        }

        foreach ((array) apply_filters('wpml_get_element_translations', null, $trid, $type) as $translation) {
            $id = (int) $translation->element_id;

            if ($id !== (int) $post_id && get_post_status($id) === 'publish') {
                $translated_urls[] = get_permalink($id);
            }
        }

        return $translated_urls;
    }
}

new berqWPML();
