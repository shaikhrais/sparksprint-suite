<?php
/** Consent API bridge with explicit, host-isolated GTM loaders. */
defined('ABSPATH') || exit;
final class SparkSprint_SiteKit_Consent {
    const OPTION = 'sparksprint_sitekit_consent_v1';
    const GROUP = 'sparksprint_sitekit_consent';
    static function isolated_host() {
        return function_exists('home_url') && strtolower((string)wp_parse_url(home_url('/'), PHP_URL_HOST)) === 'ssstage.sparksprint.ca';
    }
    /** No production installation is enabled by a database copy or a UI checkbox. */
    static function staging_id() {
        if (!defined('SS_STAGE_GTM_ID') || !is_string(SS_STAGE_GTM_ID) ||
            !preg_match('/\\AGTM-[A-Z0-9]{4,20}\\z/D', SS_STAGE_GTM_ID) || SS_STAGE_GTM_ID === 'GTM-P8FGFV2B' ||
            !defined('SS_STAGE_GTM_REVIEWED') || SS_STAGE_GTM_REVIEWED !== true ||
            !function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'staging' ||
            !self::isolated_host() ||
            !is_ssl() || SparkSprint_Analytics::active_conflicts() ||
            !empty(SparkSprint_Analytics::settings()['enabled'])) return '';
        $active = (array)get_option('active_plugins', []);
        if (is_multisite()) $active = array_merge($active, array_keys((array)get_site_option('active_sitewide_plugins', [])));
        foreach ($active as $file) {
            if (is_string($file) && in_array(explode('/', $file)[0], ['facebook-for-woocommerce','clarity','microsoft-clarity'], true)) return '';
        }
        return SS_STAGE_GTM_ID;
    }
    /** Production cannot be authorized by copied database settings or staging constants. */
    static function production_id() {
        if (!defined('SS_PROD_GTM_ID') || SS_PROD_GTM_ID !== 'GTM-P8FGFV2B' ||
            !defined('SS_PROD_GTM_REVIEWED') || SS_PROD_GTM_REVIEWED !== true ||
            !function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'production' ||
            !function_exists('home_url') || strtolower((string)wp_parse_url(home_url('/'), PHP_URL_HOST)) !== 'sparksprint.ca' ||
            !is_ssl() || SparkSprint_Analytics::active_conflicts() ||
            !empty(SparkSprint_Analytics::settings()['enabled'])) return '';
        $active = (array)get_option('active_plugins', []);
        if (is_multisite()) $active = array_merge($active, array_keys((array)get_site_option('active_sitewide_plugins', [])));
        foreach ($active as $file) {
            if (is_string($file) && in_array(explode('/', $file)[0], ['facebook-for-woocommerce','clarity','microsoft-clarity','facebook-messenger-customer-chat','facebook-chat-plugin'], true)) return '';
        }
        return SS_PROD_GTM_ID;
    }
    static function production_paths() {
        return defined('SS_PROD_GTM_PATHS') && is_string(SS_PROD_GTM_PATHS) ?
            array_values(array_filter(SparkSprint_Analytics::paths(SS_PROD_GTM_PATHS), static function($path) {
                return !preg_match('#/(?:wp-admin|wp-json|account|my-account|checkout|cart|staff|customer|portal|register|login)(?:/|$)#i', $path);
            })) : [];
    }
    static function gtm_id() { return self::staging_id() ?: self::production_id(); }
    static function gtm_paths() { return self::staging_id() ? self::stage_paths() : (self::production_id() ? self::production_paths() : []); }
    static function stage_paths() {
        return defined('SS_STAGE_GTM_PATHS') && is_string(SS_STAGE_GTM_PATHS) ?
            array_values(array_filter(SparkSprint_Analytics::paths(SS_STAGE_GTM_PATHS), static function($path) {
                return !preg_match('#/(?:wp-admin|wp-json|account|my-account|checkout|cart|staff|customer|portal|register|login)(?:/|$)#i', $path);
            })) : [];
    }
    static function stage_page_id() { return self::staging_id() ? self::gtm_page_id() : ''; }
    static function gtm_page_id() {
        $id = self::gtm_id();
        $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        if (!$id || !is_string($path) || !in_array($path, self::gtm_paths(), true) ||
            is_search() || is_404() || is_embed() ||
            (function_exists('is_account_page') && is_account_page()) ||
            (function_exists('is_checkout') && is_checkout()) ||
            (function_exists('is_cart') && is_cart()) ||
            ! (is_front_page() || is_page()) || (is_singular() && get_post_status() !== 'publish')) return '';
        return $id;
    }
    static function ready() {
        return function_exists('wp_has_consent') && function_exists('wp_set_consent') && (self::gtm_id() !== '' || in_array('Site Kit by Google', SparkSprint_Analytics::active_conflicts(), true));
    }
    static function enabled() { return self::ready() && (int)get_option(self::OPTION, 0) === 1; }
    static function sanitize($value) { return self::ready() && in_array($value, array(1,'1',true), true) ? 1 : 0; }
    static function consent_type($type) { return self::enabled() ? 'optin' : $type; }
    static function public_page() { return self::enabled() && !is_admin() && !is_user_logged_in() && !is_feed() && !is_preview() && !post_password_required(); }
    static function assets() {
        if (!self::public_page()) return;
        wp_enqueue_style('ss-sitekit-consent', plugins_url('../assets/sitekit-consent.css', __FILE__), array(), SparkSprint_Analytics::VERSION);
        wp_enqueue_script('ss-sitekit-consent', plugins_url('../assets/sitekit-consent.js', __FILE__), array(), SparkSprint_Analytics::VERSION, true);
        $id = self::gtm_page_id();
        if ($id) wp_add_inline_script('ss-sitekit-consent', 'window.ssStageGtmConfig = '.wp_json_encode(['id'=>$id,'mode'=>self::production_id() ? 'production' : 'staging']).';', 'before');
    }
    static function controls() {
        if (!self::public_page()) return;
        ?>
        <section id="ss-sitekit-consent" hidden aria-label="Website privacy preferences">
          <div id="ss-sitekit-panel" hidden role="region" aria-labelledby="ss-sitekit-title">
            <h2 id="ss-sitekit-title">Your privacy choices</h2>
            <p>Accept enables optional analytics and marketing cookies to measure visits and advertising. Decline keeps optional cookies off. Necessary website functions remain available either way.</p>
            <?php if (get_privacy_policy_url()) : ?><p><a href="<?php echo esc_url(get_privacy_policy_url()); ?>">Privacy policy</a></p><?php endif; ?>
            <p id="ss-sitekit-status" role="status" aria-live="polite"></p>
            <div class="ss-sitekit-actions"><button id="ss-sitekit-reject" type="button">Decline</button><button id="ss-sitekit-save" type="button">Accept</button><?php if (self::gtm_page_id()) : ?><button id="ss-stage-analytics-only" type="button">Analytics only</button><button id="ss-stage-marketing-only" type="button">Marketing only</button><?php endif; ?></div>
          </div>
          <button id="ss-sitekit-preferences" type="button" aria-controls="ss-sitekit-panel" aria-expanded="false">Privacy preferences</button>
        </section>
        <?php
    }
    static function admin() {
        if (!current_user_can('manage_options')) wp_die('Permission denied.');
        ?>
        <div class="wrap"><h1>SparkSprint Consent Preferences</h1><p>Connects a single opt-in banner to the WordPress Consent API. Standard mode requires Site Kit to own the Google tag. GTM mode requires the reviewed, host-specific container and explicit server configuration. Production refuses any competing known loader. Other tracking integrations may require separate review; this is not a universal script blocker.</p>
        <p>Prerequisites: <?php echo self::ready() ? 'Consent API and reviewed tag owner detected.' : 'No eligible reviewed tag owner or Consent API.'; ?></p>
        <form method="post" action="options.php"><?php settings_fields(self::GROUP); ?>
          <p><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>" value="1" <?php checked(1, (int)get_option(self::OPTION, 0)); ?>> Enable after reviewing the privacy notice, ensuring there is no other cookie banner, verifying tag ownership and planning anonymous accept/reject verification.</label></p>
          <?php submit_button(); ?>
        </form></div><?php
    }
    static function boot() {
        add_filter('wp_get_consent_type', array(__CLASS__, 'consent_type'));
        add_action('admin_init', function(){register_setting(self::GROUP,self::OPTION,array('sanitize_callback'=>array(__CLASS__,'sanitize'),'show_in_rest'=>false));});
        add_action('admin_menu', function(){add_options_page('SparkSprint Consent Preferences','SparkSprint Consent Preferences','manage_options','sparksprint-sitekit-consent',array(__CLASS__,'admin'));});
        add_action('wp_enqueue_scripts', array(__CLASS__,'assets'),100);
        add_action('wp_footer', array(__CLASS__,'controls'),10);
    }
}
SparkSprint_SiteKit_Consent::boot();
