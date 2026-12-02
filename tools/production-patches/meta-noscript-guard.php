<?php
/**
 * SparkSprint Meta for WooCommerce noscript guard.
 * Verified vendor contract v3.7.9: WC_Facebookcommerce_EventsTracker
 * registers inject_base_pixel_noscript in wp_footer at default priority.
 * This removes only that callback, leaving all other plugin hooks alone.
 * It does not certify consent for JS, CAPI, or the Meta SDK.
 */
if (!defined('ABSPATH')) { exit; }

add_action('wp_footer', static function () {
    global $wp_filter;
    $hook = $wp_filter['wp_footer'] ?? null;
    if (!($hook instanceof WP_Hook)) { return; }
    foreach ($hook->callbacks as $priority => $callbacks) {
        foreach ($callbacks as $entry) {
            $fn = $entry['function'] ?? null;
            if (!is_array($fn) || count($fn) !== 2 || !is_object($fn[0])) { continue; }
            if (get_class($fn[0]) !== 'WC_Facebookcommerce_EventsTracker' ||
                $fn[1] !== 'inject_base_pixel_noscript') { continue; }
            remove_action('wp_footer', $fn, (int) $priority);
        }
    }
}, -1000);
