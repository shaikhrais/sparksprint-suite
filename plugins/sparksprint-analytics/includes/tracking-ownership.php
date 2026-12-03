<?php
/** Central inventory of known tracking owners; detection is conservative, not proof of network behavior. */
defined('ABSPATH') || exit;
final class SparkSprint_Tracking_Ownership {
    const GOOGLE = [
        'google-site-kit' => 'Site Kit by Google',
        'woocommerce-google-adwords-conversion-tracking-tag' => 'Pixel Manager for WooCommerce',
        'google-analytics-for-wordpress' => 'MonsterInsights',
        'duracelltomi-google-tag-manager' => 'GTM4WP',
        'ga-google-analytics' => 'GA Google Analytics',
    ];
    const OPTIONAL = [
        'facebook-for-woocommerce' => 'Meta for WooCommerce',
        'clarity' => 'Microsoft Clarity',
        'microsoft-clarity' => 'Microsoft Clarity',
        'facebook-messenger-customer-chat' => 'Facebook Chat',
        'facebook-chat-plugin' => 'Facebook Chat',
    ];
    public static function active_directories() {
        $plugins = (array)get_option('active_plugins', []);
        if (is_multisite()) {
            $plugins = array_merge($plugins, array_keys((array)get_site_option('active_sitewide_plugins', [])));
        }
        $result = [];
        foreach ($plugins as $file) {
            if (is_string($file)) $result[] = explode('/', $file)[0];
        }
        return array_values(array_unique($result));
    }
    /** Reporting-only configuration is accepted only in the reviewed production cutover.
     * Unknown or newly enabled modules fail closed; the provider runtime must still be tested.
     */
    private static function sitekit_reporting_only() {
        $ga = get_option('googlesitekit_analytics-4_settings', []);
        $modules = get_option('googlesitekit_active_modules', []);
        $conversion = get_option('googlesitekit_conversion_tracking', []);
        if (!is_array($ga) || ($ga['useSnippet'] ?? null) !== false ||
            !is_array($conversion) || ($conversion['enabled'] ?? null) !== false ||
            !is_array($modules) || !in_array('analytics-4', $modules, true)) return false;
        return !array_diff($modules, ['site-verification','search-console','analytics-4','pagespeed-insights']);
    }
    private static function meta_tracker_suppressed() {
        return function_exists('has_filter') && function_exists('apply_filters') &&
            has_filter('facebook_for_woocommerce_integration_pixel_enabled', '__return_false') === PHP_INT_MAX &&
            apply_filters('facebook_for_woocommerce_integration_pixel_enabled', true) === false;
    }
    public static function conflicts($mode = 'google') {
        $known = $mode === 'gtm' ? self::GOOGLE + self::OPTIONAL : self::GOOGLE;
        if ($mode === 'gtm' && defined('SS_PROD_GTM_REVIEWED_SOURCES') && SS_PROD_GTM_REVIEWED_SOURCES === true &&
            function_exists('wp_get_environment_type') && wp_get_environment_type() === 'production' &&
            function_exists('home_url') && strtolower((string)wp_parse_url(home_url('/'), PHP_URL_HOST)) === 'sparksprint.ca') {
            if (self::sitekit_reporting_only()) unset($known['google-site-kit']);
            if (self::meta_tracker_suppressed()) unset($known['facebook-for-woocommerce']);
        }
        return array_values(array_unique(array_intersect_key($known, array_flip(self::active_directories()))));
    }
}
