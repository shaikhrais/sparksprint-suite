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
    public static function conflicts($mode = 'google') {
        $known = $mode === 'gtm' ? self::GOOGLE + self::OPTIONAL : self::GOOGLE;
        return array_values(array_unique(array_intersect_key($known, array_flip(self::active_directories()))));
    }
}
