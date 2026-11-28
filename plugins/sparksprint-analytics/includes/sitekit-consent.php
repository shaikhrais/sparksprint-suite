<?php
/** Site Kit consent bridge. No tag loader and no direct third-party requests. */
defined('ABSPATH') || exit;
final class SparkSprint_SiteKit_Consent {
    const OPTION = 'sparksprint_sitekit_consent_v1';
    const GROUP = 'sparksprint_sitekit_consent';
    static function ready() {
        return function_exists('wp_has_consent') && function_exists('wp_set_consent') && in_array('Site Kit by Google', SparkSprint_Analytics::active_conflicts(), true);
    }
    static function enabled() { return self::ready() && (int)get_option(self::OPTION, 0) === 1; }
    static function sanitize($value) { return self::ready() && in_array($value, array(1,'1',true), true) ? 1 : 0; }
    static function consent_type($type) { return self::enabled() ? 'optin' : $type; }
    static function public_page() { return self::enabled() && !is_admin() && !is_user_logged_in() && !is_feed() && !is_preview() && !post_password_required(); }
    static function assets() {
        if (!self::public_page()) return;
        wp_enqueue_style('ss-sitekit-consent', plugins_url('../assets/sitekit-consent.css', __FILE__), array(), SparkSprint_Analytics::VERSION);
        wp_enqueue_script('ss-sitekit-consent', plugins_url('../assets/sitekit-consent.js', __FILE__), array(), SparkSprint_Analytics::VERSION, true);
    }
    static function controls() {
        if (!self::public_page()) return;
        ?>
        <section id="ss-sitekit-consent" hidden aria-label="Website privacy preferences">
          <div id="ss-sitekit-panel" hidden role="region" aria-labelledby="ss-sitekit-title">
            <h2 id="ss-sitekit-title">Your privacy choices</h2>
            <p>Optional analytics helps us measure website visits. Optional marketing helps us measure advertising. Necessary website functions remain available whichever choice you make.</p>
            <?php if (get_privacy_policy_url()) : ?><p><a href="<?php echo esc_url(get_privacy_policy_url()); ?>">Privacy policy</a></p><?php endif; ?>
            <p><label><input id="ss-sitekit-statistics" type="checkbox"> Allow optional analytics</label></p>
            <p><label><input id="ss-sitekit-marketing" type="checkbox"> Allow optional marketing</label></p>
            <p id="ss-sitekit-status" role="status" aria-live="polite"></p>
            <div class="ss-sitekit-actions"><button id="ss-sitekit-reject" type="button">Reject optional cookies</button><button id="ss-sitekit-save" type="button">Save my choices</button></div>
          </div>
          <button id="ss-sitekit-preferences" type="button" aria-controls="ss-sitekit-panel" aria-expanded="false">Privacy preferences</button>
        </section>
        <?php
    }
    static function admin() {
        if (!current_user_can('manage_options')) wp_die('Permission denied.');
        ?>
        <div class="wrap"><h1>SparkSprint Consent Preferences</h1><p>Connects a single opt-in banner to the WordPress Consent API. Site Kit must own the Google tag and have Consent Mode enabled. Other tracking integrations may require separate review; this is not a universal script blocker.</p>
        <p>Prerequisites: <?php echo self::ready() ? 'Site Kit and WP Consent API detected.' : 'Site Kit or WP Consent API is not available.'; ?></p>
        <form method="post" action="options.php"><?php settings_fields(self::GROUP); ?>
          <p><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>" value="1" <?php checked(1, (int)get_option(self::OPTION, 0)); ?>> Enable after reviewing the privacy notice, ensuring there is no other cookie banner, enabling Site Kit Consent Mode and planning anonymous accept/reject verification.</label></p>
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
