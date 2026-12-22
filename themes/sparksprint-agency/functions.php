<?php
defined('ABSPATH') || exit;

add_action('after_setup_theme', static function () {
    add_theme_support('wp-block-styles');
    add_theme_support('editor-styles');
    add_editor_style('style.css');
    add_theme_support('woocommerce');
});

add_action('wp_enqueue_scripts', static function () {
    wp_enqueue_style('sparksprint-agency', get_stylesheet_uri(), array(), wp_get_theme()->get('Version'));
});

// Resolve the public CTA only when a matching published, non-password-protected
// page is available. No new page, form, network request or data is created here.
function sparksprint_agency_audit_url(): string {
    foreach (array('free-audit','free-website-marketing-audit','website-marketing-audit') as $path) {
        $page = get_page_by_path($path, OBJECT, 'page');
        if ($page instanceof WP_Post && $page->post_status === 'publish' && $page->post_password === '') {
            $url = get_permalink($page);
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }
    }
    return '';
}

add_shortcode('sparksprint_agency_audit_cta', static function ($attributes = array()) {
    $attributes = shortcode_atts(array('label' => __('Get a free audit','sparksprint-agency')), $attributes, 'sparksprint_agency_audit_cta');
    $url = sparksprint_agency_audit_url();
    if (!$url) {
        return '';
    }
    return '<a class="ss-button" href="' . esc_url($url) . '">' . esc_html($attributes['label']) . '</a>';
});

// Shared Spark Sprint brand mark; only the public, local theme asset is used.
add_shortcode('sparksprint_canada_emblem', static function () {
    $uri = get_template_directory_uri() . '/assets/brand/made-in-canada-gold-v1.webp';
    return '<img class="ss-canada-emblem" src="' . esc_url($uri) . '" alt="' . esc_attr__('Made in Canada', 'sparksprint-agency') . '" width="52" height="52" decoding="async">';
});
